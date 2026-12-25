<?php
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/gemini.php';
require_once __DIR__ . '/history.php';
require_once __DIR__ . '/../site_settings.php';

header('Content-Type: application/json; charset=utf-8');

function revvy_json_response(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    revvy_json_response(['error' => 'Please log in to use REVVY AI.'], 401);
}

$userId = (int)$_SESSION['user_id'];

try {
    revvy_ai_ensure_tables($conn);
} catch (Throwable $e) {
    revvy_json_response(['error' => 'Database error initializing AI history: ' . $e->getMessage()], 500);
}

$action = $_GET['action'] ?? 'chat';

if ($action === 'conversations' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $conversations = revvy_ai_list_conversations($conn, $userId);
    revvy_json_response(['conversations' => $conversations]);
}

if ($action === 'messages' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $convId = (int)($_GET['conversation_id'] ?? 0);
    if ($convId <= 0) {
        revvy_json_response(['error' => 'Invalid conversation ID.'], 400);
    }
    $conv = revvy_ai_get_conversation($conn, $convId, $userId);
    if ($conv === null) {
        revvy_json_response(['error' => 'Conversation not found.'], 404);
    }
    $messages = revvy_ai_get_messages($conn, $convId, $userId);
    $_SESSION['revvy_active_conversation_id'] = $convId;
    revvy_json_response(['conversation' => $conv, 'messages' => $messages]);
}

if (($action === 'new' || $action === 'reset') && $_SERVER['REQUEST_METHOD'] === 'POST') {
    unset($_SESSION['revvy_active_conversation_id']);
    revvy_json_response(['status' => 'ready', 'conversation_id' => null]);
}

if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = json_decode((string)file_get_contents('php://input'), true);
    $convId = (int)($body['conversation_id'] ?? ($_POST['conversation_id'] ?? 0));
    if ($convId <= 0) {
        revvy_json_response(['error' => 'Invalid conversation ID.'], 400);
    }
    $deleted = revvy_ai_delete_conversation($conn, $convId, $userId);
    if (isset($_SESSION['revvy_active_conversation_id']) && (int)$_SESSION['revvy_active_conversation_id'] === $convId) {
        unset($_SESSION['revvy_active_conversation_id']);
    }
    revvy_json_response(['deleted' => $deleted]);
}

try {
    $products = load_catalog_from_db($conn, CATALOG_PATH);
    $listings = load_listings_from_db($conn);
} catch (Throwable $e) {
    revvy_json_response(['error' => $e->getMessage()], 500);
}

if ($action === 'catalog' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    revvy_json_response(['count' => count($products), 'products' => $products]);
}

if ($action === 'chat' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $userMessage = '';
    $conversationId = 0;
    $images = [];
    $savedImagePaths = [];
    $maxImages = 5;

    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'multipart/form-data') !== false) {
        $userMessage = trim((string)($_POST['message'] ?? ''));
        $conversationId = (int)($_POST['conversation_id'] ?? 0);

        // Normalize uploaded files from either images[] or single image
        $rawFiles = [];
        if (isset($_FILES['images']) && is_array($_FILES['images']['name'])) {
            $count = count($_FILES['images']['name']);
            for ($i = 0; $i < $count; $i++) {
                $rawFiles[] = [
                    'name'     => $_FILES['images']['name'][$i] ?? '',
                    'tmp_name' => $_FILES['images']['tmp_name'][$i] ?? '',
                    'error'    => $_FILES['images']['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                    'size'     => (int)($_FILES['images']['size'][$i] ?? 0),
                ];
            }
        }
        if (isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $rawFiles[] = $_FILES['image'];
        }

        $allowed = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
        ];
        $uploadDir = __DIR__ . '/../assets/uploads/ai';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0775, true);
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);

        foreach ($rawFiles as $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if (count($images) >= $maxImages) {
                break;
            }
            if ($file['error'] !== UPLOAD_ERR_OK) {
                revvy_json_response(['error' => 'One of the uploaded images failed. Please try smaller JPG, PNG, or WEBP files.'], 400);
            }
            if ((int)$file['size'] > MAX_IMAGE_BYTES) {
                revvy_json_response(['error' => 'Each image must be under 5 MB.'], 413);
            }
            $detectedMime = strtolower((string)$finfo->file($file['tmp_name']));
            if (!isset($allowed[$detectedMime])) {
                revvy_json_response(['error' => 'Unsupported image format. Please upload JPG, PNG, WEBP, or GIF.'], 400);
            }
            $bytes = file_get_contents($file['tmp_name']);
            if ($bytes === false) {
                revvy_json_response(['error' => 'Could not read uploaded image.'], 400);
            }
            $images[] = ['bytes' => $bytes, 'mime' => $detectedMime];

            if (is_dir($uploadDir) && is_writable($uploadDir)) {
                $fname = 'ai_' . $userId . '_' . bin2hex(random_bytes(6)) . '.' . $allowed[$detectedMime];
                if (@file_put_contents($uploadDir . '/' . $fname, $bytes) !== false) {
                    $savedImagePaths[] = '../assets/uploads/ai/' . $fname;
                }
            }
        }
    } else {
        $body = json_decode((string)file_get_contents('php://input'), true);
        $userMessage = trim((string)($body['message'] ?? ''));
        $conversationId = (int)($body['conversation_id'] ?? 0);
    }

    $aiSettings = revvy_get_site_settings($conn);
    $dailyLimit = max(1, (int)($aiSettings['ai_daily_limit'] ?? 40));
    $imgEnabled = (($aiSettings['ai_image_enabled'] ?? '1') === '1');
    $valuationDisclaimer = (string)($aiSettings['ai_valuation_disclaimer'] ?? '');

    if (!$imgEnabled && !empty($images)) {
        revvy_json_response(['error' => 'Image identification is currently disabled by the administrator.'], 403);
    }

    // Check user daily message quota
    try {
        $qStmt = $conn->prepare(
            "SELECT COUNT(*) AS c
             FROM ai_messages m
             JOIN ai_conversations c ON c.conversation_id = m.conversation_id
             WHERE c.user_id = ? AND m.role = 'user' AND DATE(m.created_at) = CURDATE()"
        );
        $qStmt->bind_param("i", $userId);
        $qStmt->execute();
        $usedToday = (int)$qStmt->get_result()->fetch_assoc()['c'];
        $qStmt->close();
        if ($usedToday >= $dailyLimit) {
            revvy_json_response(['error' => "You have reached today's REVVY AI limit ($dailyLimit messages). Please try again tomorrow."], 429);
        }
    } catch (Throwable $e) {
        // Ignore quota check failure if table schema differs
    }

    $referenceNotes = [];
    try {
        $rRes = $conn->query("SELECT model_name, brand, packaging, est_min_inr, est_max_inr, notes FROM ai_reference_notes ORDER BY updated_at DESC LIMIT 50");
        if ($rRes) {
            $referenceNotes = $rRes->fetch_all(MYSQLI_ASSOC);
        }
    } catch (Throwable $e) {
        $referenceNotes = [];
    }

    if ($userMessage === '' && empty($images)) {
        revvy_json_response(['error' => 'Please enter a message or upload a photo.'], 400);
    }

    // Resolve or create conversation
    if ($conversationId > 0) {
        $existing = revvy_ai_get_conversation($conn, $conversationId, $userId);
        if ($existing === null) {
            $conversationId = 0;
        }
    }

    $isNewConversation = false;
    if ($conversationId <= 0) {
        $titleSeed = $userMessage !== '' ? $userMessage : 'Photo Identification';
        $conversationId = revvy_ai_create_conversation($conn, $userId, revvy_ai_truncate($titleSeed, 80));
        $isNewConversation = true;
    }

    $dbMessages = $isNewConversation ? [] : revvy_ai_get_messages($conn, $conversationId, $userId);
    $history = array_map(static fn(array $m): array => [
        'role' => $m['role'],
        'text' => $m['text'],
    ], $dbMessages);

    try {
        $result = revvy_handle_chat(
            $userMessage,
            $history,
            $products,
            $listings,
            $images,
            $referenceNotes,
            $valuationDisclaimer
        );
    } catch (RevvyApiException $e) {
        revvy_json_response(['error' => $e->getMessage()], $e->statusCode);
    } catch (Throwable $e) {
        revvy_json_response(['error' => 'Unexpected server error: ' . $e->getMessage()], 500);
    }

    $storedUserText = $userMessage !== ''
        ? $userMessage
        : (count($images) > 1 ? 'Identify these diecast cars.' : 'Identify this diecast car.');

    revvy_ai_add_message($conn, $conversationId, 'user', $storedUserText, $savedImagePaths[0] ?? null, [], $savedImagePaths);
    revvy_ai_add_message($conn, $conversationId, 'assistant', $result['reply'], null, $result['products'] ?? [], []);

    if ($isNewConversation || count($dbMessages) === 0) {
        revvy_ai_update_title($conn, $conversationId, $userId, $storedUserText);
    }

    $_SESSION['revvy_active_conversation_id'] = $conversationId;
    $result['conversation_id'] = $conversationId;
    $result['conversations'] = revvy_ai_list_conversations($conn, $userId);
    $result['image_urls'] = $savedImagePaths;

    revvy_json_response($result);
}

revvy_json_response(['error' => 'Invalid endpoint or HTTP method.'], 405);

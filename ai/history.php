<?php
// ai/history.php - Persistent per-user AI chat history in MySQL (supports multi-image messages).

function revvy_ai_truncate(string $text, int $len): string {
    return function_exists('mb_substr') ? mb_substr($text, 0, $len) : substr($text, 0, $len);
}

function revvy_ai_ensure_tables(mysqli $conn): void {
    $conn->query(
        "CREATE TABLE IF NOT EXISTS ai_conversations (
            conversation_id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(160) NOT NULL DEFAULT 'New Chat',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_ai_conv_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS ai_messages (
            message_id INT AUTO_INCREMENT PRIMARY KEY,
            conversation_id INT NOT NULL,
            role ENUM('user', 'assistant') NOT NULL,
            message_text MEDIUMTEXT NOT NULL,
            image_path VARCHAR(255) DEFAULT NULL,
            images_json MEDIUMTEXT DEFAULT NULL,
            products_json MEDIUMTEXT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ai_msg_conv (conversation_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Upgrade existing tables cleanly if images_json column is missing
    $colCheck = $conn->query("SHOW COLUMNS FROM ai_messages LIKE 'images_json'");
    if ($colCheck && $colCheck->num_rows === 0) {
        @$conn->query("ALTER TABLE ai_messages ADD COLUMN images_json MEDIUMTEXT DEFAULT NULL AFTER image_path");
    }
}

function revvy_ai_list_conversations(mysqli $conn, int $userId, int $limit = 40): array {
    $stmt = $conn->prepare(
        "SELECT c.conversation_id, c.title, c.updated_at,
                (SELECT COUNT(*) FROM ai_messages m WHERE m.conversation_id = c.conversation_id) AS message_count
         FROM ai_conversations c
         WHERE c.user_id = ?
         ORDER BY c.updated_at DESC, c.conversation_id DESC
         LIMIT ?"
    );
    $stmt->bind_param('ii', $userId, $limit);
    $stmt->execute();
    $res = $stmt->get_result();
    $rows = [];
    while ($row = $res->fetch_assoc()) {
        $rows[] = [
            'conversation_id' => (int)$row['conversation_id'],
            'title' => (string)$row['title'],
            'updated_at' => (string)$row['updated_at'],
            'message_count' => (int)$row['message_count'],
        ];
    }
    $stmt->close();
    return $rows;
}

function revvy_ai_create_conversation(mysqli $conn, int $userId, string $title = 'New Chat'): int {
    $cleanTitle = revvy_ai_truncate(trim($title) !== '' ? trim($title) : 'New Chat', 160);
    $stmt = $conn->prepare("INSERT INTO ai_conversations (user_id, title) VALUES (?, ?)");
    $stmt->bind_param('is', $userId, $cleanTitle);
    $stmt->execute();
    $id = (int)$stmt->insert_id;
    $stmt->close();
    return $id;
}

function revvy_ai_get_conversation(mysqli $conn, int $conversationId, int $userId): ?array {
    $stmt = $conn->prepare("SELECT conversation_id, title, updated_at FROM ai_conversations WHERE conversation_id = ? AND user_id = ? LIMIT 1");
    $stmt->bind_param('ii', $conversationId, $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        return null;
    }
    return [
        'conversation_id' => (int)$row['conversation_id'],
        'title' => (string)$row['title'],
        'updated_at' => (string)$row['updated_at'],
    ];
}

function revvy_ai_update_title(mysqli $conn, int $conversationId, int $userId, string $title): void {
    $cleanTitle = revvy_ai_truncate(trim($title), 80);
    if ($cleanTitle === '') {
        return;
    }
    $stmt = $conn->prepare("UPDATE ai_conversations SET title = ? WHERE conversation_id = ? AND user_id = ?");
    $stmt->bind_param('sii', $cleanTitle, $conversationId, $userId);
    $stmt->execute();
    $stmt->close();
}

function revvy_ai_delete_conversation(mysqli $conn, int $conversationId, int $userId): bool {
    $stmt = $conn->prepare("DELETE FROM ai_conversations WHERE conversation_id = ? AND user_id = ?");
    $stmt->bind_param('ii', $conversationId, $userId);
    $stmt->execute();
    $deleted = $stmt->affected_rows > 0;
    $stmt->close();
    return $deleted;
}

function revvy_ai_get_messages(mysqli $conn, int $conversationId, int $userId): array {
    $conv = revvy_ai_get_conversation($conn, $conversationId, $userId);
    if ($conv === null) {
        return [];
    }
    $stmt = $conn->prepare(
        "SELECT message_id, role, message_text, image_path, images_json, products_json, created_at
         FROM ai_messages
         WHERE conversation_id = ?
         ORDER BY message_id ASC"
    );
    $stmt->bind_param('i', $conversationId);
    $stmt->execute();
    $res = $stmt->get_result();
    $messages = [];
    while ($row = $res->fetch_assoc()) {
        $products = [];
        if (!empty($row['products_json'])) {
            $decoded = json_decode((string)$row['products_json'], true);
            if (is_array($decoded)) {
                $products = $decoded;
            }
        }

        $imageUrls = [];
        if (!empty($row['images_json'])) {
            $decImgs = json_decode((string)$row['images_json'], true);
            if (is_array($decImgs)) {
                foreach ($decImgs as $u) {
                    if (is_string($u) && $u !== '') {
                        $imageUrls[] = $u;
                    }
                }
            }
        }
        if (empty($imageUrls) && !empty($row['image_path'])) {
            $rawPath = (string)$row['image_path'];
            $decLegacy = json_decode($rawPath, true);
            if (is_array($decLegacy)) {
                foreach ($decLegacy as $u) {
                    if (is_string($u) && $u !== '') {
                        $imageUrls[] = $u;
                    }
                }
            } else {
                $imageUrls[] = $rawPath;
            }
        }

        $messages[] = [
            'message_id' => (int)$row['message_id'],
            'role' => (string)$row['role'],
            'text' => (string)$row['message_text'],
            'image_url' => $imageUrls[0] ?? null,
            'image_urls' => $imageUrls,
            'products' => $products,
            'created_at' => (string)$row['created_at'],
        ];
    }
    $stmt->close();
    return $messages;
}

function revvy_ai_add_message(
    mysqli $conn,
    int $conversationId,
    string $role,
    string $text,
    ?string $imagePath = null,
    array $products = [],
    array $imagePaths = []
): int {
    $roleVal = $role === 'assistant' ? 'assistant' : 'user';
    $allPaths = array_values(array_filter(
        !empty($imagePaths) ? $imagePaths : ($imagePath !== null && $imagePath !== '' ? [$imagePath] : []),
        static fn($p): bool => is_string($p) && $p !== ''
    ));
    $primaryPath  = $allPaths[0] ?? null;
    $imagesJson   = !empty($allPaths) ? json_encode($allPaths, JSON_UNESCAPED_UNICODE) : null;
    $productsJson = !empty($products) ? json_encode($products, JSON_UNESCAPED_UNICODE) : null;

    $stmt = $conn->prepare(
        "INSERT INTO ai_messages (conversation_id, role, message_text, image_path, images_json, products_json)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $stmt->bind_param('isssss', $conversationId, $roleVal, $text, $primaryPath, $imagesJson, $productsJson);
    $stmt->execute();
    $msgId = (int)$stmt->insert_id;
    $stmt->close();

    $touch = $conn->prepare("UPDATE ai_conversations SET updated_at = CURRENT_TIMESTAMP WHERE conversation_id = ?");
    $touch->bind_param('i', $conversationId);
    $touch->execute();
    $touch->close();

    return $msgId;
}

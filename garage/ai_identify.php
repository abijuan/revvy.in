<?php
// garage/ai_identify.php - Lightweight AI photo identification endpoint for Collector's Garage auto-fill.
require_once __DIR__ . "/../db.php";
require_once __DIR__ . "/../site_settings.php";
require_once __DIR__ . "/../ai/config.php";
require_once __DIR__ . "/../ai/gemini.php";

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Please log in first.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'POST required.']);
    exit;
}

$settings = revvy_get_site_settings($conn);
if (($settings['ai_image_enabled'] ?? '1') !== '1') {
    http_response_code(403);
    echo json_encode(['error' => 'Image identification is currently disabled by the administrator.']);
    exit;
}

if (GEMINI_API_KEY === '') {
    http_response_code(503);
    echo json_encode(['error' => 'GEMINI_API_KEY is not configured in ai/.env yet. Add your key to enable AI auto-fill.']);
    exit;
}

$file = $_FILES['photo'] ?? null;
if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['error' => 'Please choose a JPG, PNG, or WEBP photo first.']);
    exit;
}
if ((int)$file['size'] > 5 * 1024 * 1024) {
    http_response_code(413);
    echo json_encode(['error' => 'Photo must be under 5 MB.']);
    exit;
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = strtolower((string)$finfo->file($file['tmp_name']));
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Unsupported format. Upload JPG, PNG, or WEBP.']);
    exit;
}

$bytes = file_get_contents($file['tmp_name']);
if ($bytes === false) {
    http_response_code(400);
    echo json_encode(['error' => 'Could not read uploaded photo.']);
    exit;
}

$prompt = <<<PROMPT
Identify this diecast car from the photo and return ONLY a valid JSON object (no markdown fences) with these exact keys:
{
  "model_name": "string (best guess name, e.g. Nissan Skyline GT-R R34)",
  "brand": "string (e.g. Hot Wheels, Mini GT, Majorette, Tomica)",
  "scale": "string (e.g. 1:64)",
  "color": "string (main visible color)",
  "packaging": "carded | boxed | loose",
  "item_condition": "mint | good | fair | poor",
  "rarity": "common | treasure_hunt | super_treasure_hunt | limited",
  "est_min_inr": number or null,
  "est_max_inr": number or null,
  "notes": "string (short note including series guess & confidence/limitations)"
}
PROMPT;

try {
    $raw = revvy_call_gemini([
        'contents' => [[
            'role' => 'user',
            'parts' => [
                ['text' => $prompt],
                ['inlineData' => ['mimeType' => $mime, 'data' => base64_encode($bytes)]],
            ],
        ]],
        'generationConfig' => ['temperature' => 0.2],
    ]);

    $clean = trim($raw);
    if (preg_match('/\{.*\}/s', $clean, $m)) {
        $clean = $m[0];
    }
    $data = json_decode($clean, true);
    if (!is_array($data)) {
        throw new RuntimeException('AI returned an unreadable format. Please fill the fields manually.');
    }

    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
} catch (RevvyApiException $e) {
    http_response_code($e->statusCode);
    echo json_encode(['error' => $e->getMessage()]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}

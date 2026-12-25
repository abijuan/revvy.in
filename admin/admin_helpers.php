<?php
// admin/admin_helpers.php - shared helpers for the Admin Panel.

function h($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

function csrf_token() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_ok() {
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $_POST['csrf']);
}

function delete_upload_file($path) {
    if ($path && strpos($path, "assets/uploads/") === 0 && strpos($path, "..") === false) {
        $full = __DIR__ . "/../" . $path;
        if (is_file($full)) {
            unlink($full);
        }
    }
}
?>

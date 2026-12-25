<?php
// choice/choice_helpers.php - helper functions used by Community pages.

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

// Saves an uploaded photo for a poll option or event.
// Returns relative path (e.g. "assets/uploads/choice/c_ab12.jpg") or null.
function save_choice_image($file, &$error) {
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = "Photo upload failed. Please try a smaller image.";
        return null;
    }
    if ($file['size'] > 3 * 1024 * 1024) {
        $error = "Photo must be smaller than 3 MB.";
        return null;
    }
    $info = @getimagesize($file['tmp_name']);
    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if ($info === false || !isset($allowed[$info[2]])) {
        $error = "Photo must be a JPG, PNG or WEBP image.";
        return null;
    }
    $folder = __DIR__ . "/../assets/uploads/choice/";
    if (!is_dir($folder)) {
        mkdir($folder, 0777, true);
    }
    $name = "c_" . bin2hex(random_bytes(8)) . "." . $allowed[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], $folder . $name)) {
        $error = "Could not save the photo on the server.";
        return null;
    }
    return "assets/uploads/choice/" . $name;
}

function delete_choice_image($path) {
    if ($path && strpos($path, "assets/uploads/choice/") === 0 && strpos($path, "..") === false) {
        $full = __DIR__ . "/../" . $path;
        if (is_file($full)) {
            unlink($full);
        }
    }
}
?>

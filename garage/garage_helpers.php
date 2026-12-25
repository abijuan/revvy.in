<?php
// garage/garage_helpers.php - small helper functions used only by the Garage pages.

// Short name for htmlspecialchars (keeps output safe).
function h($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

// CSRF token: stops other websites from submitting our forms for the user.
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

// Saves an uploaded car photo. Returns the saved path (like "assets/uploads/garage/g_ab12.jpg"),
// or null when no file was chosen or something went wrong (then $error has the reason).
function save_garage_image($file, &$error) {
    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = "Photo upload failed. Please try a smaller picture.";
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
    $folder = __DIR__ . "/../assets/uploads/garage/";
    if (!is_dir($folder)) {
        mkdir($folder, 0777, true);
    }
    $name = "g_" . bin2hex(random_bytes(8)) . "." . $allowed[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], $folder . $name)) {
        $error = "Could not save the photo on the server.";
        return null;
    }
    return "assets/uploads/garage/" . $name;
}

// Deletes an old photo file (only inside our garage upload folder).
function delete_garage_image($path) {
    if ($path && strpos($path, "assets/uploads/garage/") === 0 && strpos($path, "..") === false) {
        $full = __DIR__ . "/../" . $path;
        if (is_file($full)) {
            unlink($full);
        }
    }
}
?>

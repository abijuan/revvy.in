<?php
// marketplace/market_helpers.php - helper functions for Buy & Sell Marketplace.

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

function save_market_image($file, &$error) {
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
    $folder = __DIR__ . "/../assets/uploads/marketplace/";
    if (!is_dir($folder)) {
        mkdir($folder, 0777, true);
    }
    $name = "m_" . bin2hex(random_bytes(8)) . "." . $allowed[$info[2]];
    if (!move_uploaded_file($file['tmp_name'], $folder . $name)) {
        $error = "Could not save the photo on the server.";
        return null;
    }
    return "assets/uploads/marketplace/" . $name;
}

function delete_market_image($path) {
    if ($path && strpos($path, "assets/uploads/marketplace/") === 0 && strpos($path, "..") === false) {
        $full = __DIR__ . "/../" . $path;
        if (is_file($full)) {
            unlink($full);
        }
    }
}

function ensure_market_images_table(mysqli $conn): void {
    @$conn->query(
        "CREATE TABLE IF NOT EXISTS market_listing_images (
            image_id INT AUTO_INCREMENT PRIMARY KEY,
            listing_id INT NOT NULL,
            image_path VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            INDEX idx_mli_lid (listing_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}
?>

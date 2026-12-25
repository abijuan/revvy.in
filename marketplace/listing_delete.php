<?php
// marketplace/listing_delete.php - Delete a marketplace listing (POST + CSRF only).
require_once "../auth_check.php";
require_once "market_helpers.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST" || !csrf_ok()) {
    header("Location: index.php");
    exit;
}

$user_id    = (int)$_SESSION['user_id'];
$is_admin   = (($_SESSION['role'] ?? 'user') === 'admin');
$listing_id = (int)($_POST['listing_id'] ?? 0);

try {
    $stmt = $conn->prepare("SELECT user_id, image_path FROM market_listings WHERE listing_id = ?");
    $stmt->bind_param("i", $listing_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row && ((int)$row['user_id'] === $user_id || $is_admin)) {
        $stmt = $conn->prepare("DELETE FROM market_listings WHERE listing_id = ?");
        $stmt->bind_param("i", $listing_id);
        $stmt->execute();
        $stmt->close();
        delete_market_image($row['image_path']);
    }
} catch (mysqli_sql_exception $e) {
    die("Could not delete listing. Error: " . $e->getMessage());
}

header("Location: index.php?deleted=1");
exit;
?>

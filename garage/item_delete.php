<?php
// garage/item_delete.php - deletes one car. Only accepts a POST from our own form.
require_once "../auth_check.php";
require_once "garage_helpers.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST" || !csrf_ok()) {
    header("Location: index.php");
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$item_id = (int)($_POST['item_id'] ?? 0);

try {
    // find the photo first so we can delete the file too
    $stmt = $conn->prepare("SELECT image_path FROM garage_items WHERE item_id = ? AND user_id = ?");
    $stmt->bind_param("ii", $item_id, $user_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($row) {
        $stmt = $conn->prepare("DELETE FROM garage_items WHERE item_id = ? AND user_id = ?");
        $stmt->bind_param("ii", $item_id, $user_id);
        $stmt->execute();
        $stmt->close();
        delete_garage_image($row['image_path']);
    }
} catch (mysqli_sql_exception $e) {
    die("Could not delete the car. Error: " . $e->getMessage());
}

header("Location: index.php?deleted=1");
exit;
?>

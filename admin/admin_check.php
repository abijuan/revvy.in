<?php
// admin/admin_check.php - put at the top of every Admin page.
require_once "../auth_check.php";

if (($_SESSION['role'] ?? 'user') !== 'admin') {
    header("Location: ../home.php");
    exit;
}
?>

<?php
// auth_check.php - put at the very top of every page that needs login
require_once "db.php";

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
?>

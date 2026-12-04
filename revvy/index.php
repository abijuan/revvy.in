<?php
// index.php - entry point. Sends visitors to the right place.
require_once "db.php";

if (isset($_SESSION['user_id'])) {
    header("Location: home.php");
} else {
    header("Location: login.php");
}
exit;
?>

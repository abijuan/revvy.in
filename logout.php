<?php
require_once "db.php";

$_SESSION = [];
session_destroy();

header("Location: login.php?loggedout=1");
exit;
?>

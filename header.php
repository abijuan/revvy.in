<?php
// header.php - top bar for the login and register pages.
// Before including: $page_title = "..." ;
if (!isset($page_title)) { $page_title = "REVVY.IN"; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <link rel="stylesheet" href="assets/style.css?v=7">
    <link rel="stylesheet" href="assets/auth.css">
</head>
<body>

<header class="site-header">
    <a href="index.php" class="logo">
        <img src="assets/revvy-logo.png" alt="REVVY Logo" class="logo-image">
        <span class="logo-revvy">Revvy</span><span class="logo-in">.in</span>
    </a>

    <div class="header-actions">
        <a class="link" href="login.php">Log in</a>
        <a class="btn btn-primary" href="register.php">Join</a>
    </div>
</header>

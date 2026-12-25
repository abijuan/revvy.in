<?php
// admin/admin_header.php - top bar & navigation for every Admin page.
if (!isset($page_title)) { $page_title = "Admin Panel - REVVY.IN"; }
if (!isset($tab)) { $tab = "dashboard"; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo h($page_title); ?></title>
  <link rel="stylesheet" href="../assets/style.css?v=7">
  <link rel="stylesheet" href="../assets/auth.css">
  <link rel="stylesheet" href="../assets/admin.css">
</head>
<body>
  <header class="site-header admin-topbar">
    <a href="index.php" class="logo">
      <img src="../assets/revvy-logo.png" alt="REVVY Logo" class="logo-image">
      <span class="logo-revvy">Revvy</span><span class="logo-in">.in</span>
      <span class="admin-pill">ADMIN</span>
    </a>

    <nav class="nav" id="mainNav">
      <a href="index.php" class="<?php echo $tab === 'dashboard' ? 'active' : ''; ?>">Dashboard</a>
      <a href="orders.php" class="<?php echo $tab === 'orders' ? 'active' : ''; ?>">Orders</a>
      <a href="products.php" class="<?php echo $tab === 'products' ? 'active' : ''; ?>">Products</a>
      <a href="categories.php" class="<?php echo $tab === 'categories' ? 'active' : ''; ?>">Categories</a>
      <a href="users.php" class="<?php echo $tab === 'users' ? 'active' : ''; ?>">Users</a>
      <a href="garage.php" class="<?php echo $tab === 'garage' ? 'active' : ''; ?>">Garage Series</a>
      <a href="choice.php" class="<?php echo $tab === 'choice' ? 'active' : ''; ?>">Community</a>
      <a href="marketplace.php" class="<?php echo $tab === 'marketplace' ? 'active' : ''; ?>">Buy &amp; Sell</a>
      <a href="ai_settings.php" class="<?php echo $tab === 'ai_settings' ? 'active' : ''; ?>">AI Settings</a>
    </nav>

    <div class="header-actions">
      <a class="btn btn-outline admin-site-btn" href="../home.php">View Site ↗</a>
      <a class="link" href="../logout.php">Log out</a>
    </div>
    <button class="menu-toggle" id="menuToggle" aria-label="Toggle navigation">☰</button>
  </header>

  <main class="admin-page">

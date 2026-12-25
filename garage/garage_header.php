<?php
// garage/garage_header.php - top bar for every Garage page.
// Before including, you can set:  $page_title = "...";  $tab = "collection" | "series" | "add";
if (!isset($page_title)) { $page_title = "Collector's Garage - REVVY.IN"; }
if (!isset($tab)) { $tab = ""; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo h($page_title); ?></title>
  <link rel="stylesheet" href="../assets/style.css?v=7">
  <link rel="stylesheet" href="../assets/auth.css">
  <link rel="stylesheet" href="../assets/garage.css?v=2">
</head>
<body class="garage-body">
  <header class="site-header">
    <a href="../home.php" class="logo">
      <img src="../assets/revvy-logo.png" alt="REVVY Logo" class="logo-image">
      <span class="logo-revvy">Revvy</span><span class="logo-in">.in</span>
    </a>
    <nav class="nav" id="mainNav">
      <a href="../home.php">Home</a>
      <a href="../shop.php">Shop</a>
      <a href="../ai/index.php">REVVY AI</a>
      <a class="active" href="index.php">Collector's Garage</a>
      <a href="../marketplace/index.php">Buy &amp; Sell</a>
      <a href="../choice/index.php">Community</a>
    </nav>
    <div class="header-actions">
      <span class="hello">Hi, <?php echo h($_SESSION['full_name']); ?></span>
      <?php if (($_SESSION['role'] ?? '') === 'admin'): ?><a class="link" style="color:var(--red);" href="../admin/index.php">Admin</a><?php endif; ?>
      <a class="link" href="../logout.php">Log out</a>
      <a href="../wishlist.php" title="Wishlist" style="font-size:13px;font-weight:700;">♡</a>
      <a class="link" href="../orders.php">Orders</a>
      <a href="../cart.php" aria-label="Shopping cart">♧ <span class="cart-count" id="cartCount"><?php echo array_sum($_SESSION["cart"] ?? []); ?></span></a>
    </div>
    <button class="menu-toggle" id="menuToggle" aria-label="Toggle navigation">☰</button>
  </header>

  <main class="garage-page">
    <?php if ($tab !== 'collection'): ?>
      <div class="garage-tab-bar">
        <div class="garage-tabs">
          <a href="index.php" class="<?php echo $tab === 'collection' ? 'active' : ''; ?>">My Collection</a>
          <a href="series.php" class="<?php echo $tab === 'series' ? 'active' : ''; ?>">Series Tracker</a>
          <a href="item_form.php" class="<?php echo $tab === 'add' ? 'active' : ''; ?>">+ Add a Car</a>
        </div>
      </div>
      <div class="garage-inner">
    <?php endif; ?>

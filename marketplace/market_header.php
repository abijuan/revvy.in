<?php
// marketplace/market_header.php - top bar for every Buy & Sell page.
// Before including, set: $page_title = "..."; $tab = "browse" | "mine" | "post";
if (!isset($page_title)) { $page_title = "Buy & Sell - REVVY.IN"; }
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
  <link rel="stylesheet" href="../assets/marketplace.css?v=2">
</head>
<body class="market-body">
  <header class="site-header">
    <a href="../home.php" class="logo">
      <img src="../assets/revvy-logo.png" alt="REVVY Logo" class="logo-image">
      <span class="logo-revvy">Revvy</span><span class="logo-in">.in</span>
    </a>
    <nav class="nav" id="mainNav">
      <a href="../home.php">Home</a>
      <a href="../shop.php">Shop</a>
      <a href="../ai/index.php">REVVY AI</a>
      <a href="../garage/index.php">Collector's Garage</a>
      <a class="active" href="index.php">Buy &amp; Sell</a>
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

  <main class="market-page">
    <?php if ($tab !== 'browse'): ?>
      <div class="market-tabs">
        <a href="index.php" class="<?php echo $tab === 'browse' ? 'active' : ''; ?>">Browse Marketplace</a>
        <a href="my_listings.php" class="<?php echo $tab === 'mine' ? 'active' : ''; ?>">My Listings &amp; Offers</a>
        <a href="listing_form.php" class="<?php echo $tab === 'post' ? 'active' : ''; ?>">+ Post Listing</a>
      </div>
    <?php endif; ?>

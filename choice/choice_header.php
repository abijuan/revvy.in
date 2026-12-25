<?php
// choice/choice_header.php - top bar for every Community page.
// Before including, set: $page_title = "..."; $tab = "polls" | "events" | "new_poll" | "new_event";
if (!isset($page_title)) { $page_title = "Community - REVVY.IN"; }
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
  <link rel="stylesheet" href="../assets/choice.css">
</head>
<body>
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
      <a href="../marketplace/index.php">Buy &amp; Sell</a>
      <a class="active" href="index.php">Community</a>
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

  <main class="choice-page">
    <div class="choice-tabs">
      <a href="index.php" class="<?php echo $tab === 'polls' ? 'active' : ''; ?>">Polls &amp; Voting</a>
      <a href="suggestions.php" class="<?php echo $tab === 'suggestions' ? 'active' : ''; ?>">Suggestions</a>
      <a href="events.php" class="<?php echo $tab === 'events' ? 'active' : ''; ?>">Events &amp; Meetups</a>
      <a href="auctions.php" class="<?php echo $tab === 'auctions' ? 'active' : ''; ?>">Auctions</a>
      <?php if (($_SESSION['role'] ?? 'user') === 'admin'): ?>
        <a href="poll_create.php" class="<?php echo $tab === 'new_poll' ? 'active' : ''; ?>">+ Create Poll</a>
        <a href="event_create.php" class="<?php echo $tab === 'new_event' ? 'active' : ''; ?>">+ Host Event</a>
      <?php endif; ?>
    </div>

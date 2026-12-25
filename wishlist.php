<?php
// wishlist.php - Customer Wishlist (toggle, add, remove, view saved products).
require_once "auth_check.php";
require_once "db.php";

$user_id = (int)$_SESSION['user_id'];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $product_id = (int)($_POST['product_id'] ?? 0);
    $action     = $_POST['action'] ?? 'toggle';
    $redirect   = $_POST['redirect'] ?? 'wishlist.php';

    // Keep redirect strictly local
    if (preg_match('/^https?:/i', $redirect) || strpos($redirect, '..') !== false) {
        $redirect = 'wishlist.php';
    }

    if ($product_id > 0) {
        if ($action === 'remove') {
            $stmt = $conn->prepare("DELETE FROM wishlist WHERE user_id = ? AND product_id = ?");
            $stmt->bind_param("ii", $user_id, $product_id);
            $stmt->execute();
            $stmt->close();
        } elseif ($action === 'add') {
            $stmt = $conn->prepare("INSERT IGNORE INTO wishlist (user_id, product_id) VALUES (?, ?)");
            $stmt->bind_param("ii", $user_id, $product_id);
            $stmt->execute();
            $stmt->close();
        } else {
            // toggle
            $stmt = $conn->prepare("SELECT wishlist_id FROM wishlist WHERE user_id = ? AND product_id = ?");
            $stmt->bind_param("ii", $user_id, $product_id);
            $stmt->execute();
            $exists = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($exists) {
                $stmt = $conn->prepare("DELETE FROM wishlist WHERE user_id = ? AND product_id = ?");
                $stmt->bind_param("ii", $user_id, $product_id);
                $stmt->execute();
                $stmt->close();
            } else {
                $stmt = $conn->prepare("INSERT IGNORE INTO wishlist (user_id, product_id) VALUES (?, ?)");
                $stmt->bind_param("ii", $user_id, $product_id);
                $stmt->execute();
                $stmt->close();
            }
        }
    }

    header("Location: " . $redirect);
    exit;
}

$stmt = $conn->prepare(
    "SELECT p.*, w.created_at AS saved_at
     FROM wishlist w
     JOIN products p ON p.product_id = w.product_id
     WHERE w.user_id = ? AND p.status = 'active'
     ORDER BY w.created_at DESC"
);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$cartCount = array_sum($_SESSION['cart'] ?? []);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My Wishlist - REVVY.IN</title>
  <link rel="stylesheet" href="assets/style.css?v=7">
  <link rel="stylesheet" href="assets/auth.css">
  <link rel="stylesheet" href="assets/shop.css">
  <link rel="stylesheet" href="assets/store_extra.css">
</head>
<body>
  <header class="site-header">
    <a href="home.php" class="logo">
      <img src="assets/revvy-logo.png" alt="REVVY Logo" class="logo-image">
      <span class="logo-revvy">Revvy</span><span class="logo-in">.in</span>
    </a>
    <nav class="nav" id="mainNav">
      <a href="home.php">Home</a>
      <a href="shop.php">Shop</a>
      <a class="active" href="wishlist.php">Wishlist</a>
      <a href="orders.php">My Orders</a>
      <a href="garage/index.php">Collector's Garage</a>
      <a href="marketplace/index.php">Buy &amp; Sell</a>
      <a href="choice/index.php">Community</a>
    </nav>
    <div class="header-actions">
      <a href="cart.php">Cart <span class="cart-count"><?php echo $cartCount; ?></span></a>
      <a class="link" href="logout.php">Log out</a>
    </div>
    <button class="menu-toggle" id="menuToggle" aria-label="Toggle navigation">☰</button>
  </header>

  <main class="store-page">
    <div class="section-heading">
      <div>
        <span class="eyebrow">SAVED FOR LATER</span>
        <h2>MY <em>WISHLIST.</em></h2>
      </div>
      <p>Keep track of the diecast models you want next and move them to your cart whenever you're ready.</p>
    </div>

    <?php if (empty($items)): ?>
      <div class="empty-state">
        <h3>YOUR WISHLIST IS EMPTY.</h3>
        <p>Tap the heart button on any model in the Shop to save it here.</p>
        <a class="btn btn-primary" href="shop.php">Explore Shop</a>
      </div>
    <?php else: ?>
      <div class="product-grid">
        <?php foreach ($items as $p): ?>
          <article class="product-card">
            <a class="product-art" href="product.php?id=<?php echo (int)$p['product_id']; ?>">
              <span class="product-tag">WISHLIST</span>
              <span class="scale-label"><?php echo htmlspecialchars($p['scale'] ?? ''); ?></span>
              <?php if (!empty($p['image'])): ?>
                <img class="db-product-image" src="<?php echo htmlspecialchars($p['image']); ?>" alt="<?php echo htmlspecialchars($p['product_name']); ?>">
              <?php else: ?>
                <span class="car-placeholder"><span class="car-roof"></span><span class="car-body"></span><span class="wheel wheel-one"></span><span class="wheel wheel-two"></span></span>
              <?php endif; ?>
            </a>
            <div class="product-info">
              <div>
                <span class="product-brand"><?php echo htmlspecialchars($p['brand'] ?? ''); ?></span>
                <h3><a href="product.php?id=<?php echo (int)$p['product_id']; ?>"><?php echo htmlspecialchars($p['product_name']); ?></a></h3>
                <span class="product-scale"><?php echo htmlspecialchars($p['scale'] ?? ''); ?> scale model</span>
              </div>
              <div class="product-price">
                <strong>&#8377;<?php echo number_format((float)$p['price'], 2); ?></strong>
              </div>
            </div>
            <div class="product-actions">
              <form method="post" action="cart.php" style="flex:1;">
                <input type="hidden" name="product_id" value="<?php echo (int)$p['product_id']; ?>">
                <input type="hidden" name="action" value="add">
                <button class="btn btn-primary" style="width:100%;" type="submit" <?php echo (int)$p['stock'] < 1 ? 'disabled' : ''; ?>>
                  <?php echo (int)$p['stock'] < 1 ? 'Out of stock' : 'Add to cart +'; ?>
                </button>
              </form>
              <form method="post" action="wishlist.php">
                <input type="hidden" name="product_id" value="<?php echo (int)$p['product_id']; ?>">
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="redirect" value="wishlist.php">
                <button class="wish-btn is-saved" type="submit" title="Remove from wishlist">Remove</button>
              </form>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>

  <?php include "footer.php"; ?>

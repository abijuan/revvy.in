<?php
// orders.php - Customer Order History, Payment Status & Shipment Tracking.
require_once "auth_check.php";
require_once "db.php";

$user_id = (int)$_SESSION['user_id'];

$stmt = $conn->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$order_items_map = [];
if (!empty($orders)) {
    $ids = array_map(fn($o) => (int)$o['order_id'], $orders);
    $in  = implode(',', $ids);
    $res = $conn->query("SELECT * FROM order_items WHERE order_id IN ($in)");
    while ($row = $res->fetch_assoc()) {
        $order_items_map[(int)$row['order_id']][] = $row;
    }
}

$cartCount = array_sum($_SESSION['cart'] ?? []);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My Orders &amp; Tracking - REVVY.IN</title>
  <link rel="stylesheet" href="assets/style.css?v=7">
  <link rel="stylesheet" href="assets/auth.css">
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
      <a href="wishlist.php">Wishlist</a>
      <a class="active" href="orders.php">My Orders</a>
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
        <span class="eyebrow">ORDER TRACKER</span>
        <h2>MY <em>ORDERS.</em></h2>
      </div>
      <p>Track your orders, check demo payment confirmation, and view courier tracking IDs once shipped.</p>
    </div>

    <?php if (isset($_GET['paid'])): ?>
      <div class="alert alert-success"><p>Payment successful! Your order is confirmed and being processed.</p></div>
    <?php elseif (isset($_GET['placed'])): ?>
      <div class="alert alert-success"><p>Order placed with Cash on Delivery! We will update your tracking ID soon.</p></div>
    <?php elseif (isset($_GET['failed'])): ?>
      <div class="alert alert-error"><p>Demo payment failed. You can retry payment on your order below.</p></div>
    <?php endif; ?>

    <?php if (empty($orders)): ?>
      <div class="s-box" style="text-align:center;padding:50px 20px;">
        <h3>NO ORDERS YET.</h3>
        <p style="color:var(--muted);margin-bottom:20px;">Explore the REVVY shop to add diecast models to your shelf.</p>
        <a class="btn btn-primary" href="shop.php">Explore Shop</a>
      </div>
    <?php else: ?>
      <div class="order-list">
        <?php foreach ($orders as $o):
            $oid = (int)$o['order_id'];
            $items = $order_items_map[$oid] ?? [];
            $pay_badge = $o['payment_status'] === 'paid' ? 'o-badge-ok' : ($o['payment_status'] === 'failed' ? 'o-badge-red' : '');
            $ord_badge = $o['order_status'] === 'delivered' ? 'o-badge-ok' : ($o['order_status'] === 'cancelled' ? 'o-badge-red' : 'o-badge-dark');
        ?>
          <article class="order-card">
            <div class="order-head">
              <div>
                <h3>ORDER #<?php echo $oid; ?></h3>
                <div class="order-meta">
                  Placed on <?php echo htmlspecialchars(date("d M Y, h:i A", strtotime($o['created_at']))); ?>
                  &middot; Ship to: <?php echo htmlspecialchars($o['city'] . ", " . $o['state'] . " - " . $o['pincode']); ?>
                </div>
              </div>
              <div class="o-badges">
                <span class="o-badge <?php echo $pay_badge; ?>">
                  Payment: <?php echo htmlspecialchars(ucfirst($o['payment_status'])); ?>
                  (<?php echo $o['payment_method'] === 'cod' ? 'COD' : 'Demo Online'; ?>)
                </span>
                <span class="o-badge <?php echo $ord_badge; ?>">
                  Order: <?php echo htmlspecialchars(ucfirst($o['order_status'])); ?>
                </span>
              </div>
            </div>

            <?php if (!empty($o['tracking_id'])): ?>
              <div class="tracking-bar">
                <div>
                  <strong>Shipment Tracking</strong>
                  <?php if (!empty($o['courier_name'])): ?>
                    <span> via <?php echo htmlspecialchars($o['courier_name']); ?></span>
                  <?php endif; ?>
                </div>
                <span class="tracking-id"><?php echo htmlspecialchars($o['tracking_id']); ?></span>
              </div>
            <?php else: ?>
              <div class="tracking-bar" style="border-left-color:#bbb;">
                <span>Tracking ID will appear here once Admin ships your order.</span>
              </div>
            <?php endif; ?>

            <div class="order-items">
              <?php foreach ($items as $it): ?>
                <div class="order-item-row">
                  <span><?php echo htmlspecialchars($it['product_name']); ?> &times; <?php echo (int)$it['quantity']; ?></span>
                  <strong>&#8377;<?php echo number_format((float)$it['price'] * (int)$it['quantity'], 2); ?></strong>
                </div>
              <?php endforeach; ?>
            </div>

            <div class="order-foot">
              <div>
                <?php if (!empty($o['payment_ref'])): ?>
                  <span style="color:var(--muted);">Txn Ref: <?php echo htmlspecialchars($o['payment_ref']); ?></span>
                <?php endif; ?>
                <?php if ($o['payment_method'] === 'demo_online' && $o['payment_status'] !== 'paid' && $o['order_status'] !== 'cancelled'): ?>
                  <a class="btn btn-primary" style="padding:9px 14px;font-size:10px;" href="payment_demo.php?order_id=<?php echo $oid; ?>">Complete Demo Payment</a>
                <?php endif; ?>
              </div>
              <span class="order-total">Total: &#8377;<?php echo number_format((float)$o['total_amount'], 2); ?></span>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>

  <?php include "footer.php"; ?>

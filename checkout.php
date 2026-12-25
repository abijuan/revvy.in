<?php
// checkout.php - Customer Checkout (Shipping + COD or Demo Online Payment).
require_once "auth_check.php";
require_once "db.php";

$user_id = (int)$_SESSION['user_id'];
$cart    = $_SESSION['cart'] ?? [];

if (empty($cart)) {
    header("Location: cart.php");
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

// Load cart items from database
$ids = array_map('intval', array_keys($cart));
$in  = implode(',', array_fill(0, count($ids), '?'));
$types = str_repeat('i', count($ids));
$stmt = $conn->prepare("SELECT * FROM products WHERE product_id IN ($in) AND status = 'active'");
$stmt->bind_param($types, ...$ids);
$stmt->execute();
$res = $stmt->get_result();

$items = [];
$total = 0.0;
while ($p = $res->fetch_assoc()) {
    $qty = min((int)$p['stock'], max(1, (int)$cart[$p['product_id']]));
    if ($qty > 0) {
        $p['quantity'] = $qty;
        $items[] = $p;
        $total += (float)$p['price'] * $qty;
    }
}
$stmt->close();

if (empty($items)) {
    $_SESSION['cart'] = [];
    header("Location: cart.php");
    exit;
}

$errors = [];
$full_name      = $_SESSION['full_name'] ?? "";
$phone          = "";
$address        = "";
$city           = "";
$state          = "Kerala";
$pincode        = "";
$payment_method = "demo_online";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        $errors[] = "Session expired. Please try again.";
    }

    $full_name      = trim($_POST['full_name'] ?? "");
    $phone          = trim($_POST['phone'] ?? "");
    $address        = trim($_POST['address'] ?? "");
    $city           = trim($_POST['city'] ?? "");
    $state          = trim($_POST['state'] ?? "");
    $pincode        = trim($_POST['pincode'] ?? "");
    $payment_method = ($_POST['payment_method'] ?? 'demo_online') === 'cod' ? 'cod' : 'demo_online';

    if ($full_name === "" || strlen($full_name) > 100) $errors[] = "Please enter your full name.";
    if (!preg_match('/^[0-9+\-\s]{7,20}$/', $phone)) $errors[] = "Please enter a valid phone number.";
    if ($address === "" || strlen($address) > 255) $errors[] = "Please enter your delivery address.";
    if ($city === "" || strlen($city) > 100) $errors[] = "Please enter your city.";
    if ($state === "" || strlen($state) > 100) $errors[] = "Please enter your state.";
    if (!preg_match('/^[0-9]{4,10}$/', $pincode)) $errors[] = "Please enter a valid pincode.";

    if (empty($errors)) {
        try {
            $conn->begin_transaction();

            // Re-verify stock
            foreach ($items as $it) {
                $stmt = $conn->prepare("SELECT stock FROM products WHERE product_id = ? AND status = 'active' FOR UPDATE");
                $pid = (int)$it['product_id'];
                $stmt->bind_param("i", $pid);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();
                if (!$row || (int)$row['stock'] < (int)$it['quantity']) {
                    throw new Exception($it['product_name'] . " does not have enough stock left.");
                }
            }

            $total_str = number_format($total, 2, '.', '');
            $stmt = $conn->prepare(
                "INSERT INTO orders (user_id, full_name, phone, address, city, state, pincode, total_amount, payment_method, payment_status, order_status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending')"
            );
            $stmt->bind_param("issssssss", $user_id, $full_name, $phone, $address, $city, $state, $pincode, $total_str, $payment_method);
            $stmt->execute();
            $order_id = $conn->insert_id;
            $stmt->close();

            $stmt_item = $conn->prepare(
                "INSERT INTO order_items (order_id, product_id, product_name, price, quantity) VALUES (?, ?, ?, ?, ?)"
            );
            $stmt_stock = $conn->prepare(
                "UPDATE products SET stock = stock - ? WHERE product_id = ?"
            );

            foreach ($items as $it) {
                $pid   = (int)$it['product_id'];
                $pname = $it['product_name'];
                $pprice = number_format((float)$it['price'], 2, '.', '');
                $qty   = (int)$it['quantity'];

                $stmt_item->bind_param("iissi", $order_id, $pid, $pname, $pprice, $qty);
                $stmt_item->execute();

                $stmt_stock->bind_param("ii", $qty, $pid);
                $stmt_stock->execute();
            }
            $stmt_item->close();
            $stmt_stock->close();

            $conn->commit();
            $_SESSION['cart'] = [];

            if ($payment_method === 'demo_online') {
                header("Location: payment_demo.php?order_id=" . $order_id);
            } else {
                require_once __DIR__ . "/mail_helper.php";
                revvy_send_order_confirmation_email($conn, $order_id);
                header("Location: orders.php?placed=1");
            }
            exit;
        } catch (Exception $e) {
            $conn->rollback();
            $errors[] = "Could not place order: " . $e->getMessage();
        }
    }
}

$cartCount = array_sum($_SESSION['cart'] ?? []);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Checkout - REVVY.IN</title>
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
      <a class="active" href="shop.php">Shop</a>
      <a href="wishlist.php">Wishlist</a>
      <a href="orders.php">My Orders</a>
      <a href="garage/index.php">Collector's Garage</a>
      <a href="marketplace/index.php">Buy &amp; Sell</a>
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
        <span class="eyebrow">ALMOST YOURS</span>
        <h2>CHECK<em>OUT.</em></h2>
      </div>
      <p>Enter your delivery address and choose Cash on Delivery or Demo Online Payment.</p>
    </div>

    <?php if (!empty($errors)): ?>
      <div class="alert alert-error"><?php foreach ($errors as $e): ?><p><?php echo htmlspecialchars($e); ?></p><?php endforeach; ?></div>
    <?php endif; ?>

    <form method="POST" action="checkout.php" class="checkout-layout">
      <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf']); ?>">

      <div>
        <div class="s-box">
          <h3>Shipping Details</h3>
          <div class="s-row">
            <div>
              <label for="full_name">Full Name *</label>
              <input type="text" id="full_name" name="full_name" required value="<?php echo htmlspecialchars($full_name); ?>">
            </div>
            <div>
              <label for="phone">Phone Number *</label>
              <input type="tel" id="phone" name="phone" required value="<?php echo htmlspecialchars($phone); ?>" placeholder="10-digit mobile number">
            </div>
          </div>

          <label for="address">Street Address / House / Landmark *</label>
          <input type="text" id="address" name="address" required value="<?php echo htmlspecialchars($address); ?>" placeholder="House name, street, area">

          <div class="s-row">
            <div>
              <label for="city">City *</label>
              <input type="text" id="city" name="city" required value="<?php echo htmlspecialchars($city); ?>">
            </div>
            <div>
              <label for="state">State *</label>
              <input type="text" id="state" name="state" required value="<?php echo htmlspecialchars($state); ?>">
            </div>
            <div>
              <label for="pincode">Pincode *</label>
              <input type="text" id="pincode" name="pincode" required value="<?php echo htmlspecialchars($pincode); ?>" placeholder="e.g. 673001">
            </div>
          </div>
        </div>

        <div class="s-box">
          <h3>Payment Method</h3>
          <label class="pay-choice">
            <input type="radio" name="payment_method" value="demo_online" <?php echo $payment_method === 'demo_online' ? 'checked' : ''; ?>>
            <div>
              <strong>Demo Online Payment (UPI / Card Simulation)</strong>
              <small>Test instant online payment confirmation and update order status in the database.</small>
            </div>
          </label>
          <label class="pay-choice">
            <input type="radio" name="payment_method" value="cod" <?php echo $payment_method === 'cod' ? 'checked' : ''; ?>>
            <div>
              <strong>Cash on Delivery (COD)</strong>
              <small>Pay when your diecast package arrives.</small>
            </div>
          </label>
        </div>
      </div>

      <aside class="s-box">
        <h3>Order Summary</h3>
        <?php foreach ($items as $it): ?>
          <div class="summary-row">
            <span><?php echo htmlspecialchars($it['product_name']); ?> &times; <?php echo (int)$it['quantity']; ?></span>
            <strong>&#8377;<?php echo number_format((float)$it['price'] * (int)$it['quantity'], 2); ?></strong>
          </div>
        <?php endforeach; ?>
        <div class="summary-row">
          <span>Shipping</span>
          <span>Free</span>
        </div>
        <div class="summary-total">
          <span>Total</span>
          <span>&#8377;<?php echo number_format($total, 2); ?></span>
        </div>
        <button type="submit" class="btn btn-primary" style="width:100%;margin-top:20px;">Place Order &rarr;</button>
        <a href="cart.php" class="btn btn-outline" style="width:100%;margin-top:10px;">Back to Cart</a>
      </aside>
    </form>
  </main>

  <?php include "footer.php"; ?>

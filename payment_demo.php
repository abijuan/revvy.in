<?php
// payment_demo.php - Simulated Demo Payment Gateway that updates payment_status in MySQL.
require_once "auth_check.php";
require_once "db.php";

$user_id  = (int)$_SESSION['user_id'];
$order_id = (int)($_GET['order_id'] ?? $_POST['order_id'] ?? 0);

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$stmt = $conn->prepare("SELECT * FROM orders WHERE order_id = ? AND user_id = ?");
$stmt->bind_param("ii", $order_id, $user_id);
$stmt->execute();
$order = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$order || $order['payment_method'] !== 'demo_online') {
    header("Location: orders.php");
    exit;
}

if ($order['payment_status'] === 'paid') {
    header("Location: orders.php?paid=1");
    exit;
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!isset($_POST['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        $error = "Session expired. Please try again.";
    } else {
        $outcome = $_POST['outcome'] ?? 'success';
        if ($outcome === 'success') {
            $ref = "DEMO-TXN-" . strtoupper(bin2hex(random_bytes(4)));
            $stmt = $conn->prepare("UPDATE orders SET payment_status = 'paid', payment_ref = ? WHERE order_id = ? AND user_id = ?");
            $stmt->bind_param("sii", $ref, $order_id, $user_id);
            $stmt->execute();
            $stmt->close();
            require_once __DIR__ . "/mail_helper.php";
            revvy_send_order_confirmation_email($conn, $order_id);
            header("Location: orders.php?paid=1");
            exit;
        } else {
            $stmt = $conn->prepare("UPDATE orders SET payment_status = 'failed' WHERE order_id = ? AND user_id = ?");
            $stmt->bind_param("ii", $order_id, $user_id);
            $stmt->execute();
            $stmt->close();
            header("Location: orders.php?failed=1");
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Demo Payment - REVVY.IN</title>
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
    <div class="header-actions">
      <span class="hello">Hi, <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
      <a class="link" href="orders.php">My Orders</a>
    </div>
  </header>

  <main class="store-page">
    <div class="demo-pay-wrap">
      <div class="s-box">
        <span class="demo-badge">Demo Payment Mode &middot; No Real Money Charged</span>
        <h3>REVVY DEMO PAY</h3>
        <p style="font-size:13px;color:var(--muted);margin:0;">Order #<?php echo (int)$order['order_id']; ?> &middot; <?php echo htmlspecialchars($order['full_name']); ?></p>
        <div class="demo-amount">&#8377;<?php echo number_format((float)$order['total_amount'], 2); ?></div>

        <?php if ($error !== ""): ?>
          <div class="alert alert-error"><p><?php echo htmlspecialchars($error); ?></p></div>
        <?php endif; ?>

        <label for="demo_upi">Demo UPI ID / Card (for testing)</label>
        <input type="text" id="demo_upi" value="collector@demoupi" readonly>

        <div class="demo-actions">
          <form method="POST" action="payment_demo.php">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf']); ?>">
            <input type="hidden" name="order_id" value="<?php echo (int)$order['order_id']; ?>">
            <input type="hidden" name="outcome" value="success">
            <button type="submit" class="btn btn-primary">Simulate Payment Success &#10003;</button>
          </form>
          <form method="POST" action="payment_demo.php">
            <input type="hidden" name="csrf" value="<?php echo htmlspecialchars($_SESSION['csrf']); ?>">
            <input type="hidden" name="order_id" value="<?php echo (int)$order['order_id']; ?>">
            <input type="hidden" name="outcome" value="fail">
            <button type="submit" class="btn btn-outline">Simulate Failed Payment</button>
          </form>
        </div>
      </div>
    </div>
  </main>

  <?php include "footer.php"; ?>

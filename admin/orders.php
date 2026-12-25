<?php
// admin/orders.php - Process customer orders, update payment/order status, and provide Tracking IDs.
require_once "admin_check.php";
require_once "admin_helpers.php";

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Session expired. Please try again.";
    } else {
        $order_id       = (int)($_POST['order_id'] ?? 0);
        $order_status   = $_POST['order_status'] ?? 'pending';
        $payment_status = $_POST['payment_status'] ?? 'pending';
        $courier_name   = trim($_POST['courier_name'] ?? "");
        $tracking_id    = trim($_POST['tracking_id'] ?? "");
        $tracking_url   = trim($_POST['tracking_url'] ?? "");

        $valid_order_statuses   = ['pending', 'processing', 'shipped', 'delivered', 'cancelled'];
        $valid_payment_statuses = ['pending', 'paid', 'failed'];

        if ($order_id > 0 && in_array($order_status, $valid_order_statuses, true) && in_array($payment_status, $valid_payment_statuses, true)) {
            $courier_val      = $courier_name === "" ? null : substr($courier_name, 0, 80);
            $tracking_val     = $tracking_id === "" ? null : substr($tracking_id, 0, 100);
            $tracking_url_val = ($tracking_url !== "" && preg_match('#^https?://#i', $tracking_url)) ? substr($tracking_url, 0, 255) : null;

            $stmt = $conn->prepare(
                "UPDATE orders SET order_status = ?, payment_status = ?, courier_name = ?, tracking_id = ?, tracking_url = ? WHERE order_id = ?"
            );
            $stmt->bind_param("sssssi", $order_status, $payment_status, $courier_val, $tracking_val, $tracking_url_val, $order_id);
            $stmt->execute();
            $stmt->close();

            require_once __DIR__ . "/../mail_helper.php";
            $emailed = revvy_send_order_status_email($conn, $order_id);
            header("Location: orders.php?updated=1" . ($emailed ? "&emailed=1" : ""));
            exit;
        }
    }
}

$q      = trim($_GET['q'] ?? "");
$status = $_GET['status'] ?? "";

$sql = "SELECT o.*, u.email AS user_email
        FROM orders o
        JOIN users u ON u.user_id = o.user_id
        WHERE 1 = 1";
$types  = "";
$params = [];

if ($q !== "") {
    $sql .= " AND (o.full_name LIKE ? OR o.tracking_id LIKE ? OR o.city LIKE ? OR CAST(o.order_id AS CHAR) LIKE ?)";
    $like = "%" . $q . "%";
    $types .= "ssss";
    array_push($params, $like, $like, $like, $like);
}
if (in_array($status, ['pending', 'processing', 'shipped', 'delivered', 'cancelled'], true)) {
    $sql .= " AND o.order_status = ?";
    $types .= "s";
    $params[] = $status;
} else {
    $status = "";
}
$sql .= " ORDER BY o.created_at DESC";

$stmt = $conn->prepare($sql);
if ($types !== "") { $stmt->bind_param($types, ...$params); }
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

$page_title = "Orders - Admin - REVVY.IN";
$tab = "orders";
include "admin_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">ORDER FULFILLMENT</span>
    <h2>CUSTOMER <em>ORDERS.</em></h2>
  </div>
  <p>Process orders, confirm COD or demo payments, and enter courier tracking IDs for customers.</p>
</div>

<?php if (isset($_GET['updated'])): ?>
  <div class="alert alert-success"><p>Order &amp; tracking details updated.<?php echo isset($_GET['emailed']) ? ' Customer email notification sent!' : ''; ?></p></div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-error"><?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?></div>
<?php endif; ?>

<form class="admin-filter" method="GET" action="orders.php">
  <input type="text" name="q" placeholder="Search Order #, customer, city or tracking ID" value="<?php echo h($q); ?>">
  <select name="status">
    <option value="">All order statuses</option>
    <?php foreach (['pending', 'processing', 'shipped', 'delivered', 'cancelled'] as $st): ?>
      <option value="<?php echo $st; ?>" <?php echo $status === $st ? 'selected' : ''; ?>><?php echo ucfirst($st); ?></option>
    <?php endforeach; ?>
  </select>
  <button type="submit" class="btn btn-outline">Filter</button>
</form>

<section class="admin-panel">
  <?php if (empty($orders)): ?>
    <p class="empty-note">No customer orders yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Order</th>
            <th>Customer &amp; Address</th>
            <th>Items &amp; Total</th>
            <th>Update Status &amp; Tracking ID</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($orders as $o):
              $oid = (int)$o['order_id'];
              $items = $order_items_map[$oid] ?? [];
          ?>
            <tr>
              <td>
                <strong>#<?php echo $oid; ?></strong>
                <span class="td-sub"><?php echo h(date("d M Y", strtotime($o['created_at']))); ?></span>
                <span class="td-sub"><?php echo $o['payment_method'] === 'cod' ? 'COD' : 'Demo Online'; ?></span>
                <?php if (!empty($o['payment_ref'])): ?>
                  <span class="td-sub"><?php echo h($o['payment_ref']); ?></span>
                <?php endif; ?>
              </td>
              <td>
                <strong><?php echo h($o['full_name']); ?></strong>
                <span class="td-sub"><?php echo h($o['phone']); ?> &middot; <?php echo h($o['user_email']); ?></span>
                <span class="td-sub"><?php echo h($o['address'] . ", " . $o['city'] . ", " . $o['state'] . " - " . $o['pincode']); ?></span>
              </td>
              <td>
                <?php foreach ($items as $it): ?>
                  <span class="td-sub" style="color:var(--ink);"><?php echo h($it['product_name']); ?> &times; <?php echo (int)$it['quantity']; ?></span>
                <?php endforeach; ?>
                <strong style="display:block;margin-top:6px;color:var(--red);">&#8377;<?php echo number_format((float)$o['total_amount'], 2); ?></strong>
              </td>
              <td>
                <form method="POST" action="orders.php" style="display:flex;flex-direction:column;gap:6px;margin:0;min-width:240px;">
                  <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                  <input type="hidden" name="order_id" value="<?php echo $oid; ?>">

                  <div style="display:flex;gap:6px;">
                    <select name="order_status" class="mini-select" style="flex:1;" title="Order Status">
                      <?php foreach (['pending', 'processing', 'shipped', 'delivered', 'cancelled'] as $st): ?>
                        <option value="<?php echo $st; ?>" <?php echo $o['order_status'] === $st ? 'selected' : ''; ?>>Order: <?php echo ucfirst($st); ?></option>
                      <?php endforeach; ?>
                    </select>
                    <select name="payment_status" class="mini-select" style="flex:1;" title="Payment Status">
                      <?php foreach (['pending', 'paid', 'failed'] as $ps): ?>
                        <option value="<?php echo $ps; ?>" <?php echo $o['payment_status'] === $ps ? 'selected' : ''; ?>>Pay: <?php echo ucfirst($ps); ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>

                  <div style="display:flex;gap:6px;">
                    <input type="text" name="courier_name" class="mini-select" style="flex:1;" placeholder="Courier (e.g. Delhivery)" value="<?php echo h($o['courier_name'] ?? ''); ?>">
                    <input type="text" name="tracking_id" class="mini-select" style="flex:1.2;" placeholder="Tracking ID" value="<?php echo h($o['tracking_id'] ?? ''); ?>">
                  </div>
                  <input type="url" name="tracking_url" class="mini-select" placeholder="Tracking URL (optional, https://...)" value="<?php echo h($o['tracking_url'] ?? ''); ?>">

                  <button type="submit" class="btn btn-primary btn-xs">Save Order &amp; Tracking</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php include "admin_footer.php"; ?>

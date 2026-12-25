<?php
// admin/index.php - Easy-to-read Admin Dashboard Overview.
require_once "admin_check.php";
require_once "admin_helpers.php";

$total_orders      = (int)$conn->query("SELECT COUNT(*) AS c FROM orders")->fetch_assoc()['c'];
$pending_orders    = (int)$conn->query("SELECT COUNT(*) AS c FROM orders WHERE order_status IN ('pending','processing')")->fetch_assoc()['c'];
$total_products    = (int)$conn->query("SELECT COUNT(*) AS c FROM products WHERE status = 'active'")->fetch_assoc()['c'];
$total_categories  = (int)$conn->query("SELECT COUNT(*) AS c FROM categories WHERE status = 'active'")->fetch_assoc()['c'];
$total_users       = (int)$conn->query("SELECT COUNT(*) AS c FROM users")->fetch_assoc()['c'];
$unverified_series = (int)$conn->query("SELECT COUNT(*) AS c FROM garage_series WHERE is_verified = 0")->fetch_assoc()['c'];
$active_listings   = (int)$conn->query("SELECT COUNT(*) AS c FROM market_listings WHERE status = 'active'")->fetch_assoc()['c'];
$open_polls        = (int)$conn->query("SELECT COUNT(*) AS c FROM choice_polls WHERE status = 'open'")->fetch_assoc()['c'];
$open_reports      = (int)($conn->query("SELECT COUNT(*) AS c FROM market_reports WHERE status = 'open'")->fetch_assoc()['c'] ?? 0);
$pending_sugg      = (int)($conn->query("SELECT COUNT(*) AS c FROM choice_suggestions WHERE status = 'pending'")->fetch_assoc()['c'] ?? 0);
$active_auctions   = (int)($conn->query("SELECT COUNT(*) AS c FROM choice_auctions WHERE status IN ('upcoming','live')")->fetch_assoc()['c'] ?? 0);
$ai_ref_count      = (int)($conn->query("SELECT COUNT(*) AS c FROM ai_reference_notes")->fetch_assoc()['c'] ?? 0);

$recent_orders = $conn->query(
    "SELECT order_id, full_name, total_amount, payment_status, order_status, tracking_id
     FROM orders
     ORDER BY created_at DESC
     LIMIT 5"
)->fetch_all(MYSQLI_ASSOC);

$pending_series = $conn->query(
    "SELECT gs.series_id, gs.series_name, gs.brand, gs.series_year,
            (SELECT COUNT(*) FROM garage_series_models m WHERE m.series_id = gs.series_id) AS model_count
     FROM garage_series gs
     WHERE gs.is_verified = 0
     ORDER BY gs.created_at DESC
     LIMIT 5"
)->fetch_all(MYSQLI_ASSOC);

$page_title = "Admin Dashboard - REVVY.IN";
$tab = "dashboard";
include "admin_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">CONTROL CENTER</span>
    <h2>ADMIN <em>DASHBOARD.</em></h2>
  </div>
  <p>Manage customer orders &amp; tracking IDs, shop products &amp; categories, Community polls/events, Garage series, and Buy &amp; Sell.</p>
</div>

<div class="admin-kpis">
  <div class="kpi-card">
    <div>
      <b><?php echo $total_orders; ?></b>
      <span>Customer Orders</span>
      <small><?php echo $pending_orders; ?> pending / processing</small>
    </div>
    <a class="kpi-link" href="orders.php">Process</a>
  </div>

  <div class="kpi-card">
    <div>
      <b><?php echo $total_products; ?></b>
      <span>Active Products</span>
      <small><?php echo $total_categories; ?> active categories</small>
    </div>
    <a class="kpi-link" href="products.php">Manage</a>
  </div>

  <div class="kpi-card">
    <div>
      <b><?php echo $total_users; ?></b>
      <span>Registered Users</span>
      <small>Collectors &amp; Admins</small>
    </div>
    <a class="kpi-link" href="users.php">Manage</a>
  </div>

  <div class="kpi-card">
    <div>
      <b><?php echo $unverified_series; ?></b>
      <span>Series Pending</span>
      <small>Collector's Garage</small>
    </div>
    <a class="kpi-link" href="garage.php">Verify</a>
  </div>

  <div class="kpi-card">
    <div>
      <b><?php echo $open_polls; ?></b>
      <span>Open Polls</span>
      <small>Admin-managed Choice</small>
    </div>
    <a class="kpi-link" href="choice.php">Manage</a>
  </div>

  <div class="kpi-card">
    <div>
      <b><?php echo $active_listings; ?></b>
      <span>Active Listings</span>
      <small>Buy &amp; Sell marketplace</small>
    </div>
    <a class="kpi-link" href="marketplace.php">Moderate</a>
  </div>

  <div class="kpi-card">
    <div>
      <b><?php echo $open_reports; ?></b>
      <span>Open Reports</span>
      <small>Marketplace moderation</small>
    </div>
    <a class="kpi-link" href="marketplace.php">Review</a>
  </div>

  <div class="kpi-card">
    <div>
      <b><?php echo $pending_sugg; ?></b>
      <span>Car Suggestions</span>
      <small><?php echo $active_auctions; ?> active/upcoming auction(s)</small>
    </div>
    <a class="kpi-link" href="choice.php">Manage</a>
  </div>

  <div class="kpi-card">
    <div>
      <b><?php echo $ai_ref_count; ?></b>
      <span>AI Ref Notes</span>
      <small>INR valuation data</small>
    </div>
    <a class="kpi-link" href="ai_settings.php">Settings</a>
  </div>
</div>

<div class="admin-grid-2">
  <section class="admin-panel">
    <div class="panel-head">
      <h3>RECENT ORDERS</h3>
      <a href="orders.php">Manage all ↗</a>
    </div>
    <?php if (empty($recent_orders)): ?>
      <p class="empty-note">No customer orders placed yet.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="admin-table">
          <thead>
            <tr><th>Order</th><th>Total</th><th>Payment</th><th>Status</th></tr>
          </thead>
          <tbody>
            <?php foreach ($recent_orders as $o): ?>
              <tr>
                <td>
                  <strong>#<?php echo (int)$o['order_id']; ?> &middot; <?php echo h($o['full_name']); ?></strong>
                  <?php if (!empty($o['tracking_id'])): ?><span class="td-sub">Tracking: <?php echo h($o['tracking_id']); ?></span><?php endif; ?>
                </td>
                <td>&#8377;<?php echo number_format((float)$o['total_amount'], 0); ?></td>
                <td><span class="a-badge <?php echo $o['payment_status'] === 'paid' ? 'a-badge-ok' : ''; ?>"><?php echo h(ucfirst($o['payment_status'])); ?></span></td>
                <td><span class="a-badge a-badge-dark"><?php echo h(ucfirst($o['order_status'])); ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>

  <section class="admin-panel">
    <div class="panel-head">
      <h3>SERIES TO VERIFY</h3>
      <a href="garage.php">View all ↗</a>
    </div>
    <?php if (empty($pending_series)): ?>
      <p class="empty-note">All community series are verified. Nothing pending!</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="admin-table">
          <thead>
            <tr><th>Series</th><th>Cars</th><th>Action</th></tr>
          </thead>
          <tbody>
            <?php foreach ($pending_series as $s): ?>
              <tr>
                <td>
                  <strong><?php echo h($s['series_name']); ?></strong>
                  <span class="td-sub"><?php echo h($s['brand']); ?><?php echo $s['series_year'] ? " &middot; " . (int)$s['series_year'] : ""; ?></span>
                </td>
                <td><?php echo (int)$s['model_count']; ?></td>
                <td>
                  <form method="POST" action="garage.php" style="margin:0;">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="series_id" value="<?php echo (int)$s['series_id']; ?>">
                    <input type="hidden" name="action" value="toggle_verify">
                    <button type="submit" class="btn btn-primary btn-xs">Verify</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>

<?php include "admin_footer.php"; ?>

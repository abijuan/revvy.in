<?php
// admin/marketplace.php - Moderate Buy & Sell Sale and ISO listings (with split statuses).
require_once "admin_check.php";
require_once "admin_helpers.php";

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Session expired. Please try again.";
    } else {
        $action     = $_POST['action'] ?? '';
        $listing_id = (int)($_POST['listing_id'] ?? 0);

        if ($listing_id > 0 && $action === 'set_status') {
            $new_status = $_POST['new_status'] ?? '';
            $stmt = $conn->prepare("SELECT listing_type FROM market_listings WHERE listing_id = ?");
            $stmt->bind_param("i", $listing_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($row) {
                $allowed = ($row['listing_type'] === 'iso')
                    ? ['active', 'fulfilled', 'closed']
                    : ['active', 'reserved', 'sold', 'closed'];
                if (in_array($new_status, $allowed, true)) {
                    $stmt = $conn->prepare("UPDATE market_listings SET status = ? WHERE listing_id = ?");
                    $stmt->bind_param("si", $new_status, $listing_id);
                    $stmt->execute();
                    $stmt->close();
                    header("Location: marketplace.php?updated=1");
                    exit;
                }
            }
        }

        if ($action === 'update_report') {
            $report_id  = (int)($_POST['report_id'] ?? 0);
            $rep_status = $_POST['report_status'] ?? '';
            if ($report_id > 0 && in_array($rep_status, ['open', 'resolved', 'dismissed'], true)) {
                $stmt = $conn->prepare("UPDATE market_reports SET status = ? WHERE report_id = ?");
                $stmt->bind_param("si", $rep_status, $report_id);
                $stmt->execute();
                $stmt->close();
                header("Location: marketplace.php?report_updated=1");
                exit;
            }
        }

        if ($listing_id > 0 && $action === 'delete_listing') {
            $stmt = $conn->prepare("SELECT image_path FROM market_listings WHERE listing_id = ?");
            $stmt->bind_param("i", $listing_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $stmt = $conn->prepare("DELETE FROM market_listings WHERE listing_id = ?");
            $stmt->bind_param("i", $listing_id);
            $stmt->execute();
            $stmt->close();

            if ($row) { delete_upload_file($row['image_path']); }
            header("Location: marketplace.php?deleted=1");
            exit;
        }
    }
}

$q      = trim($_GET['q'] ?? "");
$type   = $_GET['type'] ?? "";
$status = $_GET['status'] ?? "";

$sql = "SELECT ml.*, u.full_name AS seller_name,
               (SELECT COUNT(*) FROM market_inquiries mi WHERE mi.listing_id = ml.listing_id) AS offer_count
        FROM market_listings ml
        JOIN users u ON u.user_id = ml.user_id
        WHERE 1 = 1";
$types  = "";
$params = [];

if ($q !== "") {
    $sql .= " AND (ml.title LIKE ? OR ml.brand LIKE ? OR ml.city LIKE ? OR u.full_name LIKE ?)";
    $like = "%" . $q . "%";
    $types .= "ssss";
    array_push($params, $like, $like, $like, $like);
}
if (in_array($type, ['sale', 'iso'], true)) {
    $sql .= " AND ml.listing_type = ?";
    $types .= "s";
    $params[] = $type;
} else {
    $type = "";
}
if (in_array($status, ['active', 'reserved', 'sold', 'fulfilled', 'closed'], true)) {
    $sql .= " AND ml.status = ?";
    $types .= "s";
    $params[] = $status;
} else {
    $status = "";
}
$sql .= " ORDER BY ml.created_at DESC";

$stmt = $conn->prepare($sql);
if ($types !== "") {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$listings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$reports = [];
try {
    $rRes = $conn->query(
        "SELECT mr.*, ml.title AS listing_title, u.full_name AS reporter_name
         FROM market_reports mr
         LEFT JOIN market_listings ml ON ml.listing_id = mr.listing_id
         LEFT JOIN users u ON u.user_id = mr.reporter_id
         ORDER BY (mr.status = 'open') DESC, mr.created_at DESC
         LIMIT 50"
    );
    if ($rRes) {
        $reports = $rRes->fetch_all(MYSQLI_ASSOC);
    }
} catch (Throwable $e) {
    $reports = [];
}

$page_title = "Buy & Sell - Admin - REVVY.IN";
$tab = "marketplace";
include "admin_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">MARKETPLACE MODERATION</span>
    <h2>BUY &amp; <em>SELL.</em></h2>
  </div>
  <p>Review Sale and ISO posts across the community, update listing statuses, or remove spam posts.</p>
</div>

<?php if (isset($_GET['updated'])): ?>
  <div class="alert alert-success"><p>Listing status updated.</p></div>
<?php endif; ?>
<?php if (isset($_GET['deleted'])): ?>
  <div class="alert alert-success"><p>Listing removed.</p></div>
<?php endif; ?>
<?php if (isset($_GET['report_updated'])): ?>
  <div class="alert alert-success"><p>Report status updated.</p></div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-error"><?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?></div>
<?php endif; ?>

<?php if (!empty($reports)): ?>
<section class="admin-panel" style="margin-bottom:24px;border-color:#f5c2c2;">
  <div class="panel-head">
    <h3>REPORTED LISTINGS (<?php echo count($reports); ?>)</h3>
  </div>
  <div class="table-wrap">
    <table class="admin-table">
      <thead>
        <tr><th>Listing</th><th>Reason</th><th>Reporter</th><th>Status</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($reports as $rp): ?>
          <tr>
            <td>
              <strong><?php echo $rp['listing_title'] ? h($rp['listing_title']) : 'Deleted Listing #' . (int)$rp['listing_id']; ?></strong>
              <?php if ($rp['details']): ?><span class="td-sub"><?php echo h($rp['details']); ?></span><?php endif; ?>
            </td>
            <td><?php echo h($rp['reason']); ?></td>
            <td>
              <?php echo $rp['reporter_name'] ? h($rp['reporter_name']) : 'User'; ?>
              <span class="td-sub"><?php echo h(date("d M Y", strtotime($rp['created_at']))); ?></span>
            </td>
            <td><span class="a-badge <?php echo $rp['status'] === 'open' ? 'a-badge-red' : 'a-badge-dark'; ?>"><?php echo h(ucfirst($rp['status'])); ?></span></td>
            <td>
              <div class="row-actions">
                <?php if ($rp['listing_title']): ?>
                  <a class="btn btn-outline btn-xs" href="../marketplace/listing_view.php?id=<?php echo (int)$rp['listing_id']; ?>">View</a>
                <?php endif; ?>
                <?php if ($rp['status'] === 'open'): ?>
                  <form method="POST" action="marketplace.php">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="action" value="update_report">
                    <input type="hidden" name="report_id" value="<?php echo (int)$rp['report_id']; ?>">
                    <input type="hidden" name="report_status" value="resolved">
                    <button type="submit" class="btn btn-primary btn-xs">Resolve</button>
                  </form>
                  <form method="POST" action="marketplace.php">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="action" value="update_report">
                    <input type="hidden" name="report_id" value="<?php echo (int)$rp['report_id']; ?>">
                    <input type="hidden" name="report_status" value="dismissed">
                    <button type="submit" class="btn btn-outline btn-xs">Dismiss</button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php endif; ?>

<form class="admin-filter" method="GET" action="marketplace.php">
  <input type="text" name="q" placeholder="Search title, brand, city or seller" value="<?php echo h($q); ?>">
  <select name="type">
    <option value="">All types</option>
    <option value="sale" <?php echo $type === 'sale' ? 'selected' : ''; ?>>For Sale</option>
    <option value="iso"  <?php echo $type === 'iso'  ? 'selected' : ''; ?>>ISO (Wanted)</option>
  </select>
  <select name="status">
    <option value="">All statuses</option>
    <?php foreach (['active' => 'Active', 'reserved' => 'Reserved', 'sold' => 'Sold', 'fulfilled' => 'ISO Fulfilled', 'closed' => 'Closed'] as $sv => $sl): ?>
      <option value="<?php echo $sv; ?>" <?php echo $status === $sv ? 'selected' : ''; ?>><?php echo $sl; ?></option>
    <?php endforeach; ?>
  </select>
  <button type="submit" class="btn btn-outline">Filter</button>
</form>

<section class="admin-panel">
  <?php if (empty($listings)): ?>
    <p class="empty-note">No marketplace listings found.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Photo</th>
            <th>Listing</th>
            <th>Type</th>
            <th>Price</th>
            <th>Seller &amp; City</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($listings as $l):
              $row_statuses = ($l['listing_type'] === 'iso')
                  ? ['active' => 'Active', 'fulfilled' => 'ISO Fulfilled', 'closed' => 'Closed']
                  : ['active' => 'Active', 'reserved' => 'Reserved', 'sold' => 'Sold', 'closed' => 'Closed'];
          ?>
            <tr>
              <td>
                <?php if ($l['image_path']): ?>
                  <img class="td-thumb" src="../<?php echo h($l['image_path']); ?>" alt="">
                <?php else: ?>
                  <span class="td-sub">-</span>
                <?php endif; ?>
              </td>
              <td>
                <strong><?php echo h($l['title']); ?></strong>
                <span class="td-sub"><?php echo h($l['brand']); ?> &middot; <?php echo (int)$l['offer_count']; ?> offer(s)</span>
              </td>
              <td><span class="a-badge <?php echo $l['listing_type'] === 'sale' ? 'a-badge-red' : 'a-badge-dark'; ?>"><?php echo strtoupper($l['listing_type']); ?></span></td>
              <td><?php echo $l['price'] !== null ? '&#8377;' . number_format((float)$l['price'], 0) : 'Open'; ?></td>
              <td>
                <?php echo h($l['seller_name']); ?>
                <span class="td-sub"><?php echo h($l['city']); ?></span>
              </td>
              <td>
                <form method="POST" action="marketplace.php" style="display:flex;gap:6px;align-items:center;margin:0;">
                  <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                  <input type="hidden" name="listing_id" value="<?php echo (int)$l['listing_id']; ?>">
                  <input type="hidden" name="action" value="set_status">
                  <select name="new_status" class="mini-select">
                    <?php foreach ($row_statuses as $sv => $sl): ?>
                      <option value="<?php echo $sv; ?>" <?php echo $l['status'] === $sv ? 'selected' : ''; ?>><?php echo $sl; ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button type="submit" class="btn btn-outline btn-xs">Save</button>
                </form>
              </td>
              <td>
                <div class="row-actions">
                  <a class="btn btn-outline btn-xs" href="../marketplace/listing_view.php?id=<?php echo (int)$l['listing_id']; ?>">View</a>
                  <form method="POST" action="marketplace.php" onsubmit="return confirm('Delete this listing?');">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="listing_id" value="<?php echo (int)$l['listing_id']; ?>">
                    <input type="hidden" name="action" value="delete_listing">
                    <button type="submit" class="btn btn-outline btn-xs btn-danger">Delete</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php include "admin_footer.php"; ?>

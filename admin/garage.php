<?php
// admin/garage.php - Verify or remove community-created Garage series.
require_once "admin_check.php";
require_once "admin_helpers.php";

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Session expired. Please try again.";
    } else {
        $action    = $_POST['action'] ?? '';
        $series_id = (int)($_POST['series_id'] ?? 0);

        if ($series_id > 0 && $action === 'toggle_verify') {
            $stmt = $conn->prepare("UPDATE garage_series SET is_verified = 1 - is_verified WHERE series_id = ?");
            $stmt->bind_param("i", $series_id);
            $stmt->execute();
            $stmt->close();
            header("Location: garage.php?updated=1");
            exit;
        }
        if ($series_id > 0 && $action === 'delete_series') {
            $stmt = $conn->prepare("DELETE FROM garage_series WHERE series_id = ?");
            $stmt->bind_param("i", $series_id);
            $stmt->execute();
            $stmt->close();
            header("Location: garage.php?deleted=1");
            exit;
        }
    }
}

$q      = trim($_GET['q'] ?? "");
$status = $_GET['status'] ?? "";

$sql = "SELECT gs.*, u.full_name AS creator_name,
               (SELECT COUNT(*) FROM garage_series_models m WHERE m.series_id = gs.series_id) AS model_count
        FROM garage_series gs
        LEFT JOIN users u ON u.user_id = gs.user_id
        WHERE 1 = 1";
$types  = "";
$params = [];

if ($q !== "") {
    $sql .= " AND (gs.series_name LIKE ? OR gs.brand LIKE ?)";
    $like = "%" . $q . "%";
    $types .= "ss";
    array_push($params, $like, $like);
}
if ($status === 'verified') {
    $sql .= " AND gs.is_verified = 1";
} elseif ($status === 'unverified') {
    $sql .= " AND gs.is_verified = 0";
} else {
    $status = "";
}
$sql .= " ORDER BY gs.is_verified ASC, gs.created_at DESC";

$stmt = $conn->prepare($sql);
if ($types !== "") {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$series_list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$page_title = "Garage Series - Admin - REVVY.IN";
$tab = "garage";
include "admin_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">COLLECTOR'S GARAGE</span>
    <h2>VERIFY <em>SERIES.</em></h2>
  </div>
  <p>Check community-submitted diecast series lists and mark accurate ones as Verified, or remove duplicates.</p>
</div>

<?php if (isset($_GET['updated'])): ?>
  <div class="alert alert-success"><p>Series verification status updated.</p></div>
<?php endif; ?>
<?php if (isset($_GET['deleted'])): ?>
  <div class="alert alert-success"><p>Series deleted.</p></div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-error"><?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?></div>
<?php endif; ?>

<form class="admin-filter" method="GET" action="garage.php">
  <input type="text" name="q" placeholder="Search series name or brand" value="<?php echo h($q); ?>">
  <select name="status">
    <option value="">All series</option>
    <option value="unverified" <?php echo $status === 'unverified' ? 'selected' : ''; ?>>Pending Verification</option>
    <option value="verified"   <?php echo $status === 'verified'   ? 'selected' : ''; ?>>Verified Only</option>
  </select>
  <button type="submit" class="btn btn-outline">Filter</button>
  <a class="btn btn-primary" href="../garage/series_add.php">+ Add Series</a>
</form>

<section class="admin-panel">
  <?php if (empty($series_list)): ?>
    <p class="empty-note">No series found matching your filter.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead>
          <tr>
            <th>Series</th>
            <th>Creator</th>
            <th>Models</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($series_list as $s): ?>
            <tr>
              <td>
                <strong><?php echo h($s['series_name']); ?></strong>
                <span class="td-sub"><?php echo h($s['brand']); ?><?php echo $s['series_year'] ? " &middot; " . (int)$s['series_year'] : ""; ?></span>
              </td>
              <td><?php echo $s['creator_name'] ? h($s['creator_name']) : 'REVVY'; ?></td>
              <td><?php echo (int)$s['model_count']; ?> cars</td>
              <td>
                <?php if ($s['is_verified']): ?>
                  <span class="a-badge a-badge-ok">Verified &#10003;</span>
                <?php else: ?>
                  <span class="a-badge a-badge-red">Unverified</span>
                <?php endif; ?>
              </td>
              <td>
                <div class="row-actions">
                  <a class="btn btn-outline btn-xs" href="../garage/series_view.php?id=<?php echo (int)$s['series_id']; ?>">View</a>
                  <form method="POST" action="garage.php">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="series_id" value="<?php echo (int)$s['series_id']; ?>">
                    <input type="hidden" name="action" value="toggle_verify">
                    <button type="submit" class="btn btn-primary btn-xs">
                      <?php echo $s['is_verified'] ? 'Unverify' : 'Verify'; ?>
                    </button>
                  </form>
                  <form method="POST" action="garage.php" onsubmit="return confirm('Delete this series list?');">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="series_id" value="<?php echo (int)$s['series_id']; ?>">
                    <input type="hidden" name="action" value="delete_series">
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

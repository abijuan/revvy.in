<?php
// garage/series.php - Series Tracker: all series, with YOUR progress in each one.
require_once "../auth_check.php";
require_once "garage_helpers.php";

$user_id = (int)$_SESSION['user_id'];
$q = trim($_GET['q'] ?? "");
$only_mine = isset($_GET['mine']) ? 1 : 0;

$sql = "SELECT gs.series_id, gs.series_name, gs.brand, gs.series_year, gs.is_verified,
               (SELECT COUNT(*) FROM garage_series_models m WHERE m.series_id = gs.series_id) AS total,
               (SELECT COUNT(DISTINCT gi.series_model_id)
                  FROM garage_items gi
                  JOIN garage_series_models m2 ON m2.series_model_id = gi.series_model_id
                 WHERE m2.series_id = gs.series_id AND gi.user_id = ?) AS owned
        FROM garage_series gs
        WHERE 1 = 1";
$types  = "i";
$params = [$user_id];

if ($q !== "") {
    $sql .= " AND (gs.series_name LIKE ? OR gs.brand LIKE ?)";
    $like = "%" . $q . "%";
    $types .= "ss";
    array_push($params, $like, $like);
}
if ($only_mine) {
    $sql .= " HAVING owned > 0";
}
$sql .= " ORDER BY gs.series_year DESC, gs.series_name";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$series = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$page_title = "Series Tracker - REVVY.IN";
$tab = "series";
include "garage_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">MISSING CARS CHECK</span>
    <h2>SERIES <em>TRACKER.</em></h2>
  </div>
  <p>Open a series to see which cars you own and which ones are still missing from your set.</p>
</div>

<?php if (isset($_GET['created'])): ?>
  <div class="alert alert-success"><p>Series created.</p></div>
<?php endif; ?>

<form class="garage-filter" method="GET" action="series.php">
  <input type="text" name="q" placeholder="Search series or brand" value="<?php echo h($q); ?>">
  <label class="check"><input type="checkbox" name="mine" value="1" <?php echo $only_mine ? 'checked' : ''; ?>> Only series I collect</label>
  <button type="submit" class="btn btn-outline">Filter</button>
  <a class="btn btn-primary" href="series_add.php">+ Create a series</a>
</form>

<?php if (empty($series)): ?>
  <div class="garage-empty">
    <h3>NO SERIES FOUND.</h3>
    <p>Create the series you collect (for example "Hot Wheels Mainline 2024") and list its cars once. After that, anyone can track it.</p>
    <a class="btn btn-primary" href="series_add.php">Create a series</a>
  </div>
<?php else: ?>
  <div class="series-list">
    <?php foreach ($series as $s):
        $total = (int)$s['total'];
        $owned = (int)$s['owned'];
        $percent = $total > 0 ? (int)round($owned * 100 / $total) : 0;
    ?>
      <a class="series-row" href="series_view.php?id=<?php echo (int)$s['series_id']; ?>">
        <div class="series-title">
          <h3><?php echo h($s['series_name']); ?>
            <?php if ($s['is_verified']): ?><span class="badge badge-red">Verified</span><?php endif; ?></h3>
          <p class="meta"><?php echo h($s['brand']); ?><?php echo $s['series_year'] ? " &middot; " . (int)$s['series_year'] : ""; ?></p>
        </div>
        <div class="series-progress">
          <div class="bar"><div class="bar-fill" style="width: <?php echo $percent; ?>%"></div></div>
          <span><?php echo $owned; ?> of <?php echo $total; ?> owned (<?php echo $percent; ?>%)</span>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php include "garage_footer.php"; ?>

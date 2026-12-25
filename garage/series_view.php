<?php
// garage/series_view.php - ONE series: which cars you own and which are MISSING.
//   series_view.php?id=3            -> all cars
//   series_view.php?id=3&show=missing  (or show=owned)
require_once "../auth_check.php";
require_once "garage_helpers.php";

$user_id   = (int)$_SESSION['user_id'];
$series_id = (int)($_GET['id'] ?? $_POST['series_id'] ?? 0);
$show      = $_GET['show'] ?? "all";
if (!in_array($show, ['all', 'missing', 'owned'], true)) { $show = "all"; }

// ---------- the series itself ----------
$stmt = $conn->prepare("SELECT gs.*, u.full_name AS creator_name
                        FROM garage_series gs
                        LEFT JOIN users u ON u.user_id = gs.user_id
                        WHERE gs.series_id = ?");
$stmt->bind_param("i", $series_id);
$stmt->execute();
$series = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$series) {
    header("Location: series.php");
    exit;
}
$is_creator = ($series['user_id'] !== null && (int)$series['user_id'] === $user_id);

// ---------- creator adds more cars to the list ----------
$errors = [];
$added = isset($_GET['added']) ? (int)$_GET['added'] : 0;

if ($_SERVER["REQUEST_METHOD"] === "POST" && $is_creator) {
    if (!csrf_ok()) {
        $errors[] = "Your session expired. Please try again.";
    } else {
        $new_models = [];
        foreach (preg_split('/\r\n|\r|\n/', $_POST['more_models'] ?? "") as $line) {
            $line = trim($line);
            if ($line !== "") { $new_models[] = $line; }
        }
        if (count($new_models) < 1) {
            $errors[] = "Please type at least one car name.";
        } elseif (count($new_models) > 300) {
            $errors[] = "You can add at most 300 cars at a time.";
        }
        foreach ($new_models as $m) {
            if (strlen($m) > 150) { $errors[] = "Each car name must be 150 characters or less."; break; }
        }

        if (empty($errors)) {
            try {
                $conn->begin_transaction();

                $stmt = $conn->prepare("SELECT COALESCE(MAX(model_number), 0) AS last_no FROM garage_series_models WHERE series_id = ?");
                $stmt->bind_param("i", $series_id);
                $stmt->execute();
                $number = (int)$stmt->get_result()->fetch_assoc()['last_no'] + 1;
                $stmt->close();

                $stmt = $conn->prepare("INSERT INTO garage_series_models (series_id, model_number, model_name) VALUES (?, ?, ?)");
                foreach ($new_models as $name) {
                    $stmt->bind_param("iis", $series_id, $number, $name);
                    $stmt->execute();
                    $number++;
                }
                $stmt->close();

                $conn->commit();
                header("Location: series_view.php?id=" . $series_id . "&added=" . count($new_models));
                exit;
            } catch (mysqli_sql_exception $e) {
                $conn->rollback();
                $errors[] = "Could not add the cars. Error: " . $e->getMessage();
            }
        }
    }
}

// ---------- every car in the series + how many of each YOU own ----------
$stmt = $conn->prepare("SELECT sm.series_model_id, sm.model_number, sm.model_name,
                               COUNT(gi.item_id) AS owned_count
                        FROM garage_series_models sm
                        LEFT JOIN garage_items gi ON gi.series_model_id = sm.series_model_id AND gi.user_id = ?
                        WHERE sm.series_id = ?
                        GROUP BY sm.series_model_id, sm.model_number, sm.model_name
                        ORDER BY sm.model_number");
$stmt->bind_param("ii", $user_id, $series_id);
$stmt->execute();
$models = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$total = count($models);
$owned = 0;
foreach ($models as $m) {
    if ((int)$m['owned_count'] > 0) { $owned++; }
}
$missing = $total - $owned;
$percent = $total > 0 ? (int)round($owned * 100 / $total) : 0;

$page_title = $series['series_name'] . " - REVVY.IN";
$tab = "series";
include "garage_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow"><?php echo h(strtoupper($series['brand'])); ?><?php echo $series['series_year'] ? " &bull; " . (int)$series['series_year'] : ""; ?></span>
    <h2><?php echo h(strtoupper($series['series_name'])); ?></h2>
  </div>
  <p>
    <?php echo $series['creator_name'] ? "Added by " . h($series['creator_name']) . "." : "Added by REVVY."; ?>
    <?php echo $series['is_verified'] ? " Verified list." : " Community list - tell us if a car is missing from it."; ?>
  </p>
</div>

<?php if (isset($_GET['created'])): ?>
  <div class="alert alert-success"><p>Series created. Now add the cars you own from it!</p></div>
<?php endif; ?>
<?php if ($added > 0): ?>
  <div class="alert alert-success"><p><?php echo $added; ?> car(s) added to this series.</p></div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-error"><?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?></div>
<?php endif; ?>

<div class="garage-stats">
  <div class="stat"><b><?php echo $owned; ?></b><span>Owned</span></div>
  <div class="stat"><b><?php echo $missing; ?></b><span>Missing</span></div>
  <div class="stat"><b><?php echo $total; ?></b><span>In series</span></div>
  <div class="stat"><b><?php echo $percent; ?>%</b><span>Complete</span></div>
</div>
<div class="bar bar-big"><div class="bar-fill" style="width: <?php echo $percent; ?>%"></div></div>

<div class="show-tabs">
  <a href="series_view.php?id=<?php echo $series_id; ?>" class="<?php echo $show === 'all' ? 'active' : ''; ?>">All (<?php echo $total; ?>)</a>
  <a href="series_view.php?id=<?php echo $series_id; ?>&show=missing" class="<?php echo $show === 'missing' ? 'active' : ''; ?>">Missing (<?php echo $missing; ?>)</a>
  <a href="series_view.php?id=<?php echo $series_id; ?>&show=owned" class="<?php echo $show === 'owned' ? 'active' : ''; ?>">Owned (<?php echo $owned; ?>)</a>
</div>

<div class="model-list">
  <?php
  $shown = 0;
  foreach ($models as $m):
      $has = (int)$m['owned_count'] > 0;
      if ($show === 'missing' && $has) { continue; }
      if ($show === 'owned' && !$has) { continue; }
      $shown++;
  ?>
    <div class="model-row <?php echo $has ? 'is-owned' : 'is-missing'; ?>">
      <span class="model-no">#<?php echo (int)$m['model_number']; ?></span>
      <span class="model-name"><?php echo h($m['model_name']); ?></span>
      <?php if ($has): ?>
        <span class="badge badge-ok">&#10003; Owned<?php echo (int)$m['owned_count'] > 1 ? " x" . (int)$m['owned_count'] : ""; ?></span>
      <?php else: ?>
        <span class="badge badge-red">Missing</span>
        <a class="btn btn-outline" href="item_form.php?series_model_id=<?php echo (int)$m['series_model_id']; ?>">I own this - add</a>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php if ($shown === 0): ?>
    <p class="hint"><?php echo $show === 'missing' ? "Nothing missing - this series is complete! 🏆" : "No cars to show here yet."; ?></p>
  <?php endif; ?>
</div>

<?php if ($is_creator): ?>
  <form class="g-form" method="POST" action="series_view.php?id=<?php echo $series_id; ?>">
    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
    <input type="hidden" name="series_id" value="<?php echo $series_id; ?>">
    <div class="g-box">
      <h3>Add more cars to this series</h3>
      <p class="hint">You created this series, so you can add cars that were missed. One name per line; they get the next numbers.</p>
      <textarea name="more_models" rows="4"></textarea>
    </div>
    <div class="g-actions"><button type="submit" class="btn btn-primary">Add cars</button></div>
  </form>
<?php endif; ?>

<?php include "garage_footer.php"; ?>

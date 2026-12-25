<?php
// garage/index.php - "My Collection": Concept D Showroom Header + 4-Column Gallery.
require_once "../auth_check.php";
require_once "garage_helpers.php";

$user_id = (int)$_SESSION['user_id'];

// ---------- Filters (search box, packaging, favourites) ----------
$q    = trim($_GET['q'] ?? "");
$pack = $_GET['packaging'] ?? "";
$fav  = isset($_GET['fav']) ? 1 : 0;

$sql = "SELECT gi.*, sm.model_number, gs.series_name
        FROM garage_items gi
        LEFT JOIN garage_series_models sm ON sm.series_model_id = gi.series_model_id
        LEFT JOIN garage_series gs ON gs.series_id = sm.series_id
        WHERE gi.user_id = ?";
$types  = "i";
$params = [$user_id];

if ($q !== "") {
    $sql .= " AND (gi.model_name LIKE ? OR gi.brand LIKE ? OR gi.color LIKE ?)";
    $like = "%" . $q . "%";
    $types .= "sss";
    array_push($params, $like, $like, $like);
}
if (in_array($pack, ['carded', 'boxed', 'loose'], true)) {
    $sql .= " AND gi.packaging = ?";
    $types .= "s";
    $params[] = $pack;
} else {
    $pack = "";
}
if ($fav) {
    $sql .= " AND gi.is_favorite = 1";
}
$sql .= " ORDER BY gi.created_at DESC, gi.item_id DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ---------- Numbers at the top ----------
$stmt = $conn->prepare("SELECT COUNT(*) AS total, COALESCE(SUM(purchase_price),0) AS worth,
                               COALESCE(SUM(COALESCE(estimated_value_min, purchase_price)),0) AS est_min,
                               COALESCE(SUM(COALESCE(estimated_value_max, estimated_value_min, purchase_price)),0) AS est_max,
                               COALESCE(SUM(is_favorite),0) AS favs
                        FROM garage_items WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();
$stmt->close();

$stmt = $conn->prepare("SELECT COUNT(DISTINCT sm.series_id) AS tracked
                        FROM garage_items gi
                        JOIN garage_series_models sm ON sm.series_model_id = gi.series_model_id
                        WHERE gi.user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$tracked = $stmt->get_result()->fetch_assoc()['tracked'];
$stmt->close();

$rarity_labels = [
    'treasure_hunt'       => 'TH',
    'super_treasure_hunt' => 'STH',
    'limited'             => 'Limited',
];

$page_title = "My Garage - REVVY.IN";
$tab = "collection";
include "garage_header.php";
?>

<section class="garage-hero">
  <div class="garage-hero-inner">
    <div class="garage-hero-copy">
      <span class="eyebrow">COLLECTOR'S GARAGE</span>
      <h1>MY <em>GARAGE.</em></h1>
      <p>Every car you own, in one place. Add photos, track what you paid and see which cars are still missing from your series.</p>
    </div>
    <div class="garage-stats">
      <div class="stat"><b><?php echo (int)$stats['total']; ?></b><span>Cars owned</span></div>
      <div class="stat"><b><?php echo (int)$tracked; ?></b><span>Series tracked</span></div>
      <div class="stat"><b><?php echo (int)$stats['favs']; ?></b><span>Favourites</span></div>
      <div class="stat"><b>&#8377;<?php echo number_format((float)$stats['worth'], 0); ?></b><span>Total spent</span></div>
      <div class="stat"><b>&#8377;<?php echo number_format((float)$stats['est_min'], 0); ?><?php if ((float)$stats['est_max'] > (float)$stats['est_min']): ?>–<?php echo number_format((float)$stats['est_max'], 0); ?><?php endif; ?></b><span>Est. value*</span></div>
    </div>
  </div>
</section>

<div class="garage-tab-bar">
  <div class="garage-tabs">
    <a href="index.php" class="active">My Collection</a>
    <a href="series.php">Series Tracker</a>
    <a href="item_form.php">+ Add a Car</a>
  </div>
</div>

<div class="garage-inner">
  <?php if (isset($_GET['saved'])): ?>
    <div class="alert alert-success"><p>Car saved to your garage.</p></div>
  <?php endif; ?>
  <?php if (isset($_GET['deleted'])): ?>
    <div class="alert alert-success"><p>Car removed from your garage.</p></div>
  <?php endif; ?>

  <form class="garage-filter" method="GET" action="index.php">
    <div class="g-search-wrap">
      <span class="g-search-icon" aria-hidden="true">&#8981;</span>
      <input type="text" name="q" placeholder="Search by name, brand or colour" value="<?php echo h($q); ?>">
    </div>
    <select name="packaging">
      <option value="">All packaging</option>
      <option value="carded" <?php echo $pack === 'carded' ? 'selected' : ''; ?>>Carded</option>
      <option value="boxed"  <?php echo $pack === 'boxed'  ? 'selected' : ''; ?>>Boxed</option>
      <option value="loose"  <?php echo $pack === 'loose'  ? 'selected' : ''; ?>>Loose</option>
    </select>
    <label class="check"><input type="checkbox" name="fav" value="1" <?php echo $fav ? 'checked' : ''; ?>> Favourites only</label>
    <button type="submit" class="btn btn-outline">Filter</button>
    <a class="btn btn-primary" href="item_form.php">+ Add a car</a>
  </form>

  <?php if (empty($items)): ?>
    <div class="garage-empty">
      <h3>NOTHING HERE YET.</h3>
      <p><?php echo ($q !== "" || $pack !== "" || $fav) ? "No cars match your filter." : "Your garage is empty. Add your first car to get started."; ?></p>
      <a class="btn btn-primary" href="item_form.php">Add your first car</a>
    </div>
  <?php else: ?>
    <div class="garage-grid">
      <?php foreach ($items as $it): ?>
        <article class="garage-card">
          <div class="garage-photo">
            <?php if ($it['image_path']): ?>
              <img src="../<?php echo h($it['image_path']); ?>" alt="<?php echo h($it['model_name']); ?>" loading="lazy">
            <?php else: ?>
              <div class="no-photo">NO PHOTO</div>
            <?php endif; ?>
            <?php if ($it['is_favorite']): ?><span class="fav-star" title="Favourite">&#9733;</span><?php endif; ?>
          </div>
          <div class="garage-info">
            <h3><?php echo h($it['model_name']); ?></h3>
            <p class="meta">
              <?php echo h($it['brand']); ?> &middot; <?php echo h($it['scale']); ?>
              <?php if ($it['color']): ?> &middot; <?php echo h($it['color']); ?><?php endif; ?>
            </p>
            <?php if ($it['series_name']): ?>
              <p class="meta series">#<?php echo (int)$it['model_number']; ?> in <?php echo h($it['series_name']); ?></p>
            <?php endif; ?>
            <div class="badges">
              <span class="badge"><?php echo h(ucfirst($it['packaging'])); ?></span>
              <span class="badge"><?php echo h(ucfirst($it['item_condition'])); ?></span>
              <?php if (isset($rarity_labels[$it['rarity']])): ?>
                <span class="badge badge-red"><?php echo h($rarity_labels[$it['rarity']]); ?></span>
              <?php endif; ?>
              <?php if (!empty($it['estimated_value_min']) || !empty($it['estimated_value_max'])): ?>
                <span class="badge" title="Indicative estimated value">Est. &#8377;<?php echo number_format((float)($it['estimated_value_min'] ?? $it['estimated_value_max']), 0); ?><?php if (!empty($it['estimated_value_max']) && (float)$it['estimated_value_max'] > (float)($it['estimated_value_min'] ?? 0)): ?>–<?php echo number_format((float)$it['estimated_value_max'], 0); ?><?php endif; ?></span>
              <?php endif; ?>
            </div>
            <div class="card-footer">
              <?php if ($it['purchase_price'] !== null): ?>
                <p class="price">&#8377;<?php echo number_format((float)$it['purchase_price'], 2); ?></p>
              <?php else: ?>
                <p class="price muted">&mdash;</p>
              <?php endif; ?>
              <div class="card-actions">
                <a class="g-edit-link" href="item_form.php?id=<?php echo (int)$it['item_id']; ?>">Edit</a>
                <form method="POST" action="item_delete.php" onsubmit="return confirm('Remove this car from your garage?');">
                  <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                  <input type="hidden" name="item_id" value="<?php echo (int)$it['item_id']; ?>">
                  <button type="submit" class="btn-del-outline">Delete</button>
                </form>
              </div>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php include "garage_footer.php"; ?>

<?php
// marketplace/index.php - Dark Rounded Hero + Floating Filter Bar + 2-Column Horizontal Cards.
require_once "../auth_check.php";
require_once "market_helpers.php";

$user_id   = (int)$_SESSION['user_id'];
$q         = trim($_GET['q'] ?? "");
$type      = $_GET['type'] ?? "";
$brand     = trim($_GET['brand'] ?? "");
$scale     = trim($_GET['scale'] ?? "");
$condition = $_GET['condition'] ?? "";
$pack      = $_GET['packaging'] ?? "";
$max_price = trim($_GET['max_price'] ?? "");

$sql = "SELECT ml.*, u.full_name AS seller_name,
               (SELECT COUNT(*) FROM market_inquiries mi WHERE mi.listing_id = ml.listing_id) AS inquiry_count
        FROM market_listings ml
        JOIN users u ON u.user_id = ml.user_id
        WHERE ml.status IN ('active', 'reserved')";
$types  = "";
$params = [];

if ($q !== "") {
    $sql .= " AND (ml.title LIKE ? OR ml.brand LIKE ? OR ml.city LIKE ? OR ml.color LIKE ? OR ml.description LIKE ?)";
    $like = "%" . $q . "%";
    $types .= "sssss";
    array_push($params, $like, $like, $like, $like, $like);
}
if (in_array($type, ['sale', 'iso'], true)) {
    $sql .= " AND ml.listing_type = ?";
    $types .= "s";
    $params[] = $type;
} else {
    $type = "";
}
if ($brand !== "") {
    $sql .= " AND ml.brand = ?";
    $types .= "s";
    $params[] = $brand;
}
if ($scale !== "") {
    $sql .= " AND ml.scale = ?";
    $types .= "s";
    $params[] = $scale;
}
if (in_array($condition, ['mint', 'good', 'fair', 'poor'], true)) {
    $sql .= " AND ml.item_condition = ?";
    $types .= "s";
    $params[] = $condition;
} else {
    $condition = "";
}
if (in_array($pack, ['carded', 'boxed', 'loose'], true)) {
    $sql .= " AND ml.packaging = ?";
    $types .= "s";
    $params[] = $pack;
} else {
    $pack = "";
}
if ($max_price !== "" && is_numeric($max_price) && (float)$max_price >= 0) {
    $sql .= " AND ml.price IS NOT NULL AND ml.price <= ?";
    $types .= "d";
    $params[] = (float)$max_price;
} else {
    $max_price = "";
}

$sql .= " ORDER BY ml.created_at DESC, ml.listing_id DESC";

$stmt = $conn->prepare($sql);
if ($types !== "") {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$listings = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$brands_list = [];
$res = $conn->query("SELECT DISTINCT brand FROM market_listings WHERE status IN ('active', 'reserved') ORDER BY brand");
while ($row = $res->fetch_assoc()) { $brands_list[] = $row['brand']; }

$scales_list = [];
$res = $conn->query("SELECT DISTINCT scale FROM market_listings WHERE status IN ('active', 'reserved') ORDER BY scale");
while ($row = $res->fetch_assoc()) { $scales_list[] = $row['scale']; }

$has_filters = ($q !== "" || $type !== "" || $brand !== "" || $scale !== "" || $condition !== "" || $pack !== "" || $max_price !== "");

$sale_count = (int)$conn->query("SELECT COUNT(*) AS c FROM market_listings WHERE listing_type = 'sale' AND status = 'active'")->fetch_assoc()['c'];
$iso_count  = (int)$conn->query("SELECT COUNT(*) AS c FROM market_listings WHERE listing_type = 'iso' AND status = 'active'")->fetch_assoc()['c'];
$done_count = (int)$conn->query("SELECT COUNT(*) AS c FROM market_listings WHERE status IN ('sold', 'fulfilled')")->fetch_assoc()['c'];

$stmt = $conn->prepare("SELECT COUNT(*) AS c FROM market_listings WHERE user_id = ? AND status = 'active'");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$my_active = (int)$stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

$page_title = "Buy & Sell - REVVY.IN";
$tab = "browse";
include "market_header.php";
?>

<section class="market-hero">
  <div class="market-pill-tabs">
    <a href="index.php" class="active">Browse Marketplace</a>
    <a href="my_listings.php">My Listings &amp; Offers</a>
    <a href="listing_form.php">+ Post Listing</a>
  </div>
  <h1>BUY &amp; <em>SELL.</em></h1>
  <div class="market-stats">
    <div class="m-stat"><b><?php echo $sale_count; ?></b><span>For Sale</span></div>
    <div class="m-stat"><b><?php echo $iso_count; ?></b><span>ISO Requests</span></div>
    <div class="m-stat"><b><?php echo $done_count; ?></b><span>Completed Trades</span></div>
    <div class="m-stat"><b><?php echo $my_active; ?></b><span>Your Active Posts</span></div>
  </div>
</section>

<form class="market-filter-box market-filter-float" method="GET" action="index.php">
  <div class="filter-top">
    <div class="m-search-wrap">
      <span class="m-search-icon" aria-hidden="true">&#8981;</span>
      <input type="text" name="q" placeholder="Search car name, brand, colour or city..." value="<?php echo h($q); ?>">
    </div>
    <button type="submit" class="btn btn-outline">Apply Filters</button>
    <a class="btn btn-outline" href="index.php">Reset</a>
    <a class="btn btn-primary" href="listing_form.php">+ Post Listing</a>
  </div>
  <div class="filter-selects">
    <select name="type">
      <option value="">All Types</option>
      <option value="sale" <?php echo $type === 'sale' ? 'selected' : ''; ?>>For Sale</option>
      <option value="iso"  <?php echo $type === 'iso'  ? 'selected' : ''; ?>>ISO (Wanted)</option>
    </select>

    <select name="brand">
      <option value="">All Brands</option>
      <?php foreach ($brands_list as $b): ?>
        <option value="<?php echo h($b); ?>" <?php echo $brand === $b ? 'selected' : ''; ?>><?php echo h($b); ?></option>
      <?php endforeach; ?>
    </select>

    <select name="scale">
      <option value="">All Scales</option>
      <?php foreach ($scales_list as $s): ?>
        <option value="<?php echo h($s); ?>" <?php echo $scale === $s ? 'selected' : ''; ?>><?php echo h($s); ?></option>
      <?php endforeach; ?>
    </select>

    <select name="condition">
      <option value="">All Conditions</option>
      <option value="mint" <?php echo $condition === 'mint' ? 'selected' : ''; ?>>Mint</option>
      <option value="good" <?php echo $condition === 'good' ? 'selected' : ''; ?>>Good</option>
      <option value="fair" <?php echo $condition === 'fair' ? 'selected' : ''; ?>>Fair</option>
      <option value="poor" <?php echo $condition === 'poor' ? 'selected' : ''; ?>>Poor</option>
    </select>

    <select name="packaging">
      <option value="">All Packaging</option>
      <option value="carded" <?php echo $pack === 'carded' ? 'selected' : ''; ?>>Carded</option>
      <option value="boxed"  <?php echo $pack === 'boxed'  ? 'selected' : ''; ?>>Boxed</option>
      <option value="loose"  <?php echo $pack === 'loose'  ? 'selected' : ''; ?>>Loose</option>
    </select>

    <input type="number" name="max_price" min="0" step="1" placeholder="Max Price (₹)" value="<?php echo h($max_price); ?>">
  </div>
</form>

<?php if (isset($_GET['saved'])): ?>
  <div class="alert alert-success"><p>Your listing is now live on the marketplace.</p></div>
<?php endif; ?>
<?php if (isset($_GET['deleted'])): ?>
  <div class="alert alert-success"><p>Listing removed.</p></div>
<?php endif; ?>

<?php if (empty($listings)): ?>
  <div class="market-empty">
    <h3>NO LISTINGS FOUND.</h3>
    <p><?php echo $has_filters ? "No listings match your current filters." : "Be the first to list a diecast car for sale or post an ISO request."; ?></p>
    <?php if ($has_filters): ?>
      <a class="btn btn-outline" href="index.php">Clear Filters</a>
    <?php else: ?>
      <a class="btn btn-primary" href="listing_form.php">+ Post Listing</a>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="market-grid">
    <?php foreach ($listings as $l): ?>
      <article class="market-card">
        <div class="market-photo">
          <?php if ($l['image_path']): ?>
            <img src="../<?php echo h($l['image_path']); ?>" alt="<?php echo h($l['title']); ?>" loading="lazy">
          <?php else: ?>
            <div class="m-no-photo"><?php echo $l['listing_type'] === 'iso' ? 'ISO WANTED' : 'NO PHOTO'; ?></div>
          <?php endif; ?>
          <span class="type-pill <?php echo $l['listing_type'] === 'sale' ? 'sale' : 'iso'; ?>">
            <?php echo $l['listing_type'] === 'sale' ? 'For Sale' : 'ISO'; ?>
          </span>
        </div>
        <div class="market-info">
          <div class="m-badges">
            <span class="m-badge"><?php echo h(ucfirst($l['packaging'])); ?></span>
            <span class="m-badge"><?php echo h(ucfirst($l['item_condition'])); ?></span>
            <?php if ($l['status'] === 'reserved'): ?>
              <span class="m-badge m-badge-red">Reserved</span>
            <?php endif; ?>
          </div>
          <h3><?php echo h($l['title']); ?></h3>
          <p class="m-meta">
            <?php echo h($l['brand']); ?> &middot; <?php echo h($l['scale']); ?>
            <?php if ($l['color']): ?> &middot; <?php echo h($l['color']); ?><?php endif; ?>
          </p>
          <p class="m-city"><?php echo h($l['city']); ?> &middot; by <?php echo h($l['seller_name']); ?></p>
          <p class="m-price">
            <?php if ($l['price'] !== null): ?>
              <?php echo $l['listing_type'] === 'iso' ? 'Budget: ' : ''; ?>&#8377;<?php echo number_format((float)$l['price'], 0); ?>
            <?php else: ?>
              <?php echo $l['listing_type'] === 'iso' ? 'Open Budget' : 'Open to Offers'; ?>
            <?php endif; ?>
          </p>
          <div class="m-actions">
            <a class="btn btn-primary" href="listing_view.php?id=<?php echo (int)$l['listing_id']; ?>">
              View <?php echo (int)$l['inquiry_count'] > 0 ? "(" . (int)$l['inquiry_count'] . ")" : ""; ?>
            </a>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php include "market_footer.php"; ?>

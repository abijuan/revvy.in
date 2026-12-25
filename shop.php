<?php
require_once "auth_check.php";
require_once "db.php";

$page_title = "Shop Diecast Cars - REVVY.IN";
$search = trim($_GET["q"] ?? "");
$category = trim($_GET["category"] ?? "all");
$subcategory = trim($_GET["subcategory"] ?? "all");
$minPrice = trim($_GET["min_price"] ?? "");
$maxPrice = trim($_GET["max_price"] ?? "");
$availability = trim($_GET["availability"] ?? "all");
$sort = trim($_GET["sort"] ?? "newest");

$selectedBrands = $_GET["brand"] ?? [];
$selectedScales = $_GET["scale"] ?? [];
$selectedCategories = $_GET["categories"] ?? [];

if (!is_array($selectedBrands)) $selectedBrands = [];
if (!is_array($selectedScales)) $selectedScales = [];
if (!is_array($selectedCategories)) $selectedCategories = [];

$selectedBrands = array_values(array_filter(array_map("trim", $selectedBrands), "strlen"));
$selectedScales = array_values(array_filter(array_map("trim", $selectedScales), "strlen"));
$selectedCategories = array_values(array_filter(array_map("trim", $selectedCategories), "strlen"));

$sortOptions = [
    "featured" => "is_featured DESC, created_at DESC",
    "newest" => "created_at DESC",
    "price_low" => "price ASC",
    "price_high" => "price DESC",
    "name_az" => "product_name ASC",
    "name_za" => "product_name DESC"
];
if (!isset($sortOptions[$sort])) $sort = "newest";

$sql = "SELECT * FROM products WHERE status = 'active'";
$params = [];
$types = "";

if ($search !== "") {
    $sql .= " AND (product_name LIKE ? OR brand LIKE ? OR category LIKE ?)";
    $term = "%" . $search . "%";
    $params = [$term, $term, $term];
    $types = "sss";
}
if ($category !== "all") {
    $sql .= " AND category = ?";
    $params[] = $category;
    $types .= "s";
}
if ($subcategory !== "all") {
    $sql .= " AND subcategory = ?";
    $params[] = $subcategory;
    $types .= "s";
}
if ($minPrice !== "" && is_numeric($minPrice) && (float)$minPrice >= 0) {
    $sql .= " AND price >= ?";
    $params[] = (float)$minPrice;
    $types .= "d";
}
if ($maxPrice !== "" && is_numeric($maxPrice) && (float)$maxPrice >= 0) {
    $sql .= " AND price <= ?";
    $params[] = (float)$maxPrice;
    $types .= "d";
}
if ($selectedBrands) {
    $placeholders = implode(",", array_fill(0, count($selectedBrands), "?"));
    $sql .= " AND brand IN ($placeholders)";
    foreach ($selectedBrands as $brand) { $params[] = $brand; $types .= "s"; }
}
if ($selectedScales) {
    $placeholders = implode(",", array_fill(0, count($selectedScales), "?"));
    $sql .= " AND scale IN ($placeholders)";
    foreach ($selectedScales as $scale) { $params[] = $scale; $types .= "s"; }
}
if ($selectedCategories) {
    $placeholders = implode(",", array_fill(0, count($selectedCategories), "?"));
    $sql .= " AND category IN ($placeholders)";
    foreach ($selectedCategories as $selectedCategory) { $params[] = $selectedCategory; $types .= "s"; }
}
if ($availability === "in_stock") {
    $sql .= " AND stock > 0";
} elseif ($availability === "out_of_stock") {
    $sql .= " AND stock <= 0";
}

$sql .= " ORDER BY " . $sortOptions[$sort];

$stmt = $conn->prepare($sql);
if (!$stmt) { die("Could not prepare product query."); }
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$cartCount = array_sum($_SESSION["cart"] ?? []);
$uid = (int)$_SESSION["user_id"];
$wishIds = [];
$wr = $conn->query("SELECT product_id FROM wishlist WHERE user_id = " . $uid);
if ($wr) { while ($wrow = $wr->fetch_assoc()) { $wishIds[(int)$wrow["product_id"]] = true; } }
$categories = $conn->query("SELECT category_id, category_name AS category FROM categories WHERE status='active' AND parent_id IS NULL ORDER BY FIELD(category_name, 'Hotwheels', 'Majorette', 'CCA', 'Mini GT'), category_name ASC");
$subcategories = [];
if ($category !== "all") {
    $subStmt = $conn->prepare("SELECT c.category_name FROM categories c INNER JOIN categories p ON p.category_id = c.parent_id WHERE c.status='active' AND LOWER(p.category_name) = LOWER(?) ORDER BY FIELD(c.category_name, 'Mainlines', 'Silver Series', 'Premium', 'Team Transport'), c.category_name ASC");
    $subStmt->bind_param("s", $category);
    $subStmt->execute();
    $subcategories = array_column($subStmt->get_result()->fetch_all(MYSQLI_ASSOC), 'category_name');
    $subStmt->close();
}
$brands = $conn->query("SELECT DISTINCT brand FROM products WHERE status='active' AND brand IS NOT NULL AND brand <> '' ORDER BY brand");
$scales = $conn->query("SELECT DISTINCT scale FROM products WHERE status='active' AND scale IS NOT NULL AND scale <> '' ORDER BY scale");

$activeFilterCount = count($selectedBrands) + count($selectedScales) + count($selectedCategories);
if ($minPrice !== "" || $maxPrice !== "") $activeFilterCount++;
if ($availability !== "all") $activeFilterCount++;

function revvyHiddenFilters($search, $category, $minPrice, $maxPrice, $availability, $sort, $selectedBrands, $selectedScales, $selectedCategories) {
    if ($search !== "__skip__") echo '<input type="hidden" name="q" value="' . htmlspecialchars($search, ENT_QUOTES) . '">';
    echo '<input type="hidden" name="category" value="' . htmlspecialchars($category, ENT_QUOTES) . '">';
    echo '<input type="hidden" name="min_price" value="' . htmlspecialchars($minPrice, ENT_QUOTES) . '">';
    echo '<input type="hidden" name="max_price" value="' . htmlspecialchars($maxPrice, ENT_QUOTES) . '">';
    echo '<input type="hidden" name="availability" value="' . htmlspecialchars($availability, ENT_QUOTES) . '">';
    foreach ($selectedBrands as $v) echo '<input type="hidden" name="brand[]" value="' . htmlspecialchars($v, ENT_QUOTES) . '">';
    foreach ($selectedScales as $v) echo '<input type="hidden" name="scale[]" value="' . htmlspecialchars($v, ENT_QUOTES) . '">';
    foreach ($selectedCategories as $v) echo '<input type="hidden" name="categories[]" value="' . htmlspecialchars($v, ENT_QUOTES) . '">';
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?php echo htmlspecialchars($page_title); ?></title><link rel="stylesheet" href="assets/style.css?v=7"><link rel="stylesheet" href="assets/auth.css"><link rel="stylesheet" href="assets/shop.css?v=2"><link rel="stylesheet" href="assets/store_extra.css"></head><body>
<header class="site-header"><a href="home.php" class="logo"><img src="assets/revvy-logo.png" alt="REVVY Logo" class="logo-image"><span class="logo-revvy">REVVY</span><span class="logo-in">.in</span></a><nav class="nav shop-nav" id="mainNav"><a href="home.php">Home</a><a class="active" href="shop.php">Shop</a><a href="ai/index.php">REVVY AI</a><a href="wishlist.php">Wishlist</a><a href="orders.php">My Orders</a><a href="garage/index.php">Collector's Garage</a><a href="marketplace/index.php">Buy &amp; Sell</a><a href="choice/index.php">Community</a></nav><div class="header-actions"><span class="hello">Hi, <?php echo htmlspecialchars($_SESSION["full_name"]); ?></span><a href="cart.php">Cart <span class="cart-count"><?php echo $cartCount; ?></span></a><a class="link" href="logout.php">Log out</a></div><button class="menu-toggle" id="menuToggle" aria-label="Toggle navigation">☰</button></header>
<main class="shop-page"><section class="shop-hero has-video">
  <!-- Replace the src path below with your shop hero video file -->
  <video class="shop-hero-video" autoplay muted loop playsinline poster="https://images.unsplash.com/photo-1503376780353-7e6692767b70?auto=format&fit=crop&w=1800&q=85">
    <source src="assets/my-video.mp4" type="video/mp4">
  </video>
  <div class="shop-hero-overlay"></div>
  <div class="shop-hero-inner"><span class="eyebrow">THE REVVY STORE / 001</span><h1>FIND YOUR<br><em>NEXT FAVOURITE.</em></h1><p>Miniature machines. Maximum obsession. Explore the collection and find a new addition for your shelf.</p></div>
  <div class="shop-hero-mark">1:64<small>SCALE CULTURE</small></div>
</section>
<section class="shop-content"><div class="shop-toolbar"><div><span class="eyebrow">THE COLLECTION</span><h2>SHOP <em>DIECAST.</em></h2><p><?php echo $result->num_rows; ?> models to explore</p></div><form class="shop-search" method="get" action="shop.php">
<input type="search" name="q" placeholder="Search models or brands..." value="<?php echo htmlspecialchars($search); ?>">
<?php revvyHiddenFilters("__skip__", $category, $minPrice, $maxPrice, $availability, $sort, $selectedBrands, $selectedScales, $selectedCategories); ?>
<button class="btn btn-primary" type="submit">Search</button></form></div>
<div class="shop-categories"><a class="<?php echo $category==='all'?'selected':''; ?>" href="shop.php">All</a><?php if($categories): while($cat=$categories->fetch_assoc()): $c=$cat['category']; ?><a class="<?php echo strcasecmp($category,$c)===0?'selected':''; ?>" href="shop.php?category=<?php echo urlencode($c); ?>"><?php echo htmlspecialchars($c); ?></a><?php endwhile; endif; ?></div>
<?php if (!empty($subcategories)): ?>
<div class="shop-categories shop-subcategories" style="margin-top:8px;">
  <a class="<?php echo $subcategory==='all'?'selected':''; ?>" href="shop.php?category=<?php echo urlencode($category); ?>">All <?php echo htmlspecialchars($category); ?></a>
  <?php foreach ($subcategories as $sc): ?>
    <a class="<?php echo strcasecmp($subcategory,$sc)===0?'selected':''; ?>" href="shop.php?category=<?php echo urlencode($category); ?>&amp;subcategory=<?php echo urlencode($sc); ?>"><?php echo htmlspecialchars($sc); ?></a>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<div class="shop-controls">
<button class="filter-open-btn" type="button" id="openFilters" aria-haspopup="dialog" aria-controls="filterPanel">
<span class="filter-icon">☷</span> FILTERS
<?php if ($activeFilterCount > 0): ?><span class="filter-count"><?php echo $activeFilterCount; ?></span><?php endif; ?>
</button>
<form class="sort-form" method="get" action="shop.php">
<?php revvyHiddenFilters($search, $category, $minPrice, $maxPrice, $availability, $sort, $selectedBrands, $selectedScales, $selectedCategories); ?>
<label for="sortProducts">SORT BY</label>
<select name="sort" id="sortProducts" onchange="this.form.submit()">
<option value="featured" <?php echo $sort === "featured" ? "selected" : ""; ?>>Featured</option>
<option value="newest" <?php echo $sort === "newest" ? "selected" : ""; ?>>Newest arrivals</option>
<option value="price_low" <?php echo $sort === "price_low" ? "selected" : ""; ?>>Price: Low to High</option>
<option value="price_high" <?php echo $sort === "price_high" ? "selected" : ""; ?>>Price: High to Low</option>
<option value="name_az" <?php echo $sort === "name_az" ? "selected" : ""; ?>>Name: A to Z</option>
<option value="name_za" <?php echo $sort === "name_za" ? "selected" : ""; ?>>Name: Z to A</option>
</select>
</form>
</div>

<div class="filter-backdrop" id="filterBackdrop"></div>
<aside class="filter-panel" id="filterPanel" role="dialog" aria-modal="true" aria-labelledby="filterTitle" aria-hidden="true">
<div class="filter-panel-header">
<div><span class="eyebrow">REFINE YOUR COLLECTION</span><h2 id="filterTitle">FILTER <em>MODELS.</em></h2></div>
<button type="button" class="filter-close-btn" id="closeFilters" aria-label="Close filters">×</button>
</div>
<form method="get" action="shop.php" id="filterForm" class="filter-form">
<input type="hidden" name="q" value="<?php echo htmlspecialchars($search); ?>">
<input type="hidden" name="category" value="<?php echo htmlspecialchars($category); ?>">
<input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort); ?>">

<section class="filter-group">
<h3>PRICE RANGE</h3>
<div class="price-inputs">
<label>Minimum price <span>₹</span><input type="number" name="min_price" min="0" step="1" placeholder="0" value="<?php echo htmlspecialchars($minPrice); ?>"></label>
<label>Maximum price <span>₹</span><input type="number" name="max_price" min="0" step="1" placeholder="5000" value="<?php echo htmlspecialchars($maxPrice); ?>"></label>
</div>
</section>

<section class="filter-group">
<h3>BRAND</h3>
<div class="filter-check-list">
<?php if ($brands): while ($b = $brands->fetch_assoc()): $brandName = $b["brand"]; ?>
<label class="filter-check"><input type="checkbox" name="brand[]" value="<?php echo htmlspecialchars($brandName); ?>" <?php echo in_array($brandName, $selectedBrands, true) ? "checked" : ""; ?>><span><?php echo htmlspecialchars($brandName); ?></span></label>
<?php endwhile; endif; ?>
</div>
</section>

<section class="filter-group">
<h3>SCALE</h3>
<div class="filter-chip-list">
<?php if ($scales): while ($s = $scales->fetch_assoc()): $scaleName = $s["scale"]; ?>
<label class="filter-chip"><input type="checkbox" name="scale[]" value="<?php echo htmlspecialchars($scaleName); ?>" <?php echo in_array($scaleName, $selectedScales, true) ? "checked" : ""; ?>><span><?php echo htmlspecialchars($scaleName); ?></span></label>
<?php endwhile; endif; ?>
</div>
</section>

<section class="filter-group">
<h3>CATEGORY / TYPE</h3>
<div class="filter-check-list">
<?php if ($categories): while ($c = $categories->fetch_assoc()): $categoryName = $c["category"]; ?>
<label class="filter-check"><input type="checkbox" name="categories[]" value="<?php echo htmlspecialchars($categoryName); ?>" <?php echo in_array($categoryName, $selectedCategories, true) ? "checked" : ""; ?>><span><?php echo htmlspecialchars($categoryName); ?></span></label>
<?php endwhile; endif; ?>
</div>
</section>

<section class="filter-group">
<h3>AVAILABILITY</h3>
<div class="filter-radio-list">
<label class="filter-check"><input type="radio" name="availability" value="all" <?php echo $availability === "all" ? "checked" : ""; ?>><span>All products</span></label>
<label class="filter-check"><input type="radio" name="availability" value="in_stock" <?php echo $availability === "in_stock" ? "checked" : ""; ?>><span>In stock</span></label>
<label class="filter-check"><input type="radio" name="availability" value="out_of_stock" <?php echo $availability === "out_of_stock" ? "checked" : ""; ?>><span>Out of stock</span></label>
</div>
</section>

<div class="filter-panel-actions">
<a class="filter-clear-btn" href="shop.php">CLEAR ALL</a>
<button class="btn btn-primary" type="submit">APPLY FILTERS</button>
</div>
</form>
</aside>
<script>
(function () {
  const panel = document.getElementById("filterPanel");
  const backdrop = document.getElementById("filterBackdrop");
  const openBtn = document.getElementById("openFilters");
  const closeBtn = document.getElementById("closeFilters");
  if (!panel || !backdrop || !openBtn || !closeBtn) return;
  function openPanel() {
    panel.classList.add("is-open");
    backdrop.classList.add("is-visible");
    panel.setAttribute("aria-hidden", "false");
    document.body.classList.add("filters-open");
    closeBtn.focus();
  }
  function closePanel() {
    panel.classList.remove("is-open");
    backdrop.classList.remove("is-visible");
    panel.setAttribute("aria-hidden", "true");
    document.body.classList.remove("filters-open");
    openBtn.focus();
  }
  openBtn.addEventListener("click", openPanel);
  closeBtn.addEventListener("click", closePanel);
  backdrop.addEventListener("click", closePanel);
  document.addEventListener("keydown", function (event) {
    if (event.key === "Escape" && panel.classList.contains("is-open")) closePanel();
  });
})();
</script>
<?php if ($result->num_rows === 0): ?><div class="empty-state"><h3>NO MODELS FOUND.</h3><p>Add products in your database or try another search.</p><a class="btn btn-primary" href="shop.php">View all models</a></div><?php else: ?><div class="product-grid">
<?php while($p=$result->fetch_assoc()): ?><?php $isOos = (int)$p['stock'] < 1; ?><article class="product-card<?php echo $isOos ? ' is-out-of-stock' : ''; ?>"><a class="product-art" href="product.php?id=<?php echo (int)$p['product_id']; ?>"><span class="product-tag"><?php echo $isOos ? 'OUT OF STOCK' : (!empty($p['is_featured']) ? 'FEATURED' : 'DIECAST MODEL'); ?></span><span class="scale-label"><?php echo htmlspecialchars($p['scale'] ?? ''); ?></span><?php if(!empty($p['image'])): ?><img class="db-product-image" src="<?php echo htmlspecialchars($p['image']); ?>" alt="<?php echo htmlspecialchars($p['product_name']); ?>"><?php else: ?><span class="car-placeholder"><span class="car-roof"></span><span class="car-body"></span><span class="wheel wheel-one"></span><span class="wheel wheel-two"></span></span><?php endif; ?><span class="art-caption">REVVY / DIECAST SERIES</span></a><div class="product-info"><div><span class="product-brand"><?php echo htmlspecialchars($p['brand'] ?? ''); ?></span><h3><a href="product.php?id=<?php echo (int)$p['product_id']; ?>"><?php echo htmlspecialchars($p['product_name']); ?></a></h3><span class="product-scale"><?php echo htmlspecialchars($p['scale'] ?? ''); ?> scale model</span></div><div class="product-price"><strong>₹<?php echo number_format((float)$p['price'],2); ?></strong><?php if(!empty($p['old_price'])): ?><del>₹<?php echo number_format((float)$p['old_price'],2); ?></del><?php endif; ?></div></div><div class="product-actions"><a class="btn btn-outline" href="product.php?id=<?php echo (int)$p['product_id']; ?>">View details</a><form method="post" action="cart.php"><input type="hidden" name="product_id" value="<?php echo (int)$p['product_id']; ?>"><input type="hidden" name="action" value="add"><button class="btn btn-primary" type="submit" <?php echo (int)$p['stock']<1?'disabled':''; ?>><?php echo (int)$p['stock']<1?'Out of stock':'Add to cart +'; ?></button></form><form method="post" action="wishlist.php"><input type="hidden" name="product_id" value="<?php echo (int)$p['product_id']; ?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="redirect" value="shop.php"><button class="wish-btn <?php echo isset($wishIds[(int)$p['product_id']])?'is-saved':''; ?>" type="submit" title="Save to Wishlist"><?php echo isset($wishIds[(int)$p['product_id']])?'♥':'♡'; ?></button></form></div></article><?php endwhile; ?></div><?php endif; ?></section></main>
<footer><div><a class="brand" href="home.php">REVVY<span>.</span><small>IN</small></a><p>Small cars. Big obsession.</p></div><div><a href="shop.php">Shop</a><a href="cart.php">Shopping cart</a><a href="home.php#community">Community</a></div><small>© 2026 REVVY.IN. Made for collectors.</small></footer><script src="assets/app.js?v=2"></script></body></html>
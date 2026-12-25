<?php
require_once "auth_check.php";
require_once "db.php";

$id = (int)($_GET['id'] ?? 0);
$stmt = $conn->prepare("SELECT * FROM products WHERE product_id = ? AND status = 'active' LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$p = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$p) {
    header("Location: shop.php");
    exit;
}

$cartCount = array_sum($_SESSION['cart'] ?? []);
$uid = (int)$_SESSION['user_id'];

$ws = $conn->prepare("SELECT 1 FROM wishlist WHERE user_id = ? AND product_id = ?");
$ws->bind_param("ii", $uid, $id);
$ws->execute();
$in_wish = $ws->get_result()->num_rows > 0;
$ws->close();

// Build deduplicated image gallery (main image + product_images)
$gallery = [];
if (!empty($p['image'])) {
    $gallery[] = $p['image'];
}
try {
    $gStmt = $conn->prepare("SELECT image_path FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, image_id ASC");
    $gStmt->bind_param("i", $id);
    $gStmt->execute();
    $gRows = $gStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $gStmt->close();
    foreach ($gRows as $gr) {
        if (!empty($gr['image_path']) && !in_array($gr['image_path'], $gallery, true)) {
            $gallery[] = $gr['image_path'];
        }
    }
} catch (Throwable $e) {
    // Graceful fallback if product_images table is not yet created
}

// "You May Also Like" — 4 to 6 related cars (same subcategory -> same category -> latest in-stock)
$related = [];
$seenIds = [$id];

$cat = trim((string)($p['category'] ?? ''));
$sub = trim((string)($p['subcategory'] ?? ''));

$addRows = function(array $rows) use (&$related, &$seenIds) {
    foreach ($rows as $r) {
        $rid = (int)$r['product_id'];
        if (!in_array($rid, $seenIds, true) && count($related) < 6) {
            $seenIds[] = $rid;
            $related[] = $r;
        }
    }
};

if ($sub !== '') {
    $rStmt = $conn->prepare(
        "SELECT * FROM products WHERE status = 'active' AND product_id != ? AND subcategory = ? ORDER BY stock > 0 DESC, created_at DESC LIMIT 6"
    );
    $rStmt->bind_param("is", $id, $sub);
    $rStmt->execute();
    $addRows($rStmt->get_result()->fetch_all(MYSQLI_ASSOC));
    $rStmt->close();
}

if (count($related) < 6 && $cat !== '') {
    $rStmt = $conn->prepare(
        "SELECT * FROM products WHERE status = 'active' AND product_id != ? AND category = ? ORDER BY stock > 0 DESC, created_at DESC LIMIT 6"
    );
    $rStmt->bind_param("is", $id, $cat);
    $rStmt->execute();
    $addRows($rStmt->get_result()->fetch_all(MYSQLI_ASSOC));
    $rStmt->close();
}

if (count($related) < 4) {
    $rStmt = $conn->prepare(
        "SELECT * FROM products WHERE status = 'active' AND product_id != ? ORDER BY stock > 0 DESC, created_at DESC LIMIT 8"
    );
    $rStmt->bind_param("i", $id);
    $rStmt->execute();
    $addRows($rStmt->get_result()->fetch_all(MYSQLI_ASSOC));
    $rStmt->close();
}

$page_title = $p['product_name'] . " - REVVY.IN";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo htmlspecialchars($page_title); ?></title>
  <link rel="stylesheet" href="assets/style.css?v=7">
  <link rel="stylesheet" href="assets/auth.css">
  <link rel="stylesheet" href="assets/shop.css?v=2">
  <link rel="stylesheet" href="assets/store_extra.css">
  <style>
    .gallery-wrap { display: flex; flex-direction: column; gap: 12px; }
    .thumb-strip { display: flex; gap: 10px; flex-wrap: wrap; }
    .thumb-btn {
      width: 74px; height: 60px; padding: 4px; border: 2px solid #e5e5e5;
      border-radius: 6px; background: #fff; cursor: pointer; overflow: hidden;
      transition: border-color 0.15s ease;
    }
    .thumb-btn:hover, .thumb-btn.active { border-color: var(--red, #e5242a); }
    .thumb-btn img { width: 100%; height: 100%; object-fit: contain; display: block; }
    .related-section { margin-top: 64px; padding-top: 40px; border-top: 1px solid #eee; }
    .related-head { display: flex; align-items: end; justify-content: space-between; margin-bottom: 24px; gap: 12px; }
    .related-head h2 { font: 800 38px/0.95 'Barlow Condensed', sans-serif; margin: 4px 0 0; }
    .related-head h2 em { font-style: normal; color: var(--red, #e5242a); }
    .related-head a { font-size: 11px; font-weight: 800; letter-spacing: 0.8px; color: var(--red, #e5242a); text-transform: uppercase; }
  </style>
</head>
<body>
  <header class="site-header">
    <a href="home.php" class="logo">
      <img src="assets/revvy-logo.png" alt="REVVY Logo" class="logo-image">
      <span class="logo-revvy">REVVY</span><span class="logo-in">.in</span>
    </a>
    <nav class="nav" id="mainNav">
      <a href="home.php">Home</a>
      <a class="active" href="shop.php">Shop</a>
      <a href="wishlist.php">Wishlist</a>
      <a href="orders.php">My Orders</a>
      <a href="garage/index.php">Collector's Garage</a>
      <a href="choice/index.php">Community</a>
    </nav>
    <div class="header-actions">
      <a href="cart.php">Cart <span class="cart-count"><?php echo (int)$cartCount; ?></span></a>
      <a href="logout.php">Log out</a>
    </div>
    <button class="menu-toggle" id="menuToggle">☰</button>
  </header>

  <main class="detail-page">
    <a class="back-link" href="shop.php">&larr; BACK TO SHOP</a>

    <div class="detail-layout">
      <div class="gallery-wrap">
        <div class="detail-art<?php echo (int)$p['stock'] < 1 ? ' is-out-of-stock' : ''; ?>">
          <?php if (!empty($gallery)): ?>
            <img id="mainProductImg" class="db-product-image" src="<?php echo htmlspecialchars($gallery[0]); ?>" alt="<?php echo htmlspecialchars($p['product_name']); ?>">
          <?php else: ?>
            <span class="car-placeholder"><span class="car-roof"></span><span class="car-body"></span><span class="wheel wheel-one"></span><span class="wheel wheel-two"></span></span>
          <?php endif; ?>
          <span class="scale-label"><?php echo htmlspecialchars($p['scale'] ?? ''); ?></span>
        </div>

        <?php if (count($gallery) > 1): ?>
          <div class="thumb-strip" role="tablist" aria-label="Product gallery">
            <?php foreach ($gallery as $idx => $gPath): ?>
              <button
                type="button"
                class="thumb-btn <?php echo $idx === 0 ? 'active' : ''; ?>"
                data-src="<?php echo htmlspecialchars($gPath); ?>"
                aria-label="View photo <?php echo $idx + 1; ?>"
              >
                <img src="<?php echo htmlspecialchars($gPath); ?>" alt="">
              </button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <div class="detail-copy">
        <span class="eyebrow"><?php echo htmlspecialchars($p['brand'] ?? ''); ?></span>
        <h1><?php echo htmlspecialchars($p['product_name']); ?></h1>
        <p class="detail-price">
          &#8377;<?php echo number_format((float)$p['price'], 2); ?>
          <?php if (!empty($p['old_price'])): ?>
            <del>&#8377;<?php echo number_format((float)$p['old_price'], 2); ?></del>
          <?php endif; ?>
        </p>
        <?php if (!empty($p['description'])): ?>
          <p><?php echo nl2br(htmlspecialchars($p['description'])); ?></p>
        <?php endif; ?>
        <ul>
          <li>Category: <?php echo htmlspecialchars($p['category'] ?? 'General'); ?><?php if (!empty($p['subcategory'])): ?> &rsaquo; <?php echo htmlspecialchars($p['subcategory']); ?><?php endif; ?></li>
          <li>Scale: <?php echo htmlspecialchars($p['scale'] ?? '1:64'); ?></li>
          <li>Available stock: <?php echo (int)$p['stock']; ?></li>
        </ul>

        <form method="post" action="cart.php">
          <input type="hidden" name="product_id" value="<?php echo (int)$p['product_id']; ?>">
          <input type="hidden" name="action" value="add">
          <button class="btn btn-primary" type="submit" <?php echo (int)$p['stock'] < 1 ? 'disabled' : ''; ?>>
            <?php echo (int)$p['stock'] < 1 ? 'Out of stock' : 'Add to cart +'; ?>
          </button>
        </form>

        <form method="post" action="wishlist.php" style="margin-top:10px;">
          <input type="hidden" name="product_id" value="<?php echo (int)$p['product_id']; ?>">
          <input type="hidden" name="action" value="toggle">
          <input type="hidden" name="redirect" value="product.php?id=<?php echo (int)$p['product_id']; ?>">
          <button class="wish-btn <?php echo $in_wish ? 'is-saved' : ''; ?>" type="submit">
            <?php echo $in_wish ? '♥ Saved in Wishlist' : '♡ Save to Wishlist'; ?>
          </button>
        </form>
      </div>
    </div>

    <?php if (!empty($related)): ?>
      <section class="related-section">
        <div class="related-head">
          <div>
            <span class="eyebrow">MORE FOR YOUR GARAGE</span>
            <h2>YOU MAY ALSO <em>LIKE.</em></h2>
          </div>
          <a href="shop.php">View All &rarr;</a>
        </div>

        <div class="product-grid">
          <?php foreach ($related as $rp): ?>
            <?php $rpOos = (int)$rp['stock'] < 1; ?><article class="product-card<?php echo $rpOos ? ' is-out-of-stock' : ''; ?>">
              <a class="product-art" href="product.php?id=<?php echo (int)$rp['product_id']; ?>">
                <?php if ($rpOos): ?>
                  <span class="product-tag">OUT OF STOCK</span>
                <?php elseif (!empty($rp['is_featured'])): ?>
                  <span class="product-tag">FEATURED</span>
                <?php endif; ?>
                <?php if (!empty($rp['image'])): ?>
                  <img class="db-product-image" src="<?php echo htmlspecialchars($rp['image']); ?>" alt="<?php echo htmlspecialchars($rp['product_name']); ?>">
                <?php else: ?>
                  <span class="car-placeholder"><span class="car-roof"></span><span class="car-body"></span><span class="wheel wheel-one"></span><span class="wheel wheel-two"></span></span>
                <?php endif; ?>
                <span class="scale-label"><?php echo htmlspecialchars($rp['scale'] ?? '1:64'); ?></span>
              </a>
              <div class="product-info">
                <div>
                  <span class="product-brand"><?php echo htmlspecialchars($rp['brand'] ?? 'REVVY'); ?></span>
                  <h3><a href="product.php?id=<?php echo (int)$rp['product_id']; ?>"><?php echo htmlspecialchars($rp['product_name']); ?></a></h3>
                  <span class="product-scale"><?php echo htmlspecialchars($rp['category'] ?? ''); ?></span>
                </div>
                <div class="product-price">
                  <strong>&#8377;<?php echo number_format((float)$rp['price'], 2); ?></strong>
                  <?php if (!empty($rp['old_price'])): ?>
                    <del>&#8377;<?php echo number_format((float)$rp['old_price'], 2); ?></del>
                  <?php endif; ?>
                </div>
              </div>
              <div class="product-actions">
                <a class="btn btn-outline" href="product.php?id=<?php echo (int)$rp['product_id']; ?>">View Car</a>
                <form method="post" action="cart.php" style="flex:1;display:flex;">
                  <input type="hidden" name="product_id" value="<?php echo (int)$rp['product_id']; ?>">
                  <input type="hidden" name="action" value="add">
                  <button class="btn btn-primary" type="submit" <?php echo (int)$rp['stock'] < 1 ? 'disabled' : ''; ?>>
                    <?php echo (int)$rp['stock'] < 1 ? 'Sold Out' : 'Add +'; ?>
                  </button>
                </form>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>
  </main>

  <footer>
    <div>
      <a class="brand" href="home.php">REVVY<span>.</span><small>IN</small></a>
      <p>Small cars. Big obsession.</p>
    </div>
    <small>&copy; 2026 REVVY.IN. Made for collectors.</small>
  </footer>

  <script src="assets/app.js?v=2"></script>
  <script>
    (function() {
      const mainImg = document.getElementById("mainProductImg");
      const thumbs = document.querySelectorAll(".thumb-btn");
      if (!mainImg || !thumbs.length) return;
      thumbs.forEach(function(btn) {
        btn.addEventListener("click", function() {
          mainImg.src = btn.getAttribute("data-src");
          thumbs.forEach(function(b) { b.classList.remove("active"); });
          btn.classList.add("active");
        });
      });
    })();
  </script>
</body>
</html>
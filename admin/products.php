<?php
// admin/products.php - Add, edit, and manage Shop products (with Admin-managed Categories & Multi-Photo Gallery).
require_once "admin_check.php";
require_once "admin_helpers.php";

$errors = [];

function revvy_save_product_upload(string $tmpName, int $size, string $folder): array {
    if ($size > 3 * 1024 * 1024) {
        return ['error' => 'Each image must be smaller than 3 MB.'];
    }
    $info = @getimagesize($tmpName);
    $allowed = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if ($info === false || !isset($allowed[$info[2]])) {
        return ['error' => 'Images must be JPG, PNG or WEBP.'];
    }
    if (!is_dir($folder)) {
        mkdir($folder, 0777, true);
    }
    $fname = "p_" . bin2hex(random_bytes(8)) . "." . $allowed[$info[2]];
    if (move_uploaded_file($tmpName, $folder . $fname)) {
        return ['path' => "assets/uploads/products/" . $fname];
    }
    return ['error' => 'Could not save uploaded image.'];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Session expired. Please try again.";
    } else {
        $action     = $_POST['action'] ?? '';
        $product_id = (int)($_POST['product_id'] ?? 0);

        if ($action === 'toggle_status' && $product_id > 0) {
            $stmt = $conn->prepare("UPDATE products SET status = IF(status='active','inactive','active') WHERE product_id = ?");
            $stmt->bind_param("i", $product_id);
            $stmt->execute();
            $stmt->close();
            header("Location: products.php?updated=1");
            exit;
        }

        if ($action === 'delete_product' && $product_id > 0) {
            $stmt = $conn->prepare("SELECT image FROM products WHERE product_id = ?");
            $stmt->bind_param("i", $product_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $gStmt = $conn->prepare("SELECT image_path FROM product_images WHERE product_id = ?");
            $gStmt->bind_param("i", $product_id);
            $gStmt->execute();
            $gRows = $gStmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $gStmt->close();

            $dStmt = $conn->prepare("DELETE FROM product_images WHERE product_id = ?");
            $dStmt->bind_param("i", $product_id);
            $dStmt->execute();
            $dStmt->close();

            $stmt = $conn->prepare("DELETE FROM products WHERE product_id = ?");
            $stmt->bind_param("i", $product_id);
            $stmt->execute();
            $stmt->close();

            if ($row && !empty($row['image'])) { delete_upload_file($row['image']); }
            foreach ($gRows as $gr) {
                if (!empty($gr['image_path'])) { delete_upload_file($gr['image_path']); }
            }
            header("Location: products.php?deleted=1");
            exit;
        }

        if ($action === 'delete_gallery_image' && $product_id > 0) {
            $image_id = (int)($_POST['image_id'] ?? 0);
            if ($image_id > 0) {
                $stmt = $conn->prepare("SELECT image_path FROM product_images WHERE image_id = ? AND product_id = ?");
                $stmt->bind_param("ii", $image_id, $product_id);
                $stmt->execute();
                $gRow = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($gRow) {
                    $del = $conn->prepare("DELETE FROM product_images WHERE image_id = ? AND product_id = ?");
                    $del->bind_param("ii", $image_id, $product_id);
                    $del->execute();
                    $del->close();

                    // Also clear main image if it matches the deleted gallery photo
                    $mStmt = $conn->prepare("SELECT image FROM products WHERE product_id = ?");
                    $mStmt->bind_param("i", $product_id);
                    $mStmt->execute();
                    $mRow = $mStmt->get_result()->fetch_assoc();
                    $mStmt->close();
                    if ($mRow && ($mRow['image'] ?? '') === $gRow['image_path']) {
                        $nextStmt = $conn->prepare("SELECT image_path FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, image_id ASC LIMIT 1");
                        $nextStmt->bind_param("i", $product_id);
                        $nextStmt->execute();
                        $nextRow = $nextStmt->get_result()->fetch_assoc();
                        $nextStmt->close();
                        $newMain = $nextRow['image_path'] ?? null;
                        $uStmt = $conn->prepare("UPDATE products SET image = ? WHERE product_id = ?");
                        $uStmt->bind_param("si", $newMain, $product_id);
                        $uStmt->execute();
                        $uStmt->close();
                    }

                    delete_upload_file($gRow['image_path']);
                }
            }
            header("Location: products.php?edit=" . $product_id . "&img_deleted=1");
            exit;
        }

        if ($action === 'set_cover_image' && $product_id > 0) {
            $image_id = (int)($_POST['image_id'] ?? 0);
            if ($image_id > 0) {
                $stmt = $conn->prepare("SELECT image_path FROM product_images WHERE image_id = ? AND product_id = ?");
                $stmt->bind_param("ii", $image_id, $product_id);
                $stmt->execute();
                $gRow = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if ($gRow && !empty($gRow['image_path'])) {
                    $uStmt = $conn->prepare("UPDATE products SET image = ? WHERE product_id = ?");
                    $uStmt->bind_param("si", $gRow['image_path'], $product_id);
                    $uStmt->execute();
                    $uStmt->close();
                }
            }
            header("Location: products.php?edit=" . $product_id . "&updated=1");
            exit;
        }

        if ($action === 'save_product') {
            $edit_id     = (int)($_POST['product_id'] ?? 0);
            $name        = trim($_POST['product_name'] ?? "");
            $brand       = trim($_POST['brand'] ?? "");
            $category    = trim($_POST['category'] ?? "");
            $subcategory = trim($_POST['subcategory'] ?? "");
            $scale       = trim($_POST['scale'] ?? "1:64");
            $price_raw   = trim($_POST['price'] ?? "");
            $old_raw     = trim($_POST['old_price'] ?? "");
            $stock       = (int)($_POST['stock'] ?? 0);
            $is_featured = isset($_POST['is_featured']) ? 1 : 0;
            $status      = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
            $description = trim($_POST['description'] ?? "");

            if ($name === "" || strlen($name) > 150) {
                $errors[] = "Please enter the product name (max 150 characters).";
            }
            if (!is_numeric($price_raw) || (float)$price_raw < 0) {
                $errors[] = "Please enter a valid price.";
            }
            $old_price = null;
            if ($old_raw !== "") {
                if (!is_numeric($old_raw) || (float)$old_raw < 0) {
                    $errors[] = "Old price must be a valid number.";
                } else {
                    $old_price = number_format((float)$old_raw, 2, '.', '');
                }
            }
            if ($stock < 0) { $stock = 0; }

            $uploadFolder = __DIR__ . "/../assets/uploads/products/";
            $new_image = null;
            if (empty($errors) && isset($_FILES['image']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE) {
                if ($_FILES['image']['error'] !== UPLOAD_ERR_OK) {
                    $errors[] = "Main image upload failed.";
                } else {
                    $saved = revvy_save_product_upload($_FILES['image']['tmp_name'], (int)$_FILES['image']['size'], $uploadFolder);
                    if (isset($saved['path'])) {
                        $new_image = $saved['path'];
                    } else {
                        $errors[] = $saved['error'];
                    }
                }
            }

            // Additional multiple gallery photos
            $extra_images = [];
            if (empty($errors) && isset($_FILES['product_images']) && is_array($_FILES['product_images']['name'])) {
                $count = count($_FILES['product_images']['name']);
                for ($i = 0; $i < $count; $i++) {
                    $err = $_FILES['product_images']['error'][$i] ?? UPLOAD_ERR_NO_FILE;
                    if ($err === UPLOAD_ERR_NO_FILE) {
                        continue;
                    }
                    if ($err !== UPLOAD_ERR_OK) {
                        $errors[] = "One of the extra product photos failed to upload.";
                        break;
                    }
                    $saved = revvy_save_product_upload(
                        $_FILES['product_images']['tmp_name'][$i],
                        (int)($_FILES['product_images']['size'][$i] ?? 0),
                        $uploadFolder
                    );
                    if (isset($saved['path'])) {
                        $extra_images[] = $saved['path'];
                    } else {
                        $errors[] = $saved['error'];
                        break;
                    }
                }
            }

            if (empty($errors)) {
                $price_val = number_format((float)$price_raw, 2, '.', '');
                $brand_val = $brand === "" ? null : $brand;
                $cat_val   = $category === "" ? null : $category;
                $sub_val   = $subcategory === "" ? null : $subcategory;
                $scale_val = $scale === "" ? "1:64" : $scale;
                $desc_val  = $description === "" ? null : $description;

                if ($edit_id > 0) {
                    $stmt = $conn->prepare("SELECT image FROM products WHERE product_id = ?");
                    $stmt->bind_param("i", $edit_id);
                    $stmt->execute();
                    $old_row = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    $old_img = $old_row['image'] ?? null;
                    $img_val = $new_image !== null ? $new_image : $old_img;
                    if (empty($img_val) && !empty($extra_images)) {
                        $img_val = $extra_images[0];
                    }

                    $stmt = $conn->prepare(
                        "UPDATE products SET product_name=?, brand=?, category=?, subcategory=?, scale=?, price=?, old_price=?, description=?, image=?, stock=?, is_featured=?, status=?
                         WHERE product_id=?"
                    );
                    $stmt->bind_param("sssssssssiisi",
                        $name, $brand_val, $cat_val, $sub_val, $scale_val, $price_val, $old_price, $desc_val, $img_val, $stock, $is_featured, $status, $edit_id);
                    $stmt->execute();
                    $stmt->close();

                    if (!empty($extra_images)) {
                        $sortRes = $conn->prepare("SELECT COALESCE(MAX(sort_order), 0) AS mx FROM product_images WHERE product_id = ?");
                        $sortRes->bind_param("i", $edit_id);
                        $sortRes->execute();
                        $sortOrder = (int)($sortRes->get_result()->fetch_assoc()['mx'] ?? 0);
                        $sortRes->close();

                        $insImg = $conn->prepare("INSERT INTO product_images (product_id, image_path, sort_order) VALUES (?, ?, ?)");
                        foreach ($extra_images as $ep) {
                            $sortOrder++;
                            $insImg->bind_param("isi", $edit_id, $ep, $sortOrder);
                            $insImg->execute();
                        }
                        $insImg->close();
                    }

                    if ($new_image !== null && !empty($old_img) && $old_img !== $img_val) {
                        // Keep old file if it is referenced in product_images
                        $chk = $conn->prepare("SELECT 1 FROM product_images WHERE product_id = ? AND image_path = ? LIMIT 1");
                        $chk->bind_param("is", $edit_id, $old_img);
                        $chk->execute();
                        $stillUsed = $chk->get_result()->num_rows > 0;
                        $chk->close();
                        if (!$stillUsed) {
                            delete_upload_file($old_img);
                        }
                    }

                    header("Location: products.php?updated=1");
                    exit;
                } else {
                    $img_val = $new_image !== null ? $new_image : (!empty($extra_images) ? $extra_images[0] : null);
                    $stmt = $conn->prepare(
                        "INSERT INTO products (product_name, brand, category, subcategory, scale, price, old_price, description, image, stock, is_featured, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    $stmt->bind_param("sssssssssiis",
                        $name, $brand_val, $cat_val, $sub_val, $scale_val, $price_val, $old_price, $desc_val, $img_val, $stock, $is_featured, $status);
                    $stmt->execute();
                    $new_pid = (int)$stmt->insert_id;
                    $stmt->close();

                    if ($new_pid > 0 && !empty($extra_images)) {
                        $insImg = $conn->prepare("INSERT INTO product_images (product_id, image_path, sort_order) VALUES (?, ?, ?)");
                        $sortOrder = 0;
                        foreach ($extra_images as $ep) {
                            $sortOrder++;
                            $insImg->bind_param("isi", $new_pid, $ep, $sortOrder);
                            $insImg->execute();
                        }
                        $insImg->close();
                    }

                    header("Location: products.php?saved=1");
                    exit;
                }
            }
        }
    }
}

$edit_product = null;
$edit_gallery = [];
if (isset($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM products WHERE product_id = ?");
    $stmt->bind_param("i", $eid);
    $stmt->execute();
    $edit_product = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($edit_product) {
        $gStmt = $conn->prepare("SELECT image_id, image_path, sort_order FROM product_images WHERE product_id = ? ORDER BY sort_order ASC, image_id ASC");
        $gStmt->bind_param("i", $eid);
        $gStmt->execute();
        $edit_gallery = $gStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $gStmt->close();
    }
}

// Active parent categories & sub-categories
$cat_rows = $conn->query("SELECT category_id, category_name, parent_id FROM categories WHERE status = 'active' ORDER BY FIELD(category_name, 'Hotwheels', 'Majorette', 'CCA', 'Mini GT', 'Mainlines', 'Silver Series', 'Premium', 'Team Transport'), category_name ASC")->fetch_all(MYSQLI_ASSOC);
$cat_names = [];
$sub_map = [];
$id_to_name = [];
foreach ($cat_rows as $cr) {
    if (empty($cr['parent_id'])) {
        $cat_names[] = $cr['category_name'];
        $id_to_name[(int)$cr['category_id']] = $cr['category_name'];
        $sub_map[$cr['category_name']] = [];
    }
}
foreach ($cat_rows as $cr) {
    if (!empty($cr['parent_id']) && isset($id_to_name[(int)$cr['parent_id']])) {
        $sub_map[$id_to_name[(int)$cr['parent_id']]][] = $cr['category_name'];
    }
}
if ($edit_product && !empty($edit_product['category']) && !in_array($edit_product['category'], $cat_names, true)) {
    $cat_names[] = $edit_product['category'];
    $sub_map[$edit_product['category']] = $sub_map[$edit_product['category']] ?? [];
}

$q = trim($_GET['q'] ?? "");
$sql = "SELECT p.*, (SELECT COUNT(*) FROM product_images pi WHERE pi.product_id = p.product_id) AS extra_photo_count FROM products p WHERE 1 = 1";
$types = "";
$params = [];
if ($q !== "") {
    $sql .= " AND (p.product_name LIKE ? OR p.brand LIKE ? OR p.category LIKE ?)";
    $like = "%" . $q . "%";
    $types .= "sss";
    array_push($params, $like, $like, $like);
}
$sql .= " ORDER BY p.created_at DESC";
$stmt = $conn->prepare($sql);
if ($types !== "") { $stmt->bind_param($types, ...$params); }
$stmt->execute();
$products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$page_title = "Products - Admin - REVVY.IN";
$tab = "products";
include "admin_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">E-COMMERCE STORE</span>
    <h2>SHOP <em>PRODUCTS.</em></h2>
  </div>
  <p>Add new diecast cars or combos, upload multiple gallery photos, assign categories, and update prices and stock.</p>
</div>

<?php if (isset($_GET['saved'])): ?>
  <div class="alert alert-success"><p>Product added to the store.</p></div>
<?php endif; ?>
<?php if (isset($_GET['updated'])): ?>
  <div class="alert alert-success"><p>Product updated.</p></div>
<?php endif; ?>
<?php if (isset($_GET['deleted'])): ?>
  <div class="alert alert-success"><p>Product deleted.</p></div>
<?php endif; ?>
<?php if (isset($_GET['img_deleted'])): ?>
  <div class="alert alert-success"><p>Gallery photo removed.</p></div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-error"><?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?></div>
<?php endif; ?>

<section class="admin-panel">
  <div class="panel-head">
    <h3><?php echo $edit_product ? 'EDIT PRODUCT' : 'ADD NEW PRODUCT'; ?></h3>
    <div>
      <a href="categories.php" style="margin-right:12px;">Manage Categories ↗</a>
      <?php if ($edit_product): ?><a href="products.php">Cancel Edit</a><?php endif; ?>
    </div>
  </div>
  <form method="POST" action="products.php" enctype="multipart/form-data">
    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
    <input type="hidden" name="action" value="save_product">
    <?php if ($edit_product): ?>
      <input type="hidden" name="product_id" value="<?php echo (int)$edit_product['product_id']; ?>">
    <?php endif; ?>

    <div class="admin-filter" style="margin-bottom:12px;">
      <input type="text" name="product_name" placeholder="Product Name *" required value="<?php echo h($edit_product['product_name'] ?? ''); ?>">
      <input type="text" name="brand" placeholder="Brand (e.g. Hot Wheels)" value="<?php echo h($edit_product['brand'] ?? 'Hot Wheels'); ?>">
      <select name="category" id="prodCategory">
        <option value="">-- Category --</option>
        <?php foreach ($cat_names as $cn): ?>
          <option value="<?php echo h($cn); ?>" <?php echo ($edit_product['category'] ?? '') === $cn ? 'selected' : ''; ?>><?php echo h($cn); ?></option>
        <?php endforeach; ?>
      </select>
      <select name="subcategory" id="prodSubcategory">
        <option value="">-- Sub-category --</option>
      </select>
      <input type="text" name="scale" placeholder="Scale (e.g. 1:64)" value="<?php echo h($edit_product['scale'] ?? '1:64'); ?>" style="max-width:120px;">
    </div>

    <div class="admin-filter" style="margin-bottom:12px;">
      <input type="text" name="price" placeholder="Price (₹) *" required value="<?php echo h($edit_product['price'] ?? ''); ?>">
      <input type="text" name="old_price" placeholder="Old Price (₹, optional)" value="<?php echo h($edit_product['old_price'] ?? ''); ?>">
      <input type="text" name="stock" placeholder="Stock Qty" value="<?php echo h($edit_product['stock'] ?? '10'); ?>" style="max-width:120px;">
      <select name="status">
        <option value="active"   <?php echo ($edit_product['status'] ?? 'active') === 'active'   ? 'selected' : ''; ?>>Active</option>
        <option value="inactive" <?php echo ($edit_product['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
      </select>
      <label style="display:flex;align-items:center;gap:6px;font-size:13px;">
        <input type="checkbox" name="is_featured" value="1" <?php echo !empty($edit_product['is_featured']) ? 'checked' : ''; ?>> Featured
      </label>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
      <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700;color:#444;">
        Main Thumbnail (optional if uploading gallery below)
        <input type="file" name="image" accept="image/jpeg,image/png,image/webp">
      </label>
      <label style="display:flex;flex-direction:column;gap:4px;font-size:12px;font-weight:700;color:#444;">
        Multiple Photos / Combo Gallery (select 1 or more)
        <input type="file" name="product_images[]" accept="image/jpeg,image/png,image/webp" multiple>
      </label>
    </div>

    <div class="admin-filter" style="margin-bottom:12px;">
      <input type="text" name="description" placeholder="Short description..." value="<?php echo h($edit_product['description'] ?? ''); ?>">
      <button type="submit" class="btn btn-primary"><?php echo $edit_product ? 'Update Product' : '+ Add Product'; ?></button>
    </div>
  </form>

  <?php if ($edit_product && !empty($edit_gallery)): ?>
    <div style="margin-top:16px;padding-top:14px;border-top:1px solid #eee;">
      <div style="font-size:12px;font-weight:800;letter-spacing:0.6px;margin-bottom:10px;text-transform:uppercase;">Uploaded Gallery Photos (<?php echo count($edit_gallery); ?>)</div>
      <div style="display:flex;flex-wrap:wrap;gap:12px;">
        <?php foreach ($edit_gallery as $gi):
            $isCover = (($edit_product['image'] ?? '') === $gi['image_path']);
        ?>
          <div style="border:<?php echo $isCover ? '2px solid var(--red)' : '1px solid #ddd'; ?>;border-radius:8px;padding:8px;background:#fafafa;display:flex;flex-direction:column;align-items:center;gap:6px;width:128px;">
            <img src="../<?php echo h($gi['image_path']); ?>" alt="" style="width:108px;height:80px;object-fit:contain;background:#fff;border-radius:4px;">
            <?php if ($isCover): ?>
              <span style="font-size:10px;font-weight:800;color:var(--red);text-transform:uppercase;">Main Cover</span>
            <?php else: ?>
              <form method="POST" action="products.php" style="margin:0;">
                <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                <input type="hidden" name="action" value="set_cover_image">
                <input type="hidden" name="product_id" value="<?php echo (int)$edit_product['product_id']; ?>">
                <input type="hidden" name="image_id" value="<?php echo (int)$gi['image_id']; ?>">
                <button type="submit" class="btn btn-outline btn-xs">Set Cover</button>
              </form>
            <?php endif; ?>
            <form method="POST" action="products.php" style="margin:0;" onsubmit="return confirm('Delete this photo?');">
              <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
              <input type="hidden" name="action" value="delete_gallery_image">
              <input type="hidden" name="product_id" value="<?php echo (int)$edit_product['product_id']; ?>">
              <input type="hidden" name="image_id" value="<?php echo (int)$gi['image_id']; ?>">
              <button type="submit" class="btn btn-outline btn-xs btn-danger">Delete</button>
            </form>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</section>

<form class="admin-filter" method="GET" action="products.php">
  <input type="text" name="q" placeholder="Search products by name, brand or category" value="<?php echo h($q); ?>">
  <button type="submit" class="btn btn-outline">Search</button>
</form>

<section class="admin-panel">
  <?php if (empty($products)): ?>
    <p class="empty-note">No products in the store yet. Add your first diecast car above!</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead>
          <tr><th>Image</th><th>Product</th><th>Price</th><th>Stock</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($products as $p): ?>
            <tr>
              <td>
                <?php if (!empty($p['image'])): ?>
                  <img class="td-thumb" src="../<?php echo h($p['image']); ?>" alt="">
                <?php else: ?>
                  <span class="td-sub">-</span>
                <?php endif; ?>
                <?php if ((int)($p['extra_photo_count'] ?? 0) > 0): ?>
                  <span class="td-sub">+<?php echo (int)$p['extra_photo_count']; ?> gallery</span>
                <?php endif; ?>
              </td>
              <td>
                <strong><?php echo h($p['product_name']); ?></strong>
                <span class="td-sub">
                  <?php echo h($p['brand'] ?? '-'); ?> &middot; <?php echo h($p['category'] ?? 'Uncategorized'); ?>
                  <?php if (!empty($p['subcategory'])): ?> &rsaquo; <?php echo h($p['subcategory']); ?><?php endif; ?>
                  &middot; <?php echo h($p['scale'] ?? '1:64'); ?>
                  <?php if ($p['is_featured']): ?> &middot; <strong style="color:var(--red);">Featured</strong><?php endif; ?>
                </span>
              </td>
              <td>&#8377;<?php echo number_format((float)$p['price'], 2); ?></td>
              <td><?php echo (int)$p['stock']; ?></td>
              <td>
                <span class="a-badge <?php echo $p['status'] === 'active' ? 'a-badge-ok' : 'a-badge-dark'; ?>">
                  <?php echo h(ucfirst($p['status'])); ?>
                </span>
              </td>
              <td>
                <div class="row-actions">
                  <a class="btn btn-outline btn-xs" href="products.php?edit=<?php echo (int)$p['product_id']; ?>">Edit</a>
                  <form method="POST" action="products.php">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="product_id" value="<?php echo (int)$p['product_id']; ?>">
                    <input type="hidden" name="action" value="toggle_status">
                    <button type="submit" class="btn btn-outline btn-xs">
                      <?php echo $p['status'] === 'active' ? 'Hide' : 'Activate'; ?>
                    </button>
                  </form>
                  <form method="POST" action="products.php" onsubmit="return confirm('Delete this product and all its photos?');">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="product_id" value="<?php echo (int)$p['product_id']; ?>">
                    <input type="hidden" name="action" value="delete_product">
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

<script>
(function() {
  const subMap = <?php echo json_encode($sub_map, JSON_UNESCAPED_UNICODE); ?>;
  const catSel = document.getElementById("prodCategory");
  const subSel = document.getElementById("prodSubcategory");
  const currentSub = <?php echo json_encode((string)($edit_product['subcategory'] ?? ''), JSON_UNESCAPED_UNICODE); ?>;
  function refreshSubs() {
    if (!catSel || !subSel) return;
    const list = subMap[catSel.value] || [];
    subSel.innerHTML = '<option value="">-- Sub-category --</option>';
    list.forEach(function(name) {
      const opt = document.createElement("option");
      opt.value = name;
      opt.textContent = name;
      if (name === currentSub) opt.selected = true;
      subSel.appendChild(opt);
    });
    subSel.style.display = list.length ? "" : "none";
  }
  if (catSel) {
    catSel.addEventListener("change", refreshSubs);
    refreshSubs();
  }
})();
</script>
<?php include "admin_footer.php"; ?>

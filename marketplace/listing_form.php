<?php
// marketplace/listing_form.php - Single unified page to post or edit a Sale or ISO listing (supports multiple photos).
require_once "../auth_check.php";
require_once "market_helpers.php";

ensure_market_images_table($conn);

$user_id    = (int)$_SESSION['user_id'];
$is_admin   = (($_SESSION['role'] ?? 'user') === 'admin');
$listing_id = (int)($_GET['id'] ?? $_POST['listing_id'] ?? 0);
$editing    = $listing_id > 0;

$conditions = ['mint' => 'Mint', 'good' => 'Good', 'fair' => 'Fair', 'poor' => 'Poor'];
$packagings = ['carded' => 'Carded', 'boxed' => 'Boxed', 'loose' => 'Loose'];

$form = [
    'listing_type'   => 'sale',
    'title'          => "",
    'brand'          => "Hot Wheels",
    'scale'          => "1:64",
    'color'          => "",
    'item_condition' => "mint",
    'packaging'      => "carded",
    'price'          => "",
    'city'           => "",
    'contact_info'   => "",
    'description'    => "",
    'image_path'     => null,
];
$gallery = [];
$errors = [];

if ($editing) {
    $stmt = $conn->prepare("SELECT * FROM market_listings WHERE listing_id = ?");
    $stmt->bind_param("i", $listing_id);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$existing || ((int)$existing['user_id'] !== $user_id && !$is_admin)) {
        header("Location: index.php");
        exit;
    }
    foreach ($form as $k => $v) {
        if (array_key_exists($k, $existing) && $existing[$k] !== null) {
            $form[$k] = $existing[$k];
        }
    }

    $gStmt = $conn->prepare("SELECT image_id, image_path, sort_order FROM market_listing_images WHERE listing_id = ? ORDER BY sort_order ASC, image_id ASC");
    $gStmt->bind_param("i", $listing_id);
    $gStmt->execute();
    $gallery = $gStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $gStmt->close();
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Your session expired. Please try again.";
    } elseif (($_POST['action'] ?? '') === 'delete_gallery_image' && $editing) {
        $image_id = (int)($_POST['image_id'] ?? 0);
        if ($image_id > 0) {
            $gStmt = $conn->prepare("SELECT image_path FROM market_listing_images WHERE image_id = ? AND listing_id = ?");
            $gStmt->bind_param("ii", $image_id, $listing_id);
            $gStmt->execute();
            $gRow = $gStmt->get_result()->fetch_assoc();
            $gStmt->close();

            if ($gRow) {
                $del = $conn->prepare("DELETE FROM market_listing_images WHERE image_id = ? AND listing_id = ?");
                $del->bind_param("ii", $image_id, $listing_id);
                $del->execute();
                $del->close();

                if (($form['image_path'] ?? '') === $gRow['image_path']) {
                    $nextStmt = $conn->prepare("SELECT image_path FROM market_listing_images WHERE listing_id = ? ORDER BY sort_order ASC, image_id ASC LIMIT 1");
                    $nextStmt->bind_param("i", $listing_id);
                    $nextStmt->execute();
                    $nextRow = $nextStmt->get_result()->fetch_assoc();
                    $nextStmt->close();
                    $newMain = $nextRow['image_path'] ?? null;
                    $upd = $conn->prepare("UPDATE market_listings SET image_path = ? WHERE listing_id = ?");
                    $upd->bind_param("si", $newMain, $listing_id);
                    $upd->execute();
                    $upd->close();
                }
                delete_market_image($gRow['image_path']);
            }
        }
        header("Location: listing_form.php?id=" . $listing_id . "&img_deleted=1");
        exit;
    } else {
        $form['listing_type']   = ($_POST['listing_type'] ?? 'sale') === 'iso' ? 'iso' : 'sale';
        $form['title']          = trim($_POST['title'] ?? "");
        $form['brand']          = trim($_POST['brand'] ?? "");
        $form['scale']          = trim($_POST['scale'] ?? "");
        $form['color']          = trim($_POST['color'] ?? "");
        $form['item_condition'] = $_POST['item_condition'] ?? "mint";
        $form['packaging']      = $_POST['packaging'] ?? "carded";
        $form['price']          = trim($_POST['price'] ?? "");
        $form['city']           = trim($_POST['city'] ?? "");
        $form['contact_info']   = trim($_POST['contact_info'] ?? "");
        $form['description']    = trim($_POST['description'] ?? "");

        if ($form['title'] === "" || strlen($form['title']) > 150) {
            $errors[] = "Please enter the car title (max 150 characters).";
        }
        if ($form['brand'] === "" || strlen($form['brand']) > 80) {
            $errors[] = "Please enter the brand (max 80 characters).";
        }
        if ($form['scale'] === "" || strlen($form['scale']) > 10) {
            $errors[] = "Please enter the scale, e.g. 1:64.";
        }
        if (strlen($form['color']) > 40) {
            $errors[] = "Colour can be at most 40 characters.";
        }
        if (!isset($conditions[$form['item_condition']])) {
            $errors[] = "Please choose a condition.";
        }
        if (!isset($packagings[$form['packaging']])) {
            $errors[] = "Please choose packaging.";
        }
        if ($form['city'] === "" || strlen($form['city']) > 100) {
            $errors[] = "Please enter your city/location (max 100 characters).";
        }
        if (strlen($form['contact_info']) > 120) {
            $errors[] = "Contact info can be at most 120 characters.";
        }
        if (strlen($form['description']) > 1000) {
            $errors[] = "Description can be at most 1000 characters.";
        }

        $price_value = null;
        if ($form['price'] !== "") {
            if (!is_numeric($form['price']) || $form['price'] < 0 || $form['price'] > 99999999) {
                $errors[] = "Price must be a valid number like 499 or 1250.00.";
            } else {
                $price_value = number_format((float)$form['price'], 2, '.', '');
            }
        }

        $new_image = null;
        $extra_images = [];

        if (empty($errors) && isset($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $up_err = "";
            $new_image = save_market_image($_FILES['photo'], $up_err);
            if ($up_err !== "") {
                $errors[] = $up_err;
            }
        }

        // Multiple photos upload
        if (empty($errors) && isset($_FILES['listing_images']) && is_array($_FILES['listing_images']['name'])) {
            $count = count($_FILES['listing_images']['name']);
            for ($i = 0; $i < $count; $i++) {
                $err = $_FILES['listing_images']['error'][$i] ?? UPLOAD_ERR_NO_FILE;
                if ($err === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $singleFile = [
                    'name'     => $_FILES['listing_images']['name'][$i] ?? '',
                    'tmp_name' => $_FILES['listing_images']['tmp_name'][$i] ?? '',
                    'error'    => $err,
                    'size'     => (int)($_FILES['listing_images']['size'][$i] ?? 0),
                ];
                $up_err = "";
                $savedPath = save_market_image($singleFile, $up_err);
                if ($up_err !== "") {
                    $errors[] = $up_err;
                    break;
                }
                if ($savedPath !== null) {
                    $extra_images[] = $savedPath;
                }
            }
        }

        if (empty($errors)) {
            $image_value = $new_image !== null ? $new_image : $form['image_path'];
            if (empty($image_value) && !empty($extra_images)) {
                $image_value = $extra_images[0];
            }
            $color_value   = $form['color'] === "" ? null : $form['color'];
            $contact_value = $form['contact_info'] === "" ? null : $form['contact_info'];
            $desc_value    = $form['description'] === "" ? null : $form['description'];

            try {
                if ($editing) {
                    $stmt = $conn->prepare(
                        "UPDATE market_listings
                         SET listing_type = ?, title = ?, brand = ?, scale = ?, color = ?,
                             item_condition = ?, packaging = ?, price = ?, city = ?,
                             contact_info = ?, description = ?, image_path = ?
                         WHERE listing_id = ?"
                    );
                    $stmt->bind_param("ssssssssssssi",
                        $form['listing_type'], $form['title'], $form['brand'], $form['scale'], $color_value,
                        $form['item_condition'], $form['packaging'], $price_value, $form['city'],
                        $contact_value, $desc_value, $image_value, $listing_id);
                    $stmt->execute();
                    $stmt->close();

                    if (!empty($extra_images)) {
                        $sStmt = $conn->prepare("SELECT COALESCE(MAX(sort_order), 0) AS mx FROM market_listing_images WHERE listing_id = ?");
                        $sStmt->bind_param("i", $listing_id);
                        $sStmt->execute();
                        $sortOrder = (int)($sStmt->get_result()->fetch_assoc()['mx'] ?? 0);
                        $sStmt->close();

                        $insImg = $conn->prepare("INSERT INTO market_listing_images (listing_id, image_path, sort_order) VALUES (?, ?, ?)");
                        foreach ($extra_images as $ep) {
                            $sortOrder++;
                            $insImg->bind_param("isi", $listing_id, $ep, $sortOrder);
                            $insImg->execute();
                        }
                        $insImg->close();
                    }

                    if ($new_image !== null && !empty($form['image_path'])) {
                        delete_market_image($form['image_path']);
                    }
                    header("Location: listing_view.php?id=" . $listing_id);
                    exit;
                } else {
                    $stmt = $conn->prepare(
                        "INSERT INTO market_listings
                         (user_id, listing_type, title, brand, scale, color, item_condition, packaging, price, city, contact_info, description, image_path)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    );
                    $stmt->bind_param("issssssssssss",
                        $user_id, $form['listing_type'], $form['title'], $form['brand'], $form['scale'], $color_value,
                        $form['item_condition'], $form['packaging'], $price_value, $form['city'],
                        $contact_value, $desc_value, $image_value);
                    $stmt->execute();
                    $new_lid = (int)$stmt->insert_id;
                    $stmt->close();

                    if ($new_lid > 0 && !empty($extra_images)) {
                        $insImg = $conn->prepare("INSERT INTO market_listing_images (listing_id, image_path, sort_order) VALUES (?, ?, ?)");
                        $sortOrder = 0;
                        foreach ($extra_images as $ep) {
                            $sortOrder++;
                            $insImg->bind_param("isi", $new_lid, $ep, $sortOrder);
                            $insImg->execute();
                        }
                        $insImg->close();
                    }

                    header("Location: index.php?saved=1");
                    exit;
                }
            } catch (mysqli_sql_exception $e) {
                if ($new_image !== null) { delete_market_image($new_image); }
                foreach ($extra_images as $ep) { delete_market_image($ep); }
                $errors[] = "Could not save listing. Error: " . $e->getMessage();
            }
        }
    }
}

$page_title = ($editing ? "Edit Listing" : "Post Listing") . " - REVVY.IN";
$tab = $editing ? "" : "post";
include "market_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow"><?php echo $editing ? "UPDATE POST" : "BUY & SELL"; ?></span>
    <h2><?php echo $editing ? "EDIT <em>LISTING.</em>" : "POST A <em>LISTING.</em>"; ?></h2>
  </div>
  <p>Choose whether you are selling a diecast car or posting an In-Search-Of (ISO) request, and upload one or multiple photos below.</p>
</div>

<?php if (isset($_GET['img_deleted'])): ?>
  <div class="alert alert-success"><p>Photo removed from listing.</p></div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-error">
    <?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?>
  </div>
<?php endif; ?>

<form class="m-form" method="POST" action="listing_form.php<?php echo $editing ? '?id=' . $listing_id : ''; ?>" enctype="multipart/form-data">
  <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
  <?php if ($editing): ?><input type="hidden" name="listing_id" value="<?php echo $listing_id; ?>"><?php endif; ?>

  <div class="m-box">
    <h3>Listing type &amp; car details</h3>
    <label for="listing_type">Listing Type</label>
    <select id="listing_type" name="listing_type">
      <option value="sale" <?php echo $form['listing_type'] === 'sale' ? 'selected' : ''; ?>>For Sale (I am selling this car)</option>
      <option value="iso"  <?php echo $form['listing_type'] === 'iso'  ? 'selected' : ''; ?>>ISO — In Search Of (I want to buy this car)</option>
    </select>

    <label for="title">Car Title *</label>
    <input type="text" id="title" name="title" maxlength="150" value="<?php echo h($form['title']); ?>" placeholder="e.g. Hot Wheels Nissan Skyline GT-R R34" required>

    <div class="m-row">
      <div>
        <label for="brand">Brand *</label>
        <input type="text" id="brand" name="brand" maxlength="80" value="<?php echo h($form['brand']); ?>" required>
      </div>
      <div>
        <label for="scale">Scale *</label>
        <input type="text" id="scale" name="scale" maxlength="10" value="<?php echo h($form['scale']); ?>" required>
      </div>
      <div>
        <label for="color">Colour</label>
        <input type="text" id="color" name="color" maxlength="40" value="<?php echo h($form['color']); ?>">
      </div>
    </div>

    <div class="m-row">
      <div>
        <label for="item_condition">Condition</label>
        <select id="item_condition" name="item_condition">
          <?php foreach ($conditions as $val => $lbl): ?>
            <option value="<?php echo h($val); ?>" <?php echo $form['item_condition'] === $val ? 'selected' : ''; ?>><?php echo h($lbl); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="packaging">Packaging</label>
        <select id="packaging" name="packaging">
          <?php foreach ($packagings as $val => $lbl): ?>
            <option value="<?php echo h($val); ?>" <?php echo $form['packaging'] === $val ? 'selected' : ''; ?>><?php echo h($lbl); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="price">Price / Budget (&#8377;)</label>
        <input type="text" id="price" name="price" value="<?php echo h($form['price']); ?>" placeholder="Leave blank for open offers">
      </div>
    </div>
  </div>

  <div class="m-box">
    <h3>Location, contact &amp; photos</h3>
    <div class="m-row">
      <div>
        <label for="city">City / State *</label>
        <input type="text" id="city" name="city" maxlength="100" value="<?php echo h($form['city']); ?>" placeholder="e.g. Kozhikode, Kerala" required>
      </div>
      <div>
        <label for="contact_info">Direct Contact (optional)</label>
        <input type="text" id="contact_info" name="contact_info" maxlength="120" value="<?php echo h($form['contact_info']); ?>" placeholder="WhatsApp / Instagram handle">
      </div>
    </div>

    <label for="photo">Main Photo (optional if uploading multiple below — JPG, PNG or WEBP, max 3 MB each)</label>
    <?php if ($form['image_path']): ?>
      <img class="current-photo" src="../<?php echo h($form['image_path']); ?>" alt="Current listing photo">
      <p class="m-hint">Choose a new file only if you want to replace the main photo.</p>
    <?php endif; ?>
    <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">

    <label for="listing_images" style="margin-top:14px;">Multiple Photos / Gallery (select 1 or more angles or combo cars)</label>
    <input type="file" id="listing_images" name="listing_images[]" accept="image/jpeg,image/png,image/webp" multiple>
    <p class="m-hint">You can select multiple photos at once. The first photo becomes the cover automatically if no main photo is set.</p>

    <label for="description">Notes (shipping, card condition, trade options)</label>
    <textarea id="description" name="description" rows="4" maxlength="1000"><?php echo h($form['description']); ?></textarea>
  </div>

  <div class="m-form-actions">
    <button type="submit" class="btn btn-primary"><?php echo $editing ? "Save changes" : "Publish listing"; ?></button>
    <a class="btn btn-outline" href="index.php">Cancel</a>
  </div>
</form>

<?php if ($editing && !empty($gallery)): ?>
  <div class="m-box" style="max-width:780px;margin:20px auto 0;">
    <h3>Uploaded Gallery Photos (<?php echo count($gallery); ?>)</h3>
    <div style="display:flex;flex-wrap:wrap;gap:12px;">
      <?php foreach ($gallery as $gi): ?>
        <div style="border:1px solid #ddd;border-radius:8px;padding:8px;background:#fafafa;display:flex;flex-direction:column;align-items:center;gap:6px;width:128px;">
          <img src="../<?php echo h($gi['image_path']); ?>" alt="" style="width:108px;height:82px;object-fit:contain;background:#fff;border-radius:4px;">
          <form method="POST" action="listing_form.php?id=<?php echo $listing_id; ?>" style="margin:0;" onsubmit="return confirm('Delete this photo?');">
            <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
            <input type="hidden" name="listing_id" value="<?php echo $listing_id; ?>">
            <input type="hidden" name="action" value="delete_gallery_image">
            <input type="hidden" name="image_id" value="<?php echo (int)$gi['image_id']; ?>">
            <button type="submit" class="btn btn-outline btn-xs btn-danger">Delete</button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

<?php include "market_footer.php"; ?>

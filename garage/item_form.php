<?php
// garage/item_form.php - ONE page for both "Add a car" and "Edit a car".
//   item_form.php            -> add
//   item_form.php?id=5       -> edit car number 5 (only if it belongs to you)
//   item_form.php?series_model_id=12 -> add, with the series car already chosen
require_once "../auth_check.php";
require_once "garage_helpers.php";

$user_id = (int)$_SESSION['user_id'];
$item_id = (int)($_GET['id'] ?? $_POST['item_id'] ?? 0);
$editing = $item_id > 0;

$conditions = ['mint' => 'Mint', 'good' => 'Good', 'fair' => 'Fair', 'poor' => 'Poor'];
$packagings = ['carded' => 'Carded', 'boxed' => 'Boxed', 'loose' => 'Loose'];
$rarities   = ['common' => 'Common', 'treasure_hunt' => 'Treasure Hunt',
               'super_treasure_hunt' => 'Super Treasure Hunt', 'limited' => 'Limited edition'];

// Starting values for an empty form
$form = [
    'model_name' => "", 'brand' => "Hot Wheels", 'scale' => "1:64", 'color' => "",
    'item_condition' => "good", 'packaging' => "carded", 'rarity' => "common",
    'purchase_price' => "", 'estimated_value_min' => "", 'estimated_value_max' => "", 'purchase_date' => "", 'notes' => "", 
    'series_model_id' => 0, 'is_favorite' => 0, 'image_path' => null,
];
$selected_series_id = 0;
$errors = [];

// Where the car comes from. Other modules can link here with ?source=shop / market / ai
$allowed_sources = ['manual', 'shop', 'market', 'ai'];
$source = $_POST['source'] ?? $_GET['source'] ?? 'manual';
if (!in_array($source, $allowed_sources, true)) { $source = 'manual'; }

// ---------- When editing, load the car from the database ----------
if ($editing) {
    $stmt = $conn->prepare("SELECT * FROM garage_items WHERE item_id = ? AND user_id = ?");
    $stmt->bind_param("ii", $item_id, $user_id);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$existing) {
        header("Location: index.php");
        exit;
    }
    foreach ($form as $key => $value) {
        if (array_key_exists($key, $existing) && $existing[$key] !== null) {
            $form[$key] = $existing[$key];
        }
    }
}

// ---------- Add page opened by another module (Shop / Buy & Sell / REVVY AI) ----------
// Example link: garage/item_form.php?source=ai&model_name=Nissan+Skyline&brand=Hot+Wheels&color=Blue
if (!$editing && $_SERVER["REQUEST_METHOD"] !== "POST") {
    foreach (['model_name' => 150, 'brand' => 80, 'scale' => 10, 'color' => 40] as $field => $max) {
        if (isset($_GET[$field]) && is_string($_GET[$field])) {
            $form[$field] = substr(trim($_GET[$field]), 0, $max);
        }
    }
}

// ---------- Add page opened from the missing-cars list ----------
if (!$editing && $_SERVER["REQUEST_METHOD"] !== "POST" && isset($_GET['series_model_id'])) {
    $sm_id = (int)$_GET['series_model_id'];
    $stmt = $conn->prepare("SELECT sm.series_model_id, sm.model_name, gs.brand
                            FROM garage_series_models sm
                            JOIN garage_series gs ON gs.series_id = sm.series_id
                            WHERE sm.series_model_id = ?");
    $stmt->bind_param("i", $sm_id);
    $stmt->execute();
    $pre = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($pre) {
        $form['series_model_id'] = (int)$pre['series_model_id'];
        $form['model_name'] = $pre['model_name'];
        $form['brand'] = $pre['brand'];
    }
}

// ---------- Form submitted ----------
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Your session expired. Please try again.";
    }

    $form['model_name'] = trim($_POST['model_name'] ?? "");
    $form['brand']      = trim($_POST['brand'] ?? "");
    $form['scale']      = trim($_POST['scale'] ?? "");
    $form['color']      = trim($_POST['color'] ?? "");
    $form['item_condition'] = $_POST['item_condition'] ?? "";
    $form['packaging']  = $_POST['packaging'] ?? "";
    $form['rarity']     = $_POST['rarity'] ?? "";
    $form['purchase_price'] = trim($_POST['purchase_price'] ?? "");
    $form['estimated_value_min'] = trim($_POST['estimated_value_min'] ?? "");
    $form['estimated_value_max'] = trim($_POST['estimated_value_max'] ?? "");
    $form['purchase_date']  = trim($_POST['purchase_date'] ?? "");
    $form['notes']      = trim($_POST['notes'] ?? "");
    $form['series_model_id'] = (int)($_POST['series_model_id'] ?? 0);
    $form['is_favorite'] = isset($_POST['is_favorite']) ? 1 : 0;
    $selected_series_id = (int)($_POST['series_id'] ?? 0);

    if ($form['model_name'] === "" || strlen($form['model_name']) > 150) {
        $errors[] = "Please enter the car name (max 150 characters).";
    }
    if ($form['brand'] === "" || strlen($form['brand']) > 80) {
        $errors[] = "Please enter the brand (max 80 characters).";
    }
    if ($form['scale'] === "" || strlen($form['scale']) > 10) {
        $errors[] = "Please enter the scale, for example 1:64.";
    }
    if (strlen($form['color']) > 40) {
        $errors[] = "Colour can be at most 40 characters.";
    }
    if (!isset($conditions[$form['item_condition']])) {
        $errors[] = "Please choose a condition.";
    }
    if (!isset($packagings[$form['packaging']])) {
        $errors[] = "Please choose the packaging.";
    }
    if (!isset($rarities[$form['rarity']])) {
        $errors[] = "Please choose the rarity.";
    }

    $price_value = null;
    if ($form['purchase_price'] !== "") {
        if (!is_numeric($form['purchase_price']) || $form['purchase_price'] < 0 || $form['purchase_price'] > 99999999) {
            $errors[] = "Price must be a number like 199 or 349.50.";
        } else {
            $price_value = (float)$form['purchase_price'];
        }
    }

    $est_min_value = null;
    if ($form['estimated_value_min'] !== "") {
        if (!is_numeric($form['estimated_value_min']) || (float)$form['estimated_value_min'] < 0) {
            $errors[] = "Estimated min value must be a valid number.";
        } else {
            $est_min_value = (float)$form['estimated_value_min'];
        }
    }
    $est_max_value = null;
    if ($form['estimated_value_max'] !== "") {
        if (!is_numeric($form['estimated_value_max']) || (float)$form['estimated_value_max'] < 0) {
            $errors[] = "Estimated max value must be a valid number.";
        } else {
            $est_max_value = (float)$form['estimated_value_max'];
        }
    }

    $date_value = null;
    if ($form['purchase_date'] !== "") {
        $d = DateTime::createFromFormat("Y-m-d", $form['purchase_date']);
        if (!$d || $d->format("Y-m-d") !== $form['purchase_date']) {
            $errors[] = "Please choose a valid purchase date.";
        } else {
            $date_value = $form['purchase_date'];
        }
    }
    if (strlen($form['notes']) > 1000) {
        $errors[] = "Notes can be at most 1000 characters.";
    }

    // the chosen series car must really exist
    $series_model_value = null;
    if ($form['series_model_id'] > 0) {
        $stmt = $conn->prepare("SELECT series_model_id FROM garage_series_models WHERE series_model_id = ?");
        $stmt->bind_param("i", $form['series_model_id']);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows === 1) {
            $series_model_value = $form['series_model_id'];
        } else {
            $errors[] = "The series car you chose does not exist.";
        }
        $stmt->close();
    }

    // photo
    $new_image = null;
    if (empty($errors)) {
        $upload_error = "";
        $new_image = save_garage_image($_FILES['photo'] ?? null, $upload_error);
        if ($upload_error !== "") {
            $errors[] = $upload_error;
        }
    }

    if (empty($errors)) {
        $image_value = $new_image !== null ? $new_image : $form['image_path'];
        try {
            if ($editing) {
                $stmt = $conn->prepare(
                    "UPDATE garage_items SET series_model_id = ?, model_name = ?, brand = ?, scale = ?, color = ?,
                            item_condition = ?, packaging = ?, rarity = ?, purchase_price = ?,
                            estimated_value_min = ?, estimated_value_max = ?, purchase_date = ?,
                            notes = ?, image_path = ?, is_favorite = ?
                     WHERE item_id = ? AND user_id = ?"
                );
                $color_value = $form['color'] === "" ? null : $form['color'];
                $notes_value = $form['notes'] === "" ? null : $form['notes'];
                $stmt->bind_param("isssssssdddsssiii",
                    $series_model_value, $form['model_name'], $form['brand'], $form['scale'], $color_value,
                    $form['item_condition'], $form['packaging'], $form['rarity'], $price_value,
                    $est_min_value, $est_max_value, $date_value,
                    $notes_value, $image_value, $form['is_favorite'], $item_id, $user_id);
                $stmt->execute();
                $stmt->close();
                if ($new_image !== null) {
                    delete_garage_image($form['image_path']);   // remove the old photo file
                }
            } else {
                $stmt = $conn->prepare(
                    "INSERT INTO garage_items (user_id, series_model_id, model_name, brand, scale, color,
                            item_condition, packaging, rarity, purchase_price, estimated_value_min, estimated_value_max,
                            purchase_date, notes, image_path, is_favorite, source)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $color_value = $form['color'] === "" ? null : $form['color'];
                $notes_value = $form['notes'] === "" ? null : $form['notes'];
                $stmt->bind_param("iisssssssdddsssis",
                    $user_id, $series_model_value, $form['model_name'], $form['brand'], $form['scale'], $color_value,
                    $form['item_condition'], $form['packaging'], $form['rarity'], $price_value,
                    $est_min_value, $est_max_value, $date_value,
                    $notes_value, $image_value, $form['is_favorite'], $source);
                $stmt->execute();
                $stmt->close();
            }
            header("Location: index.php?saved=1");
            exit;
        } catch (mysqli_sql_exception $e) {
            if ($new_image !== null) { delete_garage_image($new_image); }
            $errors[] = "Could not save the car. Error: " . $e->getMessage();
        }
    }
}

// ---------- Data for the "Series" drop-downs ----------
$series_list = [];
$res = $conn->query("SELECT series_id, series_name, brand, series_year FROM garage_series ORDER BY series_name");
while ($row = $res->fetch_assoc()) { $series_list[] = $row; }

$models_by_series = [];
$res = $conn->query("SELECT series_model_id, series_id, model_number, model_name
                     FROM garage_series_models ORDER BY series_id, model_number");
while ($row = $res->fetch_assoc()) {
    $models_by_series[$row['series_id']][] = [
        'id'    => (int)$row['series_model_id'],
        'name'  => $row['model_name'],
        'label' => "#" . $row['model_number'] . " " . $row['model_name'],
    ];
}

// work out which series is selected (when editing, or coming from the missing list)
if ($selected_series_id === 0 && $form['series_model_id'] > 0) {
    $stmt = $conn->prepare("SELECT series_id FROM garage_series_models WHERE series_model_id = ?");
    $stmt->bind_param("i", $form['series_model_id']);
    $stmt->execute();
    $found = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($found) { $selected_series_id = (int)$found['series_id']; }
}

$page_title = ($editing ? "Edit Car" : "Add a Car") . " - REVVY.IN";
$tab = $editing ? "" : "add";
include "garage_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow"><?php echo $editing ? "EDIT CAR" : "NEW CAR"; ?></span>
    <h2><?php echo $editing ? "EDIT YOUR <em>CAR.</em>" : "ADD TO YOUR <em>GARAGE.</em>"; ?></h2>
  </div>
  <p>Fill in what you know. Only the name, brand and scale are required.</p>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-error">
    <?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?>
  </div>
<?php endif; ?>

<form class="g-form" method="POST" action="item_form.php<?php echo $editing ? '?id=' . $item_id : ''; ?>" enctype="multipart/form-data">
  <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
  <input type="hidden" name="source" value="<?php echo h($source); ?>">
  <?php if ($editing): ?><input type="hidden" name="item_id" value="<?php echo $item_id; ?>"><?php endif; ?>

  <div class="g-box">
    <h3>Link to a series (optional)</h3>
    <p class="hint">Linking a car to a series lets the Series Tracker tell you which cars you are still missing.
       Series not listed? <a href="series_add.php">Create a series</a>.</p>
    <div class="g-row">
      <div>
        <label for="series_id">Series</label>
        <select id="series_id" name="series_id">
          <option value="">- none -</option>
          <?php foreach ($series_list as $s): ?>
            <option value="<?php echo (int)$s['series_id']; ?>" <?php echo ((int)$s['series_id'] === $selected_series_id) ? 'selected' : ''; ?>>
              <?php echo h($s['series_name'] . " (" . $s['brand'] . ($s['series_year'] ? ", " . $s['series_year'] : "") . ")"); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="series_model_id">Which car in the series?</label>
        <select id="series_model_id" name="series_model_id" disabled>
          <option value="">- not linked -</option>
        </select>
      </div>
    </div>
  </div>

  <div class="g-box">
    <h3>Car details</h3>
    <label for="model_name">Car name *</label>
    <input type="text" id="model_name" name="model_name" maxlength="150" value="<?php echo h($form['model_name']); ?>" required>

    <div class="g-row">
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

    <div class="g-row">
      <div>
        <label for="item_condition">Condition</label>
        <select id="item_condition" name="item_condition">
          <?php foreach ($conditions as $val => $label): ?>
            <option value="<?php echo h($val); ?>" <?php echo $form['item_condition'] === $val ? 'selected' : ''; ?>><?php echo h($label); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="packaging">Packaging</label>
        <select id="packaging" name="packaging">
          <?php foreach ($packagings as $val => $label): ?>
            <option value="<?php echo h($val); ?>" <?php echo $form['packaging'] === $val ? 'selected' : ''; ?>><?php echo h($label); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="rarity">Rarity</label>
        <select id="rarity" name="rarity">
          <?php foreach ($rarities as $val => $label): ?>
            <option value="<?php echo h($val); ?>" <?php echo $form['rarity'] === $val ? 'selected' : ''; ?>><?php echo h($label); ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </div>

  <div class="g-box">
    <h3>Purchase and photo</h3>
    <div class="g-row">
      <div>
        <label for="purchase_price">Price paid (&#8377;)</label>
        <input type="text" id="purchase_price" name="purchase_price" value="<?php echo h($form['purchase_price']); ?>" placeholder="e.g. 349.50">
      </div>
      <div>
        <label for="purchase_date">Purchase date</label>
        <input type="date" id="purchase_date" name="purchase_date" value="<?php echo h($form['purchase_date']); ?>">
      </div>
    </div>

    <div class="g-row">
      <div>
        <label for="estimated_value_min">Est. Market Value Min (&#8377;, indicative)</label>
        <input type="text" id="estimated_value_min" name="estimated_value_min" value="<?php echo h($form['estimated_value_min']); ?>" placeholder="e.g. 500">
      </div>
      <div>
        <label for="estimated_value_max">Est. Market Value Max (&#8377;, indicative)</label>
        <input type="text" id="estimated_value_max" name="estimated_value_max" value="<?php echo h($form['estimated_value_max']); ?>" placeholder="e.g. 850">
      </div>
    </div>

    <label for="photo">Photo (JPG, PNG or WEBP, max 3 MB)</label>
    <?php if ($form['image_path']): ?>
      <img class="current-photo" src="../<?php echo h($form['image_path']); ?>" alt="Current photo">
      <p class="hint">Choose a new file only if you want to replace this photo.</p>
    <?php endif; ?>
    <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
    <div style="margin:8px 0 14px;display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
      <button type="button" class="btn btn-outline" id="aiIdentifyBtn" style="padding:8px 14px;font-size:11px;">Identify &amp; Auto-Fill with REVVY AI</button>
      <span id="aiIdentifyStatus" class="hint" style="margin:0;"></span>
    </div>

    <label for="notes">Notes</label>
    <textarea id="notes" name="notes" rows="3" maxlength="1000"><?php echo h($form['notes']); ?></textarea>

    <label class="check"><input type="checkbox" name="is_favorite" value="1" <?php echo $form['is_favorite'] ? 'checked' : ''; ?>> Mark as favourite &#9733;</label>
  </div>

  <div class="g-actions">
    <button type="submit" class="btn btn-primary"><?php echo $editing ? "Save changes" : "Add to garage"; ?></button>
    <a class="btn btn-outline" href="index.php">Cancel</a>
  </div>
</form>

<script>
  // Fills the second drop-down with the cars of the chosen series.
  const seriesData = <?php echo json_encode($models_by_series, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  let currentModel = "<?php echo (int)$form['series_model_id']; ?>";
  const seriesSelect = document.getElementById('series_id');
  const modelSelect  = document.getElementById('series_model_id');
  const nameInput    = document.getElementById('model_name');

  function fillModels() {
    const list = seriesData[seriesSelect.value] || [];
    modelSelect.innerHTML = '';
    const none = document.createElement('option');
    none.value = '';
    none.textContent = '- not linked -';
    modelSelect.appendChild(none);
    list.forEach(function (m) {
      const o = document.createElement('option');
      o.value = m.id;
      o.textContent = m.label;
      if (String(m.id) === currentModel) { o.selected = true; }
      modelSelect.appendChild(o);
    });
    modelSelect.disabled = list.length === 0;
  }

  seriesSelect.addEventListener('change', function () { currentModel = ""; fillModels(); });
  modelSelect.addEventListener('change', function () {
    currentModel = modelSelect.value;
    const list = seriesData[seriesSelect.value] || [];
    const m = list.find(function (x) { return String(x.id) === modelSelect.value; });
    if (m && nameInput.value.trim() === '') { nameInput.value = m.name; }
  });
  fillModels();

  // AI-assisted photo identification & auto-fill
  const aiBtn = document.getElementById('aiIdentifyBtn');
  const aiStatus = document.getElementById('aiIdentifyStatus');
  const photoInput = document.getElementById('photo');
  if (aiBtn && photoInput) {
    aiBtn.addEventListener('click', async function () {
      if (!photoInput.files || !photoInput.files[0]) {
        aiStatus.textContent = 'Select a photo first, then click Identify.';
        return;
      }
      aiBtn.disabled = true;
      aiStatus.textContent = 'Analyzing photo with REVVY AI...';
      try {
        const fd = new FormData();
        fd.append('photo', photoInput.files[0]);
        const res = await fetch('ai_identify.php', { method: 'POST', body: fd });
        const json = await res.json();
        if (!res.ok || !json.ok || !json.data) {
          aiStatus.textContent = json.error || 'Could not identify photo.';
          return;
        }
        const d = json.data;
        if (d.model_name) document.getElementById('model_name').value = d.model_name;
        if (d.brand) document.getElementById('brand').value = d.brand;
        if (d.scale) document.getElementById('scale').value = d.scale;
        if (d.color) document.getElementById('color').value = d.color;
        if (d.packaging && document.getElementById('packaging')) document.getElementById('packaging').value = d.packaging;
        if (d.item_condition && document.getElementById('item_condition')) document.getElementById('item_condition').value = d.item_condition;
        if (d.rarity && document.getElementById('rarity')) document.getElementById('rarity').value = d.rarity;
        if (d.est_min_inr != null) document.getElementById('estimated_value_min').value = d.est_min_inr;
        if (d.est_max_inr != null) document.getElementById('estimated_value_max').value = d.est_max_inr;
        if (d.notes && document.getElementById('notes').value.trim() === '') {
          document.getElementById('notes').value = d.notes + ' (AI estimate)';
        }
        aiStatus.textContent = 'Auto-filled! Please verify details before saving.';
      } catch (err) {
        aiStatus.textContent = 'Network error calling AI identification.';
      } finally {
        aiBtn.disabled = false;
      }
    });
  }
</script>

<?php include "garage_footer.php"; ?>

<?php
// choice/poll_create.php - Create a new community poll with 2 to 6 car options.
require_once "../auth_check.php";
require_once "choice_helpers.php";
if (($_SESSION['role'] ?? 'user') !== 'admin') { header("Location: index.php"); exit; }


$user_id = (int)$_SESSION['user_id'];
$errors = [];

$title = "";
$description = "";
$category = "poll";
$ends_at = "";
$option_titles = ["", "", "", ""];
$option_brands = ["Hot Wheels", "Hot Wheels", "Hot Wheels", "Hot Wheels"];
$option_scales = ["1:64", "1:64", "1:64", "1:64"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Your session expired. Please try again.";
    }

    $title       = trim($_POST['title'] ?? "");
    $description = trim($_POST['description'] ?? "");
    $category    = $_POST['category'] ?? "poll";
    $ends_at     = trim($_POST['ends_at'] ?? "");

    if ($title === "" || strlen($title) > 150) {
        $errors[] = "Please enter a poll title (max 150 characters).";
    }
    if (strlen($description) > 500) {
        $errors[] = "Description can be at most 500 characters.";
    }
    if (!in_array($category, ['poll', 'battle', 'restock'], true)) {
        $errors[] = "Please choose a valid category.";
    }

    $ends_value = null;
    if ($ends_at !== "") {
        $d = DateTime::createFromFormat("Y-m-d", $ends_at);
        if (!$d || $d->format("Y-m-d") !== $ends_at) {
            $errors[] = "Please enter a valid end date.";
        } else {
            $ends_value = $ends_at;
        }
    }

    $raw_titles = $_POST['option_title'] ?? [];
    $raw_brands = $_POST['option_brand'] ?? [];
    $raw_scales = $_POST['option_scale'] ?? [];

    $options = [];
    for ($i = 0; $i < 4; $i++) {
        $t = trim($raw_titles[$i] ?? "");
        $b = trim($raw_brands[$i] ?? "Hot Wheels");
        $s = trim($raw_scales[$i] ?? "1:64");
        $option_titles[$i] = $t;
        $option_brands[$i] = $b !== "" ? $b : "Hot Wheels";
        $option_scales[$i] = $s !== "" ? $s : "1:64";

        if ($t !== "") {
            if (strlen($t) > 150) {
                $errors[] = "Option #" . ($i + 1) . " name must be 150 characters or less.";
            }
            $options[] = [
                'idx'   => $i,
                'title' => $t,
                'brand' => substr($option_brands[$i], 0, 80),
                'scale' => substr($option_scales[$i], 0, 10),
                'image' => null,
            ];
        }
    }

    if (count($options) < 2) {
        $errors[] = "Please fill in at least 2 car options to vote on.";
    }

    // Upload option photos if provided
    $uploaded_paths = [];
    if (empty($errors) && isset($_FILES['option_photo'])) {
        foreach ($options as $k => $opt) {
            $idx = $opt['idx'];
            if (isset($_FILES['option_photo']['name'][$idx]) && $_FILES['option_photo']['error'][$idx] !== UPLOAD_ERR_NO_FILE) {
                $single = [
                    'name'     => $_FILES['option_photo']['name'][$idx],
                    'type'     => $_FILES['option_photo']['type'][$idx],
                    'tmp_name' => $_FILES['option_photo']['tmp_name'][$idx],
                    'error'    => $_FILES['option_photo']['error'][$idx],
                    'size'     => $_FILES['option_photo']['size'][$idx],
                ];
                $up_err = "";
                $path = save_choice_image($single, $up_err);
                if ($up_err !== "") {
                    $errors[] = "Option #" . ($idx + 1) . ": " . $up_err;
                    break;
                }
                if ($path) {
                    $options[$k]['image'] = $path;
                    $uploaded_paths[] = $path;
                }
            }
        }
    }

    if (empty($errors)) {
        try {
            $conn->begin_transaction();

            $desc_value = ($description === "") ? null : $description;
            $stmt = $conn->prepare(
                "INSERT INTO choice_polls (user_id, title, description, category, ends_at) VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->bind_param("issss", $user_id, $title, $desc_value, $category, $ends_value);
            $stmt->execute();
            $poll_id = $conn->insert_id;
            $stmt->close();

            $stmt = $conn->prepare(
                "INSERT INTO choice_options (poll_id, option_title, brand, scale, image_path) VALUES (?, ?, ?, ?, ?)"
            );
            foreach ($options as $opt) {
                $stmt->bind_param("issss", $poll_id, $opt['title'], $opt['brand'], $opt['scale'], $opt['image']);
                $stmt->execute();
            }
            $stmt->close();

            $conn->commit();
            header("Location: poll_view.php?id=" . $poll_id);
            exit;
        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            foreach ($uploaded_paths as $p) { delete_choice_image($p); }
            $errors[] = "Could not create poll. Error: " . $e->getMessage();
        }
    } else {
        foreach ($uploaded_paths as $p) { delete_choice_image($p); }
    }
}

$page_title = "Create Poll - REVVY.IN";
$tab = "new_poll";
include "choice_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">NEW COMMUNITY VOTE</span>
    <h2>CREATE A <em>POLL.</em></h2>
  </div>
  <p>Set up a head-to-head casting battle or community poll. Fill in at least 2 options below.</p>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-error">
    <?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?>
  </div>
<?php endif; ?>

<form class="c-form" method="POST" action="poll_create.php" enctype="multipart/form-data">
  <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">

  <div class="c-box">
    <h3>Poll details</h3>
    <label for="title">Question or Battle Title *</label>
    <input type="text" id="title" name="title" maxlength="150" value="<?php echo h($title); ?>" placeholder="e.g. Best Porsche 911 Casting?" required>

    <div class="c-row">
      <div>
        <label for="category">Category</label>
        <select id="category" name="category">
          <option value="poll"    <?php echo $category === 'poll'    ? 'selected' : ''; ?>>Community Poll</option>
          <option value="battle"  <?php echo $category === 'battle'  ? 'selected' : ''; ?>>Head-to-Head Battle</option>
          <option value="restock" <?php echo $category === 'restock' ? 'selected' : ''; ?>>Restock Vote</option>
        </select>
      </div>
      <div>
        <label for="ends_at">Closing date (optional)</label>
        <input type="date" id="ends_at" name="ends_at" value="<?php echo h($ends_at); ?>">
      </div>
    </div>

    <label for="description">Description (optional)</label>
    <textarea id="description" name="description" rows="2" maxlength="500" placeholder="Add context for voters..."><?php echo h($description); ?></textarea>
  </div>

  <div class="c-box">
    <h3>Options (fill at least 2)</h3>
    <?php for ($i = 0; $i < 4; $i++): ?>
      <div class="c-option-row">
        <label for="opt_title_<?php echo $i; ?>" style="margin-top:0;">Option #<?php echo $i + 1; ?> <?php echo $i < 2 ? '*' : '(optional)'; ?></label>
        <input type="text" id="opt_title_<?php echo $i; ?>" name="option_title[]" maxlength="150"
               value="<?php echo h($option_titles[$i]); ?>" placeholder="e.g. Porsche 911 GT3 RS" <?php echo $i < 2 ? 'required' : ''; ?>>
        <div class="c-row">
          <div>
            <label for="opt_brand_<?php echo $i; ?>">Brand</label>
            <input type="text" id="opt_brand_<?php echo $i; ?>" name="option_brand[]" maxlength="80" value="<?php echo h($option_brands[$i]); ?>">
          </div>
          <div>
            <label for="opt_scale_<?php echo $i; ?>">Scale</label>
            <input type="text" id="opt_scale_<?php echo $i; ?>" name="option_scale[]" maxlength="10" value="<?php echo h($option_scales[$i]); ?>">
          </div>
          <div>
            <label for="opt_photo_<?php echo $i; ?>">Photo (optional)</label>
            <input type="file" id="opt_photo_<?php echo $i; ?>" name="option_photo[]" accept="image/jpeg,image/png,image/webp">
          </div>
        </div>
      </div>
    <?php endfor; ?>
  </div>

  <div class="c-actions">
    <button type="submit" class="btn btn-primary">Publish poll</button>
    <a class="btn btn-outline" href="index.php">Cancel</a>
  </div>
</form>

<?php include "choice_footer.php"; ?>

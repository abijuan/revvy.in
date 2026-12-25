<?php
// garage/series_add.php - create a new series and list its cars (one name per line).
require_once "../auth_check.php";
require_once "garage_helpers.php";

$user_id = (int)$_SESSION['user_id'];
$errors = [];
$series_name = "";
$brand = "Hot Wheels";
$series_year = "";
$models_text = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Your session expired. Please try again.";
    }

    $series_name = trim($_POST['series_name'] ?? "");
    $brand       = trim($_POST['brand'] ?? "");
    $series_year = trim($_POST['series_year'] ?? "");
    $models_text = $_POST['models'] ?? "";

    if ($series_name === "" || strlen($series_name) > 120) {
        $errors[] = "Please enter the series name (max 120 characters).";
    }
    if ($brand === "" || strlen($brand) > 80) {
        $errors[] = "Please enter the brand (max 80 characters).";
    }

    $year_value = null;
    if ($series_year !== "") {
        if (!ctype_digit($series_year) || (int)$series_year < 1950 || (int)$series_year > 2100) {
            $errors[] = "Year must be between 1950 and 2100.";
        } else {
            $year_value = (int)$series_year;
        }
    }

    // one car name per line
    $models = [];
    foreach (preg_split('/\r\n|\r|\n/', $models_text) as $line) {
        $line = trim($line);
        if ($line !== "") { $models[] = $line; }
    }
    if (count($models) < 1) {
        $errors[] = "Please type at least one car name (one per line).";
    } elseif (count($models) > 300) {
        $errors[] = "A series can have at most 300 cars.";
    }
    foreach ($models as $m) {
        if (strlen($m) > 150) {
            $errors[] = "Each car name must be 150 characters or less.";
            break;
        }
    }

    // same series already there?
    if (empty($errors)) {
        $stmt = $conn->prepare("SELECT series_id FROM garage_series
                                WHERE series_name = ? AND brand = ? AND series_year <=> ?");
        $stmt->bind_param("ssi", $series_name, $brand, $year_value);
        $stmt->execute();
        $dup = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($dup) {
            $errors[] = "This series already exists. Open it in the Series Tracker instead of creating it again.";
        }
    }

    if (empty($errors)) {
        try {
            $conn->begin_transaction();

            $stmt = $conn->prepare("INSERT INTO garage_series (user_id, series_name, brand, series_year) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("issi", $user_id, $series_name, $brand, $year_value);
            $stmt->execute();
            $series_id = $conn->insert_id;
            $stmt->close();

            $stmt = $conn->prepare("INSERT INTO garage_series_models (series_id, model_number, model_name) VALUES (?, ?, ?)");
            $number = 1;
            foreach ($models as $name) {
                $stmt->bind_param("iis", $series_id, $number, $name);
                $stmt->execute();
                $number++;
            }
            $stmt->close();

            $conn->commit();
            header("Location: series_view.php?id=" . $series_id . "&created=1");
            exit;
        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            $errors[] = "Could not create the series. Error: " . $e->getMessage();
        }
    }
}

$page_title = "Create a Series - REVVY.IN";
$tab = "series";
include "garage_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">NEW SERIES</span>
    <h2>CREATE A <em>SERIES.</em></h2>
  </div>
  <p>List the cars of the series in the order of their number on the card. You only do this once; every collector can then track it.</p>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-error">
    <?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?>
  </div>
<?php endif; ?>

<form class="g-form" method="POST" action="series_add.php">
  <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">

  <div class="g-box">
    <label for="series_name">Series name *</label>
    <input type="text" id="series_name" name="series_name" maxlength="120" value="<?php echo h($series_name); ?>" placeholder="e.g. Mainline 2024" required>

    <div class="g-row">
      <div>
        <label for="brand">Brand *</label>
        <input type="text" id="brand" name="brand" maxlength="80" value="<?php echo h($brand); ?>" required>
      </div>
      <div>
        <label for="series_year">Year</label>
        <input type="text" id="series_year" name="series_year" maxlength="4" value="<?php echo h($series_year); ?>" placeholder="e.g. 2024">
      </div>
    </div>

    <label for="models">Cars in this series * (one name per line)</label>
    <textarea id="models" name="models" rows="12" placeholder="Nissan Skyline GT-R&#10;Porsche 911 GT3&#10;Custom '69 Camaro"><?php echo h($models_text); ?></textarea>
    <p class="hint">The first line becomes car #1, the second line #2, and so on.</p>
  </div>

  <div class="g-actions">
    <button type="submit" class="btn btn-primary">Create series</button>
    <a class="btn btn-outline" href="series.php">Cancel</a>
  </div>
</form>

<?php include "garage_footer.php"; ?>

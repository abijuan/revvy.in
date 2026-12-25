<?php
// choice/event_create.php - Host a new collector meetup, swap meet, expo, or showcase.
require_once "../auth_check.php";
require_once "choice_helpers.php";
if (($_SESSION['role'] ?? 'user') !== 'admin') { header("Location: events.php"); exit; }


$user_id = (int)$_SESSION['user_id'];
$errors = [];

$title = "";
$event_type = "meetup";
$location = "";
$event_date = "";
$description = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Your session expired. Please try again.";
    }

    $title       = trim($_POST['title'] ?? "");
    $event_type  = $_POST['event_type'] ?? "meetup";
    $location    = trim($_POST['location'] ?? "");
    $event_date  = trim($_POST['event_date'] ?? "");
    $description = trim($_POST['description'] ?? "");

    if ($title === "" || strlen($title) > 150) {
        $errors[] = "Please enter an event title (max 150 characters).";
    }
    if (!in_array($event_type, ['meetup', 'expo', 'swap_meet', 'showcase'], true)) {
        $errors[] = "Please choose a valid event type.";
    }
    if ($location === "" || strlen($location) > 150) {
        $errors[] = "Please enter the location or city (max 150 characters).";
    }
    $d = DateTime::createFromFormat("Y-m-d", $event_date);
    if (!$d || $d->format("Y-m-d") !== $event_date) {
        $errors[] = "Please choose a valid event date.";
    }
    if (strlen($description) > 1000) {
        $errors[] = "Description can be at most 1000 characters.";
    }

    $image_path = null;
    if (empty($errors)) {
        $up_err = "";
        $image_path = save_choice_image($_FILES['photo'] ?? null, $up_err);
        if ($up_err !== "") {
            $errors[] = $up_err;
        }
    }

    if (empty($errors)) {
        try {
            $desc_value = ($description === "") ? null : $description;
            $stmt = $conn->prepare(
                "INSERT INTO choice_events (user_id, title, event_type, location, event_date, description, image_path)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param("issssss", $user_id, $title, $event_type, $location, $event_date, $desc_value, $image_path);
            $stmt->execute();
            $event_id = $conn->insert_id;
            $stmt->close();

            header("Location: event_view.php?id=" . $event_id);
            exit;
        } catch (mysqli_sql_exception $e) {
            if ($image_path) { delete_choice_image($image_path); }
            $errors[] = "Could not create event. Error: " . $e->getMessage();
        }
    }
}

$page_title = "Host an Event - REVVY.IN";
$tab = "new_event";
include "choice_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">HOST A GATHERING</span>
    <h2>POST AN <em>EVENT.</em></h2>
  </div>
  <p>Organise a local swap meet, diecast meetup, or online showcase for the REVVY community.</p>
</div>

<?php if (!empty($errors)): ?>
  <div class="alert alert-error">
    <?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?>
  </div>
<?php endif; ?>

<form class="c-form" method="POST" action="event_create.php" enctype="multipart/form-data">
  <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">

  <div class="c-box">
    <h3>Event details</h3>
    <label for="title">Event Title *</label>
    <input type="text" id="title" name="title" maxlength="150" value="<?php echo h($title); ?>" placeholder="e.g. Sunday Diecast Swap Meet" required>

    <div class="c-row">
      <div>
        <label for="event_type">Event Type</label>
        <select id="event_type" name="event_type">
          <option value="meetup"    <?php echo $event_type === 'meetup'    ? 'selected' : ''; ?>>Meetup</option>
          <option value="swap_meet" <?php echo $event_type === 'swap_meet' ? 'selected' : ''; ?>>Swap Meet</option>
          <option value="expo"      <?php echo $event_type === 'expo'      ? 'selected' : ''; ?>>Diecast Expo</option>
          <option value="showcase"  <?php echo $event_type === 'showcase'  ? 'selected' : ''; ?>>Showcase</option>
        </select>
      </div>
      <div>
        <label for="event_date">Date *</label>
        <input type="date" id="event_date" name="event_date" value="<?php echo h($event_date); ?>" required>
      </div>
    </div>

    <label for="location">Location / City *</label>
    <input type="text" id="location" name="location" maxlength="150" value="<?php echo h($location); ?>" placeholder="e.g. Kozhikode Beach, Kerala (or Online)" required>

    <label for="photo">Cover Photo (JPG, PNG or WEBP, max 3 MB)</label>
    <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">

    <label for="description">Details &amp; Rules</label>
    <textarea id="description" name="description" rows="4" maxlength="1000" placeholder="Timings, what to bring, entry info..."><?php echo h($description); ?></textarea>
  </div>

  <div class="c-actions">
    <button type="submit" class="btn btn-primary">Publish event</button>
    <a class="btn btn-outline" href="events.php">Cancel</a>
  </div>
</form>

<?php include "choice_footer.php"; ?>

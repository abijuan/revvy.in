<?php
// choice/event_view.php - View a single event and RSVP ("I'm Going" / "Cancel RSVP").
require_once "../auth_check.php";
require_once "choice_helpers.php";

$user_id  = (int)$_SESSION['user_id'];
$is_admin = (($_SESSION['role'] ?? 'user') === 'admin');
$event_id = (int)($_GET['id'] ?? $_POST['event_id'] ?? 0);

$stmt = $conn->prepare("SELECT ce.*, u.full_name AS host_name
                        FROM choice_events ce
                        LEFT JOIN users u ON u.user_id = ce.user_id
                        WHERE ce.event_id = ?");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$ev = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$ev) {
    header("Location: events.php");
    exit;
}

$can_manage = $is_admin || ($ev['user_id'] !== null && (int)$ev['user_id'] === $user_id);
$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Your session expired. Please try again.";
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'rsvp_add') {
            $stmt = $conn->prepare("INSERT IGNORE INTO choice_event_rsvps (event_id, user_id) VALUES (?, ?)");
            $stmt->bind_param("ii", $event_id, $user_id);
            $stmt->execute();
            $stmt->close();
            header("Location: event_view.php?id=" . $event_id . "&rsvp=1");
            exit;
        }
        if ($action === 'rsvp_remove') {
            $stmt = $conn->prepare("DELETE FROM choice_event_rsvps WHERE event_id = ? AND user_id = ?");
            $stmt->bind_param("ii", $event_id, $user_id);
            $stmt->execute();
            $stmt->close();
            header("Location: event_view.php?id=" . $event_id . "&rsvp=0");
            exit;
        }
        if ($action === 'toggle_status' && $can_manage) {
            $new_status = ($ev['status'] === 'upcoming') ? 'completed' : 'upcoming';
            $stmt = $conn->prepare("UPDATE choice_events SET status = ? WHERE event_id = ?");
            $stmt->bind_param("si", $new_status, $event_id);
            $stmt->execute();
            $stmt->close();
            header("Location: event_view.php?id=" . $event_id);
            exit;
        }
    }
}

$stmt = $conn->prepare("SELECT COUNT(*) AS c FROM choice_event_rsvps WHERE event_id = ?");
$stmt->bind_param("i", $event_id);
$stmt->execute();
$rsvp_count = (int)$stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

$stmt = $conn->prepare("SELECT 1 FROM choice_event_rsvps WHERE event_id = ? AND user_id = ?");
$stmt->bind_param("ii", $event_id, $user_id);
$stmt->execute();
$is_going = $stmt->get_result()->num_rows > 0;
$stmt->close();

$type_labels = [
    'meetup'    => 'Meetup',
    'expo'      => 'Diecast Expo',
    'swap_meet' => 'Swap Meet',
    'showcase'  => 'Showcase',
];

$page_title = $ev['title'] . " - REVVY.IN";
$tab = "events";
include "choice_header.php";
?>

<?php if (isset($_GET['rsvp']) && $_GET['rsvp'] === '1'): ?>
  <div class="alert alert-success"><p>You're on the list! See you there.</p></div>
<?php elseif (isset($_GET['rsvp']) && $_GET['rsvp'] === '0'): ?>
  <div class="alert alert-success"><p>Your RSVP was cancelled.</p></div>
<?php endif; ?>

<?php if (!empty($errors)): ?>
  <div class="alert alert-error"><?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?></div>
<?php endif; ?>

<article class="event-detail">
  <?php if ($ev['image_path']): ?>
    <div class="event-detail-hero">
      <img src="../<?php echo h($ev['image_path']); ?>" alt="<?php echo h($ev['title']); ?>">
    </div>
  <?php endif; ?>
  <div class="event-detail-body">
    <div class="c-badges">
      <span class="c-badge c-badge-red"><?php echo h($type_labels[$ev['event_type']] ?? 'Event'); ?></span>
      <span class="c-badge <?php echo $ev['status'] === 'upcoming' ? 'c-badge-ok' : 'c-badge-dark'; ?>">
        <?php echo ucfirst($ev['status']); ?>
      </span>
      <?php if ($is_going): ?>
        <span class="c-badge c-badge-ok">You're Going &#10003;</span>
      <?php endif; ?>
    </div>

    <h2><?php echo h(strtoupper($ev['title'])); ?></h2>

    <div class="event-detail-meta">
      <span><strong>Date:</strong> <?php echo h(date("d M Y", strtotime($ev['event_date']))); ?></span>
      <span><strong>Location:</strong> <?php echo h($ev['location']); ?></span>
      <span><strong>Host:</strong> <?php echo $ev['host_name'] ? h($ev['host_name']) : "REVVY.IN"; ?></span>
      <span><strong>Attendees:</strong> <?php echo $rsvp_count; ?> going</span>
    </div>

    <?php if ($ev['description']): ?>
      <p class="event-detail-desc"><?php echo h($ev['description']); ?></p>
    <?php endif; ?>

    <div class="c-actions">
      <?php if ($ev['status'] === 'upcoming'): ?>
        <?php if ($is_going): ?>
          <form method="POST" action="event_view.php?id=<?php echo $event_id; ?>" style="margin:0;">
            <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
            <input type="hidden" name="event_id" value="<?php echo $event_id; ?>">
            <input type="hidden" name="action" value="rsvp_remove">
            <button type="submit" class="btn btn-outline">Cancel RSVP</button>
          </form>
        <?php else: ?>
          <form method="POST" action="event_view.php?id=<?php echo $event_id; ?>" style="margin:0;">
            <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
            <input type="hidden" name="event_id" value="<?php echo $event_id; ?>">
            <input type="hidden" name="action" value="rsvp_add">
            <button type="submit" class="btn btn-primary">I'm Going &#10003;</button>
          </form>
        <?php endif; ?>
      <?php endif; ?>

      <a class="btn btn-outline" href="events.php">&larr; All Events</a>

      <?php if ($can_manage): ?>
        <form method="POST" action="event_view.php?id=<?php echo $event_id; ?>" style="margin:0;">
          <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
          <input type="hidden" name="event_id" value="<?php echo $event_id; ?>">
          <input type="hidden" name="action" value="toggle_status">
          <button type="submit" class="btn btn-outline">
            <?php echo $ev['status'] === 'upcoming' ? 'Mark Completed' : 'Mark Upcoming'; ?>
          </button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</article>

<?php include "choice_footer.php"; ?>

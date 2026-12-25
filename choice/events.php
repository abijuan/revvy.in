<?php
// choice/events.php - Collector meetups, diecast expos, swap meets & showcases.
require_once "../auth_check.php";
require_once "choice_helpers.php";

$user_id = (int)$_SESSION['user_id'];
$q = trim($_GET['q'] ?? "");
$type = $_GET['type'] ?? "";

$sql = "SELECT ce.*, u.full_name AS host_name,
               (SELECT COUNT(*) FROM choice_event_rsvps r WHERE r.event_id = ce.event_id) AS rsvp_count,
               (SELECT COUNT(*) FROM choice_event_rsvps r2 WHERE r2.event_id = ce.event_id AND r2.user_id = ?) AS is_going
        FROM choice_events ce
        LEFT JOIN users u ON u.user_id = ce.user_id
        WHERE 1 = 1";
$types  = "i";
$params = [$user_id];

if ($q !== "") {
    $sql .= " AND (ce.title LIKE ? OR ce.location LIKE ? OR ce.description LIKE ?)";
    $like = "%" . $q . "%";
    $types .= "sss";
    array_push($params, $like, $like, $like);
}
if (in_array($type, ['meetup', 'expo', 'swap_meet', 'showcase'], true)) {
    $sql .= " AND ce.event_type = ?";
    $types .= "s";
    $params[] = $type;
} else {
    $type = "";
}
$sql .= " ORDER BY (ce.status = 'upcoming') DESC, ce.event_date ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$type_labels = [
    'meetup'    => 'Meetup',
    'expo'      => 'Diecast Expo',
    'swap_meet' => 'Swap Meet',
    'showcase'  => 'Showcase',
];

$page_title = "Events & Meetups - REVVY.IN";
$tab = "events";
include "choice_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">COLLECTOR GATHERINGS</span>
    <h2>EVENTS &amp; <em>MEETUPS.</em></h2>
  </div>
  <p>Discover local swap meets, diecast expos, and collector showcases. RSVP to save your spot or host your own event.</p>
</div>

<?php if (isset($_GET['created'])): ?>
  <div class="alert alert-success"><p>Event posted! Collectors can now RSVP.</p></div>
<?php endif; ?>

<form class="choice-filter" method="GET" action="events.php">
  <input type="text" name="q" placeholder="Search by event name or city" value="<?php echo h($q); ?>">
  <select name="type">
    <option value="">All event types</option>
    <?php foreach ($type_labels as $val => $lbl): ?>
      <option value="<?php echo h($val); ?>" <?php echo $type === $val ? 'selected' : ''; ?>><?php echo h($lbl); ?></option>
    <?php endforeach; ?>
  </select>
  <button type="submit" class="btn btn-outline">Filter</button>
  <?php if (($_SESSION['role'] ?? 'user') === 'admin'): ?><a class="btn btn-primary" href="event_create.php">+ Host an event</a><?php endif; ?>
</form>

<?php if (empty($events)): ?>
  <div class="choice-empty">
    <h3>NO EVENTS FOUND.</h3>
    <p><?php echo ($q !== "" || $type !== "") ? "No events match your search." : "No events posted yet. Host the first collector meetup!"; ?></p>
    <?php if (($_SESSION['role'] ?? 'user') === 'admin'): ?><a class="btn btn-primary" href="event_create.php">Host an event</a><?php endif; ?>
  </div>
<?php else: ?>
  <div class="event-grid">
    <?php foreach ($events as $ev): ?>
      <article class="event-card">
        <div class="event-photo">
          <?php if ($ev['image_path']): ?>
            <img src="../<?php echo h($ev['image_path']); ?>" alt="<?php echo h($ev['title']); ?>">
          <?php else: ?>
            <div class="event-no-photo">REVVY EVENT</div>
          <?php endif; ?>
          <span class="event-date-pill"><?php echo h(date("d M Y", strtotime($ev['event_date']))); ?></span>
        </div>
        <div class="event-body">
          <div class="c-badges">
            <span class="c-badge c-badge-red"><?php echo h($type_labels[$ev['event_type']] ?? 'Event'); ?></span>
            <?php if ((int)$ev['is_going'] > 0): ?>
              <span class="c-badge c-badge-ok">Going &#10003;</span>
            <?php endif; ?>
          </div>
          <h3><?php echo h($ev['title']); ?></h3>
          <p class="event-loc"><?php echo h($ev['location']); ?></p>
          <?php if ($ev['description']): ?>
            <p class="event-desc"><?php echo h(substr($ev['description'], 0, 110)) . (strlen($ev['description']) > 110 ? "..." : ""); ?></p>
          <?php endif; ?>
          <div class="event-foot">
            <span><?php echo (int)$ev['rsvp_count']; ?> going</span>
            <a class="btn btn-primary" href="event_view.php?id=<?php echo (int)$ev['event_id']; ?>">Details &amp; RSVP</a>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php include "choice_footer.php"; ?>

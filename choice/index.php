<?php
// choice/index.php - Community hub: Community Polls & Voting + Upcoming Events preview.
require_once "../auth_check.php";
require_once "choice_helpers.php";
require_once __DIR__ . "/../site_settings.php";
$site_settings = revvy_get_site_settings($conn);

$user_id = (int)$_SESSION['user_id'];
$q        = trim($_GET['q'] ?? "");
$category = $_GET['category'] ?? "";
$status   = $_GET['status'] ?? "";

$sql = "SELECT cp.*, u.full_name AS creator_name,
               (SELECT COUNT(*) FROM choice_votes cv WHERE cv.poll_id = cp.poll_id) AS vote_count,
               (SELECT COUNT(*) FROM choice_options co WHERE co.poll_id = cp.poll_id) AS option_count,
               (SELECT cv2.option_id FROM choice_votes cv2 WHERE cv2.poll_id = cp.poll_id AND cv2.user_id = ? LIMIT 1) AS my_vote
        FROM choice_polls cp
        LEFT JOIN users u ON u.user_id = cp.user_id
        WHERE 1 = 1";
$types  = "i";
$params = [$user_id];

if ($q !== "") {
    $sql .= " AND (cp.title LIKE ? OR cp.description LIKE ?)";
    $like = "%" . $q . "%";
    $types .= "ss";
    array_push($params, $like, $like);
}
if (in_array($category, ['poll', 'battle', 'restock'], true)) {
    $sql .= " AND cp.category = ?";
    $types .= "s";
    $params[] = $category;
} else {
    $category = "";
}
if (in_array($status, ['open', 'closed'], true)) {
    $sql .= " AND cp.status = ?";
    $types .= "s";
    $params[] = $status;
} else {
    $status = "";
}

$sql .= " ORDER BY (cp.status = 'open') DESC, cp.created_at DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$polls = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Stats
$open_polls = (int)$conn->query("SELECT COUNT(*) AS c FROM choice_polls WHERE status = 'open'")->fetch_assoc()['c'];
$total_votes = (int)$conn->query("SELECT COUNT(*) AS c FROM choice_votes")->fetch_assoc()['c'];
$upcoming_events = (int)$conn->query("SELECT COUNT(*) AS c FROM choice_events WHERE status = 'upcoming'")->fetch_assoc()['c'];

$stmt = $conn->prepare("SELECT COUNT(*) AS c FROM choice_votes WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$my_votes = (int)$stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

$cat_labels = ['poll' => 'Community Poll', 'battle' => 'Head-to-Head Battle', 'restock' => 'Restock Vote'];

$page_title = "Community - REVVY.IN";
$tab = "polls";
include "choice_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">COMMUNITY VOICE &amp; EVENTS</span>
    <h2>REVVY <em>COMMUNITY.</em></h2>
  </div>
  <p>Vote on the best diecast castings, shape upcoming restocks, and RSVP to collector meetups across India.</p>
</div>

<?php if (isset($_GET['created'])): ?>
  <div class="alert alert-success"><p>Your poll is live! Share it with the community.</p></div>
<?php endif; ?>

<div class="choice-stats">
  <div class="choice-stat"><b><?php echo $open_polls; ?></b><span>Open polls</span></div>
  <div class="choice-stat"><b><?php echo $total_votes; ?></b><span>Total votes cast</span></div>
  <div class="choice-stat"><b><?php echo $my_votes; ?></b><span>Your votes</span></div>
  <div class="choice-stat"><b><?php echo $upcoming_events; ?></b><span>Upcoming events</span></div>
</div>

<form class="choice-filter" method="GET" action="index.php">
  <input type="text" name="q" placeholder="Search polls or battles" value="<?php echo h($q); ?>">
  <select name="category">
    <option value="">All categories</option>
    <option value="battle"  <?php echo $category === 'battle'  ? 'selected' : ''; ?>>Head-to-Head Battle</option>
    <option value="poll"    <?php echo $category === 'poll'    ? 'selected' : ''; ?>>Community Poll</option>
    <option value="restock" <?php echo $category === 'restock' ? 'selected' : ''; ?>>Restock Vote</option>
  </select>
  <select name="status">
    <option value="">All statuses</option>
    <option value="open"   <?php echo $status === 'open'   ? 'selected' : ''; ?>>Open</option>
    <option value="closed" <?php echo $status === 'closed' ? 'selected' : ''; ?>>Closed</option>
  </select>
  <button type="submit" class="btn btn-outline">Filter</button>
  <?php if (($_SESSION['role'] ?? 'user') === 'admin'): ?><a class="btn btn-primary" href="poll_create.php">+ Create a poll</a><?php endif; ?>
</form>

<?php if (empty($polls)): ?>
  <div class="choice-empty">
    <h3>NO POLLS FOUND.</h3>
    <p><?php echo ($q !== "" || $category !== "" || $status !== "") ? "No polls match your filter." : "Start the first community vote or diecast battle!"; ?></p>
    <?php if (($_SESSION['role'] ?? 'user') === 'admin'): ?><a class="btn btn-primary" href="poll_create.php">Create a poll</a><?php endif; ?>
  </div>
<?php else: ?>
  <div class="poll-grid">
    <?php foreach ($polls as $p): ?>
      <article class="poll-card">
        <div class="c-badges">
          <span class="c-badge <?php echo $p['status'] === 'open' ? 'c-badge-ok' : 'c-badge-dark'; ?>">
            <?php echo $p['status'] === 'open' ? 'Open' : 'Closed'; ?>
          </span>
          <span class="c-badge c-badge-red"><?php echo h($cat_labels[$p['category']] ?? 'Poll'); ?></span>
          <?php if ($p['my_vote']): ?>
            <span class="c-badge">Voted &#10003;</span>
          <?php endif; ?>
        </div>
        <h3><?php echo h($p['title']); ?></h3>
        <?php if ($p['description']): ?>
          <p class="desc"><?php echo h($p['description']); ?></p>
        <?php endif; ?>
        <div class="poll-meta">
          <span><?php echo (int)$p['option_count']; ?> options &middot; <?php echo (int)$p['vote_count']; ?> vote(s)</span>
          <a class="btn btn-primary" href="poll_view.php?id=<?php echo (int)$p['poll_id']; ?>">
            <?php echo $p['my_vote'] ? 'View Results' : ($p['status'] === 'open' ? 'Vote Now' : 'View Results'); ?>
          </a>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="sub-heading">
  <h3>UPCOMING MEETUPS &amp; EVENTS</h3>
  <a class="text-link" href="events.php">View all events ↗</a>
</div>
<p class="c-hint">Check the <a href="events.php" style="color:var(--red);font-weight:700;">Events &amp; Meetups</a> tab to RSVP or host a local diecast swap meet.</p>


<section style="margin-top:34px;">
  <div class="sub-heading">
    <h3>CONNECT WITH REVVY.IN</h3>
    <?php if (($_SESSION['role'] ?? 'user') === 'admin'): ?>
      <a class="text-link" href="../admin/choice.php">Edit Links &amp; Terms ↗</a>
    <?php endif; ?>
  </div>
  <div class="poll-grid" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr));">
    <article class="poll-card">
      <div class="c-badges"><span class="c-badge c-badge-red">Social</span></div>
      <h3>Instagram</h3>
      <p class="desc">Daily diecast drops, reels &amp; collector highlights.</p>
      <div class="poll-meta">
        <span>Follow us</span>
        <a class="btn btn-primary" href="<?php echo h(revvy_safe_url($site_settings['instagram_url'])); ?>" target="_blank" rel="noopener">Instagram ↗</a>
      </div>
    </article>
    <article class="poll-card">
      <div class="c-badges"><span class="c-badge c-badge-ok">Support</span></div>
      <h3>WhatsApp Direct Chat</h3>
      <p class="desc">Direct message us about stock, orders, or inquiries.</p>
      <div class="poll-meta">
        <span>Direct chat</span>
        <a class="btn btn-primary" href="<?php echo h(revvy_safe_url($site_settings['whatsapp_direct_url'])); ?>" target="_blank" rel="noopener">WhatsApp Direct ↗</a>
      </div>
    </article>
    <article class="poll-card">
      <div class="c-badges"><span class="c-badge c-badge-dark">Group</span></div>
      <h3>WhatsApp Sales Group</h3>
      <p class="desc">Join fellow collectors for live restock alerts &amp; sales.</p>
      <div class="poll-meta">
        <span>Sales group</span>
        <a class="btn btn-primary" href="<?php echo h(revvy_safe_url($site_settings['whatsapp_group_url'])); ?>" target="_blank" rel="noopener">Join Sales Group ↗</a>
      </div>
    </article>
  </div>
</section>

<section id="terms" style="margin-top:34px;background:#fff;border:1px solid var(--line);border-radius:var(--radius);padding:24px;">
  <div class="sub-heading" style="margin-top:0;">
    <h3>TERMS &amp; POLICY</h3>
  </div>
  <div style="font-size:13.5px;line-height:1.7;color:#444;white-space:pre-line;"><?php echo h($site_settings['terms_policy']); ?></div>
</section>

<?php include "choice_footer.php"; ?>

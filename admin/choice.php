<?php
// admin/choice.php - Manage Community Polls & Events.
require_once "admin_check.php";
require_once "admin_helpers.php";
require_once __DIR__ . "/../site_settings.php";

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Session expired. Please try again.";
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'save_community_settings') {
            revvy_save_site_setting($conn, 'instagram_url', trim($_POST['instagram_url'] ?? ''));
            revvy_save_site_setting($conn, 'whatsapp_direct_url', trim($_POST['whatsapp_direct_url'] ?? ''));
            revvy_save_site_setting($conn, 'whatsapp_group_url', trim($_POST['whatsapp_group_url'] ?? ''));
            revvy_save_site_setting($conn, 'terms_policy', trim($_POST['terms_policy'] ?? ''));
            header("Location: choice.php?settings_saved=1");
            exit;
        }

        if ($action === 'toggle_poll') {
            $poll_id = (int)($_POST['poll_id'] ?? 0);
            $stmt = $conn->prepare("UPDATE choice_polls SET status = IF(status='open','closed','open') WHERE poll_id = ?");
            $stmt->bind_param("i", $poll_id);
            $stmt->execute();
            $stmt->close();
            header("Location: choice.php?updated=1");
            exit;
        }

        if ($action === 'delete_poll') {
            $poll_id = (int)($_POST['poll_id'] ?? 0);
            $stmt = $conn->prepare("SELECT image_path FROM choice_options WHERE poll_id = ?");
            $stmt->bind_param("i", $poll_id);
            $stmt->execute();
            $imgs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            $stmt = $conn->prepare("DELETE FROM choice_polls WHERE poll_id = ?");
            $stmt->bind_param("i", $poll_id);
            $stmt->execute();
            $stmt->close();

            foreach ($imgs as $im) { delete_upload_file($im['image_path']); }
            header("Location: choice.php?deleted=1");
            exit;
        }

        if ($action === 'toggle_event') {
            $event_id = (int)($_POST['event_id'] ?? 0);
            $stmt = $conn->prepare("UPDATE choice_events SET status = IF(status='upcoming','completed','upcoming') WHERE event_id = ?");
            $stmt->bind_param("i", $event_id);
            $stmt->execute();
            $stmt->close();
            header("Location: choice.php?updated=1");
            exit;
        }

        if ($action === 'update_suggestion') {
            $suggestion_id = (int)($_POST['suggestion_id'] ?? 0);
            $new_status    = $_POST['status'] ?? '';
            if ($suggestion_id > 0 && in_array($new_status, ['pending', 'approved', 'polled', 'rejected'], true)) {
                $stmt = $conn->prepare("UPDATE choice_suggestions SET status = ? WHERE suggestion_id = ?");
                $stmt->bind_param("si", $new_status, $suggestion_id);
                $stmt->execute();
                $stmt->close();
                header("Location: choice.php?updated=1");
                exit;
            }
        }

        if ($action === 'delete_suggestion') {
            $suggestion_id = (int)($_POST['suggestion_id'] ?? 0);
            if ($suggestion_id > 0) {
                $stmt = $conn->prepare("DELETE FROM choice_suggestions WHERE suggestion_id = ?");
                $stmt->bind_param("i", $suggestion_id);
                $stmt->execute();
                $stmt->close();
                header("Location: choice.php?deleted=1");
                exit;
            }
        }

        if ($action === 'save_auction') {
            $title         = trim($_POST['title'] ?? '');
            $featured_item = trim($_POST['featured_item'] ?? '');
            $description   = trim($_POST['description'] ?? '');
            $bid_raw       = trim($_POST['starting_bid'] ?? '');
            $start_at      = trim($_POST['start_at'] ?? '') ?: null;
            $end_at        = trim($_POST['end_at'] ?? '') ?: null;
            $participation = trim($_POST['participation_details'] ?? '');
            $updates_note  = trim($_POST['updates_note'] ?? '');
            $status        = $_POST['status'] ?? 'upcoming';
            $starting_bid  = ($bid_raw !== '' && is_numeric($bid_raw)) ? (float)$bid_raw : null;

            if ($title === '') {
                $errors[] = "Auction title is required.";
            } else {
                if (!in_array($status, ['upcoming', 'live', 'ended', 'cancelled'], true)) {
                    $status = 'upcoming';
                }
                $created_by = (int)$_SESSION['user_id'];
                $stmt = $conn->prepare(
                    "INSERT INTO choice_auctions (title, featured_item, description, starting_bid, start_at, end_at, participation_details, updates_note, status, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->bind_param("sssdsssssi", $title, $featured_item, $description, $starting_bid, $start_at, $end_at, $participation, $updates_note, $status, $created_by);
                $stmt->execute();
                $stmt->close();
                header("Location: choice.php?auction_saved=1");
                exit;
            }
        }

        if ($action === 'update_auction_status') {
            $auction_id = (int)($_POST['auction_id'] ?? 0);
            $status     = $_POST['status'] ?? '';
            if ($auction_id > 0 && in_array($status, ['upcoming', 'live', 'ended', 'cancelled'], true)) {
                $stmt = $conn->prepare("UPDATE choice_auctions SET status = ? WHERE auction_id = ?");
                $stmt->bind_param("si", $status, $auction_id);
                $stmt->execute();
                $stmt->close();
                header("Location: choice.php?updated=1");
                exit;
            }
        }

        if ($action === 'delete_auction') {
            $auction_id = (int)($_POST['auction_id'] ?? 0);
            if ($auction_id > 0) {
                $stmt = $conn->prepare("DELETE FROM choice_auctions WHERE auction_id = ?");
                $stmt->bind_param("i", $auction_id);
                $stmt->execute();
                $stmt->close();
                header("Location: choice.php?deleted=1");
                exit;
            }
        }

        if ($action === 'delete_event') {
            $event_id = (int)($_POST['event_id'] ?? 0);
            $stmt = $conn->prepare("SELECT image_path FROM choice_events WHERE event_id = ?");
            $stmt->bind_param("i", $event_id);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            $stmt = $conn->prepare("DELETE FROM choice_events WHERE event_id = ?");
            $stmt->bind_param("i", $event_id);
            $stmt->execute();
            $stmt->close();

            if ($row) { delete_upload_file($row['image_path']); }
            header("Location: choice.php?deleted=1");
            exit;
        }
    }
}

$polls = $conn->query(
    "SELECT cp.*, u.full_name AS creator_name,
            (SELECT COUNT(*) FROM choice_votes cv WHERE cv.poll_id = cp.poll_id) AS vote_count
     FROM choice_polls cp
     LEFT JOIN users u ON u.user_id = cp.user_id
     ORDER BY (cp.status = 'open') DESC, cp.created_at DESC"
)->fetch_all(MYSQLI_ASSOC);

$events = $conn->query(
    "SELECT ce.*, u.full_name AS host_name,
            (SELECT COUNT(*) FROM choice_event_rsvps r WHERE r.event_id = ce.event_id) AS rsvp_count
     FROM choice_events ce
     LEFT JOIN users u ON u.user_id = ce.user_id
     ORDER BY (ce.status = 'upcoming') DESC, ce.event_date ASC"
)->fetch_all(MYSQLI_ASSOC);

$suggestions = [];
try {
    $sr = $conn->query("SELECT cs.*, u.full_name AS author_name FROM choice_suggestions cs LEFT JOIN users u ON u.user_id = cs.user_id ORDER BY (cs.status = 'pending') DESC, cs.created_at DESC");
    if ($sr) { $suggestions = $sr->fetch_all(MYSQLI_ASSOC); }
} catch (Throwable $e) {}

$auctions = [];
$auction_bids_map = [];
try {
    $ar = $conn->query("SELECT ca.*, (SELECT COUNT(*) FROM choice_auction_interests cai WHERE cai.auction_id = ca.auction_id) AS interest_count FROM choice_auctions ca ORDER BY FIELD(ca.status,'live','upcoming','ended','cancelled'), ca.start_at ASC");
    if ($ar) { $auctions = $ar->fetch_all(MYSQLI_ASSOC); }

    $br = $conn->query(
        "SELECT cai.*, u.full_name AS bidder_name, u.email AS bidder_email
         FROM choice_auction_interests cai
         JOIN users u ON u.user_id = cai.user_id
         ORDER BY (cai.max_bid IS NULL) ASC, cai.max_bid DESC, cai.created_at DESC"
    );
    if ($br) {
        while ($brow = $br->fetch_assoc()) {
            $auction_bids_map[(int)$brow['auction_id']][] = $brow;
        }
    }
} catch (Throwable $e) {}

$site_settings = revvy_get_site_settings($conn);
$page_title = "Community - Admin - REVVY.IN";
$tab = "choice";
include "admin_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">COMMUNITY</span>
    <h2>POLLS &amp; <em>EVENTS.</em></h2>
  </div>
  <p>Open or close community polls, manage collector meetups, and remove unwanted entries.</p>
</div>

<?php if (isset($_GET['updated'])): ?>
  <div class="alert alert-success"><p>Status updated.</p></div>
<?php endif; ?>
<?php if (isset($_GET['deleted'])): ?>
  <div class="alert alert-success"><p>Item deleted.</p></div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-error"><?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?></div>
<?php endif; ?>

<?php if (isset($_GET['auction_saved'])): ?>
  <div class="alert alert-success"><p>New collector auction scheduled!</p></div>
<?php endif; ?>
<?php if (isset($_GET['settings_saved'])): ?>
  <div class="alert alert-success"><p>Community links and Terms &amp; Policy saved successfully!</p></div>
<?php endif; ?>

<section class="admin-panel" style="margin-bottom:24px;">
  <div class="panel-head">
    <h3>COMMUNITY LINKS &amp; TERMS &amp; POLICY</h3>
    <a href="../choice/index.php">Preview Community Page ↗</a>
  </div>
  <form method="POST" action="choice.php" style="display:grid;gap:12px;">
    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
    <input type="hidden" name="action" value="save_community_settings">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;">
      <div>
        <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">Instagram URL</label>
        <input type="url" name="instagram_url" value="<?php echo h($site_settings['instagram_url']); ?>" placeholder="https://instagram.com/revvy.in" style="width:100%;padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
      </div>
      <div>
        <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">WhatsApp Direct Chat URL</label>
        <input type="text" name="whatsapp_direct_url" value="<?php echo h($site_settings['whatsapp_direct_url']); ?>" placeholder="https://wa.me/919876543210" style="width:100%;padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
      </div>
      <div>
        <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">WhatsApp Sales Group URL</label>
        <input type="url" name="whatsapp_group_url" value="<?php echo h($site_settings['whatsapp_group_url']); ?>" placeholder="https://chat.whatsapp.com/..." style="width:100%;padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
      </div>
    </div>
    <div>
      <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">Terms &amp; Policy Description</label>
      <textarea name="terms_policy" rows="6" style="width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:8px;font-family:inherit;line-height:1.55;"><?php echo h($site_settings['terms_policy']); ?></textarea>
    </div>
    <div>
      <button type="submit" class="btn btn-primary">Save Community Settings</button>
    </div>
  </form>
</section>

<section class="admin-panel">
  <div class="panel-head">
    <h3>COMMUNITY POLLS (<?php echo count($polls); ?>)</h3>
    <a href="../choice/poll_create.php">+ Create Poll ↗</a>
  </div>
  <?php if (empty($polls)): ?>
    <p class="empty-note">No polls created yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead>
          <tr><th>Title</th><th>Category</th><th>Votes</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($polls as $p): ?>
            <tr>
              <td>
                <strong><?php echo h($p['title']); ?></strong>
                <span class="td-sub">by <?php echo $p['creator_name'] ? h($p['creator_name']) : 'REVVY'; ?></span>
              </td>
              <td><span class="a-badge"><?php echo h(ucfirst($p['category'])); ?></span></td>
              <td><?php echo (int)$p['vote_count']; ?></td>
              <td>
                <span class="a-badge <?php echo $p['status'] === 'open' ? 'a-badge-ok' : 'a-badge-dark'; ?>">
                  <?php echo h(ucfirst($p['status'])); ?>
                </span>
              </td>
              <td>
                <div class="row-actions">
                  <a class="btn btn-outline btn-xs" href="../choice/poll_view.php?id=<?php echo (int)$p['poll_id']; ?>">View</a>
                  <form method="POST" action="choice.php">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="poll_id" value="<?php echo (int)$p['poll_id']; ?>">
                    <input type="hidden" name="action" value="toggle_poll">
                    <button type="submit" class="btn btn-primary btn-xs">
                      <?php echo $p['status'] === 'open' ? 'Close' : 'Reopen'; ?>
                    </button>
                  </form>
                  <form method="POST" action="choice.php" onsubmit="return confirm('Delete this poll and all its votes?');">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="poll_id" value="<?php echo (int)$p['poll_id']; ?>">
                    <input type="hidden" name="action" value="delete_poll">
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

<section class="admin-panel">
  <div class="panel-head">
    <h3>EVENTS &amp; MEETUPS (<?php echo count($events); ?>)</h3>
    <a href="../choice/event_create.php">+ Host Event ↗</a>
  </div>
  <?php if (empty($events)): ?>
    <p class="empty-note">No events posted yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead>
          <tr><th>Event</th><th>Date &amp; City</th><th>RSVPs</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($events as $ev): ?>
            <tr>
              <td>
                <strong><?php echo h($ev['title']); ?></strong>
                <span class="td-sub"><?php echo h(ucfirst(str_replace('_', ' ', $ev['event_type']))); ?> &middot; Host: <?php echo $ev['host_name'] ? h($ev['host_name']) : 'REVVY'; ?></span>
              </td>
              <td>
                <?php echo h(date("d M Y", strtotime($ev['event_date']))); ?>
                <span class="td-sub"><?php echo h($ev['location']); ?></span>
              </td>
              <td><?php echo (int)$ev['rsvp_count']; ?> going</td>
              <td>
                <span class="a-badge <?php echo $ev['status'] === 'upcoming' ? 'a-badge-ok' : 'a-badge-dark'; ?>">
                  <?php echo h(ucfirst($ev['status'])); ?>
                </span>
              </td>
              <td>
                <div class="row-actions">
                  <a class="btn btn-outline btn-xs" href="../choice/event_view.php?id=<?php echo (int)$ev['event_id']; ?>">View</a>
                  <form method="POST" action="choice.php">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="event_id" value="<?php echo (int)$ev['event_id']; ?>">
                    <input type="hidden" name="action" value="toggle_event">
                    <button type="submit" class="btn btn-primary btn-xs">
                      <?php echo $ev['status'] === 'upcoming' ? 'Complete' : 'Reopen'; ?>
                    </button>
                  </form>
                  <form method="POST" action="choice.php" onsubmit="return confirm('Delete this event?');">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="event_id" value="<?php echo (int)$ev['event_id']; ?>">
                    <input type="hidden" name="action" value="delete_event">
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

<section class="admin-panel" style="margin-top:24px;">
  <div class="panel-head">
    <h3>USER CAR SUGGESTIONS (<?php echo count($suggestions); ?>)</h3>
    <a href="../choice/suggestions.php">Open Suggestions Page ↗</a>
  </div>
  <?php if (empty($suggestions)): ?>
    <p class="empty-note">No car suggestions submitted yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead>
          <tr><th>Car / Model</th><th>Brand &amp; Series</th><th>Suggested By</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($suggestions as $sg): ?>
            <tr>
              <td>
                <strong><?php echo h($sg['title']); ?></strong>
                <?php if ($sg['notes']): ?><span class="td-sub"><?php echo h($sg['notes']); ?></span><?php endif; ?>
              </td>
              <td><?php echo h($sg['brand'] ?: 'Any'); ?><?php if ($sg['series']): ?><span class="td-sub"><?php echo h($sg['series']); ?></span><?php endif; ?></td>
              <td><?php echo h($sg['author_name'] ?: 'Collector'); ?></td>
              <td><span class="a-badge <?php echo $sg['status'] === 'approved' ? 'a-badge-ok' : ($sg['status'] === 'polled' ? 'a-badge-red' : 'a-badge-dark'); ?>"><?php echo h(ucfirst($sg['status'])); ?></span></td>
              <td>
                <div class="row-actions">
                  <form method="POST" action="choice.php">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="action" value="update_suggestion">
                    <input type="hidden" name="suggestion_id" value="<?php echo (int)$sg['suggestion_id']; ?>">
                    <input type="hidden" name="status" value="approved">
                    <button type="submit" class="btn btn-outline btn-xs">Approve</button>
                  </form>
                  <form method="POST" action="choice.php">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="action" value="update_suggestion">
                    <input type="hidden" name="suggestion_id" value="<?php echo (int)$sg['suggestion_id']; ?>">
                    <input type="hidden" name="status" value="polled">
                    <button type="submit" class="btn btn-primary btn-xs">Mark Polled</button>
                  </form>
                  <form method="POST" action="choice.php">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="action" value="update_suggestion">
                    <input type="hidden" name="suggestion_id" value="<?php echo (int)$sg['suggestion_id']; ?>">
                    <input type="hidden" name="status" value="rejected">
                    <button type="submit" class="btn btn-outline btn-xs">Reject</button>
                  </form>
                  <form method="POST" action="choice.php" onsubmit="return confirm('Delete this suggestion?');">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="action" value="delete_suggestion">
                    <input type="hidden" name="suggestion_id" value="<?php echo (int)$sg['suggestion_id']; ?>">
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

<section class="admin-panel" style="margin-top:24px;">
  <div class="panel-head">
    <h3>COLLECTOR AUCTIONS (<?php echo count($auctions); ?>)</h3>
    <a href="../choice/auctions.php">View Auctions Page ↗</a>
  </div>
  <form method="POST" action="choice.php" style="display:grid;gap:10px;margin-bottom:20px;padding-bottom:18px;border-bottom:1px solid var(--line);">
    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
    <input type="hidden" name="action" value="save_auction">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;">
      <input type="text" name="title" required placeholder="Auction Title *" style="padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
      <input type="text" name="featured_item" placeholder="Featured Item (e.g. R34 STH)" style="padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
      <input type="number" step="1" min="0" name="starting_bid" placeholder="Starting Bid (₹)" style="padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
      <select name="status" style="padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
        <option value="upcoming">Upcoming</option>
        <option value="live">Live Now</option>
        <option value="ended">Ended</option>
      </select>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;">
      <input type="datetime-local" name="start_at" title="Start date/time" style="padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
      <input type="datetime-local" name="end_at" title="End date/time" style="padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
      <input type="text" name="participation_details" placeholder="Participation rules / WhatsApp link" style="padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
      <input type="text" name="updates_note" placeholder="Latest update (optional)" style="padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
    </div>
    <textarea name="description" rows="2" placeholder="Auction description..." style="padding:9px 11px;border:1px solid var(--line);border-radius:8px;font-family:inherit;"></textarea>
    <div>
      <button type="submit" class="btn btn-primary">+ Create Auction</button>
    </div>
  </form>

  <?php if (empty($auctions)): ?>
    <p class="empty-note">No collector auctions scheduled yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead>
          <tr><th>Auction</th><th>Start Bid</th><th>Interested</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($auctions as $au): ?>
            <tr>
              <td>
                <strong><?php echo h($au['title']); ?></strong>
                <?php if ($au['featured_item']): ?><span class="td-sub"><?php echo h($au['featured_item']); ?></span><?php endif; ?>
              </td>
              <td><?php echo $au['starting_bid'] !== null ? '&#8377;' . number_format((float)$au['starting_bid'], 0) : 'TBA'; ?></td>
              <td><?php echo (int)$au['interest_count']; ?></td>
              <td>
                <form method="POST" action="choice.php" style="display:flex;gap:6px;margin:0;">
                  <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                  <input type="hidden" name="action" value="update_auction_status">
                  <input type="hidden" name="auction_id" value="<?php echo (int)$au['auction_id']; ?>">
                  <select name="status" class="mini-select">
                    <?php foreach (['upcoming' => 'Upcoming', 'live' => 'Live', 'ended' => 'Ended', 'cancelled' => 'Cancelled'] as $sv => $sl): ?>
                      <option value="<?php echo $sv; ?>" <?php echo $au['status'] === $sv ? 'selected' : ''; ?>><?php echo $sl; ?></option>
                    <?php endforeach; ?>
                  </select>
                  <button type="submit" class="btn btn-outline btn-xs">Save</button>
                </form>
              </td>
              <td>
                <div class="row-actions">
                  <button type="button" class="btn btn-outline btn-xs" onclick="const r=document.getElementById('bids-<?php echo (int)$au['auction_id']; ?>');if(r){r.style.display=r.style.display==='none'?'table-row':'none';}">Bids (<?php echo (int)$au['interest_count']; ?>)</button>
                  <a class="btn btn-outline btn-xs" href="../choice/auction_view.php?id=<?php echo (int)$au['auction_id']; ?>">View</a>
                  <form method="POST" action="choice.php" onsubmit="return confirm('Delete this auction?');">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="action" value="delete_auction">
                    <input type="hidden" name="auction_id" value="<?php echo (int)$au['auction_id']; ?>">
                    <button type="submit" class="btn btn-outline btn-xs btn-danger">Delete</button>
                  </form>
                </div>
              </td>
            </tr>
            <?php $au_bids = $auction_bids_map[(int)$au['auction_id']] ?? []; ?>
            <tr id="bids-<?php echo (int)$au['auction_id']; ?>" style="display:<?php echo !empty($au_bids) ? 'table-row' : 'none'; ?>;background:#fafafa;">
              <td colspan="5" style="padding:12px 16px;">
                <?php if (empty($au_bids)): ?>
                  <span class="td-sub">No bids or registrations submitted for this auction yet.</span>
                <?php else: ?>
                  <strong style="display:block;font-size:12px;margin-bottom:8px;letter-spacing:0.04em;">REGISTERED BIDDERS FOR "<?php echo h($au['title']); ?>"</strong>
                  <table style="width:100%;border-collapse:collapse;font-size:12px;background:#fff;border:1px solid var(--line);">
                    <thead>
                      <tr style="background:#f2f2f2;text-align:left;">
                        <th style="padding:7px 10px;">Collector</th>
                        <th style="padding:7px 10px;">Email</th>
                        <th style="padding:7px 10px;">Tentative Bid</th>
                        <th style="padding:7px 10px;">Note</th>
                        <th style="padding:7px 10px;">Submitted</th>
                      </tr>
                    </thead>
                    <tbody>
                      <?php foreach ($au_bids as $ab): ?>
                        <tr style="border-top:1px solid var(--line);">
                          <td style="padding:7px 10px;"><strong><?php echo h($ab['bidder_name']); ?></strong></td>
                          <td style="padding:7px 10px;"><?php echo h($ab['bidder_email']); ?></td>
                          <td style="padding:7px 10px;font-weight:700;"><?php echo $ab['max_bid'] !== null ? '&#8377;' . number_format((float)$ab['max_bid'], 2) : 'Interest only'; ?></td>
                          <td style="padding:7px 10px;"><?php echo $ab['note'] ? h($ab['note']) : '—'; ?></td>
                          <td style="padding:7px 10px;"><?php echo h(date("d M Y, h:i A", strtotime($ab['created_at']))); ?></td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php include "admin_footer.php"; ?>

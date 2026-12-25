<?php
// choice/poll_view.php - Vote on a poll and view live results.
require_once "../auth_check.php";
require_once "choice_helpers.php";

$user_id = (int)$_SESSION['user_id'];
$is_admin = (($_SESSION['role'] ?? 'user') === 'admin');
$poll_id = (int)($_GET['id'] ?? $_POST['poll_id'] ?? 0);

$stmt = $conn->prepare("SELECT cp.*, u.full_name AS creator_name
                        FROM choice_polls cp
                        LEFT JOIN users u ON u.user_id = cp.user_id
                        WHERE cp.poll_id = ?");
$stmt->bind_param("i", $poll_id);
$stmt->execute();
$poll = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$poll) {
    header("Location: index.php");
    exit;
}

$can_manage = $is_admin || ($poll['user_id'] !== null && (int)$poll['user_id'] === $user_id);
$errors = [];

// Handle Vote or Status Toggle
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Your session expired. Please try again.";
    } else {
        $action = $_POST['action'] ?? 'vote';

        if ($action === 'toggle_status' && $can_manage) {
            $new_status = ($poll['status'] === 'open') ? 'closed' : 'open';
            $stmt = $conn->prepare("UPDATE choice_polls SET status = ? WHERE poll_id = ?");
            $stmt->bind_param("si", $new_status, $poll_id);
            $stmt->execute();
            $stmt->close();
            header("Location: poll_view.php?id=" . $poll_id . "&updated=1");
            exit;
        }

        if ($action === 'vote') {
            if ($poll['status'] !== 'open') {
                $errors[] = "This poll is closed for voting.";
            } else {
                $option_id = (int)($_POST['option_id'] ?? 0);
                // Check option belongs to this poll
                $stmt = $conn->prepare("SELECT option_id FROM choice_options WHERE option_id = ? AND poll_id = ?");
                $stmt->bind_param("ii", $option_id, $poll_id);
                $stmt->execute();
                $valid = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$valid) {
                    $errors[] = "Invalid choice selected.";
                } else {
                    // Insert or update user's vote for this poll
                    $stmt = $conn->prepare(
                        "INSERT INTO choice_votes (poll_id, option_id, user_id)
                         VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE option_id = VALUES(option_id)"
                    );
                    $stmt->bind_param("iii", $poll_id, $option_id, $user_id);
                    $stmt->execute();
                    $stmt->close();
                    header("Location: poll_view.php?id=" . $poll_id . "&voted=1");
                    exit;
                }
            }
        }
    }
}

// Fetch options with vote counts
$stmt = $conn->prepare("SELECT co.*, COUNT(cv.vote_id) AS votes
                        FROM choice_options co
                        LEFT JOIN choice_votes cv ON cv.option_id = co.option_id
                        WHERE co.poll_id = ?
                        GROUP BY co.option_id
                        ORDER BY votes DESC, co.option_id ASC");
$stmt->bind_param("i", $poll_id);
$stmt->execute();
$options = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Check user's current vote
$stmt = $conn->prepare("SELECT option_id FROM choice_votes WHERE poll_id = ? AND user_id = ?");
$stmt->bind_param("ii", $poll_id, $user_id);
$stmt->execute();
$my_vote_row = $stmt->get_result()->fetch_assoc();
$stmt->close();
$my_option_id = $my_vote_row ? (int)$my_vote_row['option_id'] : 0;

$total_votes = 0;
foreach ($options as $o) {
    $total_votes += (int)$o['votes'];
}

$page_title = $poll['title'] . " - REVVY.IN";
$tab = "polls";
include "choice_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">
      <?php echo h(strtoupper($poll['category'])); ?> &bull; <?php echo $poll['status'] === 'open' ? 'OPEN FOR VOTING' : 'CLOSED'; ?>
    </span>
    <h2><?php echo h(strtoupper($poll['title'])); ?></h2>
  </div>
  <p>
    <?php echo $poll['description'] ? h($poll['description']) . " " : ""; ?>
    <?php echo $poll['creator_name'] ? "Created by " . h($poll['creator_name']) . "." : "Official REVVY poll."; ?>
    <?php if ($poll['ends_at']): ?> Closes <?php echo h($poll['ends_at']); ?>.<?php endif; ?>
  </p>
</div>

<?php if (isset($_GET['voted'])): ?>
  <div class="alert alert-success"><p>Your vote has been recorded! You can switch your vote anytime while the poll is open.</p></div>
<?php endif; ?>
<?php if (isset($_GET['updated'])): ?>
  <div class="alert alert-success"><p>Poll status updated.</p></div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-error"><?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?></div>
<?php endif; ?>

<div class="c-badges" style="margin-bottom:14px;">
  <span class="c-badge <?php echo $poll['status'] === 'open' ? 'c-badge-ok' : 'c-badge-dark'; ?>">
    <?php echo $poll['status'] === 'open' ? 'Voting Open' : 'Voting Closed'; ?>
  </span>
  <span class="c-badge"><?php echo $total_votes; ?> total vote(s)</span>
</div>

<div class="vote-list">
  <?php foreach ($options as $o):
      $votes = (int)$o['votes'];
      $pct = $total_votes > 0 ? (int)round($votes * 100 / $total_votes) : 0;
      $picked = ($my_option_id === (int)$o['option_id']);
  ?>
    <div class="vote-option <?php echo $picked ? 'is-picked' : ''; ?>">
      <div class="vote-thumb">
        <?php if ($o['image_path']): ?>
          <img src="../<?php echo h($o['image_path']); ?>" alt="<?php echo h($o['option_title']); ?>">
        <?php else: ?>
          CAR
        <?php endif; ?>
      </div>
      <div class="vote-body">
        <div class="vote-head">
          <h4><?php echo h($o['option_title']); ?></h4>
          <span><?php echo $votes; ?> vote(s) &middot; <?php echo $pct; ?>%</span>
        </div>
        <p class="vote-sub"><?php echo h($o['brand']); ?> &middot; <?php echo h($o['scale']); ?></p>
        <div class="bar"><div class="bar-fill" style="width: <?php echo $pct; ?>%"></div></div>
      </div>
      <div class="vote-action">
        <?php if ($picked): ?>
          <span class="c-badge c-badge-red">Your Pick &#10003;</span>
        <?php elseif ($poll['status'] === 'open'): ?>
          <form method="POST" action="poll_view.php?id=<?php echo $poll_id; ?>">
            <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
            <input type="hidden" name="poll_id" value="<?php echo $poll_id; ?>">
            <input type="hidden" name="action" value="vote">
            <input type="hidden" name="option_id" value="<?php echo (int)$o['option_id']; ?>">
            <button type="submit" class="btn btn-primary">Vote</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="c-actions">
  <a class="btn btn-outline" href="index.php">&larr; Back to Polls</a>
  <?php if ($can_manage): ?>
    <form method="POST" action="poll_view.php?id=<?php echo $poll_id; ?>" style="margin:0;">
      <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
      <input type="hidden" name="poll_id" value="<?php echo $poll_id; ?>">
      <input type="hidden" name="action" value="toggle_status">
      <button type="submit" class="btn btn-outline">
        <?php echo $poll['status'] === 'open' ? 'Close Poll' : 'Reopen Poll'; ?>
      </button>
    </form>
  <?php endif; ?>
</div>

<?php include "choice_footer.php"; ?>

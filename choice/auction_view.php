<?php
// choice/auction_view.php - Detailed Auction page with schedule, rules, min-bid validation & bidder list.
require_once "../auth_check.php";
require_once "choice_helpers.php";

$user_id    = (int)$_SESSION['user_id'];
$is_admin   = (($_SESSION['role'] ?? 'user') === 'admin');
$auction_id = (int)($_GET['id'] ?? $_POST['auction_id'] ?? 0);

$stmt = $conn->prepare("SELECT * FROM choice_auctions WHERE auction_id = ?");
$stmt->bind_param("i", $auction_id);
$stmt->execute();
$au = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$au) {
    header("Location: auctions.php");
    exit;
}

$min_bid = ($au['starting_bid'] !== null && (float)$au['starting_bid'] > 0) ? (float)$au['starting_bid'] : 0.0;
$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Your session expired. Please try again.";
    } elseif (in_array($au['status'], ['upcoming', 'live'], true)) {
        $bid_raw = trim($_POST['max_bid'] ?? '');
        $note    = trim($_POST['note'] ?? '');
        $bid_val = null;

        if ($min_bid > 0 && $bid_raw === '') {
            $errors[] = "Please enter a bid amount. Minimum bid is ₹" . number_format($min_bid, 0) . ".";
        } elseif ($bid_raw !== '') {
            if (!is_numeric($bid_raw)) {
                $errors[] = "Bid amount must be a valid number.";
            } else {
                $num_bid = (float)$bid_raw;
                if ($num_bid < 0) {
                    $errors[] = "Bid amount cannot be negative.";
                } elseif ($min_bid > 0 && $num_bid < $min_bid) {
                    $errors[] = "Your bid must be at least ₹" . number_format($min_bid, 0) . " (the starting bid).";
                } else {
                    $bid_val = $num_bid;
                }
            }
        }
        if (strlen($note) > 300) {
            $errors[] = "Note must be under 300 characters.";
        }

        if (empty($errors)) {
            $stmt = $conn->prepare(
                "INSERT INTO choice_auction_interests (auction_id, user_id, max_bid, note)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE max_bid = VALUES(max_bid), note = VALUES(note)"
            );
            $stmt->bind_param("iids", $auction_id, $user_id, $bid_val, $note);
            $stmt->execute();
            $stmt->close();
            header("Location: auction_view.php?id=" . $auction_id . "&saved=1");
            exit;
        }
    }
}

$stmt = $conn->prepare("SELECT * FROM choice_auction_interests WHERE auction_id = ? AND user_id = ?");
$stmt->bind_param("ii", $auction_id, $user_id);
$stmt->execute();
$my_interest = $stmt->get_result()->fetch_assoc();
$stmt->close();

$bStmt = $conn->prepare(
    "SELECT cai.*, u.full_name AS bidder_name, u.email AS bidder_email
     FROM choice_auction_interests cai
     JOIN users u ON u.user_id = cai.user_id
     WHERE cai.auction_id = ?
     ORDER BY (cai.max_bid IS NULL) ASC, cai.max_bid DESC, cai.created_at DESC"
);
$bStmt->bind_param("i", $auction_id);
$bStmt->execute();
$bidders = $bStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$bStmt->close();

$interest_count = count($bidders);
$top_bid = null;
foreach ($bidders as $b) {
    if ($b['max_bid'] !== null && ($top_bid === null || (float)$b['max_bid'] > $top_bid)) {
        $top_bid = (float)$b['max_bid'];
    }
}

$page_title = $au['title'] . " - Auctions - REVVY.IN";
$tab = "auctions";
include "choice_header.php";
?>

<a class="btn btn-outline" href="auctions.php" style="margin-bottom:18px;display:inline-flex;">&larr; Back to Auctions</a>

<?php if (isset($_GET['saved'])): ?>
  <div class="alert alert-success"><p>Your bid / participation interest has been recorded!</p></div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-error"><?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?></div>
<?php endif; ?>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:24px;align-items:start;">
  <div style="background:#fff;border:1px solid var(--line);border-radius:12px;overflow:hidden;">
    <?php if (!empty($au['image_path'])): ?>
      <img src="../<?php echo h($au['image_path']); ?>" alt="<?php echo h($au['title']); ?>" style="width:100%;max-height:380px;object-fit:contain;background:#f7f7f7;">
    <?php else: ?>
      <div style="height:260px;background:#111;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;letter-spacing:0.12em;">REVVY AUCTION</div>
    <?php endif; ?>
    <div style="padding:20px;">
      <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:10px;">
        <span class="c-badge <?php echo $au['status'] === 'live' ? 'c-badge-red' : ($au['status'] === 'upcoming' ? 'c-badge-ok' : 'c-badge-dark'); ?>">
          <?php echo h(strtoupper($au['status'])); ?>
        </span>
        <span style="font-size:12px;color:var(--muted);"><?php echo $interest_count; ?> collector(s) registered</span>
      </div>
      <h2 style="margin:0 0 8px;"><?php echo h($au['title']); ?></h2>
      <?php if ($au['featured_item']): ?>
        <p style="margin:0 0 12px;color:var(--muted);"><strong>Featured Item:</strong> <?php echo h($au['featured_item']); ?></p>
      <?php endif; ?>
      <?php if ($au['description']): ?>
        <p style="margin:0 0 14px;line-height:1.6;"><?php echo nl2br(h($au['description'])); ?></p>
      <?php endif; ?>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;background:#f8f8f8;padding:12px;border-radius:8px;font-size:13px;">
        <div><strong>Starting / Min Bid:</strong><br><?php echo $min_bid > 0 ? '&#8377;' . number_format($min_bid, 2) : 'No minimum'; ?></div>
        <div><strong>Top Interest Bid:</strong><br><?php echo $top_bid !== null ? '&#8377;' . number_format($top_bid, 2) : '—'; ?></div>
        <div><strong>Starts:</strong><br><?php echo $au['start_at'] ? h(date("d M Y, h:i A", strtotime($au['start_at']))) : 'TBA'; ?></div>
        <div><strong>Ends:</strong><br><?php echo $au['end_at'] ? h(date("d M Y, h:i A", strtotime($au['end_at']))) : 'TBA'; ?></div>
      </div>
    </div>
  </div>

  <div style="display:grid;gap:18px;">
    <?php if ($au['participation_details']): ?>
      <section style="background:#fff;border:1px solid var(--line);border-radius:12px;padding:18px;">
        <h3 style="margin:0 0 8px;font-size:14px;letter-spacing:0.05em;">PARTICIPATION DETAILS</h3>
        <p style="margin:0;font-size:13px;line-height:1.6;"><?php echo nl2br(h($au['participation_details'])); ?></p>
      </section>
    <?php endif; ?>

    <?php if ($au['updates_note']): ?>
      <section style="background:#fff7f7;border:1px solid #f5c2c2;border-radius:12px;padding:18px;">
        <h3 style="margin:0 0 8px;font-size:14px;letter-spacing:0.05em;color:var(--red);">LATEST UPDATES</h3>
        <p style="margin:0;font-size:13px;line-height:1.6;"><?php echo nl2br(h($au['updates_note'])); ?></p>
      </section>
    <?php endif; ?>

    <?php if (in_array($au['status'], ['upcoming', 'live'], true)): ?>
      <section style="background:#fff;border:1px solid var(--line);border-radius:12px;padding:18px;">
        <h3 style="margin:0 0 8px;font-size:14px;letter-spacing:0.05em;">
          <?php echo $my_interest ? 'UPDATE YOUR INTEREST / BID' : 'REGISTER INTEREST / TENTATIVE BID'; ?>
        </h3>
        <p style="margin:0 0 12px;font-size:12px;color:var(--muted);">
          <?php if ($min_bid > 0): ?>
            Minimum bid allowed is <strong>&#8377;<?php echo number_format($min_bid, 0); ?></strong>.
          <?php endif; ?>
          Final auction confirmation and settlement are coordinated directly with REVVY admins.
        </p>
        <form method="POST" action="auction_view.php?id=<?php echo $auction_id; ?>" style="display:grid;gap:10px;" id="auctionBidForm">
          <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
          <input type="hidden" name="auction_id" value="<?php echo $auction_id; ?>">
          <div>
            <label style="display:block;font-size:12px;font-weight:700;margin-bottom:4px;">
              Tentative Max Bid (&#8377;<?php echo $min_bid > 0 ? ' — Min &#8377;' . number_format($min_bid, 0) . ' *' : ', optional'; ?>)
            </label>
            <input
              type="number"
              step="1"
              min="<?php echo $min_bid > 0 ? h((string)$min_bid) : '0'; ?>"
              name="max_bid"
              id="max_bid"
              <?php echo $min_bid > 0 ? 'required' : ''; ?>
              value="<?php echo h($_POST['max_bid'] ?? ($my_interest['max_bid'] ?? '')); ?>"
              placeholder="<?php echo $min_bid > 0 ? 'At least ' . number_format($min_bid, 0, '.', '') : 'e.g. 1500'; ?>"
              style="width:100%;padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
          </div>
          <div>
            <label style="display:block;font-size:12px;font-weight:700;margin-bottom:4px;">Note / Contact Preference (optional)</label>
            <textarea name="note" rows="2" maxlength="300" placeholder="Preferred contact method or question..." style="width:100%;padding:9px 11px;border:1px solid var(--line);border-radius:8px;font-family:inherit;"><?php echo h($_POST['note'] ?? ($my_interest['note'] ?? '')); ?></textarea>
          </div>
          <button type="submit" class="btn btn-primary"><?php echo $my_interest ? 'Update Bid' : 'Submit Bid / Interest'; ?></button>
        </form>
      </section>
    <?php endif; ?>
  </div>
</div>

<section style="background:#fff;border:1px solid var(--line);border-radius:12px;padding:20px;margin-top:24px;">
  <h3 style="margin:0 0 14px;font-size:15px;letter-spacing:0.05em;">
    PARTICIPANTS &amp; BIDS (<?php echo $interest_count; ?>)
  </h3>
  <?php if (empty($bidders)): ?>
    <p style="margin:0;color:var(--muted);font-size:13px;">No bids or registrations yet. Be the first collector to join!</p>
  <?php else: ?>
    <div style="overflow-x:auto;">
      <table style="width:100%;border-collapse:collapse;font-size:13px;">
        <thead>
          <tr style="text-align:left;border-bottom:2px solid var(--line);color:var(--muted);font-size:11px;text-transform:uppercase;letter-spacing:0.05em;">
            <th style="padding:10px 8px;">#</th>
            <th style="padding:10px 8px;">Collector</th>
            <th style="padding:10px 8px;">Tentative Bid</th>
            <th style="padding:10px 8px;">Note</th>
            <th style="padding:10px 8px;">Submitted</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($bidders as $idx => $b):
              $is_me = ((int)$b['user_id'] === $user_id);
          ?>
            <tr style="border-bottom:1px solid var(--line);<?php echo $is_me ? 'background:#fff9f9;' : ''; ?>">
              <td style="padding:10px 8px;color:var(--muted);"><?php echo $idx + 1; ?></td>
              <td style="padding:10px 8px;">
                <strong><?php echo h($b['bidder_name']); ?></strong><?php if ($is_me): ?> <span class="c-badge c-badge-ok" style="margin-left:4px;">You</span><?php endif; ?>
                <?php if ($is_admin): ?>
                  <div style="font-size:11px;color:var(--muted);"><?php echo h($b['bidder_email']); ?></div>
                <?php endif; ?>
              </td>
              <td style="padding:10px 8px;font-weight:700;<?php echo ($idx === 0 && $b['max_bid'] !== null) ? 'color:var(--red);' : ''; ?>">
                <?php echo $b['max_bid'] !== null ? '&#8377;' . number_format((float)$b['max_bid'], 2) : 'Interest only'; ?>
              </td>
              <td style="padding:10px 8px;color:var(--muted);">
                <?php
                  if ($is_admin || $is_me) {
                      echo $b['note'] ? h($b['note']) : '—';
                  } else {
                      echo 'Private';
                  }
                ?>
              </td>
              <td style="padding:10px 8px;color:var(--muted);white-space:nowrap;">
                <?php echo h(date("d M Y, h:i A", strtotime($b['created_at']))); ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<?php include "choice_footer.php"; ?>

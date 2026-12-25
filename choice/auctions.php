<?php
// choice/auctions.php - Collector's Choice Auctions listing (schedules, featured items, status & participation).
require_once "../auth_check.php";
require_once "choice_helpers.php";

$status_filter = $_GET['status'] ?? '';
$sql = "SELECT ca.*,
               (SELECT COUNT(*) FROM choice_auction_interests cai WHERE cai.auction_id = ca.auction_id) AS interest_count
        FROM choice_auctions ca
        WHERE 1 = 1";
$types = "";
$params = [];
if (in_array($status_filter, ['upcoming', 'live', 'ended', 'cancelled'], true)) {
    $sql .= " AND ca.status = ?";
    $types .= "s";
    $params[] = $status_filter;
}
$sql .= " ORDER BY FIELD(ca.status, 'live', 'upcoming', 'ended', 'cancelled'), ca.start_at ASC, ca.auction_id DESC";

$stmt = $conn->prepare($sql);
if ($types !== "") {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$auctions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$page_title = "Collector Auctions - Community - REVVY.IN";
$tab = "auctions";
include "choice_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">COLLECTOR'S CHOICE</span>
    <h2>COLLECTOR <em>AUCTIONS.</em></h2>
  </div>
  <p>Schedules, featured diecast items, participation rules, and live updates for REVVY community auctions.</p>
</div>

<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px;">
  <?php foreach (['' => 'All', 'live' => 'Live Now', 'upcoming' => 'Upcoming', 'ended' => 'Ended'] as $sv => $sl): ?>
    <a class="btn <?php echo $status_filter === $sv ? 'btn-primary' : 'btn-outline'; ?>" style="padding:8px 14px;font-size:11px;" href="auctions.php<?php echo $sv !== '' ? '?status=' . $sv : ''; ?>"><?php echo $sl; ?></a>
  <?php endforeach; ?>
</div>

<?php if (empty($auctions)): ?>
  <div class="choice-empty">
    <h3>NO AUCTIONS SCHEDULED.</h3>
    <p>Check back soon or ask an admin to schedule the next collector auction.</p>
  </div>
<?php else: ?>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(290px,1fr));gap:18px;">
    <?php foreach ($auctions as $au): ?>
      <article style="background:#fff;border:1px solid var(--line);border-radius:12px;overflow:hidden;display:flex;flex-direction:column;">
        <?php if (!empty($au['image_path'])): ?>
          <img src="../<?php echo h($au['image_path']); ?>" alt="<?php echo h($au['title']); ?>" style="width:100%;height:190px;object-fit:cover;">
        <?php else: ?>
          <div style="height:140px;background:#111;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;letter-spacing:0.12em;font-size:12px;">REVVY AUCTION</div>
        <?php endif; ?>
        <div style="padding:16px;flex:1;display:flex;flex-direction:column;gap:8px;">
          <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
            <span class="c-badge <?php echo $au['status'] === 'live' ? 'c-badge-red' : ($au['status'] === 'upcoming' ? 'c-badge-ok' : 'c-badge-dark'); ?>">
              <?php echo h(strtoupper($au['status'])); ?>
            </span>
            <span style="font-size:12px;color:var(--muted);"><?php echo (int)$au['interest_count']; ?> interested</span>
          </div>
          <h3 style="margin:0;font-size:17px;"><?php echo h($au['title']); ?></h3>
          <?php if ($au['featured_item']): ?>
            <p style="margin:0;font-size:13px;color:var(--muted);"><strong>Featured:</strong> <?php echo h($au['featured_item']); ?></p>
          <?php endif; ?>
          <p style="margin:0;font-size:13px;">
            <strong>Starting Bid:</strong>
            <?php echo $au['starting_bid'] !== null ? '&#8377;' . number_format((float)$au['starting_bid'], 0) : 'TBA'; ?>
          </p>
          <?php if ($au['start_at']): ?>
            <p style="margin:0;font-size:12px;color:var(--muted);">Starts: <?php echo h(date("d M Y, h:i A", strtotime($au['start_at']))); ?></p>
          <?php endif; ?>
          <div style="margin-top:auto;padding-top:10px;">
            <a class="btn btn-primary" style="width:100%;text-align:center;" href="auction_view.php?id=<?php echo (int)$au['auction_id']; ?>">View Details &amp; Participate</a>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php include "choice_footer.php"; ?>

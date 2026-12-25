<?php
// marketplace/my_listings.php - User's own listings and offers/inquiries they sent.
require_once "../auth_check.php";
require_once "market_helpers.php";

$user_id = (int)$_SESSION['user_id'];

$stmt = $conn->prepare("SELECT ml.*,
                               (SELECT COUNT(*) FROM market_inquiries mi WHERE mi.listing_id = ml.listing_id) AS inquiry_count
                        FROM market_listings ml
                        WHERE ml.user_id = ?
                        ORDER BY ml.created_at DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$my_posts = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$stmt = $conn->prepare("SELECT mi.*, ml.title, ml.listing_type, ml.status, u.full_name AS seller_name
                        FROM market_inquiries mi
                        JOIN market_listings ml ON ml.listing_id = mi.listing_id
                        JOIN users u ON u.user_id = ml.user_id
                        WHERE mi.sender_id = ?
                        ORDER BY mi.created_at DESC");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$sent_offers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$status_labels = [
    'active'    => 'Active',
    'reserved'  => 'Reserved',
    'sold'      => 'Sold',
    'fulfilled' => 'ISO Fulfilled',
    'closed'    => 'Closed',
];

$page_title = "My Listings & Offers - REVVY.IN";
$tab = "mine";
include "market_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">YOUR ACTIVITY</span>
    <h2>MY <em>LISTINGS.</em></h2>
  </div>
  <p>Manage your active Sale and ISO posts, check incoming offers, and track messages you sent to other collectors.</p>
</div>

<?php if (empty($my_posts)): ?>
  <div class="market-empty">
    <h3>NO POSTS YET.</h3>
    <p>You haven't listed any cars for sale or posted an ISO request yet.</p>
    <a class="btn btn-primary" href="listing_form.php">+ Post Listing</a>
  </div>
<?php else: ?>
  <div class="market-grid">
    <?php foreach ($my_posts as $l): ?>
      <article class="market-card">
        <div class="market-photo">
          <?php if ($l['image_path']): ?>
            <img src="../<?php echo h($l['image_path']); ?>" alt="<?php echo h($l['title']); ?>">
          <?php else: ?>
            <div class="m-no-photo"><?php echo $l['listing_type'] === 'iso' ? 'ISO' : 'NO PHOTO'; ?></div>
          <?php endif; ?>
          <span class="type-pill <?php echo $l['listing_type'] === 'sale' ? 'sale' : 'iso'; ?>">
            <?php echo $l['listing_type'] === 'sale' ? 'For Sale' : 'ISO'; ?>
          </span>
        </div>
        <div class="market-info">
          <div class="m-badges">
            <span class="m-badge <?php echo $l['status'] === 'active' ? 'm-badge-ok' : 'm-badge-dark'; ?>">
              <?php echo h($status_labels[$l['status']] ?? ucfirst($l['status'])); ?>
            </span>
            <span class="m-badge"><?php echo (int)$l['inquiry_count']; ?> offer(s)</span>
          </div>
          <h3><?php echo h($l['title']); ?></h3>
          <p class="m-price">
            <?php echo $l['price'] !== null ? '&#8377;' . number_format((float)$l['price'], 0) : 'Open Offers'; ?>
          </p>
          <div class="m-actions">
            <a class="btn btn-primary" href="listing_view.php?id=<?php echo (int)$l['listing_id']; ?>">Manage</a>
            <a class="btn btn-outline" href="listing_form.php?id=<?php echo (int)$l['listing_id']; ?>">Edit</a>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php if (!empty($sent_offers)): ?>
  <div class="inquiry-box">
    <h3>OFFERS &amp; MESSAGES YOU SENT (<?php echo count($sent_offers); ?>)</h3>
    <div class="inquiry-list">
      <?php foreach ($sent_offers as $so): ?>
        <div class="inquiry-item">
          <div class="inquiry-head">
            <strong>
              <a href="listing_view.php?id=<?php echo (int)$so['listing_id']; ?>" style="color:var(--red);">
                <?php echo h($so['title']); ?>
              </a>
              &middot; to <?php echo h($so['seller_name']); ?> (<?php echo h($status_labels[$so['status']] ?? ucfirst($so['status'])); ?>)
            </strong>
            <span><?php echo h(date("d M Y", strtotime($so['created_at']))); ?></span>
          </div>
          <?php if ($so['offer_price'] !== null): ?>
            <p class="inquiry-offer">Your Offer: &#8377;<?php echo number_format((float)$so['offer_price'], 2); ?></p>
          <?php endif; ?>
          <p class="inquiry-msg"><?php echo h($so['message']); ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

<?php include "market_footer.php"; ?>

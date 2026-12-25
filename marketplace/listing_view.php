<?php
// marketplace/listing_view.php - View a listing, send an offer/inquiry, manage status (split by Sale vs ISO), or add to Garage.
require_once "../auth_check.php";
require_once "market_helpers.php";

$user_id    = (int)$_SESSION['user_id'];
$is_admin   = (($_SESSION['role'] ?? 'user') === 'admin');
$listing_id = (int)($_GET['id'] ?? $_POST['listing_id'] ?? 0);

$stmt = $conn->prepare("SELECT ml.*, u.full_name AS seller_name
                        FROM market_listings ml
                        JOIN users u ON u.user_id = ml.user_id
                        WHERE ml.listing_id = ?");
$stmt->bind_param("i", $listing_id);
$stmt->execute();
$l = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$l) {
    header("Location: index.php");
    exit;
}

$is_owner   = ((int)$l['user_id'] === $user_id);
$can_manage = $is_owner || $is_admin;
$errors = [];

// Allowed statuses divided by listing type
$status_options = ($l['listing_type'] === 'iso')
    ? ['active' => 'Active', 'fulfilled' => 'ISO Fulfilled', 'closed' => 'Closed']
    : ['active' => 'Active', 'reserved' => 'Reserved', 'sold' => 'Sold', 'closed' => 'Closed'];

$status_labels = [
    'active'    => 'Active',
    'reserved'  => 'Reserved',
    'sold'      => 'Sold',
    'fulfilled' => 'ISO Fulfilled',
    'closed'    => 'Closed',
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Your session expired. Please try again.";
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'set_status' && $can_manage) {
            $new_status = $_POST['new_status'] ?? '';
            if (array_key_exists($new_status, $status_options)) {
                $stmt = $conn->prepare("UPDATE market_listings SET status = ? WHERE listing_id = ?");
                $stmt->bind_param("si", $new_status, $listing_id);
                $stmt->execute();
                $stmt->close();
                header("Location: listing_view.php?id=" . $listing_id . "&status_updated=1");
                exit;
            } else {
                $errors[] = "Invalid status for this listing type.";
            }
        }

        if ($action === 'report_listing' && !$is_owner) {
            $reason  = trim($_POST['reason'] ?? '');
            $details = trim($_POST['details'] ?? '');
            $allowed_reasons = ['Spam or duplicate', 'Scam / suspicious pricing', 'Inappropriate content', 'Already sold / misleading', 'Other'];
            if (!in_array($reason, $allowed_reasons, true)) {
                $errors[] = "Please choose a valid report reason.";
            }
            if (strlen($details) > 500) {
                $errors[] = "Report details must be under 500 characters.";
            }
            if (empty($errors)) {
                $stmt = $conn->prepare(
                    "INSERT INTO market_reports (listing_id, reporter_id, reason, details, status)
                     VALUES (?, ?, ?, ?, 'open')"
                );
                $stmt->bind_param("iiss", $listing_id, $user_id, $reason, $details);
                $stmt->execute();
                $stmt->close();
                header("Location: listing_view.php?id=" . $listing_id . "&reported=1");
                exit;
            }
        }

        if ($action === 'send_inquiry' && !$is_owner) {
            if (!in_array($l['status'], ['active', 'reserved'], true)) {
                $errors[] = "This listing is no longer active.";
            } else {
                $offer_raw = trim($_POST['offer_price'] ?? "");
                $message   = trim($_POST['message'] ?? "");
                $offer_val = null;

                if ($offer_raw !== "") {
                    if (!is_numeric($offer_raw) || $offer_raw < 0 || $offer_raw > 99999999) {
                        $errors[] = "Offer price must be a valid number.";
                    } else {
                        $offer_val = number_format((float)$offer_raw, 2, '.', '');
                    }
                }
                if ($message === "" || strlen($message) > 600) {
                    $errors[] = "Please enter a message (max 600 characters).";
                }

                if (empty($errors)) {
                    $stmt = $conn->prepare(
                        "INSERT INTO market_inquiries (listing_id, sender_id, offer_price, message) VALUES (?, ?, ?, ?)"
                    );
                    $stmt->bind_param("iiss", $listing_id, $user_id, $offer_val, $message);
                    $stmt->execute();
                    $stmt->close();
                    header("Location: listing_view.php?id=" . $listing_id . "&sent=1");
                    exit;
                }
            }
        }
    }
}

if ($can_manage) {
    $stmt = $conn->prepare("SELECT mi.*, u.full_name AS sender_name, u.email AS sender_email
                            FROM market_inquiries mi
                            JOIN users u ON u.user_id = mi.sender_id
                            WHERE mi.listing_id = ?
                            ORDER BY mi.created_at DESC");
    $stmt->bind_param("i", $listing_id);
} else {
    $stmt = $conn->prepare("SELECT mi.*, u.full_name AS sender_name
                            FROM market_inquiries mi
                            JOIN users u ON u.user_id = mi.sender_id
                            WHERE mi.listing_id = ? AND mi.sender_id = ?
                            ORDER BY mi.created_at DESC");
    $stmt->bind_param("ii", $listing_id, $user_id);
}
$stmt->execute();
$inquiries = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

ensure_market_images_table($conn);
$listing_gallery = [];
if (!empty($l['image_path'])) {
    $listing_gallery[] = $l['image_path'];
}
$gStmt = $conn->prepare("SELECT image_path FROM market_listing_images WHERE listing_id = ? ORDER BY sort_order ASC, image_id ASC");
$gStmt->bind_param("i", $listing_id);
$gStmt->execute();
foreach ($gStmt->get_result()->fetch_all(MYSQLI_ASSOC) as $gr) {
    if (!empty($gr['image_path']) && !in_array($gr['image_path'], $listing_gallery, true)) {
        $listing_gallery[] = $gr['image_path'];
    }
}
$gStmt->close();

$garage_url = "../garage/item_form.php?source=market"
    . "&model_name=" . urlencode($l['title'])
    . "&brand=" . urlencode($l['brand'])
    . "&scale=" . urlencode($l['scale'])
    . "&color=" . urlencode((string)$l['color']);

$page_title = $l['title'] . " - Buy & Sell - REVVY.IN";
$tab = "browse";
include "market_header.php";
?>

<?php if (isset($_GET['sent'])): ?>
  <div class="alert alert-success"><p>Your message / offer was sent to <?php echo h($l['seller_name']); ?>.</p></div>
<?php endif; ?>
<?php if (isset($_GET['status_updated'])): ?>
  <div class="alert alert-success"><p>Listing status updated.</p></div>
<?php endif; ?>
<?php if (isset($_GET['reported'])): ?>
  <div class="alert alert-success"><p>Thanks for reporting. Our admin team will review this listing.</p></div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-error"><?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?></div>
<?php endif; ?>

<div class="listing-layout">
  <div class="listing-media" style="display:flex;flex-direction:column;gap:10px;">
    <?php if (!empty($listing_gallery)): ?>
      <img id="mainListingImg" src="../<?php echo h($listing_gallery[0]); ?>" alt="<?php echo h($l['title']); ?>">
      <?php if (count($listing_gallery) > 1): ?>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
          <?php foreach ($listing_gallery as $idx => $gp): ?>
            <button type="button" class="m-thumb-btn<?php echo $idx === 0 ? ' active' : ''; ?>" data-src="../<?php echo h($gp); ?>" style="width:68px;height:54px;padding:3px;border:2px solid <?php echo $idx === 0 ? 'var(--red, #e5242a)' : '#ddd'; ?>;border-radius:6px;background:#fff;cursor:pointer;overflow:hidden;">
              <img src="../<?php echo h($gp); ?>" alt="" style="width:100%;height:100%;object-fit:contain;display:block;">
            </button>
          <?php endforeach; ?>
        </div>
        <script>
          (function() {
            const mainImg = document.getElementById("mainListingImg");
            const btns = document.querySelectorAll(".m-thumb-btn");
            if (!mainImg || !btns.length) return;
            btns.forEach(function(b) {
              b.addEventListener("click", function() {
                mainImg.src = b.getAttribute("data-src");
                btns.forEach(function(x) { x.style.borderColor = "#ddd"; });
                b.style.borderColor = "var(--red, #e5242a)";
              });
            });
          })();
        </script>
      <?php endif; ?>
    <?php else: ?>
      <div class="m-no-photo" style="height:320px;width:100%;"><?php echo $l['listing_type'] === 'iso' ? 'ISO REQUEST' : 'NO PHOTO'; ?></div>
    <?php endif; ?>
  </div>

  <div class="listing-panel">
    <div class="m-badges">
      <span class="m-badge <?php echo $l['listing_type'] === 'sale' ? 'm-badge-red' : 'm-badge-dark'; ?>">
        <?php echo $l['listing_type'] === 'sale' ? 'For Sale' : 'ISO (Wanted)'; ?>
      </span>
      <span class="m-badge <?php echo $l['status'] === 'active' ? 'm-badge-ok' : 'm-badge-dark'; ?>">
        <?php echo h($status_labels[$l['status']] ?? ucfirst($l['status'])); ?>
      </span>
    </div>

    <h2><?php echo h(strtoupper($l['title'])); ?></h2>

    <div class="listing-price">
      <?php if ($l['price'] !== null): ?>
        <?php echo $l['listing_type'] === 'iso' ? 'Budget: ' : ''; ?>&#8377;<?php echo number_format((float)$l['price'], 2); ?>
      <?php else: ?>
        <?php echo $l['listing_type'] === 'iso' ? 'Open Budget' : 'Open to Offers'; ?>
      <?php endif; ?>
    </div>

    <div class="listing-specs">
      <div><strong>Brand</strong><?php echo h($l['brand']); ?></div>
      <div><strong>Scale</strong><?php echo h($l['scale']); ?></div>
      <div><strong>Condition</strong><?php echo h(ucfirst($l['item_condition'])); ?></div>
      <div><strong>Packaging</strong><?php echo h(ucfirst($l['packaging'])); ?></div>
      <div><strong>Colour</strong><?php echo $l['color'] ? h($l['color']) : '-'; ?></div>
      <div><strong>Location</strong><?php echo h($l['city']); ?></div>
      <div><strong>Posted by</strong><?php echo h($l['seller_name']); ?></div>
      <div><strong>Contact</strong><?php echo $l['contact_info'] ? h($l['contact_info']) : 'Via REVVY Offer Form'; ?></div>
    </div>

    <?php if ($l['description']): ?>
      <p class="listing-desc"><?php echo h($l['description']); ?></p>
    <?php endif; ?>

    <div class="m-form-actions">
      <a class="btn btn-outline" href="index.php">&larr; Back to Marketplace</a>
      <a class="btn btn-outline" href="<?php echo h($garage_url); ?>">+ Add to My Garage</a>
      <?php if (!$is_owner): ?>
        <button type="button" class="btn btn-outline btn-danger" onclick="const el=document.getElementById('reportBox');if(el){el.style.display=el.style.display==='none'?'block':'none';}">Report Listing</button>
      <?php endif; ?>

      <?php if ($can_manage): ?>
        <a class="btn btn-primary" href="listing_form.php?id=<?php echo $listing_id; ?>">Edit</a>
        <form method="POST" action="listing_delete.php" style="margin:0;" onsubmit="return confirm('Delete this listing?');">
          <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
          <input type="hidden" name="listing_id" value="<?php echo $listing_id; ?>">
          <button type="submit" class="btn btn-outline btn-danger">Delete</button>
        </form>
      <?php endif; ?>
    </div>

    <?php if ($can_manage): ?>
      <form method="POST" action="listing_view.php?id=<?php echo $listing_id; ?>" style="margin-top:16px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
        <input type="hidden" name="listing_id" value="<?php echo $listing_id; ?>">
        <input type="hidden" name="action" value="set_status">
        <select name="new_status" style="padding:10px 12px;border:1px solid var(--line);border-radius:6px;font-size:13px;">
          <?php foreach ($status_options as $sv => $sl): ?>
            <option value="<?php echo $sv; ?>" <?php echo $l['status'] === $sv ? 'selected' : ''; ?>><?php echo $sl; ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-outline" style="padding:10px 14px;font-size:10px;">Update Status</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if (!$is_owner): ?>
  <div class="inquiry-box" id="reportBox" style="display:none;border-color:#f5c2c2;background:#fff8f8;">
    <h3 style="color:var(--red);">REPORT THIS LISTING</h3>
    <form class="m-form" method="POST" action="listing_view.php?id=<?php echo $listing_id; ?>" style="max-width:100%;">
      <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
      <input type="hidden" name="listing_id" value="<?php echo $listing_id; ?>">
      <input type="hidden" name="action" value="report_listing">
      <div class="m-box" style="padding:0;border:0;margin:0;background:transparent;">
        <label for="report_reason">Reason *</label>
        <select id="report_reason" name="reason" required style="width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:6px;margin-bottom:10px;">
          <option value="Spam or duplicate">Spam or duplicate</option>
          <option value="Scam / suspicious pricing">Scam / suspicious pricing</option>
          <option value="Inappropriate content">Inappropriate content</option>
          <option value="Already sold / misleading">Already sold / misleading</option>
          <option value="Other">Other</option>
        </select>
        <label for="report_details">Additional details (optional)</label>
        <textarea id="report_details" name="details" rows="2" maxlength="500" placeholder="Briefly explain why this listing should be reviewed..."></textarea>
        <div class="m-form-actions" style="margin-top:12px;">
          <button type="submit" class="btn btn-primary">Submit Report</button>
        </div>
      </div>
    </form>
  </div>
<?php endif; ?>

<?php if (!$is_owner && in_array($l['status'], ['active', 'reserved'], true)): ?>
  <div class="inquiry-box">
    <h3><?php echo $l['listing_type'] === 'sale' ? 'MAKE AN OFFER / MESSAGE SELLER' : 'RESPOND TO THIS ISO REQUEST'; ?></h3>
    <form class="m-form" method="POST" action="listing_view.php?id=<?php echo $listing_id; ?>" style="max-width:100%;">
      <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
      <input type="hidden" name="listing_id" value="<?php echo $listing_id; ?>">
      <input type="hidden" name="action" value="send_inquiry">
      <div class="m-box" style="padding:0;border:0;margin:0;">
        <label for="offer_price"><?php echo $l['listing_type'] === 'sale' ? 'Your Offer Price (₹, optional)' : 'Your Asking Price (₹, optional)'; ?></label>
        <input type="text" id="offer_price" name="offer_price" placeholder="e.g. 450">

        <label for="message">Message *</label>
        <textarea id="message" name="message" rows="3" maxlength="600" placeholder="Ask about card condition, shipping, or meetup..." required></textarea>

        <div class="m-form-actions" style="margin-top:14px;">
          <button type="submit" class="btn btn-primary">Send Message</button>
        </div>
      </div>
    </form>
  </div>
<?php endif; ?>

<?php if (!empty($inquiries)): ?>
  <div class="inquiry-box">
    <h3><?php echo $can_manage ? 'OFFERS &amp; INQUIRIES (' . count($inquiries) . ')' : 'YOUR SENT MESSAGES'; ?></h3>
    <div class="inquiry-list">
      <?php foreach ($inquiries as $iq): ?>
        <div class="inquiry-item">
          <div class="inquiry-head">
            <strong><?php echo h($iq['sender_name']); ?><?php if (!empty($iq['sender_email'])): ?> (<?php echo h($iq['sender_email']); ?>)<?php endif; ?></strong>
            <span><?php echo h(date("d M Y, h:i A", strtotime($iq['created_at']))); ?></span>
          </div>
          <?php if ($iq['offer_price'] !== null): ?>
            <p class="inquiry-offer">Offer: &#8377;<?php echo number_format((float)$iq['offer_price'], 2); ?></p>
          <?php endif; ?>
          <p class="inquiry-msg"><?php echo h($iq['message']); ?></p>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

<?php include "market_footer.php"; ?>

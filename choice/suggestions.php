<?php
// choice/suggestions.php - Collectors suggest cars, models, series, or brands for REVVY to stock or poll.
require_once "../auth_check.php";
require_once "choice_helpers.php";

$user_id = (int)$_SESSION['user_id'];
$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Your session expired. Please try again.";
    } else {
        $title  = trim($_POST['title'] ?? "");
        $brand  = trim($_POST['brand'] ?? "");
        $series = trim($_POST['series'] ?? "");
        $notes  = trim($_POST['notes'] ?? "");

        if ($title === "" || strlen($title) > 150) {
            $errors[] = "Please enter the car, model, or series name (max 150 characters).";
        }
        if (strlen($brand) > 80) { $errors[] = "Brand must be under 80 characters."; }
        if (strlen($series) > 100) { $errors[] = "Series must be under 100 characters."; }
        if (strlen($notes) > 500) { $errors[] = "Notes must be under 500 characters."; }

        if (empty($errors)) {
            $stmt = $conn->prepare(
                "INSERT INTO choice_suggestions (user_id, title, brand, series, notes, status)
                 VALUES (?, ?, ?, ?, ?, 'pending')"
            );
            $stmt->bind_param("issss", $user_id, $title, $brand, $series, $notes);
            $stmt->execute();
            $stmt->close();
            header("Location: suggestions.php?submitted=1");
            exit;
        }
    }
}

$suggestions = $conn->query(
    "SELECT cs.*, u.full_name AS author_name
     FROM choice_suggestions cs
     LEFT JOIN users u ON u.user_id = cs.user_id
     ORDER BY cs.created_at DESC, cs.suggestion_id DESC"
)->fetch_all(MYSQLI_ASSOC);

$status_labels = [
    'pending'  => ['Pending Review', 'c-badge-dark'],
    'approved' => ['Approved', 'c-badge-ok'],
    'polled'   => ['Added to Poll', 'c-badge-red'],
    'rejected' => ['Not Selected', 'c-badge-dark'],
];

$page_title = "Car Suggestions - Community - REVVY.IN";
$tab = "suggestions";
include "choice_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">COLLECTOR'S CHOICE</span>
    <h2>SUGGEST A <em>CAR.</em></h2>
  </div>
  <p>Tell us which cars, brands, or series you want REVVY.IN to stock or feature in our next community poll.</p>
</div>

<?php if (isset($_GET['submitted'])): ?>
  <div class="alert alert-success"><p>Thanks! Your suggestion was sent for admin review.</p></div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-error"><?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?></div>
<?php endif; ?>

<section style="background:#fff;border:1px solid var(--line);border-radius:12px;padding:22px;margin-bottom:28px;">
  <h3 style="margin:0 0 14px;font-size:16px;letter-spacing:0.04em;">SUBMIT A SUGGESTION</h3>
  <form method="POST" action="suggestions.php" style="display:grid;gap:12px;">
    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;">
      <div>
        <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">Car / Model Name *</label>
        <input type="text" name="title" maxlength="150" required placeholder="e.g. Mazda RX-7 FD3S" style="width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:8px;">
      </div>
      <div>
        <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">Brand</label>
        <input type="text" name="brand" maxlength="80" placeholder="e.g. Hot Wheels, Mini GT" style="width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:8px;">
      </div>
      <div>
        <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">Series / Edition</label>
        <input type="text" name="series" maxlength="100" placeholder="e.g. Car Culture, Fast & Furious" style="width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:8px;">
      </div>
    </div>
    <div>
      <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">Why should we stock or poll it? (optional)</label>
      <textarea name="notes" rows="2" maxlength="500" placeholder="Preferred color, carded/loose preference, or series details..." style="width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:8px;font-family:inherit;"></textarea>
    </div>
    <div>
      <button type="submit" class="btn btn-primary">Submit Suggestion</button>
    </div>
  </form>
</section>

<h3 style="margin:0 0 14px;font-size:15px;letter-spacing:0.05em;">RECENT COMMUNITY SUGGESTIONS (<?php echo count($suggestions); ?>)</h3>
<?php if (empty($suggestions)): ?>
  <div class="choice-empty">
    <h3>NO SUGGESTIONS YET.</h3>
    <p>Be the first collector to suggest a casting for REVVY.IN!</p>
  </div>
<?php else: ?>
  <div style="display:grid;gap:12px;">
    <?php foreach ($suggestions as $sg):
        [$st_label, $st_cls] = $status_labels[$sg['status']] ?? [ucfirst($sg['status']), 'c-badge-dark'];
    ?>
      <article style="background:#fff;border:1px solid var(--line);border-radius:10px;padding:16px 18px;display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;align-items:flex-start;">
        <div>
          <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:6px;">
            <strong style="font-size:15px;"><?php echo h($sg['title']); ?></strong>
            <span class="c-badge <?php echo $st_cls; ?>"><?php echo h($st_label); ?></span>
          </div>
          <p style="margin:0;font-size:13px;color:var(--muted);">
            <?php echo $sg['brand'] ? h($sg['brand']) : 'Any brand'; ?>
            <?php if ($sg['series']): ?> &middot; <?php echo h($sg['series']); ?><?php endif; ?>
            &middot; Suggested by <?php echo $sg['author_name'] ? h($sg['author_name']) : 'Collector'; ?>
            &middot; <?php echo h(date("d M Y", strtotime($sg['created_at']))); ?>
          </p>
          <?php if ($sg['notes']): ?>
            <p style="margin:8px 0 0;font-size:13px;line-height:1.5;"><?php echo h($sg['notes']); ?></p>
          <?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php include "choice_footer.php"; ?>

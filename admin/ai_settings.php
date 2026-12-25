<?php
// admin/ai_settings.php - Manage AI valuation reference notes & usage settings.
require_once "admin_check.php";
require_once "admin_helpers.php";
require_once __DIR__ . "/../site_settings.php";

$errors = [];
$editing_ref = null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Session expired. Please try again.";
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'save_ai_settings') {
            $daily_limit = (int)($_POST['ai_daily_limit'] ?? 40);
            if ($daily_limit < 1 || $daily_limit > 1000) {
                $errors[] = "Daily message limit must be between 1 and 1000.";
            } else {
                $img_enabled = isset($_POST['ai_image_enabled']) ? '1' : '0';
                $disclaimer  = trim($_POST['ai_valuation_disclaimer'] ?? '');
                if ($disclaimer === '') {
                    $disclaimer = 'Values shown are indicative INR estimates based on available reference information, not guaranteed selling prices.';
                }
                revvy_save_site_setting($conn, 'ai_daily_limit', (string)$daily_limit);
                revvy_save_site_setting($conn, 'ai_image_enabled', $img_enabled);
                revvy_save_site_setting($conn, 'ai_valuation_disclaimer', $disclaimer);
                header("Location: ai_settings.php?saved=1");
                exit;
            }
        }

        if ($action === 'save_ref') {
            $ref_id     = (int)($_POST['ref_id'] ?? 0);
            $model_name = trim($_POST['model_name'] ?? '');
            $brand      = trim($_POST['brand'] ?? 'Hot Wheels');
            $packaging  = trim($_POST['packaging'] ?? 'carded');
            $min_raw    = trim($_POST['est_min_inr'] ?? '');
            $max_raw    = trim($_POST['est_max_inr'] ?? '');
            $notes      = trim($_POST['notes'] ?? '');

            if ($model_name === '' || strlen($model_name) > 150) {
                $errors[] = "Model name is required (max 150 characters).";
            }
            if (!in_array($packaging, ['carded', 'boxed', 'loose', 'any'], true)) {
                $packaging = 'any';
            }
            if (!is_numeric($min_raw) || !is_numeric($max_raw) || (float)$min_raw < 0 || (float)$max_raw < (float)$min_raw) {
                $errors[] = "Please enter a valid INR range (Min >= 0 and Max >= Min).";
            }

            if (empty($errors)) {
                $min_val = (float)$min_raw;
                $max_val = (float)$max_raw;
                if ($ref_id > 0) {
                    $stmt = $conn->prepare(
                        "UPDATE ai_reference_notes
                         SET model_name = ?, brand = ?, packaging = ?, est_min_inr = ?, est_max_inr = ?, notes = ?
                         WHERE ref_id = ?"
                    );
                    $stmt->bind_param("sssddsi", $model_name, $brand, $packaging, $min_val, $max_val, $notes, $ref_id);
                    $stmt->execute();
                    $stmt->close();
                } else {
                    $stmt = $conn->prepare(
                        "INSERT INTO ai_reference_notes (model_name, brand, packaging, est_min_inr, est_max_inr, notes)
                         VALUES (?, ?, ?, ?, ?, ?)"
                    );
                    $stmt->bind_param("sssdds", $model_name, $brand, $packaging, $min_val, $max_val, $notes);
                    $stmt->execute();
                    $stmt->close();
                }
                header("Location: ai_settings.php?ref_saved=1");
                exit;
            }
        }

        if ($action === 'delete_ref') {
            $ref_id = (int)($_POST['ref_id'] ?? 0);
            if ($ref_id > 0) {
                $stmt = $conn->prepare("DELETE FROM ai_reference_notes WHERE ref_id = ?");
                $stmt->bind_param("i", $ref_id);
                $stmt->execute();
                $stmt->close();
                header("Location: ai_settings.php?ref_deleted=1");
                exit;
            }
        }
    }
}

if (isset($_GET['edit_ref'])) {
    $eid = (int)$_GET['edit_ref'];
    $stmt = $conn->prepare("SELECT * FROM ai_reference_notes WHERE ref_id = ?");
    $stmt->bind_param("i", $eid);
    $stmt->execute();
    $editing_ref = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$settings = revvy_get_site_settings($conn);
$refs = [];
$res = $conn->query("SELECT * FROM ai_reference_notes ORDER BY updated_at DESC, ref_id DESC");
if ($res) {
    $refs = $res->fetch_all(MYSQLI_ASSOC);
}

$today_msgs = 0;
try {
    $rm = $conn->query("SELECT COUNT(*) AS c FROM ai_messages WHERE role = 'user' AND DATE(created_at) = CURDATE()");
    if ($rm) {
        $today_msgs = (int)$rm->fetch_assoc()['c'];
    }
} catch (Throwable $e) {}

$page_title = "AI Settings - Admin - REVVY.IN";
$tab = "ai_settings";
include "admin_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">REVVY AI ADMINISTRATION</span>
    <h2>AI SETTINGS &amp; <em>REFERENCES.</em></h2>
  </div>
  <p>Configure daily AI usage limits, image identification access, and Indian-market INR valuation reference notes used by REVVY AI.</p>
</div>

<?php if (isset($_GET['saved'])): ?>
  <div class="alert alert-success"><p>AI usage settings saved.</p></div>
<?php endif; ?>
<?php if (isset($_GET['ref_saved'])): ?>
  <div class="alert alert-success"><p>Valuation reference note saved.</p></div>
<?php endif; ?>
<?php if (isset($_GET['ref_deleted'])): ?>
  <div class="alert alert-success"><p>Valuation reference note removed.</p></div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-error"><?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?></div>
<?php endif; ?>

<div class="admin-kpis" style="margin-bottom:22px;">
  <div class="kpi-card">
    <div>
      <b><?php echo $today_msgs; ?></b>
      <span>User AI Messages Today</span>
      <small>Across all collectors</small>
    </div>
  </div>
  <div class="kpi-card">
    <div>
      <b><?php echo (int)$settings['ai_daily_limit']; ?></b>
      <span>Daily Limit / User</span>
      <small>Enforced in ai/api.php</small>
    </div>
  </div>
  <div class="kpi-card">
    <div>
      <b><?php echo $settings['ai_image_enabled'] === '1' ? 'ON' : 'OFF'; ?></b>
      <span>Image Identification</span>
      <small>Photo upload &amp; search</small>
    </div>
  </div>
  <div class="kpi-card">
    <div>
      <b><?php echo count($refs); ?></b>
      <span>Reference Notes</span>
      <small>INR valuation guidance</small>
    </div>
  </div>
</div>

<section class="admin-panel" style="margin-bottom:24px;">
  <div class="panel-head">
    <h3>USAGE SETTINGS &amp; DISCLAIMER</h3>
    <a href="../ai/index.php">Open REVVY AI ↗</a>
  </div>
  <form method="POST" action="ai_settings.php" style="display:grid;gap:14px;">
    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
    <input type="hidden" name="action" value="save_ai_settings">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;align-items:end;">
      <div>
        <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">Daily Message Limit per User</label>
        <input type="number" name="ai_daily_limit" min="1" max="1000" value="<?php echo h($settings['ai_daily_limit']); ?>" style="width:100%;padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
      </div>
      <div>
        <label style="display:flex;align-items:center;gap:8px;font-size:13px;font-weight:600;padding:10px 0;">
          <input type="checkbox" name="ai_image_enabled" value="1" <?php echo $settings['ai_image_enabled'] === '1' ? 'checked' : ''; ?>>
          Enable photo upload &amp; AI car identification
        </label>
      </div>
    </div>
    <div>
      <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">Valuation Estimate Disclaimer (shown to AI &amp; users)</label>
      <textarea name="ai_valuation_disclaimer" rows="2" style="width:100%;padding:10px 12px;border:1px solid var(--line);border-radius:8px;font-family:inherit;"><?php echo h($settings['ai_valuation_disclaimer']); ?></textarea>
    </div>
    <div>
      <button type="submit" class="btn btn-primary">Save AI Settings</button>
    </div>
  </form>
</section>

<section class="admin-panel" style="margin-bottom:24px;">
  <div class="panel-head">
    <h3><?php echo $editing_ref ? 'EDIT REFERENCE NOTE' : 'ADD INR VALUATION REFERENCE NOTE'; ?></h3>
    <?php if ($editing_ref): ?><a href="ai_settings.php">Cancel Edit</a><?php endif; ?>
  </div>
  <form method="POST" action="ai_settings.php" style="display:grid;gap:12px;">
    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
    <input type="hidden" name="action" value="save_ref">
    <input type="hidden" name="ref_id" value="<?php echo $editing_ref ? (int)$editing_ref['ref_id'] : 0; ?>">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;">
      <div>
        <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">Model Name *</label>
        <input type="text" name="model_name" required maxlength="150" placeholder="e.g. Nissan Skyline GT-R R34" value="<?php echo h($editing_ref['model_name'] ?? ''); ?>" style="width:100%;padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
      </div>
      <div>
        <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">Brand</label>
        <input type="text" name="brand" maxlength="80" placeholder="Hot Wheels" value="<?php echo h($editing_ref['brand'] ?? 'Hot Wheels'); ?>" style="width:100%;padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
      </div>
      <div>
        <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">Packaging</label>
        <?php $pk = $editing_ref['packaging'] ?? 'carded'; ?>
        <select name="packaging" style="width:100%;padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
          <option value="carded" <?php echo $pk === 'carded' ? 'selected' : ''; ?>>Carded</option>
          <option value="boxed"  <?php echo $pk === 'boxed'  ? 'selected' : ''; ?>>Boxed</option>
          <option value="loose"  <?php echo $pk === 'loose'  ? 'selected' : ''; ?>>Loose</option>
          <option value="any"    <?php echo $pk === 'any'    ? 'selected' : ''; ?>>Any</option>
        </select>
      </div>
      <div>
        <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">Est. Min (₹) *</label>
        <input type="number" step="1" min="0" name="est_min_inr" required value="<?php echo h($editing_ref['est_min_inr'] ?? ''); ?>" placeholder="450" style="width:100%;padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
      </div>
      <div>
        <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">Est. Max (₹) *</label>
        <input type="number" step="1" min="0" name="est_max_inr" required value="<?php echo h($editing_ref['est_max_inr'] ?? ''); ?>" placeholder="950" style="width:100%;padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
      </div>
    </div>
    <div>
      <label style="display:block;font-size:12px;font-weight:700;margin-bottom:5px;">Notes / Series / Market Context</label>
      <input type="text" name="notes" maxlength="300" placeholder="e.g. Fast & Furious Premium; higher demand for mint blister" value="<?php echo h($editing_ref['notes'] ?? ''); ?>" style="width:100%;padding:9px 11px;border:1px solid var(--line);border-radius:8px;">
    </div>
    <div>
      <button type="submit" class="btn btn-primary"><?php echo $editing_ref ? 'Update Reference Note' : 'Add Reference Note'; ?></button>
    </div>
  </form>
</section>

<section class="admin-panel">
  <div class="panel-head">
    <h3>SAVED REFERENCE NOTES (<?php echo count($refs); ?>)</h3>
  </div>
  <?php if (empty($refs)): ?>
    <p class="empty-note">No reference notes added yet. Add Indian-market INR price ranges above so REVVY AI can cite them in valuation answers.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead>
          <tr><th>Model</th><th>Brand</th><th>Packaging</th><th>INR Range</th><th>Notes</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($refs as $r): ?>
            <tr>
              <td><strong><?php echo h($r['model_name']); ?></strong></td>
              <td><?php echo h($r['brand']); ?></td>
              <td><span class="a-badge"><?php echo h(ucfirst($r['packaging'])); ?></span></td>
              <td>&#8377;<?php echo number_format((float)$r['est_min_inr'], 0); ?> – &#8377;<?php echo number_format((float)$r['est_max_inr'], 0); ?></td>
              <td><span class="td-sub"><?php echo $r['notes'] ? h($r['notes']) : '—'; ?></span></td>
              <td>
                <div class="row-actions">
                  <a class="btn btn-outline btn-xs" href="ai_settings.php?edit_ref=<?php echo (int)$r['ref_id']; ?>">Edit</a>
                  <form method="POST" action="ai_settings.php" onsubmit="return confirm('Delete this reference note?');">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="action" value="delete_ref">
                    <input type="hidden" name="ref_id" value="<?php echo (int)$r['ref_id']; ?>">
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

<?php include "admin_footer.php"; ?>

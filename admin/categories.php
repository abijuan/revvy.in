<?php
// admin/categories.php - Manage parent categories & subcategories (renaming syncs linked products).
require_once "admin_check.php";
require_once "admin_helpers.php";

$errors = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Session expired. Please try again.";
    } else {
        $action      = $_POST['action'] ?? '';
        $category_id = (int)($_POST['category_id'] ?? 0);

        if ($action === 'toggle_status' && $category_id > 0) {
            $stmt = $conn->prepare("UPDATE categories SET status = IF(status='active','inactive','active') WHERE category_id = ?");
            $stmt->bind_param("i", $category_id);
            $stmt->execute();
            $stmt->close();
            header("Location: categories.php?updated=1");
            exit;
        }

        if ($action === 'delete_category' && $category_id > 0) {
            $delSubs = $conn->prepare("DELETE FROM categories WHERE parent_id = ?");
            $delSubs->bind_param("i", $category_id);
            $delSubs->execute();
            $delSubs->close();

            $stmt = $conn->prepare("DELETE FROM categories WHERE category_id = ?");
            $stmt->bind_param("i", $category_id);
            $stmt->execute();
            $stmt->close();
            header("Location: categories.php?deleted=1");
            exit;
        }

        if ($action === 'save_category') {
            $name      = trim($_POST['category_name'] ?? "");
            $parentRaw = (int)($_POST['parent_id'] ?? 0);
            $parent_id = $parentRaw > 0 ? $parentRaw : null;
            $desc      = trim($_POST['description'] ?? "");
            $status    = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

            if ($category_id > 0 && $parent_id === $category_id) {
                $parent_id = null;
            }
            if ($name === "" || strlen($name) > 100) {
                $errors[] = "Please enter a category name (max 100 characters).";
            }
            if (strlen($desc) > 255) {
                $errors[] = "Description can be at most 255 characters.";
            }

            if (empty($errors)) {
                $desc_val = $desc === "" ? null : $desc;
                try {
                    if ($category_id > 0) {
                        $oldStmt = $conn->prepare("SELECT category_name, parent_id FROM categories WHERE category_id = ?");
                        $oldStmt->bind_param("i", $category_id);
                        $oldStmt->execute();
                        $oldRow = $oldStmt->get_result()->fetch_assoc();
                        $oldStmt->close();

                        $stmt = $conn->prepare("UPDATE categories SET category_name=?, parent_id=?, description=?, status=? WHERE category_id=?");
                        $stmt->bind_param("sissi", $name, $parent_id, $desc_val, $status, $category_id);
                        $stmt->execute();
                        $stmt->close();

                        if ($oldRow && $oldRow['category_name'] !== $name) {
                            $oldName = $oldRow['category_name'];
                            if (empty($oldRow['parent_id'])) {
                                $pUpd = $conn->prepare("UPDATE products SET category = ? WHERE category = ?");
                                $pUpd->bind_param("ss", $name, $oldName);
                                $pUpd->execute();
                                $pUpd->close();
                            } else {
                                $pUpd = $conn->prepare("UPDATE products SET subcategory = ? WHERE subcategory = ?");
                                $pUpd->bind_param("ss", $name, $oldName);
                                $pUpd->execute();
                                $pUpd->close();
                            }
                        }

                        header("Location: categories.php?updated=1");
                        exit;
                    } else {
                        $stmt = $conn->prepare("INSERT INTO categories (category_name, parent_id, description, status) VALUES (?, ?, ?, ?)");
                        $stmt->bind_param("siss", $name, $parent_id, $desc_val, $status);
                        $stmt->execute();
                        $stmt->close();
                        header("Location: categories.php?saved=1");
                        exit;
                    }
                } catch (mysqli_sql_exception $e) {
                    $errors[] = "Could not save category: " . $e->getMessage();
                }
            }
        }
    }
}

$edit_cat = null;
if (isset($_GET['edit'])) {
    $eid = (int)$_GET['edit'];
    $stmt = $conn->prepare("SELECT * FROM categories WHERE category_id = ?");
    $stmt->bind_param("i", $eid);
    $stmt->execute();
    $edit_cat = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$prefill_parent = (int)($_GET['add_sub'] ?? 0);

$all_rows = $conn->query(
    "SELECT c.*, p.category_name AS parent_name,
            (SELECT COUNT(*) FROM products pr WHERE pr.category = c.category_name OR pr.subcategory = c.category_name) AS product_count
     FROM categories c
     LEFT JOIN categories p ON p.category_id = c.parent_id
     ORDER BY FIELD(COALESCE(p.category_name, c.category_name), 'Hotwheels', 'Majorette', 'CCA', 'Mini GT'),
              COALESCE(p.category_name, c.category_name) ASC,
              (c.parent_id IS NOT NULL) ASC,
              FIELD(c.category_name, 'Mainlines', 'Silver Series', 'Premium', 'Team Transport'),
              c.category_name ASC"
)->fetch_all(MYSQLI_ASSOC);

$parent_cats = array_values(array_filter($all_rows, static fn($r) => empty($r['parent_id'])));

$page_title = "Categories - Admin - REVVY.IN";
$tab = "categories";
include "admin_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">E-COMMERCE STORE</span>
    <h2>CATEGORIES &amp; <em>SUBCATEGORIES.</em></h2>
  </div>
  <p>Manage parent categories (Hotwheels, Majorette, CCA, Mini GT) and nested sub-categories (Mainlines, Silver Series, Premium, Team Transport). Renaming automatically updates linked products.</p>
</div>

<?php if (isset($_GET['saved'])): ?><div class="alert alert-success"><p>Category saved.</p></div><?php endif; ?>
<?php if (isset($_GET['updated'])): ?><div class="alert alert-success"><p>Category updated.</p></div><?php endif; ?>
<?php if (isset($_GET['deleted'])): ?><div class="alert alert-success"><p>Category deleted.</p></div><?php endif; ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-error"><?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?></div>
<?php endif; ?>

<section class="admin-panel" id="categoryForm">
  <div class="panel-head">
    <h3><?php echo $edit_cat ? 'EDIT: ' . h($edit_cat['category_name']) : ($prefill_parent > 0 ? 'ADD SUB-CATEGORY' : 'ADD CATEGORY / SUB-CATEGORY'); ?></h3>
    <?php if ($edit_cat || $prefill_parent > 0): ?><a href="categories.php">Cancel</a><?php endif; ?>
  </div>
  <form method="POST" action="categories.php">
    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
    <input type="hidden" name="action" value="save_category">
    <?php if ($edit_cat): ?><input type="hidden" name="category_id" value="<?php echo (int)$edit_cat['category_id']; ?>"><?php endif; ?>

    <div class="admin-filter" style="margin-bottom:0;">
      <input type="text" name="category_name" placeholder="Name (e.g. Hotwheels or Mainlines) *" required value="<?php echo h($edit_cat['category_name'] ?? ''); ?>">
      <select name="parent_id">
        <option value="0">— Parent Category —</option>
        <?php foreach ($parent_cats as $pc): ?>
          <?php if ($edit_cat && (int)$edit_cat['category_id'] === (int)$pc['category_id']) continue; ?>
          <?php $selParent = $edit_cat ? (int)($edit_cat['parent_id'] ?? 0) : $prefill_parent; ?>
          <option value="<?php echo (int)$pc['category_id']; ?>" <?php echo ($selParent === (int)$pc['category_id']) ? 'selected' : ''; ?>>
            Sub-category of <?php echo h($pc['category_name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
      <input type="text" name="description" placeholder="Short description (optional)" value="<?php echo h($edit_cat['description'] ?? ''); ?>">
      <select name="status">
        <option value="active"   <?php echo ($edit_cat['status'] ?? 'active') === 'active'   ? 'selected' : ''; ?>>Active</option>
        <option value="inactive" <?php echo ($edit_cat['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
      </select>
      <button type="submit" class="btn btn-primary"><?php echo $edit_cat ? 'Save Changes' : '+ Add'; ?></button>
    </div>
  </form>
</section>

<section class="admin-panel">
  <?php if (empty($all_rows)): ?>
    <p class="empty-note">No categories yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="admin-table">
        <thead>
          <tr><th>Name</th><th>Type / Parent</th><th>Description</th><th>Products</th><th>Status</th><th>Actions</th></tr>
        </thead>
        <tbody>
          <?php foreach ($all_rows as $c): ?>
            <tr>
              <td>
                <?php if (!empty($c['parent_id'])): ?><span style="color:var(--muted);margin-right:6px;">↳</span><?php endif; ?>
                <strong><?php echo h($c['category_name']); ?></strong>
              </td>
              <td>
                <?php if (!empty($c['parent_name'])): ?>
                  <span class="a-badge">Sub of <?php echo h($c['parent_name']); ?></span>
                <?php else: ?>
                  <span class="a-badge a-badge-dark">Parent</span>
                <?php endif; ?>
              </td>
              <td><?php echo $c['description'] ? h($c['description']) : '-'; ?></td>
              <td><?php echo (int)$c['product_count']; ?></td>
              <td>
                <span class="a-badge <?php echo $c['status'] === 'active' ? 'a-badge-ok' : 'a-badge-dark'; ?>">
                  <?php echo h(ucfirst($c['status'])); ?>
                </span>
              </td>
              <td>
                <div class="row-actions">
                  <a class="btn btn-outline btn-xs" href="categories.php?edit=<?php echo (int)$c['category_id']; ?>#categoryForm">Edit</a>
                  <?php if (empty($c['parent_id'])): ?>
                    <a class="btn btn-outline btn-xs" href="categories.php?add_sub=<?php echo (int)$c['category_id']; ?>#categoryForm">+ Sub</a>
                  <?php endif; ?>
                  <form method="POST" action="categories.php">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="category_id" value="<?php echo (int)$c['category_id']; ?>">
                    <input type="hidden" name="action" value="toggle_status">
                    <button type="submit" class="btn btn-outline btn-xs"><?php echo $c['status'] === 'active' ? 'Hide' : 'Activate'; ?></button>
                  </form>
                  <form method="POST" action="categories.php" onsubmit="return confirm('Delete this category (and any sub-categories)?');">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="category_id" value="<?php echo (int)$c['category_id']; ?>">
                    <input type="hidden" name="action" value="delete_category">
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

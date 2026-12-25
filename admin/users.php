<?php
// admin/users.php - Manage registered users & roles.
require_once "admin_check.php";
require_once "admin_helpers.php";

$admin_id = (int)$_SESSION['user_id'];
$errors   = [];
$msg      = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!csrf_ok()) {
        $errors[] = "Session expired. Please try again.";
    } else {
        $action    = $_POST['action'] ?? '';
        $target_id = (int)($_POST['user_id'] ?? 0);

        if ($target_id === $admin_id) {
            $errors[] = "You cannot change your own role or delete your own admin account.";
        } elseif ($target_id > 0) {
            if ($action === 'toggle_role') {
                $new_role = ($_POST['new_role'] ?? '') === 'admin' ? 'admin' : 'user';
                $stmt = $conn->prepare("UPDATE users SET role = ? WHERE user_id = ?");
                $stmt->bind_param("si", $new_role, $target_id);
                $stmt->execute();
                $stmt->close();
                header("Location: users.php?updated=1");
                exit;
            }
            if ($action === 'delete_user') {
                $stmt = $conn->prepare("DELETE FROM users WHERE user_id = ?");
                $stmt->bind_param("i", $target_id);
                $stmt->execute();
                $stmt->close();
                header("Location: users.php?deleted=1");
                exit;
            }
        }
    }
}

$q    = trim($_GET['q'] ?? "");
$role = $_GET['role'] ?? "";

$sql = "SELECT u.user_id, u.full_name, u.email, u.phone, u.role, u.created_at,
               (SELECT COUNT(*) FROM garage_items gi WHERE gi.user_id = u.user_id) AS garage_count,
               (SELECT COUNT(*) FROM market_listings ml WHERE ml.user_id = u.user_id) AS market_count
        FROM users u
        WHERE 1 = 1";
$types  = "";
$params = [];

if ($q !== "") {
    $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ?)";
    $like = "%" . $q . "%";
    $types .= "ss";
    array_push($params, $like, $like);
}
if (in_array($role, ['user', 'admin'], true)) {
    $sql .= " AND u.role = ?";
    $types .= "s";
    $params[] = $role;
} else {
    $role = "";
}
$sql .= " ORDER BY u.created_at DESC";

$stmt = $conn->prepare($sql);
if ($types !== "") {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$page_title = "Users - Admin - REVVY.IN";
$tab = "users";
include "admin_header.php";
?>

<div class="section-heading">
  <div>
    <span class="eyebrow">USER MANAGEMENT</span>
    <h2>REGISTERED <em>USERS.</em></h2>
  </div>
  <p>View collectors, promote or demote admin accounts, and remove spam users.</p>
</div>

<?php if (isset($_GET['updated'])): ?>
  <div class="alert alert-success"><p>User role updated.</p></div>
<?php endif; ?>
<?php if (isset($_GET['deleted'])): ?>
  <div class="alert alert-success"><p>User deleted.</p></div>
<?php endif; ?>
<?php if (!empty($errors)): ?>
  <div class="alert alert-error"><?php foreach ($errors as $e): ?><p><?php echo h($e); ?></p><?php endforeach; ?></div>
<?php endif; ?>

<form class="admin-filter" method="GET" action="users.php">
  <input type="text" name="q" placeholder="Search by name or email" value="<?php echo h($q); ?>">
  <select name="role">
    <option value="">All roles</option>
    <option value="user"  <?php echo $role === 'user'  ? 'selected' : ''; ?>>Collectors (user)</option>
    <option value="admin" <?php echo $role === 'admin' ? 'selected' : ''; ?>>Admins</option>
  </select>
  <button type="submit" class="btn btn-outline">Filter</button>
</form>

<section class="admin-panel">
  <div class="table-wrap">
    <table class="admin-table">
      <thead>
        <tr>
          <th>User</th>
          <th>Phone</th>
          <th>Garage</th>
          <th>Listings</th>
          <th>Role</th>
          <th>Joined</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $u):
            $is_self = ((int)$u['user_id'] === $admin_id);
        ?>
          <tr>
            <td>
              <strong><?php echo h($u['full_name']); ?></strong>
              <?php if ($is_self): ?><span class="a-badge a-badge-red">You</span><?php endif; ?>
              <span class="td-sub"><?php echo h($u['email']); ?></span>
            </td>
            <td><?php echo $u['phone'] ? h($u['phone']) : '-'; ?></td>
            <td><?php echo (int)$u['garage_count']; ?> cars</td>
            <td><?php echo (int)$u['market_count']; ?> posts</td>
            <td>
              <span class="a-badge <?php echo $u['role'] === 'admin' ? 'a-badge-dark' : ''; ?>">
                <?php echo h(ucfirst($u['role'])); ?>
              </span>
            </td>
            <td><?php echo h(date("d M Y", strtotime($u['created_at']))); ?></td>
            <td>
              <?php if ($is_self): ?>
                <span class="td-sub">Current session</span>
              <?php else: ?>
                <div class="row-actions">
                  <form method="POST" action="users.php">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="user_id" value="<?php echo (int)$u['user_id']; ?>">
                    <input type="hidden" name="action" value="toggle_role">
                    <input type="hidden" name="new_role" value="<?php echo $u['role'] === 'admin' ? 'user' : 'admin'; ?>">
                    <button type="submit" class="btn btn-outline btn-xs">
                      <?php echo $u['role'] === 'admin' ? 'Make User' : 'Make Admin'; ?>
                    </button>
                  </form>
                  <form method="POST" action="users.php" onsubmit="return confirm('Delete this user and all their data?');">
                    <input type="hidden" name="csrf" value="<?php echo h(csrf_token()); ?>">
                    <input type="hidden" name="user_id" value="<?php echo (int)$u['user_id']; ?>">
                    <input type="hidden" name="action" value="delete_user">
                    <button type="submit" class="btn btn-outline btn-xs btn-danger">Delete</button>
                  </form>
                </div>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php include "admin_footer.php"; ?>

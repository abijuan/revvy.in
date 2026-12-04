<?php
require_once "db.php";

if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$errors = [];
$full_name = "";
$email = "";
$phone = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $full_name = trim($_POST["full_name"] ?? "");
    $email     = trim($_POST["email"] ?? "");
    $phone     = trim($_POST["phone"] ?? "");
    $password  = $_POST["password"] ?? "";
    $confirm   = $_POST["confirm_password"] ?? "";

    if ($full_name === "" || strlen($full_name) > 100) {
        $errors[] = "Please enter your full name (max 100 characters).";
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $errors[] = "Please enter a valid email address.";
    }
    if ($phone !== "" && !preg_match('/^[0-9+]{7,15}$/', $phone)) {
        $errors[] = "Phone must be 7 to 15 digits (numbers only, optional + at start).";
    }
    if (strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters.";
    }
    if ($password !== $confirm) {
        $errors[] = "Passwords do not match.";
    }

    if (empty($errors)) {
        $stmt = $conn->prepare("SELECT user_id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows > 0) {
            $errors[] = "This email is already registered. Please log in.";
        }
        $stmt->close();
    }

    if (empty($errors)) {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        $phone_value = ($phone === "") ? null : $phone;

        try {
            $stmt = $conn->prepare(
                "INSERT INTO users (full_name, email, phone, password_hash) VALUES (?, ?, ?, ?)"
            );
            $stmt->bind_param("ssss", $full_name, $email, $phone_value, $password_hash);
            $stmt->execute();
            $stmt->close();

            header("Location: login.php?registered=1");
            exit;
        } catch (mysqli_sql_exception $e) {
            $errors[] = "Could not create account. Error: " . $e->getMessage();
        }
    }
}

$page_title = "Join REVVY.IN";
include "header.php";
?>

<section class="auth-wrap">
    <div class="auth-side">
        <span class="eyebrow">JOIN THE GARAGE</span>
        <h2>START YOUR <em>COLLECTION.</em></h2>
        <p>Create your free REVVY account to shop, trade with other collectors, and keep track of every car you own.</p>
        <div class="auth-stamp">REV<span>VY</span></div>
    </div>

    <div class="auth-form-area">
        <div class="auth-card">
            <h1>CREATE ACCOUNT</h1>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-error">
                    <?php foreach ($errors as $e): ?>
                        <p><?php echo htmlspecialchars($e); ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="register.php">
                <label for="full_name">Full Name</label>
                <input type="text" id="full_name" name="full_name" value="<?php echo htmlspecialchars($full_name); ?>" required>

                <label for="email">Email</label>
                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>

                <label for="phone">Phone (optional)</label>
                <input type="text" id="phone" name="phone" value="<?php echo htmlspecialchars($phone); ?>">

                <label for="password">Password (min 8 characters)</label>
                <input type="password" id="password" name="password" required>

                <label for="confirm_password">Confirm Password</label>
                <input type="password" id="confirm_password" name="confirm_password" required>

                <button type="submit" class="btn btn-primary">Register</button>
            </form>

            <p class="auth-note">Already a member? <a href="login.php">Log in</a></p>
        </div>
    </div>
</section>

<?php include "footer.php"; ?>

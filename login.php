<?php
require_once "db.php";

if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$error = "";
$error_unverified = false;
$email = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email    = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    if ($email === "" || $password === "") {
        $error = "Please enter email and password.";
    } else {
        $stmt = $conn->prepare(
            "SELECT user_id, full_name, email, password_hash, role, is_verified FROM users WHERE email = ?"
        );
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();
        $stmt->close();

        if ($user && password_verify($password, $user["password_hash"])) {
            if ((int)($user["is_verified"] ?? 0) !== 1) {
                $_SESSION["verify_email"] = $user["email"];
                $error_unverified = true;
            } else {
                session_regenerate_id(true);
                $_SESSION["user_id"]   = $user["user_id"];
                $_SESSION["full_name"] = $user["full_name"];
                $_SESSION["role"]      = $user["role"];

                header("Location: index.php");
                exit;
            }
        } else {
            $error = "Wrong email or password.";
        }
    }
}

$page_title = "Log in - REVVY.IN";
include "header.php";
?>

<section class="auth-wrap">
    <div class="auth-side">
        <span class="eyebrow">WELCOME BACK</span>
        <h2>BACK TO THE <em>GARAGE.</em></h2>
        <p>Log in to order from the store, list cars for sale, post your wish list and manage your collection.</p>
        <div class="auth-stamp">REV<span>VY</span></div>
    </div>

    <div class="auth-form-area">
        <div class="auth-card">
            <h1>LOG IN</h1>

            <?php if (isset($_GET["registered"])): ?>
                <div class="alert alert-success"><p>Account created! Please log in.</p></div>
            <?php endif; ?>

            <?php if (isset($_GET["loggedout"])): ?>
                <div class="alert alert-success"><p>You have been logged out.</p></div>
            <?php endif; ?>

            <?php if ($error_unverified): ?>
                <div class="alert alert-error">
                    <p>Your email is not verified yet. <a href="verify_otp.php" style="font-weight:700;text-decoration:underline;color:inherit;">Enter your 6-digit OTP here →</a></p>
                </div>
            <?php endif; ?>
            <?php if (isset($_GET["verified"])): ?>
                <div class="alert alert-success"><p>Email verified! You can now log in.</p></div>
            <?php endif; ?>
            <?php if ($error !== ""): ?>
                <div class="alert alert-error"><p><?php echo htmlspecialchars($error); ?></p></div>
            <?php endif; ?>

            <form method="POST" action="login.php">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" required>

                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
                <div style="text-align:right;margin:-6px 0 12px;">
                    <a href="forgot_password.php" style="font-size:12px;color:#e5242a;font-weight:600;text-decoration:none;">Forgot Password?</a>
                </div>

                <button type="submit" class="btn btn-primary">Log in</button>
            </form>

            <p class="auth-note">New here? <a href="register.php">Create an account</a></p>
        </div>
    </div>
</section>

<?php include "footer.php"; ?>

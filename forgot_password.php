<?php
require_once "db.php";
require_once "mail_helper.php";

$error = "";
$email = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST["email"] ?? "");

    if ($email === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid registered email address.";
    } else {
        $stmt = $conn->prepare("SELECT user_id, email FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            $error = "No account found with that email address.";
        } else {
            $otp     = (string) random_int(100000, 999999);
            $expires = date("Y-m-d H:i:s", time() + 900); // 15 minutes

            $upd = $conn->prepare("UPDATE users SET reset_otp = ?, reset_otp_expires = ? WHERE user_id = ?");
            $uid = (int)$user["user_id"];
            $upd->bind_param("ssi", $otp, $expires, $uid);
            $upd->execute();
            $upd->close();

            $sent = revvy_send_reset_otp_email($user["email"], $otp);
            $_SESSION["reset_email"] = $user["email"];

            if (!empty($sent["ok"])) {
                header("Location: reset_password.php?sent=1");
                exit;
            } else {
                header("Location: reset_password.php?mail_warn=1");
                exit;
            }
        }
    }
}

$page_title = "Forgot Password - REVVY.IN";
include "header.php";
?>

<section class="auth-wrap">
    <div class="auth-side">
        <span class="eyebrow">ACCOUNT RECOVERY</span>
        <h2>RESET YOUR <em>ACCESS.</em></h2>
        <p>Enter your registered email and we will send you a 6-digit OTP to safely reset your password.</p>
        <div class="auth-stamp">REV<span>VY</span></div>
    </div>

    <div class="auth-form-area">
        <div class="auth-card">
            <h1>FORGOT PASSWORD</h1>

            <?php if ($error !== ""): ?>
                <div class="alert alert-error"><p><?php echo htmlspecialchars($error); ?></p></div>
            <?php endif; ?>

            <form method="POST" action="forgot_password.php">
                <label for="email">Registered Email</label>
                <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email); ?>" placeholder="you@example.com" required>

                <button type="submit" class="btn btn-primary">Send Reset OTP</button>
            </form>

            <p class="auth-note">Remembered it? <a href="login.php">Back to Log in</a></p>
        </div>
    </div>
</section>

<?php include "footer.php"; ?>

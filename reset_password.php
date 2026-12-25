<?php
require_once "db.php";

$email = $_SESSION["reset_email"] ?? "";
$error = "";
$success = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email    = trim($_POST["email"] ?? $email);
    $otp      = trim($_POST["otp"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm  = $_POST["confirm_password"] ?? "";

    if ($email === "" || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter your registered email address.";
    } elseif (!preg_match('/^\d{6}$/', $otp)) {
        $error = "Please enter the 6-digit OTP sent to your email.";
    } elseif (strlen($password) < 6) {
        $error = "New password must be at least 6 characters.";
    } elseif ($password !== $confirm) {
        $error = "New password and confirmation do not match.";
    } else {
        $stmt = $conn->prepare(
            "SELECT user_id, reset_otp, reset_otp_expires FROM users WHERE email = ? LIMIT 1"
        );
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user || empty($user["reset_otp"]) || !hash_equals((string)$user["reset_otp"], $otp)) {
            $error = "Invalid OTP code. Please check your email and try again.";
        } elseif (!empty($user["reset_otp_expires"]) && strtotime($user["reset_otp_expires"]) < time()) {
            $error = "This OTP has expired. Please request a new one.";
        } else {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $uid     = (int)$user["user_id"];
            $upd     = $conn->prepare(
                "UPDATE users SET password_hash = ?, reset_otp = NULL, reset_otp_expires = NULL WHERE user_id = ?"
            );
            $upd->bind_param("si", $newHash, $uid);
            $upd->execute();
            $upd->close();

            unset($_SESSION["reset_email"]);
            $success = true;
        }
    }
}

$page_title = "Reset Password - REVVY.IN";
include "header.php";
?>

<section class="auth-wrap">
    <div class="auth-side">
        <span class="eyebrow">ACCOUNT RECOVERY</span>
        <h2>SET A NEW <em>PASSWORD.</em></h2>
        <p>Enter the 6-digit code we emailed you and pick a strong new password for your REVVY.IN account.</p>
        <div class="auth-stamp">REV<span>VY</span></div>
    </div>

    <div class="auth-form-area">
        <div class="auth-card">
            <h1>RESET PASSWORD</h1>

            <?php if ($success): ?>
                <div class="alert alert-success">
                    <p>Password updated successfully! You can now log in with your new password.</p>
                </div>
                <a class="btn btn-primary" href="login.php" style="display:block;text-align:center;margin-top:12px;">Go to Log in &rarr;</a>
            <?php else: ?>
                <?php if (isset($_GET["sent"])): ?>
                    <div class="alert alert-success"><p>A 6-digit OTP has been sent to your email. It expires in 15 minutes.</p></div>
                <?php endif; ?>
                <?php if (isset($_GET["mail_warn"])): ?>
                    <div class="alert alert-error"><p>OTP generated, but the email could not be sent. Please check Gmail SMTP settings in <code>send_otp.php</code>.</p></div>
                <?php endif; ?>
                <?php if ($error !== ""): ?>
                    <div class="alert alert-error"><p><?php echo htmlspecialchars($error); ?></p></div>
                <?php endif; ?>

                <form method="POST" action="reset_password.php">
                    <?php if ($email === ""): ?>
                        <label for="email">Registered Email</label>
                        <input type="email" id="email" name="email" value="" required>
                    <?php else: ?>
                        <input type="hidden" name="email" value="<?php echo htmlspecialchars($email); ?>">
                        <p style="font-size:12.5px;color:#666;margin:0 0 12px;">Resetting password for <strong><?php echo htmlspecialchars($email); ?></strong></p>
                    <?php endif; ?>

                    <label for="otp">6-Digit OTP</label>
                    <input type="text" id="otp" name="otp" inputmode="numeric" maxlength="6" pattern="\d{6}" placeholder="123456" required style="letter-spacing:4px;font-weight:700;">

                    <label for="password">New Password</label>
                    <input type="password" id="password" name="password" minlength="6" required>

                    <label for="confirm_password">Confirm New Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" minlength="6" required>

                    <button type="submit" class="btn btn-primary">Update Password</button>
                </form>

                <p class="auth-note"><a href="forgot_password.php">Request a new OTP</a> &middot; <a href="login.php">Log in</a></p>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php include "footer.php"; ?>

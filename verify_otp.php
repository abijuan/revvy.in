<?php
// verify_otp.php - Simple 6-digit email OTP verification page.
require_once "db.php";

if (isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$email = trim((string)($_SESSION['verify_email'] ?? ''));
$notice = trim((string)($_SESSION['verify_notice'] ?? ''));
unset($_SESSION['verify_notice']);

$error = "";
$verified = false;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email    = trim((string)($_POST["email"] ?? $email));
    $otp_code = trim((string)($_POST["otp_code"] ?? ""));

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid registered email address.";
    } elseif (!preg_match('/^\d{6}$/', $otp_code)) {
        $error = "Please enter the exact 6-digit OTP code.";
    } else {
        $stmt = $conn->prepare("SELECT user_id, otp_code, is_verified FROM users WHERE email = ? LIMIT 1");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            $error = "No account found for that email address.";
        } elseif ((int)$user['is_verified'] === 1) {
            $verified = true;
            unset($_SESSION['verify_email']);
        } elseif ($user['otp_code'] !== null && hash_equals((string)$user['otp_code'], $otp_code)) {
            $uid = (int)$user['user_id'];
            $upd = $conn->prepare("UPDATE users SET is_verified = 1, otp_code = NULL WHERE user_id = ?");
            $upd->bind_param("i", $uid);
            $upd->execute();
            $upd->close();

            $verified = true;
            unset($_SESSION['verify_email']);
        } else {
            $error = "Incorrect OTP code. Please check your email and try again.";
        }
    }
}

$page_title = "Verify Email OTP - REVVY.IN";
include "header.php";
?>

<section class="auth-wrap">
    <div class="auth-side">
        <span class="eyebrow">EMAIL VERIFICATION</span>
        <h2>VERIFY YOUR <em>ACCOUNT.</em></h2>
        <p>Enter the 6-digit OTP sent to your email address to activate your REVVY.IN account and start collecting.</p>
        <div class="auth-stamp">REV<span>VY</span></div>
    </div>

    <div class="auth-form-area">
        <div class="auth-card">
            <h1>ENTER OTP</h1>

            <?php if ($verified): ?>
                <div class="alert alert-success">
                    <p>Your email has been verified! Your account is now active.</p>
                </div>
                <a class="btn btn-primary" href="login.php?verified=1" style="width:100%;text-align:center;">Proceed to Log in ↗</a>
            <?php else: ?>
                <?php if ($notice !== ""): ?>
                    <div class="alert alert-success"><p><?php echo htmlspecialchars($notice, ENT_QUOTES, 'UTF-8'); ?></p></div>
                <?php endif; ?>

                <?php if ($error !== ""): ?>
                    <div class="alert alert-error"><p><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p></div>
                <?php endif; ?>

                <form method="POST" action="verify_otp.php">
                    <label for="email">Registered Email</label>
                    <input type="email" id="email" name="email" value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>" required>

                    <label for="otp_code">6-Digit OTP Code</label>
                    <input
                        type="text"
                        id="otp_code"
                        name="otp_code"
                        maxlength="6"
                        inputmode="numeric"
                        pattern="\d{6}"
                        placeholder="123456"
                        required
                        style="letter-spacing:6px;font-size:20px;font-weight:700;text-align:center;"
                    >

                    <button type="submit" class="btn btn-primary" style="margin-top:12px;">Verify Email</button>
                </form>

                <p class="auth-note">Already verified? <a href="login.php">Log in</a></p>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php include "footer.php"; ?>

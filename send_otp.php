<?php
// send_otp.php - Sends a 6-digit email OTP using PHPMailer + Gmail SMTP.
//
// SETUP INSTRUCTIONS:
// 1. Download PHPMailer from https://github.com/PHPMailer/PHPMailer
// 2. Copy its `src/` folder into:  C:\xampp\htdocs\revvy\phpmailer\src\
//    (So PHPMailer.php, SMTP.php, Exception.php sit inside revvy/phpmailer/src/)
// 3. Replace GMAIL_USER and GMAIL_APP_PASSWORD below with your Gmail address
//    and your 16-character Google App Password (no spaces).

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if (!defined('REVVY_GMAIL_USER')) {
    define('REVVY_GMAIL_USER', 'revvy.in@gmail.com');         // <-- Paste your Gmail address here
}
if (!defined('REVVY_GMAIL_APP_PASSWORD')) {
    define('REVVY_GMAIL_APP_PASSWORD', 'mekfcvgapdfdnabr'); // <-- Paste 16-char Google App Password here
}
if (!defined('REVVY_GMAIL_FROM_NAME')) {
    define('REVVY_GMAIL_FROM_NAME', 'REVVY.IN');
}

function send_otp_email(string $toEmail, string $otpCode): array {
    $base = __DIR__ . '/phpmailer/src';
    $hasMailer = is_file($base . '/PHPMailer.php')
        && is_file($base . '/SMTP.php')
        && is_file($base . '/Exception.php');

    if (!$hasMailer) {
        return [
            'sent'  => false,
            'error' => 'PHPMailer files not found in revvy/phpmailer/src/. Please check UPDATE_GUIDE.txt.',
        ];
    }

    if (
        REVVY_GMAIL_USER === 'your_email@gmail.com'
        || REVVY_GMAIL_APP_PASSWORD === 'your_16char_app_pass'
        || trim(REVVY_GMAIL_USER) === ''
        || trim(REVVY_GMAIL_APP_PASSWORD) === ''
    ) {
        return [
            'sent'  => false,
            'error' => 'Gmail SMTP credentials are not configured yet in send_otp.php.',
        ];
    }

    require_once $base . '/Exception.php';
    require_once $base . '/PHPMailer.php';
    require_once $base . '/SMTP.php';

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = REVVY_GMAIL_USER;
        $mail->Password   = REVVY_GMAIL_APP_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom(REVVY_GMAIL_USER, REVVY_GMAIL_FROM_NAME);
        $mail->addAddress($toEmail);

        $mail->isHTML(true);
        $mail->Subject = 'Your REVVY.IN Verification OTP';
        $safeOtp = htmlspecialchars($otpCode, ENT_QUOTES, 'UTF-8');
        $mail->Body =
            '<div style="font-family:Arial,sans-serif;max-width:480px;margin:0 auto;padding:24px;border:1px solid #e8e8e8;border-radius:10px;">'
            . '<h2 style="margin:0 0 12px;color:#171717;">REVVY<span style="color:#e5242a;">.IN</span></h2>'
            . '<p style="color:#444;font-size:14px;">Use the 6-digit OTP below to verify your email address:</p>'
            . '<div style="font-size:32px;font-weight:800;letter-spacing:8px;color:#e5242a;background:#f7f7f7;padding:14px;border-radius:8px;text-align:center;margin:18px 0;">'
            . $safeOtp
            . '</div>'
            . '<p style="color:#777;font-size:12px;">If you did not create a REVVY.IN account, you can safely ignore this email.</p>'
            . '</div>';
        $mail->AltBody = "Your REVVY.IN 6-digit verification OTP is: {$otpCode}";

        $mail->send();
        return ['sent' => true, 'error' => ''];
    } catch (Exception $e) {
        return ['sent' => false, 'error' => 'Could not send OTP email: ' . $mail->ErrorInfo];
    }
}

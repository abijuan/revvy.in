<?php
// mail_helper.php - Shared PHPMailer SMTP helper for password reset OTPs,
// order confirmations, and order status / courier tracking emails.
// Reuses SMTP credentials defined in send_otp.php so you only configure them once.

require_once __DIR__ . '/send_otp.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

function revvy_site_base_url(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script = $_SERVER['SCRIPT_NAME'] ?? '/revvy/index.php';
    // Strip /admin/... if called from admin folder
    $dir = rtrim(str_replace('\\', '/', dirname($script)), '/');
    if (preg_match('#/admin$#', $dir)) {
        $dir = preg_replace('#/admin$#', '', $dir);
    }
    return $scheme . '://' . $host . ($dir === '' ? '' : $dir);
}

function revvy_send_html_email(string $toEmail, string $subject, string $htmlBody, string $altBody = ''): array {
    $phpmailerDir = __DIR__ . '/phpmailer/src';
    if (!file_exists($phpmailerDir . '/PHPMailer.php')) {
        return ['ok' => false, 'error' => 'PHPMailer files not found in phpmailer/src/.'];
    }

    require_once $phpmailerDir . '/Exception.php';
    require_once $phpmailerDir . '/PHPMailer.php';
    require_once $phpmailerDir . '/SMTP.php';

    $gmailUser = defined('REVVY_GMAIL_USER') ? REVVY_GMAIL_USER : '';
    $gmailPass = defined('REVVY_GMAIL_APP_PASSWORD') ? REVVY_GMAIL_APP_PASSWORD : '';
    $fromName  = defined('REVVY_GMAIL_FROM_NAME') ? REVVY_GMAIL_FROM_NAME : 'REVVY.IN';

    if ($gmailUser === '' || $gmailPass === '' || strpos($gmailUser, 'your-gmail') !== false) {
        error_log("REVVY Mail skipped ($subject): Gmail SMTP credentials not configured in send_otp.php.");
        return ['ok' => false, 'error' => 'SMTP credentials not configured in send_otp.php.'];
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = $gmailUser;
        $mail->Password   = $gmailPass;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->Timeout    = 15;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom($gmailUser, $fromName);
        $mail->addAddress($toEmail);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = $altBody !== '' ? $altBody : strip_tags($htmlBody);

        $mail->send();
        return ['ok' => true, 'error' => ''];
    } catch (PHPMailerException $e) {
        $msg = $mail->ErrorInfo !== '' ? $mail->ErrorInfo : $e->getMessage();
        error_log("REVVY Mail error ($subject to $toEmail): $msg");
        return ['ok' => false, 'error' => $msg];
    } catch (Throwable $e) {
        error_log("REVVY Mail error ($subject to $toEmail): " . $e->getMessage());
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

function revvy_email_shell(string $title, string $subtitle, string $innerHtml): string {
    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    $safeSub   = htmlspecialchars($subtitle, ENT_QUOTES, 'UTF-8');
    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<body style="margin:0;padding:24px;background:#f5f5f5;font-family:Arial,Helvetica,sans-serif;color:#171717;">
  <div style="max-width:580px;margin:0 auto;background:#ffffff;border:1px solid #e5e5e5;border-radius:10px;overflow:hidden;">
    <div style="background:#171717;color:#ffffff;padding:20px 24px;">
      <div style="font-size:22px;font-weight:900;letter-spacing:0.5px;">REVVY<span style="color:#e5242a;">.IN</span></div>
      <div style="font-size:12px;color:#d0d0d0;margin-top:4px;">$safeSub</div>
    </div>
    <div style="padding:24px;">
      <h2 style="margin:0 0 14px;font-size:20px;color:#171717;">$safeTitle</h2>
      $innerHtml
    </div>
    <div style="padding:14px 24px;background:#fafafa;border-top:1px solid #eee;font-size:11px;color:#777;">
      REVVY.IN &middot; Small cars. Big obsession. This is an automated email.
    </div>
  </div>
</body>
</html>
HTML;
}

function revvy_send_reset_otp_email(string $toEmail, string $otpCode): array {
    $safeOtp = htmlspecialchars($otpCode, ENT_QUOTES, 'UTF-8');
    $inner = <<<HTML
<p style="font-size:14px;line-height:1.6;margin:0 0 16px;">We received a request to reset your REVVY.IN password. Use the 6-digit OTP below to choose a new password:</p>
<div style="display:inline-block;background:#f7f7f7;border:2px dashed #e5242a;border-radius:8px;padding:12px 24px;font-size:28px;font-weight:900;letter-spacing:6px;color:#171717;margin-bottom:16px;">$safeOtp</div>
<p style="font-size:13px;color:#555;line-height:1.6;margin:0;">This code expires in <strong>15 minutes</strong>. If you did not request a password reset, you can safely ignore this email.</p>
HTML;
    $html = revvy_email_shell('Reset Your Password', 'Account Security', $inner);
    $alt  = "Your REVVY.IN password reset OTP is: $otpCode (valid for 15 minutes).";
    return revvy_send_html_email($toEmail, 'Reset Your Revvy.in Password', $html, $alt);
}

function revvy_fetch_order_for_email(mysqli $conn, int $orderId): ?array {
    $stmt = $conn->prepare(
        "SELECT o.*, u.email AS user_email
         FROM orders o
         JOIN users u ON u.user_id = o.user_id
         WHERE o.order_id = ? LIMIT 1"
    );
    $stmt->bind_param("i", $orderId);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$order) {
        return null;
    }

    $itemsStmt = $conn->prepare("SELECT product_name, price, quantity FROM order_items WHERE order_id = ?");
    $itemsStmt->bind_param("i", $orderId);
    $itemsStmt->execute();
    $items = $itemsStmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $itemsStmt->close();
    $order['items'] = $items;
    return $order;
}

function revvy_build_order_items_table(array $items): string {
    $rows = '';
    foreach ($items as $it) {
        $name = htmlspecialchars($it['product_name'] ?? 'Diecast Model', ENT_QUOTES, 'UTF-8');
        $qty  = (int)($it['quantity'] ?? 1);
        $sub  = number_format((float)($it['price'] ?? 0) * $qty, 2);
        $rows .= "<tr>"
            . "<td style=\"padding:8px 10px;border-bottom:1px solid #eee;font-size:13px;\">$name</td>"
            . "<td style=\"padding:8px 10px;border-bottom:1px solid #eee;font-size:13px;text-align:center;\">&times;$qty</td>"
            . "<td style=\"padding:8px 10px;border-bottom:1px solid #eee;font-size:13px;text-align:right;font-weight:700;\">&#8377;$sub</td>"
            . "</tr>";
    }
    return "<table style=\"width:100%;border-collapse:collapse;margin:14px 0;\">"
        . "<thead><tr style=\"background:#f7f7f7;\">"
        . "<th style=\"padding:8px 10px;text-align:left;font-size:11px;text-transform:uppercase;color:#666;\">Item</th>"
        . "<th style=\"padding:8px 10px;text-align:center;font-size:11px;text-transform:uppercase;color:#666;\">Qty</th>"
        . "<th style=\"padding:8px 10px;text-align:right;font-size:11px;text-transform:uppercase;color:#666;\">Amount</th>"
        . "</tr></thead><tbody>$rows</tbody></table>";
}

function revvy_send_order_confirmation_email(mysqli $conn, int $orderId): bool {
    try {
        $order = revvy_fetch_order_for_email($conn, $orderId);
        if (!$order || empty($order['user_email'])) {
            return false;
        }

        $oid       = (int)$order['order_id'];
        $name      = htmlspecialchars($order['full_name'], ENT_QUOTES, 'UTF-8');
        $total     = number_format((float)$order['total_amount'], 2);
        $payMethod = $order['payment_method'] === 'cod' ? 'Cash on Delivery (COD)' : 'Demo Online Payment';
        $payRef    = !empty($order['payment_ref']) ? ' &middot; Ref: ' . htmlspecialchars($order['payment_ref'], ENT_QUOTES, 'UTF-8') : '';
        $address   = htmlspecialchars(
            $order['address'] . ', ' . $order['city'] . ', ' . $order['state'] . ' - ' . $order['pincode'],
            ENT_QUOTES,
            'UTF-8'
        );
        $ordersUrl = htmlspecialchars(revvy_site_base_url() . '/orders.php', ENT_QUOTES, 'UTF-8');
        $itemsHtml = revvy_build_order_items_table($order['items'] ?? []);

        $inner = <<<HTML
<p style="font-size:14px;line-height:1.6;margin:0 0 12px;">Hi <strong>$name</strong>, thank you for collecting with us! Your order <strong>#$oid</strong> is confirmed.</p>
<div style="background:#f7f7f7;border-radius:8px;padding:12px 14px;font-size:13px;line-height:1.7;margin-bottom:14px;">
  <div><strong>Status:</strong> Order Confirmed / Successful</div>
  <div><strong>Payment:</strong> $payMethod$payRef</div>
  <div><strong>Delivery Address:</strong> $address</div>
</div>
$itemsHtml
<div style="text-align:right;font-size:16px;font-weight:900;color:#e5242a;margin:10px 0 18px;">Total: &#8377;$total</div>
<a href="$ordersUrl" style="display:inline-block;background:#e5242a;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px;font-size:13px;font-weight:700;">View My Orders &rarr;</a>
HTML;
        $html = revvy_email_shell("Order #$oid Confirmed!", 'Order Confirmation', $inner);
        $alt  = "Hi {$order['full_name']}, your REVVY.IN Order #$oid (Total: Rs.$total) is confirmed! View it at: " . revvy_site_base_url() . "/orders.php";
        $res  = revvy_send_html_email($order['user_email'], "REVVY.IN Order #$oid Confirmed", $html, $alt);
        return !empty($res['ok']);
    } catch (Throwable $e) {
        error_log("REVVY Order Confirmation Email failed (#$orderId): " . $e->getMessage());
        return false;
    }
}

function revvy_send_order_status_email(mysqli $conn, int $orderId): bool {
    try {
        $order = revvy_fetch_order_for_email($conn, $orderId);
        if (!$order || empty($order['user_email'])) {
            return false;
        }

        $oid         = (int)$order['order_id'];
        $name        = htmlspecialchars($order['full_name'], ENT_QUOTES, 'UTF-8');
        $orderStatus = htmlspecialchars(ucfirst((string)$order['order_status']), ENT_QUOTES, 'UTF-8');
        $payStatus   = htmlspecialchars(ucfirst((string)$order['payment_status']), ENT_QUOTES, 'UTF-8');
        $courier     = !empty($order['courier_name']) ? htmlspecialchars($order['courier_name'], ENT_QUOTES, 'UTF-8') : '';
        $trackingId  = !empty($order['tracking_id']) ? htmlspecialchars($order['tracking_id'], ENT_QUOTES, 'UTF-8') : '';
        $trackingUrl = trim((string)($order['tracking_url'] ?? ''));
        $ordersUrl   = htmlspecialchars(revvy_site_base_url() . '/orders.php', ENT_QUOTES, 'UTF-8');

        $courierHtml = '';
        if ($courier !== '' || $trackingId !== '') {
            $courierHtml .= '<div style="margin-top:8px;padding-top:8px;border-top:1px solid #e5e5e5;">';
            if ($courier !== '') {
                $courierHtml .= "<div><strong>Courier:</strong> $courier</div>";
            }
            if ($trackingId !== '') {
                $courierHtml .= "<div><strong>Tracking ID:</strong> $trackingId</div>";
            }
            if ($trackingUrl !== '' && preg_match('#^https?://#i', $trackingUrl)) {
                $safeTrackUrl = htmlspecialchars($trackingUrl, ENT_QUOTES, 'UTF-8');
                $courierHtml .= "<div style=\"margin-top:6px;\"><a href=\"$safeTrackUrl\" style=\"color:#e5242a;font-weight:700;text-decoration:underline;\">Track Shipment &nearr;</a></div>";
            }
            $courierHtml .= '</div>';
        }

        $inner = <<<HTML
<p style="font-size:14px;line-height:1.6;margin:0 0 12px;">Hi <strong>$name</strong>, here is an update on your REVVY.IN order <strong>#$oid</strong>:</p>
<div style="background:#f7f7f7;border-radius:8px;padding:12px 14px;font-size:13px;line-height:1.7;margin-bottom:16px;">
  <div><strong>Order Status:</strong> <span style="color:#e5242a;font-weight:700;">$orderStatus</span></div>
  <div><strong>Payment Status:</strong> $payStatus</div>
  $courierHtml
</div>
<a href="$ordersUrl" style="display:inline-block;background:#171717;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px;font-size:13px;font-weight:700;">Open My Orders &rarr;</a>
HTML;
        $html = revvy_email_shell("Order #$oid Update: $orderStatus", 'Order & Tracking Update', $inner);
        $alt  = "Hi {$order['full_name']}, your REVVY.IN Order #$oid status is now: $orderStatus.";
        if ($courier !== '') { $alt .= " Courier: {$order['courier_name']}."; }
        if ($trackingId !== '') { $alt .= " Tracking ID: {$order['tracking_id']}."; }
        $res  = revvy_send_html_email($order['user_email'], "REVVY.IN Order #$oid Update — $orderStatus", $html, $alt);
        return !empty($res['ok']);
    } catch (Throwable $e) {
        error_log("REVVY Order Status Email failed (#$orderId): " . $e->getMessage());
        return false;
    }
}

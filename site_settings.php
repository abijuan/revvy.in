<?php
// site_settings.php - Shared helper for Community links & Terms & Policy stored in `site_settings`.

function revvy_default_settings(): array {
    return [
        'instagram_url'       => 'https://instagram.com/revvy.in',
        'whatsapp_direct_url' => 'https://wa.me/919000000000',
        'whatsapp_group_url'      => 'https://chat.whatsapp.com/',
        'ai_daily_limit'          => '40',
        'ai_image_enabled'        => '1',
        'ai_valuation_disclaimer' => 'Values shown are indicative INR estimates based on available reference information, not guaranteed selling prices.',
        'terms_policy'        => "1. Authenticity & Condition\nAll diecast models listed on REVVY.IN are authentic collector releases. Minor factory paint variations or soft card corners may occur on mainline items.\n\n2. Orders & Shipping\nOrders are processed after confirmation (Demo Online Payment or COD). Tracking IDs appear in My Orders once shipped.\n\n3. Unboxing & Damage Claims\nPlease record a continuous unboxing video from the sealed parcel to report transit damage within 48 hours of delivery.\n\n4. Community Rules\nBe respectful in polls, events, and marketplace trades. Spam or misleading listings may be removed by admins.\n\n5. Privacy\nYour email, phone, and address are used strictly for account OTP verification, order fulfilment, and collector updates.",
    ];
}

function revvy_get_site_settings(mysqli $conn): array {
    $settings = revvy_default_settings();
    try {
        $conn->query(
            "CREATE TABLE IF NOT EXISTS site_settings (
                setting_key VARCHAR(64) PRIMARY KEY,
                setting_value TEXT NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $res = $conn->query("SELECT setting_key, setting_value FROM site_settings");
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $k = (string)$row['setting_key'];
                if (array_key_exists($k, $settings)) {
                    $settings[$k] = (string)$row['setting_value'];
                }
            }
        }
    } catch (Throwable $e) {
        // Fall back to defaults gracefully
    }
    return $settings;
}

function revvy_save_site_setting(mysqli $conn, string $key, string $value): void {
    $stmt = $conn->prepare(
        "INSERT INTO site_settings (setting_key, setting_value)
         VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
    );
    $stmt->bind_param("ss", $key, $value);
    $stmt->execute();
    $stmt->close();
}

function revvy_safe_url(string $url): string {
    $url = trim($url);
    if ($url === '') {
        return '#';
    }
    if (preg_match('/^https?:\/\//i', $url)) {
        return $url;
    }
    if (preg_match('/^\+?[0-9]{10,15}$/', $url)) {
        return 'https://wa.me/' . ltrim($url, '+');
    }
    return '#';
}

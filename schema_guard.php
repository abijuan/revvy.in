<?php
// schema_guard.php - Automatically ensures required columns, tables, and default
// categories/settings exist so pages never crash on existing XAMPP databases.
if (!isset($conn) || !($conn instanceof mysqli)) {
    return;
}
if (!empty($_SESSION['revvy_schema_ok_v4'])) {
    return;
}

try {
    // 1. Users OTP & password reset columns
    $colVerified = $conn->query("SHOW COLUMNS FROM users LIKE 'is_verified'");
    if ($colVerified && $colVerified->num_rows === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN is_verified TINYINT(1) NOT NULL DEFAULT 0");
        // Mark pre-existing test users as verified so they are not locked out automatically
        $conn->query("UPDATE users SET is_verified = 1");
    }
    $colOtp = $conn->query("SHOW COLUMNS FROM users LIKE 'otp_code'");
    if ($colOtp && $colOtp->num_rows === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN otp_code VARCHAR(6) DEFAULT NULL");
    }
    $colResetOtp = $conn->query("SHOW COLUMNS FROM users LIKE 'reset_otp'");
    if ($colResetOtp && $colResetOtp->num_rows === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN reset_otp VARCHAR(6) DEFAULT NULL");
    }
    $colResetExp = $conn->query("SHOW COLUMNS FROM users LIKE 'reset_otp_expires'");
    if ($colResetExp && $colResetExp->num_rows === 0) {
        $conn->query("ALTER TABLE users ADD COLUMN reset_otp_expires DATETIME DEFAULT NULL");
    }

    // 2. Categories table with parent_id
    $conn->query(
        "CREATE TABLE IF NOT EXISTS categories (
            category_id INT AUTO_INCREMENT PRIMARY KEY,
            category_name VARCHAR(100) NOT NULL,
            parent_id INT DEFAULT NULL,
            description VARCHAR(255) DEFAULT NULL,
            status ENUM('active','inactive') NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_cat_parent (parent_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $colParent = $conn->query("SHOW COLUMNS FROM categories LIKE 'parent_id'");
    if ($colParent && $colParent->num_rows === 0) {
        $conn->query("ALTER TABLE categories ADD COLUMN parent_id INT DEFAULT NULL AFTER category_name");
    }
    // Remove old UNIQUE index on category_name if present so subcategories work smoothly
    $idxCheck = $conn->query("SHOW INDEX FROM categories WHERE Column_name = 'category_name' AND Non_unique = 0 AND Key_name != 'PRIMARY'");
    if ($idxCheck && $idxCheck->num_rows > 0) {
        $idxRow = $idxCheck->fetch_assoc();
        if (!empty($idxRow['Key_name'])) {
            @$conn->query("ALTER TABLE categories DROP INDEX `" . $conn->real_escape_string($idxRow['Key_name']) . "`");
        }
    }

    // Remove legacy starter categories
    $conn->query(
        "DELETE FROM categories WHERE LOWER(category_name) IN (
            'jdm','exotic','muscle','classic','track','limited edition'
        )"
    );

    // Ensure exact parent categories exist
    $parentDefs = [
        'Hotwheels' => 'Hot Wheels 1:64 diecast cars & sets',
        'Majorette' => 'Detailed diecast cars & sets',
        'CCA'       => 'Cool Chic Auto collector castings',
        'Mini GT'   => 'True 1:64 scale detailed miniatures',
    ];
    $hwId = 0;
    foreach ($parentDefs as $pName => $pDesc) {
        $stmt = $conn->prepare("SELECT category_id FROM categories WHERE LOWER(category_name) = LOWER(?) AND parent_id IS NULL LIMIT 1");
        $stmt->bind_param("s", $pName);
        $stmt->execute();
        $found = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($found) {
            $cid = (int)$found['category_id'];
        } else {
            $ins = $conn->prepare("INSERT INTO categories (category_name, parent_id, description, status) VALUES (?, NULL, ?, 'active')");
            $ins->bind_param("ss", $pName, $pDesc);
            $ins->execute();
            $cid = (int)$ins->insert_id;
            $ins->close();
        }
        if (strcasecmp($pName, 'Hotwheels') === 0) {
            $hwId = $cid;
        }
    }

    // Ensure Hotwheels subcategories exist
    if ($hwId > 0) {
        $hwSubs = [
            'Mainlines'      => 'Standard carded mainline releases',
            'Silver Series'  => 'Mid-tier themed Silver Series castings',
            'Premium'        => 'Car Culture, Boulevard & Real Riders',
            'Team Transport' => 'Car + flatbed hauler collector sets',
        ];
        foreach ($hwSubs as $sName => $sDesc) {
            $stmt = $conn->prepare("SELECT category_id FROM categories WHERE LOWER(category_name) = LOWER(?) AND parent_id = ? LIMIT 1");
            $stmt->bind_param("si", $sName, $hwId);
            $stmt->execute();
            $found = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!$found) {
                $ins = $conn->prepare("INSERT INTO categories (category_name, parent_id, description, status) VALUES (?, ?, ?, 'active')");
                $ins->bind_param("sis", $sName, $hwId, $sDesc);
                $ins->execute();
                $ins->close();
            }
        }
    }

    // 3. Products subcategory column & multi-image gallery table
    $colSub = $conn->query("SHOW COLUMNS FROM products LIKE 'subcategory'");
    if ($colSub && $colSub->num_rows === 0) {
        $conn->query("ALTER TABLE products ADD COLUMN subcategory VARCHAR(100) DEFAULT NULL AFTER category");
    }
    $conn->query(
        "CREATE TABLE IF NOT EXISTS product_images (
            image_id INT AUTO_INCREMENT PRIMARY KEY,
            product_id INT NOT NULL,
            image_path VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            INDEX idx_product_images_pid (product_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // 4. site_settings table + default rows
    $conn->query(
        "CREATE TABLE IF NOT EXISTS site_settings (
            setting_key VARCHAR(64) PRIMARY KEY,
            setting_value TEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $defaults = [
        'instagram_url'       => 'https://instagram.com/revvy.in',
        'whatsapp_direct_url' => 'https://wa.me/919000000000',
        'whatsapp_group_url'      => 'https://chat.whatsapp.com/',
        'ai_daily_limit'          => '40',
        'ai_image_enabled'        => '1',
        'ai_valuation_disclaimer' => 'Values shown are indicative INR estimates based on available reference information, not guaranteed selling prices.',
        'terms_policy'        => "1. Authenticity & Condition\nAll diecast models listed on REVVY.IN are authentic collector releases. Minor factory paint variations or soft card corners may occur on mainline items.\n\n2. Orders & Shipping\nOrders are processed after confirmation (Demo Online Payment or COD). Tracking IDs appear in My Orders once shipped.\n\n3. Unboxing & Damage Claims\nPlease record a continuous unboxing video from the sealed parcel to report transit damage within 48 hours of delivery.\n\n4. Community Rules\nBe respectful in polls, events, and marketplace trades. Spam or misleading listings may be removed by admins.\n\n5. Privacy\nYour email, phone, and address are used strictly for account OTP verification, order fulfilment, and collector updates.",
    ];
    $sStmt = $conn->prepare("INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES (?, ?)");
    foreach ($defaults as $k => $v) {
        $sStmt->bind_param("ss", $k, $v);
        $sStmt->execute();
    }
    $sStmt->close();

    // 5. Store feature tables
    $conn->query(
        "CREATE TABLE IF NOT EXISTS wishlist (
            wishlist_id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            product_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_user_product (user_id, product_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $conn->query(
        "CREATE TABLE IF NOT EXISTS orders (
            order_id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            full_name VARCHAR(100) NOT NULL,
            phone VARCHAR(20) NOT NULL,
            address VARCHAR(255) NOT NULL,
            city VARCHAR(100) NOT NULL,
            state VARCHAR(100) NOT NULL,
            pincode VARCHAR(15) NOT NULL,
            total_amount DECIMAL(10,2) NOT NULL,
            payment_method ENUM('demo_online','cod') NOT NULL DEFAULT 'demo_online',
            payment_status ENUM('pending','paid','failed') NOT NULL DEFAULT 'pending',
            payment_ref VARCHAR(60) DEFAULT NULL,
            order_status ENUM('pending','processing','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending',
            courier_name VARCHAR(80) DEFAULT NULL,
            tracking_id VARCHAR(100) DEFAULT NULL,
            tracking_url VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_orders_user (user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $colTrackUrl = $conn->query("SHOW COLUMNS FROM orders LIKE 'tracking_url'");
    if ($colTrackUrl && $colTrackUrl->num_rows === 0) {
        $conn->query("ALTER TABLE orders ADD COLUMN tracking_url VARCHAR(255) DEFAULT NULL AFTER tracking_id");
    }
    $conn->query(
        "CREATE TABLE IF NOT EXISTS order_items (
            order_item_id INT AUTO_INCREMENT PRIMARY KEY,
            order_id INT NOT NULL,
            product_id INT DEFAULT NULL,
            product_name VARCHAR(150) NOT NULL,
            price DECIMAL(10,2) NOT NULL,
            quantity INT NOT NULL,
            INDEX idx_oi_order (order_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS market_listing_images (
            image_id INT AUTO_INCREMENT PRIMARY KEY,
            listing_id INT NOT NULL,
            image_path VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            INDEX idx_mli_lid (listing_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    // 6. Abstract-complete tables: reports, suggestions, auctions, AI references & garage estimates
    $conn->query(
        "CREATE TABLE IF NOT EXISTS market_reports (
            report_id INT AUTO_INCREMENT PRIMARY KEY,
            listing_id INT NOT NULL,
            reporter_id INT NOT NULL,
            reason VARCHAR(100) NOT NULL,
            details TEXT DEFAULT NULL,
            status ENUM('open','resolved','dismissed') NOT NULL DEFAULT 'open',
            admin_note VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_mr_listing (listing_id),
            INDEX idx_mr_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS choice_suggestions (
            suggestion_id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(150) NOT NULL,
            brand VARCHAR(80) DEFAULT NULL,
            series VARCHAR(100) DEFAULT NULL,
            notes TEXT DEFAULT NULL,
            status ENUM('pending','approved','polled','rejected') NOT NULL DEFAULT 'pending',
            admin_note VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_cs_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS choice_auctions (
            auction_id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150) NOT NULL,
            featured_item VARCHAR(150) DEFAULT NULL,
            description TEXT DEFAULT NULL,
            starting_bid DECIMAL(10,2) DEFAULT NULL,
            start_at DATETIME DEFAULT NULL,
            end_at DATETIME DEFAULT NULL,
            participation_details TEXT DEFAULT NULL,
            updates_note TEXT DEFAULT NULL,
            image_path VARCHAR(255) DEFAULT NULL,
            status ENUM('upcoming','live','ended','cancelled') NOT NULL DEFAULT 'upcoming',
            created_by INT DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ca_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS choice_auction_interests (
            interest_id INT AUTO_INCREMENT PRIMARY KEY,
            auction_id INT NOT NULL,
            user_id INT NOT NULL,
            max_bid DECIMAL(10,2) DEFAULT NULL,
            note VARCHAR(300) DEFAULT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_auction_user (auction_id, user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS ai_reference_notes (
            ref_id INT AUTO_INCREMENT PRIMARY KEY,
            model_name VARCHAR(150) NOT NULL,
            brand VARCHAR(80) DEFAULT 'Hot Wheels',
            packaging ENUM('carded','boxed','loose','any') NOT NULL DEFAULT 'carded',
            est_min_inr DECIMAL(10,2) NOT NULL DEFAULT 0,
            est_max_inr DECIMAL(10,2) NOT NULL DEFAULT 0,
            notes VARCHAR(300) DEFAULT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $colEstMin = $conn->query("SHOW COLUMNS FROM garage_items LIKE 'estimated_value_min'");
    if ($colEstMin && $colEstMin->num_rows === 0) {
        $conn->query("ALTER TABLE garage_items ADD COLUMN estimated_value_min DECIMAL(10,2) DEFAULT NULL AFTER purchase_price");
    }
    $colEstMax = $conn->query("SHOW COLUMNS FROM garage_items LIKE 'estimated_value_max'");
    if ($colEstMax && $colEstMax->num_rows === 0) {
        $conn->query("ALTER TABLE garage_items ADD COLUMN estimated_value_max DECIMAL(10,2) DEFAULT NULL AFTER estimated_value_min");
    }

    $_SESSION['revvy_schema_ok_v4'] = true;
} catch (Throwable $e) {
    // Do not block rendering if DB user lacks DDL privileges
}

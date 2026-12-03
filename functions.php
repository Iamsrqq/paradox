<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function e(?string $value): string {
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}
function redirect(string $path): never {
    header("Location: {$path}");
    exit;
}
function is_logged_in(): bool {
    return isset($_SESSION['user_id']);
}
function require_login(): void {
    if (!is_logged_in()) redirect('login.php');
}
function require_staff(): void {
    require_login();
    if (!in_array(($_SESSION['role'] ?? ''), ['admin','operator'], true)) {
        http_response_code(403); exit('Access denied. Staff permission required.');
    }
}
function require_admin(): void {
    require_login();
    if (($_SESSION['role'] ?? '') !== 'admin') {
        http_response_code(403);
        exit('Access denied. Admin permission required.');
    }
}
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}
function verify_csrf(): void {
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        http_response_code(419);
        exit('Invalid or expired form token. Go back and try again.');
    }
}
function flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}
function show_flash(): void {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        echo '<div class="alert '.e($f['type']).'">'.e($f['message']).'</div>';
        unset($_SESSION['flash']);
    }
}
function money(float|string|null $amount): string {
    return '₹' . number_format((float)$amount, 2);
}
function credits(float|string|null $amount): string {
    return number_format((float)$amount, 2) . ' Credits';
}
function generate_application_code(): string {
    return 'JKS' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
}

function normalize_valid_mobile(?string $rawPhone): ?string {
    $digits = preg_replace('/\D+/', '', (string)$rawPhone);
    if ($digits === null) return null;
    if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
        $digits = substr($digits, 2);
    } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
        $digits = substr($digits, 1);
    }
    if (preg_match('/^[6-9]\d{9}$/', $digits)) {
        return $digits;
    }
    return null;
}

function is_valid_email_format(?string $email): bool {
    $email = trim((string)$email);
    if ($email === '' || strlen($email) > 150) return false;
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
    $parts = explode('@', $email);
    if (count($parts) !== 2 || strpos($parts[1], '.') === false) return false;
    return (bool)preg_match('/^[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}$/', $email);
}

function jk_logo_svg(int $size = 42): string {
    return '<svg width="'.$size.'" height="'.$size.'" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" class="jk-logo-svg" aria-hidden="true">
      <defs>
        <linearGradient id="jkGrad" x1="0" y1="0" x2="64" y2="64" gradientUnits="userSpaceOnUse">
          <stop offset="0%" stop-color="#6366F1"/>
          <stop offset="100%" stop-color="#2563EB"/>
        </linearGradient>
        <linearGradient id="jkAccent" x1="12" y1="16" x2="52" y2="48" gradientUnits="userSpaceOnUse">
          <stop offset="0%" stop-color="#38BDF8"/>
          <stop offset="100%" stop-color="#A5F3FC"/>
        </linearGradient>
      </defs>
      <rect width="64" height="64" rx="15" fill="url(#jkGrad)"/>
      <rect x="2.5" y="2.5" width="59" height="59" rx="12.5" stroke="rgba(255,255,255,0.22)" stroke-width="1.5"/>
      <path d="M24 17V39C24 44.5 20.2 48 15 48H12.5" stroke="url(#jkAccent)" stroke-width="5.2" stroke-linecap="round"/>
      <circle cx="24" cy="12" r="2.6" fill="#38BDF8"/>
      <path d="M34 17V47M34 32.5L49.5 17M34 32.5L50.5 47" stroke="#FFFFFF" stroke-width="5.2" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>';
}

function get_site_setting(PDO $pdo, string $key, string $default = ''): string {
    try {
        $st = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key=? LIMIT 1");
        $st->execute([$key]);
        $val = $st->fetchColumn();
        return ($val !== false && $val !== null) ? (string)$val : $default;
    } catch (Throwable $e) {
        return $default;
    }
}

function set_site_setting(PDO $pdo, string $key, string $value): void {
    $st = $pdo->prepare("INSERT INTO site_settings(setting_key, setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
    $st->execute([$key, $value]);
}

function format_coupon_discount(array $coupon): string {
    $type = $coupon['discount_type'] ?? 'percent';
    $val  = (float)($coupon['discount_value'] ?? $coupon['discount_percent'] ?? 0);
    if ($type === 'amount') {
        return '₹' . number_format($val, 2) . ' OFF';
    }
    return rtrim(rtrim(number_format($val, 2), '0'), '.') . '% OFF';
}

function ensure_customer_first_login_coupon(PDO $pdo, int $customerId): ?array {
    if ($customerId <= 0) return null;
    try {
        $chk = $pdo->prepare("SELECT * FROM customer_coupons WHERE customer_id=? ORDER BY id ASC LIMIT 1");
        $chk->execute([$customerId]);
        $existing = $chk->fetch();
        if ($existing) return $existing;

        $discType = get_site_setting($pdo, 'first_login_discount_type', 'percent');
        if (!in_array($discType, ['percent', 'amount'], true)) $discType = 'percent';
        $discVal = ($discType === 'amount')
            ? (float)get_site_setting($pdo, 'first_login_discount_amount', '50')
            : (float)get_site_setting($pdo, 'first_login_discount_percent', '10');

        $prefix = preg_replace('/[^A-Za-z0-9]/', '', strtoupper(get_site_setting($pdo, 'first_login_coupon_prefix', 'JKWELCOME')));
        if ($prefix === '') $prefix = 'JKWELCOME';
        $code = $prefix . '-' . $customerId . '-' . strtoupper(bin2hex(random_bytes(2)));

        $ins = $pdo->prepare("INSERT INTO customer_coupons(customer_id, coupon_code, discount_type, discount_value, discount_percent, is_used) VALUES(?,?,?,?,?,0)");
        $ins->execute([$customerId, $code, $discType, $discVal, $discType === 'percent' ? $discVal : 0]);

        $chk->execute([$customerId]);
        return $chk->fetch() ?: null;
    } catch (Throwable $e) {
        return null;
    }
}

function ensure_jk_schema(PDO $pdo): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;
    try {
        $phoneCol = $pdo->query("SHOW COLUMNS FROM users LIKE 'phone'")->fetch();
        if (!$phoneCol) $pdo->exec("ALTER TABLE users ADD COLUMN phone VARCHAR(18) NULL AFTER email");
        $avCol = $pdo->query("SHOW COLUMNS FROM users LIKE 'avatar_path'")->fetch();
        if (!$avCol) $pdo->exec("ALTER TABLE users ADD COLUMN avatar_path VARCHAR(255) NULL AFTER phone");
        $col = $pdo->query("SHOW COLUMNS FROM users LIKE 'wallet_balance'")->fetch();
        if (!$col) $pdo->exec("ALTER TABLE users ADD COLUMN wallet_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER role");
        $apprCol = $pdo->query("SHOW COLUMNS FROM users LIKE 'approval_status'")->fetch();
        if (!$apprCol) $pdo->exec("ALTER TABLE users ADD COLUMN approval_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved' AFTER wallet_balance");
        $svcImgCol = $pdo->query("SHOW COLUMNS FROM services LIKE 'image_path'")->fetch();
        if (!$svcImgCol) $pdo->exec("ALTER TABLE services ADD COLUMN image_path VARCHAR(255) NULL AFTER description");

        $pdo->exec("CREATE TABLE IF NOT EXISTS advertisements (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(150) NOT NULL,
            description TEXT NULL,
            image_path VARCHAR(255) NOT NULL,
            link_url VARCHAR(255) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB");

        $pdo->exec("CREATE TABLE IF NOT EXISTS site_settings (
            setting_key VARCHAR(80) PRIMARY KEY,
            setting_value VARCHAR(255) NOT NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB");

        $pdo->exec("INSERT IGNORE INTO site_settings(setting_key, setting_value) VALUES ('first_login_discount_percent', '10'), ('first_login_coupon_prefix', 'JKWELCOME')");

        $pdo->exec("CREATE TABLE IF NOT EXISTS customer_coupons (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            customer_id INT UNSIGNED NOT NULL,
            coupon_code VARCHAR(40) NOT NULL UNIQUE,
            discount_percent DECIMAL(5,2) NOT NULL DEFAULT 10.00,
            is_used TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_coupon_customer(customer_id)
        ) ENGINE=InnoDB");

        $cpTypeCol = $pdo->query("SHOW COLUMNS FROM customer_coupons LIKE 'discount_type'")->fetch();
        if (!$cpTypeCol) $pdo->exec("ALTER TABLE customer_coupons ADD COLUMN discount_type ENUM('percent','amount') NOT NULL DEFAULT 'percent' AFTER coupon_code");
        $cpValCol = $pdo->query("SHOW COLUMNS FROM customer_coupons LIKE 'discount_value'")->fetch();
        if (!$cpValCol) $pdo->exec("ALTER TABLE customer_coupons ADD COLUMN discount_value DECIMAL(10,2) NOT NULL DEFAULT 10.00 AFTER discount_type");
        $pdo->exec("INSERT IGNORE INTO site_settings(setting_key, setting_value) VALUES ('first_login_discount_type', 'percent'), ('first_login_discount_amount', '50')");
        $pdo->exec("CREATE TABLE IF NOT EXISTS schemes (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            scheme_name VARCHAR(150) NOT NULL,
            description TEXT NULL,
            image_path VARCHAR(255) NULL,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB");
        $pdo->exec("CREATE TABLE IF NOT EXISTS password_reset_otps (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            account_type ENUM('staff','customer') NOT NULL,
            account_id INT UNSIGNED NOT NULL,
            identifier VARCHAR(150) NOT NULL,
            otp_hash VARCHAR(255) NOT NULL,
            expires_at DATETIME NOT NULL,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            is_used TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_otp_lookup(account_type, account_id, is_used)
        ) ENGINE=InnoDB");

        $appCol = $pdo->query("SHOW COLUMNS FROM applications LIKE 'document_path'")->fetch();
        if (!$appCol) $pdo->exec("ALTER TABLE applications ADD COLUMN document_path VARCHAR(255) NULL AFTER notes");
        $recCol = $pdo->query("SHOW COLUMNS FROM applications LIKE 'receipt_path'")->fetch();
        if (!$recCol) $pdo->exec("ALTER TABLE applications ADD COLUMN receipt_path VARCHAR(255) NULL AFTER document_path");
        $certCol = $pdo->query("SHOW COLUMNS FROM applications LIKE 'certificate_path'")->fetch();
        if (!$certCol) $pdo->exec("ALTER TABLE applications ADD COLUMN certificate_path VARCHAR(255) NULL AFTER receipt_path");
        $remCol = $pdo->query("SHOW COLUMNS FROM applications LIKE 'rejection_remark'")->fetch();
        if (!$remCol) $pdo->exec("ALTER TABLE applications ADD COLUMN rejection_remark VARCHAR(500) NULL AFTER status");

        $pdo->exec("ALTER TABLE payments MODIFY COLUMN method ENUM('cash','upi','card','bank_transfer','wallet') NOT NULL DEFAULT 'cash'");
        $pdo->exec("CREATE TABLE IF NOT EXISTS operator_wallet_recharges (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            credits DECIMAL(12,2) NOT NULL,
            utr_number VARCHAR(100) NOT NULL,
            payment_proof VARCHAR(255) NULL,
            status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            admin_note VARCHAR(255) NULL,
            approved_by INT UNSIGNED NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_recharge_user(user_id),
            INDEX idx_recharge_status(status)
        ) ENGINE=InnoDB");

        $pdo->exec("CREATE TABLE IF NOT EXISTS operator_wallet_transactions (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            type ENUM('credit','debit') NOT NULL,
            amount DECIMAL(12,2) NOT NULL,
            description VARCHAR(255) NOT NULL,
            reference VARCHAR(100) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_op_wallet_user_date(user_id,created_at)
        ) ENGINE=InnoDB");
    } catch (Throwable $e) {}
}

function send_mobile_sms_otp(string $mobile10, string $otp, string $recipientName): bool {
    $smsFile = __DIR__ . '/../config/sms.php';
    if (!file_exists($smsFile)) return false;
    require $smsFile;
    if (empty($smsGatewayEnabled)) return false;

    if (($smsApiProvider ?? '') === 'fast2sms' && !empty($smsApiKey) && function_exists('curl_init')) {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL            => 'https://www.fast2sms.com/dev/bulkV2',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => http_build_query([
                'variables_values' => $otp,
                'route'            => 'otp',
                'numbers'          => $mobile10,
            ]),
            CURLOPT_HTTPHEADER     => [
                'authorization: ' . $smsApiKey,
                'cache-control: no-cache',
            ],
            CURLOPT_TIMEOUT        => 10,
        ]);
        $resp = curl_exec($ch);
        $err  = curl_error($ch);
        curl_close($ch);
        if (!$err && $resp) {
            $json = json_decode($resp, true);
            if (!empty($json['return'])) return true;
        }
    } elseif (($smsApiProvider ?? '') === 'custom_url' && !empty($smsCustomUrl)) {
        $url = str_replace(['{PHONE}', '{OTP}'], [urlencode($mobile10), urlencode($otp)], $smsCustomUrl);
        $res = @file_get_contents($url);
        if ($res !== false) return true;
    }
    return false;
}

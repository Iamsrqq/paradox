<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
ensure_jk_schema($pdo);

if (is_logged_in()) {
    redirect(($_SESSION['role'] ?? '') === 'customer' ? 'customer_dashboard.php' : 'dashboard.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $fullName = trim((string)($_POST['full_name'] ?? ''));
    $rawPhone = trim((string)($_POST['phone'] ?? ''));
    $email    = trim((string)($_POST['email'] ?? ''));
    $address  = trim((string)($_POST['address'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $confirm  = (string)($_POST['confirm_password'] ?? '');

    $validMobile = normalize_valid_mobile($rawPhone);

    if ($fullName === '') {
        $error = 'Please enter your full name.';
    } elseif ($validMobile === null) {
        $error = 'Invalid mobile number format. Enter a valid 10-digit Indian mobile number starting with 6, 7, 8, or 9.';
    } elseif ($email !== '' && !is_valid_email_format($email)) {
        $error = 'Invalid email format. Enter a valid email address (e.g. name@example.com).';
    } elseif (strlen($password) < 6) {
        $error = 'Password must be at least 6 characters long.';
    } elseif ($password !== $confirm) {
        $error = 'Password and Confirm Password do not match.';
    } else {
        try {
            // Check if customer account already exists with this mobile
            $chk = $pdo->prepare("SELECT ca.id FROM customer_accounts ca JOIN customers c ON c.id=ca.customer_id WHERE ca.username=? OR c.phone=? LIMIT 1");
            $chk->execute([$validMobile, $validMobile]);
            if ($chk->fetch()) {
                $error = 'A customer account with this mobile number already exists. Please sign in using Customer Login.';
            } else {
                $pdo->beginTransaction();

                // Reuse existing walk-in customer row if created earlier, or create a new customer
                $cFind = $pdo->prepare("SELECT id FROM customers WHERE phone=? ORDER BY id ASC LIMIT 1");
                $cFind->execute([$validMobile]);
                $existingCustomerId = (int)($cFind->fetchColumn() ?: 0);

                if ($existingCustomerId > 0) {
                    $customerId = $existingCustomerId;
                    $pdo->prepare("UPDATE customers SET full_name=?, email=COALESCE(?, email), address=COALESCE(?, address), account_type='online' WHERE id=?")
                        ->execute([$fullName, $email !== '' ? $email : null, $address !== '' ? $address : null, $customerId]);
                } else {
                    $insC = $pdo->prepare("INSERT INTO customers(full_name, phone, email, address, account_type) VALUES(?,?,?,?,'online')");
                    $insC->execute([$fullName, $validMobile, $email !== '' ? $email : null, $address !== '' ? $address : null]);
                    $customerId = (int)$pdo->lastInsertId();
                }

                $insAcc = $pdo->prepare("INSERT INTO customer_accounts(customer_id, username, password_hash, is_active, last_login) VALUES(?,?,?,1,NOW())");
                $insAcc->execute([$customerId, $validMobile, password_hash($password, PASSWORD_DEFAULT)]);
                $accountId = (int)$pdo->lastInsertId();

                $pdo->prepare("INSERT IGNORE INTO customer_wallets(customer_id, balance) VALUES(?, 0.00)")->execute([$customerId]);
                $pdo->commit();

                // Auto-login immediately without any admin approval & issue 1st-login coupon
                session_regenerate_id(true);
                $_SESSION['user_id']     = $accountId;
                $_SESSION['customer_id'] = $customerId;
                $_SESSION['name']        = $fullName;
                $_SESSION['role']        = 'customer';

                $coupon = ensure_customer_first_login_coupon($pdo, $customerId);
                if ($coupon) {
                    $_SESSION['first_login_welcome_coupon'] = $coupon['coupon_code'];
                }

                flash('success', 'Customer account created instantly! Welcome to JK Solutions.');
                redirect('customer_dashboard.php');
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = 'Could not create customer account. Please try again.';
        }
    }
}
?>
<!doctype html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Create Customer Account | JK Solutions</title>
  <script>(function(){try{var t=localStorage.getItem('jk_theme')||'light';document.documentElement.setAttribute('data-theme',t);}catch(e){}})();</script>
  <link rel="stylesheet" href="assets/css/style.css?v=9">
</head>
<body class="login-page">
  <div class="login-card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding-bottom:20px">
      <div class="brand login-brand" style="padding:0">
        <?= jk_logo_svg(44) ?>
        <div><strong>JK Solutions</strong><small>Digital Seva Portal</small></div>
      </div>
      <button type="button" class="theme-switch" id="themeToggle" onclick="window.toggleJKTheme && window.toggleJKTheme()" aria-label="Switch Theme">
        <span class="theme-switch-track"><span class="theme-switch-thumb"><span class="icon-sun">☀️</span><span class="icon-moon">🌙</span></span></span>
        <span class="theme-switch-label" id="themeText">Light</span>
      </button>
    </div>

    <span class="eyebrow">INSTANT ACTIVATION · NO APPROVAL NEEDED</span>
    <h1>Create Customer Account</h1>
    <p class="muted">Register with your mobile number to get instant access to Schemes, Offers &amp; Welcome Discount Coupon.</p>

    <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>

    <form method="post" data-validate-contact="1" style="margin-top:18px">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <label>Full Name *
        <input type="text" name="full_name" value="<?= e($_POST['full_name'] ?? '') ?>" required maxlength="120" placeholder="Enter your full name">
      </label>
      <label>Mobile Number (10-digit) *
        <input type="tel" name="phone" value="<?= e($_POST['phone'] ?? '') ?>" required maxlength="13" inputmode="numeric" placeholder="e.g. 9876543210">
      </label>
      <label>Email Address (Optional)
        <input type="email" name="email" value="<?= e($_POST['email'] ?? '') ?>" maxlength="150" placeholder="e.g. customer@gmail.com">
      </label>
      <label>Address / Village / City (Optional)
        <input type="text" name="address" value="<?= e($_POST['address'] ?? '') ?>" maxlength="250" placeholder="e.g. Khadakpura, Nanded">
      </label>
      <label>Create Password (min 6 chars) *
        <input type="password" name="password" required minlength="6" autocomplete="new-password" placeholder="Create password">
      </label>
      <label>Confirm Password *
        <input type="password" name="confirm_password" required minlength="6" autocomplete="new-password" placeholder="Re-enter password">
      </label>
      <button class="btn primary full">Create Account &amp; Login Now →</button>
    </form>

    <p class="hint" style="margin-top:14px">Already have a customer account? <a href="login.php?role=customer" class="text-link">Sign in via Customer Login</a></p>

    <div class="pro-brand-footer-card" style="margin-top:18px">
      <div class="pro-brand-block">
        <span class="pro-badge">JK SOLUTIONS · SUPPORT</span>
        <strong>JK Solutions Digital Seva Kendra</strong>
        <span>📞 <a href="tel:7447716255">7447716255</a> · ✉️ <a href="mailto:jkmultiservicesned@gmail.com">jkmultiservicesned@gmail.com</a></span>
      </div>
      <div class="pro-brand-divider"></div>
      <div class="pro-brand-block">
        <span class="pro-badge dev">DEVELOPED &amp; MAINTAINED BY</span>
        <strong>Paradox Softwares Pvt Ltd</strong>
        <span>📍 Khadakpura, Nanded Maharashtra-431601</span>
        <span>📞 <a href="tel:7447716255">7447716255</a> · ✉️ <a href="mailto:paradoxofnanded@gmail.com">paradoxofnanded@gmail.com</a></span>
      </div>
    </div>
  </div>
  <script src="assets/js/app.js?v=9"></script>
</body>
</html>

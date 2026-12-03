<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
ensure_jk_schema($pdo);
if (is_logged_in()) redirect(($_SESSION['role'] ?? '') === 'customer' ? 'customer_dashboard.php' : 'dashboard.php');

$error = '';
$selectedRole = $_POST['login_role'] ?? ($_GET['role'] ?? '');
if (!in_array($selectedRole, ['admin', 'customer', 'operator'], true)) {
    $selectedRole = '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $loginRole = $_POST['login_role'] ?? '';
    $username  = trim((string)($_POST['username'] ?? ''));
    $password  = (string)($_POST['password'] ?? '');
    $normPhone = normalize_valid_mobile($username) ?? $username;

    if (!in_array($loginRole, ['admin', 'customer', 'operator'], true)) {
        $error = 'Please click Login and select Admin Login, Customer Login, or Operator Login first.';
    } elseif ($loginRole === 'admin') {
        $stmt = $pdo->prepare("SELECT id,name,email,password_hash,role,is_active FROM users WHERE role='admin' AND (email=? OR phone=? OR phone=?)");
        $stmt->execute([$username, $username, $normPhone]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if ((int)$user['is_active'] !== 1) {
                $error = 'Admin account is inactive.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)$user['id'];
                $_SESSION['name']    = $user['name'];
                $_SESSION['role']    = 'admin';
                $pdo->prepare("UPDATE users SET last_login=NOW() WHERE id=?")->execute([$user['id']]);
                redirect('dashboard.php');
            }
        } else {
            $error = 'Incorrect Admin email/mobile or password.';
        }
    } elseif ($loginRole === 'operator') {
        $stmt = $pdo->prepare("SELECT id,name,email,password_hash,role,is_active,approval_status FROM users WHERE role='operator' AND (email=? OR phone=? OR phone=?)");
        $stmt->execute([$username, $username, $normPhone]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            $appr = $user['approval_status'] ?? 'pending';
            if ($appr === 'pending') {
                $error = 'Your Operator ID is pending Admin approval. Nobody can access an Operator ID without Admin approval. Contact Support: 7447716255.';
            } elseif ($appr === 'rejected') {
                $error = 'Your Operator ID request was rejected by Admin. Contact Support: 7447716255.';
            } elseif ((int)$user['is_active'] !== 1) {
                $error = 'Your Operator ID is currently deactivated by Admin.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)$user['id'];
                $_SESSION['name']    = $user['name'];
                $_SESSION['role']    = 'operator';
                $pdo->prepare("UPDATE users SET last_login=NOW() WHERE id=?")->execute([$user['id']]);
                redirect('dashboard.php');
            }
        } else {
            $error = 'Incorrect Operator email/mobile or password.';
        }
    } elseif ($loginRole === 'customer') {
        $stmt = $pdo->prepare("SELECT ca.id AS account_id, ca.customer_id, ca.password_hash, ca.is_active, ca.last_login, c.full_name FROM customer_accounts ca JOIN customers c ON c.id=ca.customer_id WHERE (ca.username=? OR c.phone=? OR c.phone=? OR c.email=?)");
        $stmt->execute([$username, $username, $normPhone, $username]);
        $customer = $stmt->fetch();

        if ($customer) {
            if ((int)$customer['is_active'] !== 1) {
                $error = 'Your Customer account is currently inactive. Contact Support: 7447716255.';
            } elseif (password_verify($password, $customer['password_hash'])) {
                $isFirstLogin = empty($customer['last_login']);
                session_regenerate_id(true);
                $_SESSION['user_id']     = (int)$customer['account_id'];
                $_SESSION['customer_id'] = (int)$customer['customer_id'];
                $_SESSION['name']        = $customer['full_name'];
                $_SESSION['role']        = 'customer';
                $pdo->prepare("UPDATE customer_accounts SET last_login=NOW() WHERE id=?")->execute([$customer['account_id']]);

                $coupon = ensure_customer_first_login_coupon($pdo, (int)$customer['customer_id']);
                if ($isFirstLogin && $coupon) {
                    $_SESSION['first_login_welcome_coupon'] = $coupon['coupon_code'];
                }
                redirect('customer_dashboard.php');
            } else {
                $error = 'Incorrect Customer mobile/username or password.';
            }
        } else {
            // 1st-time login for customers added in customers table using their 10-digit mobile number
            $cOnly = $pdo->prepare("SELECT id, full_name, phone FROM customers WHERE phone=? OR phone=? ORDER BY id ASC LIMIT 1");
            $cOnly->execute([$username, $normPhone]);
            $custRow = $cOnly->fetch();
            if ($custRow && ($password === $custRow['phone'] || $password === $normPhone)) {
                $uname = 'cust_' . $custRow['phone'];
                $insAcc = $pdo->prepare("INSERT INTO customer_accounts(customer_id, username, password_hash, is_active, last_login) VALUES(?,?,?,1,NOW())");
                $insAcc->execute([(int)$custRow['id'], $uname, password_hash($password, PASSWORD_DEFAULT)]);
                $accId = (int)$pdo->lastInsertId();

                session_regenerate_id(true);
                $_SESSION['user_id']     = $accId;
                $_SESSION['customer_id'] = (int)$custRow['id'];
                $_SESSION['name']        = $custRow['full_name'];
                $_SESSION['role']        = 'customer';

                $coupon = ensure_customer_first_login_coupon($pdo, (int)$custRow['id']);
                if ($coupon) {
                    $_SESSION['first_login_welcome_coupon'] = $coupon['coupon_code'];
                }
                redirect('customer_dashboard.php');
            } else {
                $error = 'Customer account not found or incorrect password. (First-time registered customers can login with their registered 10-digit mobile number as username & password).';
            }
        }
    }
}

$roleTitles = [
    'admin'    => ['title' => '1. Admin Login', 'sub' => 'Sign in with your Admin Email or Mobile number.', 'label' => 'Admin Email or Mobile Number'],
    'customer' => ['title' => '2. Customer Login', 'sub' => 'Sign in with your Mobile Number or Username to view offers & coupons.', 'label' => 'Customer Mobile Number or Username'],
    'operator' => ['title' => '3. Operator Login', 'sub' => 'Sign in with your approved Operator Email or Mobile number.', 'label' => 'Operator Email or Mobile Number'],
];
?>
<!doctype html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login | JK Solutions</title>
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

    <span class="eyebrow">PORTAL ACCESS</span>
    <h1>Welcome to JK Solutions</h1>
    <p class="muted">Click the Login button below to select Admin, Customer, or Operator login.</p>

    <?php show_flash(); ?>
    <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>

    <div style="margin-top:16px">
      <button type="button" id="mainLoginTriggerBtn" class="btn primary full" style="padding:12px 16px;font-size:14px">
        🔐 Login ▾
      </button>

      <div id="roleLoginButtonsGroup" class="role-login-selector <?= $selectedRole !== '' ? 'open' : '' ?>">
        <button type="button" class="role-choice-btn <?= $selectedRole === 'admin' ? 'active' : '' ?>" data-role="admin">
          <span class="role-icon">🛡️</span>
          <span>1. Admin Login</span>
        </button>
        <button type="button" class="role-choice-btn <?= $selectedRole === 'customer' ? 'active' : '' ?>" data-role="customer">
          <span class="role-icon">👤</span>
          <span>2. Customer Login</span>
        </button>
        <button type="button" class="role-choice-btn <?= $selectedRole === 'operator' ? 'active' : '' ?>" data-role="operator">
          <span class="role-icon">💼</span>
          <span>3. Operator Login</span>
        </button>
      </div>
    </div>

    <form method="post" id="roleLoginForm" style="display:<?= $selectedRole !== '' ? 'grid' : 'none' ?>;margin-top:18px">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="login_role" id="loginRoleInput" value="<?= e($selectedRole) ?>">

      <div class="selected-role-banner">
        <strong id="selectedRoleHeading"><?= $selectedRole ? e($roleTitles[$selectedRole]['title']) : 'Select Login Type' ?></strong>
        <small id="selectedRoleSub" class="muted"><?= $selectedRole ? e($roleTitles[$selectedRole]['sub']) : '' ?></small>
      </div>

      <label>
        <span id="usernameFieldLabel"><?= $selectedRole ? e($roleTitles[$selectedRole]['label']) : 'Email / Mobile / Username' ?></span>
        <input name="username" value="<?= e($_POST['username'] ?? '') ?>" required autocomplete="username">
      </label>

      <label>
        <span style="display:flex;justify-content:space-between;align-items:center">
          <span>Password</span>
          <a href="forgot_password.php" class="text-link" style="font-size:11px">Forgot Password (Mobile OTP)?</a>
        </span>
        <input type="password" name="password" required autocomplete="current-password">
      </label>

      <button class="btn primary full" id="submitRoleLoginBtn">
        <?= $selectedRole ? 'Sign in as ' . e(ucfirst($selectedRole)) . ' →' : 'Sign in →' ?>
      </button>
    </form>

    <div class="register-cta-box">
      <a href="register.php" class="btn light full" style="border:1.5px solid var(--primary);font-size:13px;padding:11px 14px">
        ✨ New Customer? Create Customer Account (Instant)
      </a>
      <p class="hint" style="margin:10px 0 0;text-align:center">Want an Operator ID? <a href="operator_register.php" class="text-link">Request Operator ID (Admin Approval Required)</a></p>
    </div>

    <div class="pro-brand-footer-card" style="margin-top:18px">
      <div class="pro-brand-block">
        <span class="pro-badge">JK SOLUTIONS · OFFICIAL SUPPORT</span>
        <strong>JK Solutions Digital Seva Portal</strong>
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

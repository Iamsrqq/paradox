<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
ensure_jk_schema($pdo);
if (is_logged_in()) redirect(($_SESSION['role'] ?? '') === 'customer' ? 'customer_dashboard.php' : 'dashboard.php');

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name     = trim((string)($_POST['name'] ?? ''));
    $email    = trim((string)($_POST['email'] ?? ''));
    $rawPhone = trim((string)($_POST['phone'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    $validMobile = normalize_valid_mobile($rawPhone);
    $validEmail  = is_valid_email_format($email);

    if ($name === '') {
        $error = 'Invalid full name. Please enter your name.';
    } elseif (!$validEmail) {
        $error = 'Invalid email format. Please enter a valid email address (e.g. name@example.com).';
    } elseif ($validMobile === null) {
        $error = 'Invalid mobile number format. Enter a valid 10-digit Indian mobile number starting with 6, 7, 8, or 9.';
    } elseif (strlen($password) < 8) {
        $error = 'Invalid password. Password must be at least 8 characters long.';
    } else {
        try {
            $chk = $pdo->prepare("SELECT id FROM users WHERE email=? OR phone=?");
            $chk->execute([$email, $validMobile]);
            if ($chk->fetch()) {
                $error = 'An account with this email or mobile number already exists.';
            } else {
                $ins = $pdo->prepare("INSERT INTO users(name,email,phone,password_hash,role,wallet_balance,is_active,approval_status) VALUES(?,?,?,?,'operator',0.00,0,'pending')");
                $ins->execute([$name, $email, $validMobile, password_hash($password, PASSWORD_DEFAULT)]);
                flash('success', 'Operator ID request submitted! You will be able to sign in only after Admin approves your ID.');
                redirect('login.php');
            }
        } catch (PDOException $e) {
            $error = 'Could not submit Operator ID request. Please try again.';
        }
    }
}
?>
<!doctype html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Request Operator ID | JK Solutions</title>
  <script>(function(){try{var t=localStorage.getItem('jk_theme')||'light';document.documentElement.setAttribute('data-theme',t);}catch(e){}})();</script>
  <link rel="stylesheet" href="assets/css/style.css?v=6">
</head>
<body class="login-page">
  <div class="login-card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding-bottom:24px">
      <div class="brand login-brand" style="padding:0">
        <?= jk_logo_svg(44) ?>
        <div><strong>JK Solutions</strong><small>Operator Registration</small></div>
      </div>
      <button type="button" class="theme-switch" id="themeToggle" onclick="window.toggleJKTheme && window.toggleJKTheme()" aria-label="Switch Theme">
        <span class="theme-switch-track"><span class="theme-switch-thumb"><span class="icon-sun">☀️</span><span class="icon-moon">🌙</span></span></span>
        <span class="theme-switch-label" id="themeText">Light</span>
      </button>
    </div>
    <span class="eyebrow">ADMIN APPROVAL REQUIRED</span>
    <h1>Request Operator ID</h1>
    <p class="muted">Submit your details below. Nobody can access an Operator ID without Admin approval.</p>
    <?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?>
    <form method="post" data-validate-contact="1">
      <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
      <label>Full Name *<input name="name" value="<?=e($_POST['name'] ?? '')?>" required maxlength="120"></label>
      <label>Email Address *<input type="email" name="email" value="<?=e($_POST['email'] ?? '')?>" required maxlength="150" placeholder="e.g. operator@gmail.com"></label>
      <label>Mobile Number (10-digit) *<input type="tel" name="phone" value="<?=e($_POST['phone'] ?? '')?>" required maxlength="13" inputmode="numeric" placeholder="e.g. 9876543210"></label>
      <label>Create Password (min 8 chars) *<input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
      <button class="btn primary full">Submit for Admin Approval</button>
    </form>
    <p class="hint">Already approved? <a href="login.php" class="text-link">Sign in</a></p>
    <div class="auth-support-box">
      <strong>Contact Support:</strong> <a href="tel:7447716255">📞 7447716255</a> · <a href="mailto:jkmultiservicesned@gmail.com">✉️ jkmultiservicesned@gmail.com</a>
    </div>
  </div>
  <script src="assets/js/app.js?v=6"></script>
</body>
</html>

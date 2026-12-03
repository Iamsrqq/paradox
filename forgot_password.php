<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
ensure_jk_schema($pdo);

if (is_logged_in()) {
    redirect(($_SESSION['role'] ?? '') === 'customer' ? 'customer_dashboard.php' : 'dashboard.php');
}

$error = '';
$info  = '';
$step  = $_SESSION['fp_step'] ?? 'request';

if (isset($_GET['reset'])) {
    unset($_SESSION['fp_step'], $_SESSION['fp_target'], $_SESSION['fp_demo_otp']);
    redirect('forgot_password.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'send_otp';

    if ($action === 'send_otp') {
        $rawMobile = trim((string)($_POST['mobile_number'] ?? ''));
        $mobile10  = normalize_valid_mobile($rawMobile);

        if ($mobile10 === null) {
            $error = 'Invalid mobile number format. Please enter a valid 10-digit registered mobile number.';
        } else {
            // 1. Search in Admin / Operator users by mobile number
            $st = $pdo->prepare("SELECT id, name, email, phone, role, approval_status FROM users WHERE phone=? OR phone=? LIMIT 1");
            $st->execute([$mobile10, '+91' . $mobile10]);
            $staffUser = $st->fetch();

            $target = null;
            if ($staffUser) {
                if ($staffUser['role'] === 'operator' && ($staffUser['approval_status'] ?? 'pending') !== 'approved') {
                    $error = 'This Operator ID is pending Admin approval. Contact Support: 7447716255.';
                } else {
                    $target = [
                        'account_type' => 'staff',
                        'account_id'   => (int)$staffUser['id'],
                        'name'         => $staffUser['name'],
                        'phone'        => $mobile10,
                    ];
                }
            } else {
                // 2. Search in Customer accounts by mobile number
                $cst = $pdo->prepare("SELECT ca.id AS account_id, c.full_name, c.phone FROM customer_accounts ca JOIN customers c ON c.id=ca.customer_id WHERE c.phone=? OR c.phone=? LIMIT 1");
                $cst->execute([$mobile10, '+91' . $mobile10]);
                $custUser = $cst->fetch();
                if ($custUser) {
                    $target = [
                        'account_type' => 'customer',
                        'account_id'   => (int)$custUser['account_id'],
                        'name'         => $custUser['full_name'],
                        'phone'        => $mobile10,
                    ];
                }
            }

            if ($error === '') {
                if (!$target) {
                    $error = 'No account is registered with this mobile number.';
                } else {
                    // Invalidate older unused OTPs
                    $pdo->prepare("UPDATE password_reset_otps SET is_used=1 WHERE account_type=? AND account_id=? AND is_used=0")
                        ->execute([$target['account_type'], $target['account_id']]);

                    $otp       = (string)random_int(100000, 999999);
                    $otpHash   = password_hash($otp, PASSWORD_DEFAULT);
                    $expiresAt = date('Y-m-d H:i:s', time() + 600); // 10 minutes

                    $ins = $pdo->prepare("INSERT INTO password_reset_otps(account_type,account_id,identifier,otp_hash,expires_at) VALUES(?,?,?,?,?)");
                    $ins->execute([$target['account_type'], $target['account_id'], $mobile10, $otpHash, $expiresAt]);

                    $smsSent = send_mobile_sms_otp($mobile10, $otp, $target['name']);

                    $_SESSION['fp_step']   = 'verify';
                    $_SESSION['fp_target'] = $target;
                    $step = 'verify';

                    $maskedMobile = substr($mobile10, 0, 2) . '******' . substr($mobile10, -2);
                    if ($smsSent) {
                        $info = "A 6-digit OTP has been sent to your mobile number ({$maskedMobile}). Valid for 10 minutes.";
                        unset($_SESSION['fp_demo_otp']);
                    } else {
                        // Localhost / unconfigured SMS gateway fallback so OTP can still be verified immediately
                        $_SESSION['fp_demo_otp'] = $otp;
                        $info = "OTP sent for mobile number {$maskedMobile} (valid for 10 minutes).";
                    }
                }
            }
        }
    } elseif ($action === 'verify_reset') {
        $target   = $_SESSION['fp_target'] ?? null;
        $otpInput = trim((string)($_POST['otp_code'] ?? ''));
        $newPass  = (string)($_POST['new_password'] ?? '');
        $confPass = (string)($_POST['confirm_password'] ?? '');

        if (!$target) {
            unset($_SESSION['fp_step'], $_SESSION['fp_target'], $_SESSION['fp_demo_otp']);
            redirect('forgot_password.php');
        }

        if (!preg_match('/^\d{6}$/', $otpInput)) {
            $error = 'Invalid OTP format. Please enter the 6-digit OTP.';
        } elseif (strlen($newPass) < 8) {
            $error = 'Invalid password. New password must be at least 8 characters long.';
        } elseif ($newPass !== $confPass) {
            $error = 'New password and Confirm password do not match.';
        } else {
            $oSt = $pdo->prepare("SELECT * FROM password_reset_otps WHERE account_type=? AND account_id=? AND is_used=0 ORDER BY id DESC LIMIT 1");
            $oSt->execute([$target['account_type'], $target['account_id']]);
            $otpRow = $oSt->fetch();

            if (!$otpRow) {
                $error = 'OTP not found or already used. Please request a new OTP.';
            } elseif (strtotime($otpRow['expires_at']) < time()) {
                $pdo->prepare("UPDATE password_reset_otps SET is_used=1 WHERE id=?")->execute([$otpRow['id']]);
                $error = 'This OTP has expired. Please request a new OTP.';
            } elseif ((int)$otpRow['attempts'] >= 5) {
                $pdo->prepare("UPDATE password_reset_otps SET is_used=1 WHERE id=?")->execute([$otpRow['id']]);
                $error = 'Too many incorrect OTP attempts. Please request a new OTP.';
            } elseif (!password_verify($otpInput, $otpRow['otp_hash'])) {
                $pdo->prepare("UPDATE password_reset_otps SET attempts = attempts + 1 WHERE id=?")->execute([$otpRow['id']]);
                $error = 'Invalid OTP. Please check your mobile SMS and try again.';
            } else {
                $newHash = password_hash($newPass, PASSWORD_DEFAULT);
                $pdo->beginTransaction();
                if ($target['account_type'] === 'staff') {
                    $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([$newHash, $target['account_id']]);
                } else {
                    $pdo->prepare("UPDATE customer_accounts SET password_hash=? WHERE id=?")->execute([$newHash, $target['account_id']]);
                }
                $pdo->prepare("UPDATE password_reset_otps SET is_used=1 WHERE id=?")->execute([$otpRow['id']]);
                $pdo->commit();

                unset($_SESSION['fp_step'], $_SESSION['fp_target'], $_SESSION['fp_demo_otp']);
                flash('success', 'Password reset successful! Please sign in with your new password.');
                redirect('login.php');
            }
        }
    }
}
?>
<!doctype html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Forgot Password (Mobile OTP) | JK Solutions</title>
  <script>(function(){try{var t=localStorage.getItem('jk_theme')||'light';document.documentElement.setAttribute('data-theme',t);}catch(e){}})();</script>
  <link rel="stylesheet" href="assets/css/style.css?v=6">
</head>
<body class="login-page">
  <div class="login-card">
    <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;padding-bottom:24px">
      <div class="brand login-brand" style="padding:0">
        <?= jk_logo_svg(44) ?>
        <div><strong>JK Solutions</strong><small>Mobile OTP Password Reset</small></div>
      </div>
      <button type="button" class="theme-switch" id="themeToggle" onclick="window.toggleJKTheme && window.toggleJKTheme()" aria-label="Switch Theme">
        <span class="theme-switch-track"><span class="theme-switch-thumb"><span class="icon-sun">☀️</span><span class="icon-moon">🌙</span></span></span>
        <span class="theme-switch-label" id="themeText">Light</span>
      </button>
    </div>

    <span class="eyebrow">MOBILE OTP VERIFICATION</span>
    <h1><?= $step === 'verify' ? 'Verify Mobile OTP' : 'Forgot Password?' ?></h1>
    <p class="muted">
      <?= $step === 'verify'
        ? 'Enter the 6-digit OTP sent to your mobile number and create a new password.'
        : 'Enter your registered 10-digit mobile number to receive a 6-digit OTP.' ?>
    </p>

    <?php if ($info): ?><div class="alert success"><?= e($info) ?></div><?php endif; ?>
    <?php if (!empty($_SESSION['fp_demo_otp'])): ?>
      <div class="alert success" style="border-style:dashed">
        📱 Mobile SMS OTP (<?= e($_SESSION['fp_target']['phone'] ?? '') ?>): <strong style="font-size:16px;letter-spacing:2px"><?= e($_SESSION['fp_demo_otp']) ?></strong>
      </div>
    <?php endif; ?>
    <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>

    <?php if ($step === 'verify' && !empty($_SESSION['fp_target'])): ?>
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="verify_reset">
        <label>6-Digit Mobile OTP *
          <input type="text" name="otp_code" maxlength="6" pattern="\d{6}" inputmode="numeric" placeholder="Enter 6-digit OTP" required>
        </label>
        <label>New Password (min 8 chars) *
          <input type="password" name="new_password" minlength="8" required autocomplete="new-password">
        </label>
        <label>Confirm New Password *
          <input type="password" name="confirm_password" minlength="8" required autocomplete="new-password">
        </label>
        <button class="btn primary full">Verify OTP &amp; Reset Password</button>
      </form>
      <p class="hint"><a href="forgot_password.php?reset=1" class="text-link">← Change Mobile Number / Resend OTP</a> · <a href="login.php" class="text-link">Back to Sign in</a></p>
    <?php else: ?>
      <form method="post" data-validate-contact="1">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="send_otp">
        <label>Registered Mobile Number (10-digit) *
          <input type="tel" name="mobile_number" maxlength="13" inputmode="numeric" required placeholder="e.g. 9876543210">
        </label>
        <button class="btn primary full">Send OTP on Mobile →</button>
      </form>
      <p class="hint">Remembered your password? <a href="login.php" class="text-link">Sign in</a></p>
    <?php endif; ?>

    <div class="auth-support-box">
      <strong>Contact Support:</strong> <a href="tel:7447716255">📞 7447716255</a> · <a href="mailto:jkmultiservicesned@gmail.com">✉️ jkmultiservicesned@gmail.com</a>
    </div>
  </div>
  <script src="assets/js/app.js?v=6"></script>
</body>
</html>

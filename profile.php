<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_staff();
ensure_jk_schema($pdo);

$pageTitle = 'My Profile';
$userId    = (int)$_SESSION['user_id'];
$role      = $_SESSION['role'] ?? 'operator';

$st = $pdo->prepare("SELECT id, name, email, phone, avatar_path, role, wallet_balance, password_hash, created_at, last_login FROM users WHERE id=?");
$st->execute([$userId]);
$user = $st->fetch();
if (!$user) {
    redirect('logout.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // 1. Upload / Update Profile Picture (DP)
    if ($action === 'update_dp') {
        if (!isset($_FILES['avatar_file']) || ($_FILES['avatar_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            flash('error', 'Please select an image file (JPG, PNG, or WEBP) to upload as DP.');
            redirect('profile.php');
        }
        if ($_FILES['avatar_file']['error'] !== UPLOAD_ERR_OK) {
            flash('error', 'DP upload failed. Please try again.');
            redirect('profile.php');
        }
        if ((int)$_FILES['avatar_file']['size'] > 5 * 1024 * 1024) {
            flash('error', 'Profile picture must be under 5 MB.');
            redirect('profile.php');
        }
        $ext = strtolower(pathinfo((string)$_FILES['avatar_file']['name'], PATHINFO_EXTENSION));
        $allowedImg = ['jpg', 'jpeg', 'png', 'webp'];
        $imgInfo = @getimagesize($_FILES['avatar_file']['tmp_name']);
        if (!in_array($ext, $allowedImg, true) || $imgInfo === false) {
            flash('error', 'Invalid image file. Only valid JPG, PNG, or WEBP images are allowed.');
            redirect('profile.php');
        }

        $avatarDir = __DIR__ . '/uploads/avatars';
        if (!is_dir($avatarDir)) {
            mkdir($avatarDir, 0775, true);
        }
        $newFile = 'dp_' . $userId . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $ext;
        $targetAbs = $avatarDir . '/' . $newFile;

        if (!move_uploaded_file($_FILES['avatar_file']['tmp_name'], $targetAbs)) {
            flash('error', 'Could not save profile picture. Check folder permissions.');
            redirect('profile.php');
        }

        // Remove older DP file if present
        if (!empty($user['avatar_path'])) {
            $oldAbs = __DIR__ . '/' . $user['avatar_path'];
            if (is_file($oldAbs)) {
                @unlink($oldAbs);
            }
        }

        $relPath = 'uploads/avatars/' . $newFile;
        $pdo->prepare("UPDATE users SET avatar_path=? WHERE id=?")->execute([$relPath, $userId]);
        flash('success', 'Profile picture (DP) updated successfully!');
        redirect('profile.php');
    }

    // 2. Remove Profile Picture (DP)
    if ($action === 'remove_dp') {
        if (!empty($user['avatar_path'])) {
            $oldAbs = __DIR__ . '/' . $user['avatar_path'];
            if (is_file($oldAbs)) {
                @unlink($oldAbs);
            }
            $pdo->prepare("UPDATE users SET avatar_path=NULL WHERE id=?")->execute([$userId]);
            flash('success', 'Profile picture removed.');
        }
        redirect('profile.php');
    }

    // 3. Update Name, Email & Mobile Number
    if ($action === 'update_details') {
        $newName  = trim((string)($_POST['name'] ?? ''));
        $newEmail = trim((string)($_POST['email'] ?? ''));
        $rawPhone = trim((string)($_POST['phone'] ?? ''));
        $validMobile = normalize_valid_mobile($rawPhone);

        if ($newName === '') {
            flash('error', 'Invalid name. Please enter your full name.');
            redirect('profile.php');
        }
        if (!is_valid_email_format($newEmail)) {
            flash('error', 'Invalid email format. Please enter a valid email address (e.g. name@example.com).');
            redirect('profile.php');
        }
        if ($validMobile === null) {
            flash('error', 'Invalid mobile number format. Enter a valid 10-digit Indian mobile number starting with 6, 7, 8, or 9.');
            redirect('profile.php');
        }

        // Ensure email or mobile isn't already used by another user
        $dup = $pdo->prepare("SELECT id FROM users WHERE (email=? OR phone=?) AND id<>? LIMIT 1");
        $dup->execute([$newEmail, $validMobile, $userId]);
        if ($dup->fetch()) {
            flash('error', 'This email or mobile number is already registered with another account.');
            redirect('profile.php');
        }

        $pdo->prepare("UPDATE users SET name=?, email=?, phone=? WHERE id=?")->execute([$newName, $newEmail, $validMobile, $userId]);
        $_SESSION['name'] = $newName;
        flash('success', 'Profile details (Name, Email & Mobile) updated successfully!');
        redirect('profile.php');
    }

    // 4. Change Password
    if ($action === 'change_password') {
        $currPass = (string)($_POST['current_password'] ?? '');
        $newPass  = (string)($_POST['new_password'] ?? '');
        $confPass = (string)($_POST['confirm_password'] ?? '');

        if (!password_verify($currPass, $user['password_hash'])) {
            flash('error', 'Current password is incorrect.');
            redirect('profile.php');
        }
        if (strlen($newPass) < 8) {
            flash('error', 'Invalid new password. Password must be at least 8 characters long.');
            redirect('profile.php');
        }
        if ($newPass !== $confPass) {
            flash('error', 'New password and Confirm password do not match.');
            redirect('profile.php');
        }

        $pdo->prepare("UPDATE users SET password_hash=? WHERE id=?")->execute([password_hash($newPass, PASSWORD_DEFAULT), $userId]);
        flash('success', 'Password changed successfully!');
        redirect('profile.php');
    }
}

$hasDp = !empty($user['avatar_path']) && file_exists(__DIR__ . '/' . $user['avatar_path']);
require 'includes/header.php';
?>

<div class="two-col">
  <!-- LEFT COLUMN: PROFILE DP CARD -->
  <section class="panel">
    <div class="panel-heading">
      <div>
        <h3>Profile Picture (DP)</h3>
        <p class="muted">Customize your <?= e(ucfirst($role)) ?> display photo</p>
      </div>
      <span class="status completed"><?= e(ucfirst($role)) ?></span>
    </div>

    <div class="profile-dp-box">
      <div class="profile-dp-ring">
        <?php if ($hasDp): ?>
          <img src="<?= e($user['avatar_path']) ?>" alt="Profile DP" id="dpPreviewImg" class="profile-dp-large">
        <?php else: ?>
          <div id="dpInitialFallback" class="profile-dp-initial"><?= strtoupper(substr($user['name'] ?? 'U', 0, 1)) ?></div>
          <img src="" alt="Preview" id="dpPreviewImg" class="profile-dp-large" style="display:none">
        <?php endif; ?>
      </div>
      <strong style="font-size:16px"><?= e($user['name']) ?></strong>
      <small class="muted"><?= e($user['email']) ?><?= !empty($user['phone']) ? ' · 📞 ' . e($user['phone']) : '' ?></small>
      <?php if ($role === 'operator'): ?>
        <span class="wallet-pill" style="margin-top:8px">Wallet: <strong><?= number_format((float)$user['wallet_balance'], 2) ?> Credits</strong></span>
      <?php endif; ?>
    </div>

    <form method="post" enctype="multipart/form-data" class="form-grid" style="margin-top:16px">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="update_dp">
      <label class="span-2">Select New DP Image (JPG, PNG, WEBP · Max 5MB)
        <input type="file" name="avatar_file" id="dpFileInput" accept=".jpg,.jpeg,.png,.webp" required>
      </label>
      <div class="span-2" style="display:flex;gap:8px;flex-wrap:wrap">
        <button type="submit" class="btn primary">Upload &amp; Save DP</button>
      </div>
    </form>

    <?php if ($hasDp): ?>
    <form method="post" style="margin-top:8px">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="remove_dp">
      <button type="submit" class="btn light small">Remove Current DP</button>
    </form>
    <?php endif; ?>
  </section>

  <!-- RIGHT COLUMN: ACCOUNT DETAILS & CHANGE PASSWORD -->
  <div style="display:grid;gap:18px;min-width:0">
    <section class="panel" style="margin-bottom:0">
      <div class="panel-heading">
        <div>
          <h3>Account Details (Name, Email &amp; Mobile)</h3>
          <p class="muted">Update your login email and mobile number (used for Mobile OTP recovery).</p>
        </div>
      </div>

      <form method="post" class="form-grid" data-validate-contact="1">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="update_details">
        <label class="span-2">Full Name *
          <input type="text" name="name" value="<?= e($user['name']) ?>" required maxlength="120">
        </label>
        <label>Email Address *
          <input type="email" name="email" value="<?= e($user['email']) ?>" required maxlength="150" placeholder="e.g. name@example.com">
        </label>
        <label>Mobile Number (10-digit) *
          <input type="tel" name="phone" value="<?= e($user['phone'] ?? '') ?>" required maxlength="13" inputmode="numeric" placeholder="e.g. 9876543210">
        </label>
        <button type="submit" class="btn primary span-2">Save Account Details</button>
      </form>
    </section>

    <section class="panel" style="margin-bottom:0">
      <div class="panel-heading">
        <div>
          <h3>Change Password</h3>
          <p class="muted">Enter your current password to set a new strong password (minimum 8 characters).</p>
        </div>
      </div>

      <form method="post" class="form-grid">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="change_password">
        <label class="span-2">Current Password *
          <input type="password" name="current_password" required autocomplete="current-password">
        </label>
        <label>New Password (min 8 chars) *
          <input type="password" name="new_password" minlength="8" required autocomplete="new-password">
        </label>
        <label>Confirm New Password *
          <input type="password" name="confirm_password" minlength="8" required autocomplete="new-password">
        </label>
        <button type="submit" class="btn primary span-2">Update Password</button>
      </form>
    </section>
  </div>
</div>

<?php require 'includes/footer.php'; ?>

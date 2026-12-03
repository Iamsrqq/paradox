<?php
if (isset($pdo) && $pdo instanceof PDO) {
    ensure_jk_schema($pdo);
}
$pageTitle = $pageTitle ?? 'Dashboard';
$currentRole = $_SESSION['role'] ?? '';
$operatorWallet = 0.00;
$userAvatarPath = null;

if (isset($pdo) && $pdo instanceof PDO && in_array($currentRole, ['admin', 'operator'], true) && !empty($_SESSION['user_id'])) {
    $uHeadSt = $pdo->prepare("SELECT wallet_balance, avatar_path, name FROM users WHERE id=?");
    $uHeadSt->execute([(int)$_SESSION['user_id']]);
    $uHeadRow = $uHeadSt->fetch();
    if ($uHeadRow) {
        $operatorWallet = (float)($uHeadRow['wallet_balance'] ?? 0);
        $userAvatarPath = !empty($uHeadRow['avatar_path']) ? $uHeadRow['avatar_path'] : null;
        if (!empty($uHeadRow['name'])) {
            $_SESSION['name'] = $uHeadRow['name'];
        }
    }
}
?>
<!doctype html>
<html lang="en" data-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle) ?> | JK Solutions</title>
  <script>
    (function(){
      try {
        var t = localStorage.getItem('jk_theme') || 'light';
        document.documentElement.setAttribute('data-theme', t);
      } catch(e) {}
    })();
  </script>
  <link rel="stylesheet" href="assets/css/style.css?v=9">
</head>
<body>
<div class="app-shell">
  <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
  <aside class="sidebar" id="sidebar">
    <div class="brand">
      <?= jk_logo_svg(42) ?>
      <div><strong>JK Solutions</strong><small>Digital Seva Portal</small></div>
    </div>
    <nav class="sidebar-nav-scroll">
      <?php if ($currentRole === 'customer'): ?>
      <a href="customer_dashboard.php#customerAdsSection">📢 <span>Offers &amp; Coupons</span></a>
      <a href="customer_dashboard.php#customerSchemesSection">🏛️ <span>Schemes</span></a>
      <?php else: ?>
      <a href="dashboard.php">▦ <span>Dashboard</span></a>
      <a href="customers.php">♙ <span>Customers</span></a>
      <a href="services.php">▤ <span>Services</span></a>
      <a href="applications.php">▣ <span>Applications</span></a>
      <a href="payments.php">₹ <span><?= $currentRole === 'admin' ? 'Payments &amp; Approvals' : 'Payments &amp; Wallet' ?></span></a>
      <a href="reports.php">▥ <span>Reports</span></a>
      <?php if ($currentRole === 'admin'): ?>
      <a href="schemes.php">🏛️ <span>Schemes</span></a>
      <a href="advertisements.php">📢 <span>Customer Ads &amp; Coupons</span></a>
      <a href="staff.php">♧ <span>Staff &amp; Credits</span></a>
      <?php endif; ?>
      <a href="profile.php">⚙ <span>My Profile</span></a>
      <?php endif; ?>
      <a href="#contactSupport">☎ <span>Contact Support</span></a>
    </nav>
    <div class="sidebar-bottom">
      <div class="sidebar-support-card">
        <small>NEED HELP?</small>
        <a href="tel:7447716255">📞 7447716255</a>
        <a href="mailto:jkmultiservicesned@gmail.com">✉️ jkmultiservicesned@gmail.com</a>
      </div>
      <a href="logout.php">↪ <span>Sign out</span></a>
    </div>
  </aside>
  <main class="main-area">
    <header class="topbar">
      <button class="menu-toggle" id="menuToggle" type="button" aria-label="Toggle menu">☰</button>
      <div class="topbar-title"><span class="eyebrow">JK SOLUTIONS · DIGITAL SERVICES</span><h1><?= e($pageTitle) ?></h1></div>
      <div class="topbar-actions">
        <?php if ($currentRole === 'operator'): ?>
        <a href="payments.php#walletSection" class="wallet-pill" title="1 Rupee = 1 Credit">
          <span>💳 Wallet:</span>
          <strong><?= number_format($operatorWallet, 2) ?> Credits</strong>
        </a>
        <?php endif; ?>
        <a href="#contactSupport" class="support-pill" title="Contact Support">
          <span>🎧 Support</span>
        </a>
        <button type="button" class="theme-switch" id="themeToggle" onclick="window.toggleJKTheme && window.toggleJKTheme()" aria-label="Switch Light or Dark Mode" title="Switch Theme">
          <span class="theme-switch-track">
            <span class="theme-switch-thumb">
              <span class="icon-sun">☀️</span>
              <span class="icon-moon">🌙</span>
            </span>
          </span>
          <span class="theme-switch-label" id="themeText">Light</span>
        </button>
        <?php if (in_array($currentRole, ['admin', 'operator'], true)): ?>
        <a href="profile.php" class="user-chip user-chip-link" title="Edit Profile, DP, Email, Mobile & Password">
          <?php if ($userAvatarPath && file_exists(__DIR__ . '/../' . $userAvatarPath)): ?>
            <img src="<?= e($userAvatarPath) ?>" alt="Profile DP" class="avatar-img">
          <?php else: ?>
            <span class="avatar"><?= strtoupper(substr($_SESSION['name'] ?? 'U',0,1)) ?></span>
          <?php endif; ?>
          <span><?= e($_SESSION['name'] ?? 'User') ?><small><?= e(ucfirst($currentRole)) ?> · Edit Profile</small></span>
        </a>
        <?php else: ?>
        <div class="user-chip"><span class="avatar"><?= strtoupper(substr($_SESSION['name'] ?? 'U',0,1)) ?></span><span><?= e($_SESSION['name'] ?? 'User') ?><small><?= e(ucfirst($currentRole)) ?></small></span></div>
        <?php endif; ?>
      </div>
    </header>
    <section class="content">
      <?php show_flash(); ?>

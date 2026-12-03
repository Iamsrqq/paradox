<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_login();
ensure_jk_schema($pdo);

if (($_SESSION['role'] ?? '') !== 'customer') {
    redirect('dashboard.php');
}

$pageTitle = 'Offers, Schemes & Coupons';
$cid = (int)($_SESSION['customer_id'] ?? 0);

$coupon = ensure_customer_first_login_coupon($pdo, $cid);
$justUnlocked = !empty($_SESSION['first_login_welcome_coupon']);
unset($_SESSION['first_login_welcome_coupon']);

// Fetch active advertisements and active schemes
$ads     = $pdo->query("SELECT id, title, description, image_path, link_url, created_at FROM advertisements WHERE is_active=1 ORDER BY id DESC")->fetchAll();
$schemes = $pdo->query("SELECT id, scheme_name, description, image_path, created_at FROM schemes WHERE is_active=1 ORDER BY id DESC")->fetchAll();

require 'includes/header.php';
?>

<div class="welcome-row">
  <div>
    <h2>Welcome, <?= e($_SESSION['name']) ?> 👋</h2>
    <p class="muted">Explore exclusive promotions, government schemes, and your welcome discount coupon.</p>
  </div>
</div>

<?php if ($coupon): ?>
<section class="coupon-hero-card">
  <div class="coupon-left">
    <span class="coupon-badge"><?= $justUnlocked ? '🎉 1ST TIME LOGIN REWARD UNLOCKED!' : '🎁 YOUR WELCOME DISCOUNT COUPON' ?></span>
    <h3>Get <strong><?= e(format_coupon_discount($coupon)) ?></strong> on your visit at JK Solutions!</h3>
    <p class="muted">Show this coupon code at JK Solutions counter to claim your special customer discount.</p>
  </div>
  <div class="coupon-right">
    <small>COUPON CODE</small>
    <div class="coupon-code-pill" id="customerCouponCode"><?= e($coupon['coupon_code']) ?></div>
    <button type="button" class="btn small primary" onclick="copyCustomerCoupon()">Copy Coupon Code</button>
    <span class="status <?= (int)$coupon['is_used'] === 1 ? 'rejected' : 'completed' ?>" style="margin-top:6px">
      <?= (int)$coupon['is_used'] === 1 ? 'Redeemed' : 'Active · Valid for Use' ?>
    </span>
  </div>
</section>
<?php endif; ?>

<!-- ADVERTISEMENTS SECTION -->
<section class="panel" id="customerAdsSection">
  <div class="panel-heading">
    <div>
      <h3>📢 Latest Advertisements &amp; Offers</h3>
      <p class="muted">Special announcements and promotional offers curated for you.</p>
    </div>
  </div>

  <?php if ($ads): ?>
    <div class="ads-showcase-grid">
      <?php foreach ($ads as $ad): ?>
        <article class="ad-card">
          <?php if (!empty($ad['image_path'])): ?>
            <div class="ad-img-box">
              <img src="<?= e($ad['image_path']) ?>" alt="<?= e($ad['title']) ?>" loading="lazy">
            </div>
          <?php endif; ?>
          <div class="ad-card-body">
            <h4><?= e($ad['title']) ?></h4>
            <?php if (!empty($ad['description'])): ?>
              <p class="muted"><?= nl2br(e($ad['description'])) ?></p>
            <?php endif; ?>
            <?php if (!empty($ad['link_url'])): ?>
              <a href="<?= e($ad['link_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn small primary" style="margin-top:10px">Learn More →</a>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="empty">No active advertisements right now. Check back soon for exciting offers!</div>
  <?php endif; ?>
</section>

<!-- SCHEMES SECTION -->
<section class="panel" id="customerSchemesSection">
  <div class="panel-heading">
    <div>
      <h3>🏛️ Schemes</h3>
      <p class="muted">Government &amp; digital welfare schemes available through JK Solutions.</p>
    </div>
  </div>

  <?php if ($schemes): ?>
    <div class="ads-showcase-grid">
      <?php foreach ($schemes as $sc): ?>
        <article class="ad-card">
          <?php if (!empty($sc['image_path']) && file_exists(__DIR__ . '/' . $sc['image_path'])): ?>
            <div class="ad-img-box">
              <img src="<?= e($sc['image_path']) ?>" alt="<?= e($sc['scheme_name']) ?>" loading="lazy">
            </div>
          <?php endif; ?>
          <div class="ad-card-body">
            <h4><?= e($sc['scheme_name']) ?></h4>
            <?php if (!empty($sc['description'])): ?>
              <p class="muted"><?= nl2br(e($sc['description'])) ?></p>
            <?php endif; ?>
            <a href="#contactSupport" class="btn small light" style="margin-top:12px;align-self:flex-start">Enquire at JK Solutions →</a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="empty">No schemes listed right now. Check back soon for updates!</div>
  <?php endif; ?>
</section>

<?php require 'includes/footer.php'; ?>

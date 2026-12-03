<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_admin();
ensure_jk_schema($pdo);

$pageTitle = 'Customer Ads & Discount Coupons';
$userId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // 1. Update First-Time Login Discount Coupon (Percentage % OR Fixed Rupees ₹)
    if ($action === 'update_coupon_settings') {
        $discountType = $_POST['discount_type'] ?? 'percent';
        if (!in_array($discountType, ['percent', 'amount'], true)) {
            $discountType = 'percent';
        }
        $discountPercent = filter_var($_POST['discount_percent'] ?? null, FILTER_VALIDATE_FLOAT);
        $discountAmount  = filter_var($_POST['discount_amount'] ?? null, FILTER_VALIDATE_FLOAT);
        $prefix = preg_replace('/[^A-Za-z0-9]/', '', strtoupper(trim((string)($_POST['coupon_prefix'] ?? 'JKWELCOME'))));
        if ($prefix === '') $prefix = 'JKWELCOME';

        if ($discountType === 'percent' && ($discountPercent === false || $discountPercent < 0 || $discountPercent > 100)) {
            flash('error', 'Enter a valid discount percentage between 0 and 100.');
        } elseif ($discountType === 'amount' && ($discountAmount === false || $discountAmount < 0)) {
            flash('error', 'Enter a valid discount amount in Rupees (₹).');
        } else {
            $chosenVal = ($discountType === 'amount') ? (float)$discountAmount : (float)$discountPercent;
            set_site_setting($pdo, 'first_login_discount_type', $discountType);
            if ($discountPercent !== false && $discountPercent >= 0 && $discountPercent <= 100) {
                set_site_setting($pdo, 'first_login_discount_percent', (string)$discountPercent);
            }
            if ($discountAmount !== false && $discountAmount >= 0) {
                set_site_setting($pdo, 'first_login_discount_amount', (string)$discountAmount);
            }
            set_site_setting($pdo, 'first_login_coupon_prefix', $prefix);

            if (!empty($_POST['apply_to_unused'])) {
                $pdo->prepare("UPDATE customer_coupons SET discount_type=?, discount_value=?, discount_percent=? WHERE is_used=0")
                    ->execute([$discountType, $chosenVal, $discountType === 'percent' ? $chosenVal : 0]);
            }

            $msgLabel = ($discountType === 'amount')
                ? ('₹' . number_format($chosenVal, 2) . ' OFF')
                : (rtrim(rtrim(number_format($chosenVal, 2), '0'), '.') . '% OFF');
            flash('success', 'First-time login discount coupon updated to ' . $msgLabel . '!');
        }
        redirect('advertisements.php');
    }

    // 2. Add New Advertisement with Image for Customer Panel
    if ($action === 'add_ad') {
        $title   = trim((string)($_POST['title'] ?? ''));
        $desc    = trim((string)($_POST['description'] ?? ''));
        $linkUrl = trim((string)($_POST['link_url'] ?? ''));

        if ($title === '') {
            flash('error', 'Please enter an advertisement title.');
            redirect('advertisements.php');
        }

        if (!isset($_FILES['ad_image']) || ($_FILES['ad_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            flash('error', 'Please upload an advertisement image (JPG, PNG, WEBP, or GIF).');
            redirect('advertisements.php');
        }

        $ext = strtolower(pathinfo((string)$_FILES['ad_image']['name'], PATHINFO_EXTENSION));
        $imgInfo = @getimagesize($_FILES['ad_image']['tmp_name']);
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) || $imgInfo === false) {
            flash('error', 'Invalid image file. Only JPG, PNG, WEBP, or GIF images are allowed.');
            redirect('advertisements.php');
        }
        if ((int)$_FILES['ad_image']['size'] > 8 * 1024 * 1024) {
            flash('error', 'Advertisement image must be under 8 MB.');
            redirect('advertisements.php');
        }

        $adDir = __DIR__ . '/uploads/advertisements';
        if (!is_dir($adDir)) mkdir($adDir, 0775, true);
        $fileName = 'ad_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        if (!move_uploaded_file($_FILES['ad_image']['tmp_name'], $adDir . '/' . $fileName)) {
            flash('error', 'Could not save advertisement image.');
            redirect('advertisements.php');
        }

        $relPath = 'uploads/advertisements/' . $fileName;
        $ins = $pdo->prepare("INSERT INTO advertisements(title, description, image_path, link_url, is_active, created_by) VALUES(?,?,?,?,1,?)");
        $ins->execute([$title, $desc !== '' ? $desc : null, $relPath, $linkUrl !== '' ? $linkUrl : null, $userId]);
        flash('success', 'Advertisement published to Customer Panel!');
        redirect('advertisements.php');
    }

    // 3. Toggle Ad Active Status
    if ($action === 'toggle_ad') {
        $adId = (int)($_POST['ad_id'] ?? 0);
        $pdo->prepare("UPDATE advertisements SET is_active = 1 - is_active WHERE id=?")->execute([$adId]);
        flash('success', 'Advertisement visibility updated.');
        redirect('advertisements.php');
    }

    // 4. Delete Advertisement
    if ($action === 'delete_ad') {
        $adId = (int)($_POST['ad_id'] ?? 0);
        $st = $pdo->prepare("SELECT image_path FROM advertisements WHERE id=?");
        $st->execute([$adId]);
        $row = $st->fetch();
        if ($row) {
            if (!empty($row['image_path']) && is_file(__DIR__ . '/' . $row['image_path'])) {
                @unlink(__DIR__ . '/' . $row['image_path']);
            }
            $pdo->prepare("DELETE FROM advertisements WHERE id=?")->execute([$adId]);
            flash('success', 'Advertisement deleted.');
        }
        redirect('advertisements.php');
    }

    // 5. Mark Customer Coupon as Redeemed / Active
    if ($action === 'toggle_coupon_used') {
        $cid = (int)($_POST['coupon_id'] ?? 0);
        $pdo->prepare("UPDATE customer_coupons SET is_used = 1 - is_used WHERE id=?")->execute([$cid]);
        flash('success', 'Coupon status updated.');
        redirect('advertisements.php');
    }
}

$currentType     = get_site_setting($pdo, 'first_login_discount_type', 'percent');
$currentDiscount = get_site_setting($pdo, 'first_login_discount_percent', '10');
$currentAmount   = get_site_setting($pdo, 'first_login_discount_amount', '50');
$currentPrefix   = get_site_setting($pdo, 'first_login_coupon_prefix', 'JKWELCOME');

$ads = $pdo->query("SELECT * FROM advertisements ORDER BY id DESC")->fetchAll();
$coupons = $pdo->query("SELECT cc.*, c.full_name, c.phone FROM customer_coupons cc JOIN customers c ON c.id=cc.customer_id ORDER BY cc.id DESC LIMIT 100")->fetchAll();

require 'includes/header.php';
?>

<div class="two-col">
  <div style="display:grid;gap:18px;min-width:0">
    <section class="panel" style="margin-bottom:0">
      <div class="panel-heading">
        <div>
          <h3>📢 Add Advertisement for Customer Panel</h3>
          <p class="muted">Upload banner/poster images &amp; offers that appear when customers sign in.</p>
        </div>
      </div>
      <form method="post" enctype="multipart/form-data" class="form-grid">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="add_ad">
        <label class="span-2">Advertisement Title *
          <input type="text" name="title" required maxlength="150" placeholder="e.g. Free PAN-Aadhaar Link Camp This Sunday!">
        </label>
        <label class="span-2">Advertisement Image (JPG, PNG, WEBP, GIF · Max 8MB) *
          <input type="file" name="ad_image" accept=".jpg,.jpeg,.png,.webp,.gif" required>
        </label>
        <label class="span-2">Offer / Details Description
          <textarea name="description" rows="3" placeholder="Enter offer details, timings, or special benefits for customers..."></textarea>
        </label>
        <label class="span-2">Action Link URL (Optional)
          <input type="url" name="link_url" maxlength="255" placeholder="https://...">
        </label>
        <button type="submit" class="btn primary span-2">Publish Advertisement</button>
      </form>
    </section>

    <section class="panel" style="margin-bottom:0">
      <div class="panel-heading">
        <div>
          <h3>🎁 First-Time Login Discount Coupon Settings</h3>
          <p class="muted">Choose whether customer discount is in Percentage (%) OR Fixed Rupees (₹).</p>
        </div>
      </div>
      <form method="post" class="form-grid">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="update_coupon_settings">

        <label class="span-2">Discount Type *
          <select name="discount_type" id="couponDiscountTypeSelect" onchange="toggleCouponDiscountMode(this.value)">
            <option value="percent" <?= $currentType === 'percent' ? 'selected' : '' ?>>Option 1: Percentage Discount (% OFF)</option>
            <option value="amount" <?= $currentType === 'amount' ? 'selected' : '' ?>>Option 2: Fixed Rupees Discount (₹ OFF)</option>
          </select>
        </label>

        <label id="couponPercentField" style="display:<?= $currentType === 'percent' ? 'grid' : 'none' ?>">Discount Percentage (%) *
          <input type="number" name="discount_percent" min="0" max="100" step="0.5" value="<?= e($currentDiscount) ?>" placeholder="e.g. 10">
        </label>

        <label id="couponAmountField" style="display:<?= $currentType === 'amount' ? 'grid' : 'none' ?>">Discount Amount in Rupees (₹) *
          <input type="number" name="discount_amount" min="0" step="1" value="<?= e($currentAmount) ?>" placeholder="e.g. 50">
        </label>

        <label>Coupon Code Prefix *
          <input type="text" name="coupon_prefix" maxlength="15" value="<?= e($currentPrefix) ?>" required placeholder="JKWELCOME">
        </label>

        <label class="span-2" style="display:flex;align-items:center;gap:8px;cursor:pointer">
          <input type="checkbox" name="apply_to_unused" value="1" checked style="width:auto">
          <span>Also apply this discount type &amp; value to existing unused customer coupons</span>
        </label>

        <button type="submit" class="btn primary span-2">Save Coupon Discount Settings</button>
      </form>
    </section>
  </div>

  <div style="display:grid;gap:18px;min-width:0">
    <section class="panel" style="margin-bottom:0">
      <div class="panel-heading">
        <div>
          <h3>Published Customer Advertisements (<?= count($ads) ?>)</h3>
          <p class="muted">Active advertisements are displayed exclusively on Customer Login.</p>
        </div>
      </div>
      <?php if ($ads): ?>
        <div class="admin-ads-list">
          <?php foreach ($ads as $ad): ?>
            <div class="admin-ad-row">
              <img src="<?= e($ad['image_path']) ?>" alt="<?= e($ad['title']) ?>" class="admin-ad-thumb">
              <div style="flex:1;min-width:0">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                  <strong><?= e($ad['title']) ?></strong>
                  <span class="status <?= (int)$ad['is_active'] === 1 ? 'completed' : 'rejected' ?>">
                    <?= (int)$ad['is_active'] === 1 ? 'Active' : 'Hidden' ?>
                  </span>
                </div>
                <?php if (!empty($ad['description'])): ?>
                  <small class="subline" style="white-space:normal"><?= e($ad['description']) ?></small>
                <?php endif; ?>
                <div style="display:flex;gap:6px;margin-top:8px;flex-wrap:wrap">
                  <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="toggle_ad">
                    <input type="hidden" name="ad_id" value="<?= (int)$ad['id'] ?>">
                    <button type="submit" class="btn small light"><?= (int)$ad['is_active'] === 1 ? 'Hide' : 'Show' ?></button>
                  </form>
                  <form method="post" onsubmit="return confirm('Delete this advertisement?')">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="delete_ad">
                    <input type="hidden" name="ad_id" value="<?= (int)$ad['id'] ?>">
                    <button type="submit" class="btn small light" style="color:#ef4444">Delete</button>
                  </form>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="empty">No advertisements uploaded yet.</p>
      <?php endif; ?>
    </section>

    <section class="panel" style="margin-bottom:0">
      <div class="panel-heading">
        <div>
          <h3>Issued 1st-Login Customer Coupons</h3>
          <p class="muted">Track and redeem customer welcome coupons.</p>
        </div>
      </div>
      <div class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Customer</th>
              <th>Coupon Code</th>
              <th>Discount</th>
              <th>Status</th>
              <th>Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($coupons as $cp): ?>
              <tr>
                <td><strong><?= e($cp['full_name']) ?></strong><small class="subline">📞 <?= e($cp['phone']) ?></small></td>
                <td><strong><?= e($cp['coupon_code']) ?></strong></td>
                <td><strong><?= e(format_coupon_discount($cp)) ?></strong></td>
                <td>
                  <span class="status <?= (int)$cp['is_used'] === 1 ? 'rejected' : 'completed' ?>">
                    <?= (int)$cp['is_used'] === 1 ? 'Redeemed' : 'Active' ?>
                  </span>
                </td>
                <td>
                  <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="toggle_coupon_used">
                    <input type="hidden" name="coupon_id" value="<?= (int)$cp['id'] ?>">
                    <button type="submit" class="btn small light">
                      <?= (int)$cp['is_used'] === 1 ? 'Mark Active' : 'Mark Redeemed' ?>
                    </button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$coupons): ?>
              <tr><td colspan="5" class="empty">No customer coupons issued yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</div>

<?php require 'includes/footer.php'; ?>

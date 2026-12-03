<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_staff();
ensure_jk_schema($pdo);

$pageTitle = 'Services';

function handle_service_image_upload(string $fieldName = 'service_image'): ?string {
    if (!isset($_FILES[$fieldName]) || ($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
        flash('error', 'Service image upload failed. Please try again.');
        redirect('services.php');
    }
    if ((int)$_FILES[$fieldName]['size'] > 6 * 1024 * 1024) {
        flash('error', 'Service image must be under 6 MB.');
        redirect('services.php');
    }
    $ext = strtolower(pathinfo((string)$_FILES[$fieldName]['name'], PATHINFO_EXTENSION));
    $imgInfo = @getimagesize($_FILES[$fieldName]['tmp_name']);
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) || $imgInfo === false) {
        flash('error', 'Invalid service image. Only JPG, PNG, WEBP, or GIF images are allowed.');
        redirect('services.php');
    }
    $svcDir = __DIR__ . '/uploads/services';
    if (!is_dir($svcDir)) mkdir($svcDir, 0775, true);
    $fileName = 'svc_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($_FILES[$fieldName]['tmp_name'], $svcDir . '/' . $fileName)) {
        flash('error', 'Could not save service image.');
        redirect('services.php');
    }
    return 'uploads/services/' . $fileName;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    verify_csrf();
    $action = $_POST['action'] ?? 'add';
    $name   = trim($_POST['service_name'] ?? '');
    $fee    = filter_var($_POST['base_fee'] ?? null, FILTER_VALIDATE_FLOAT);
    $desc   = trim($_POST['description'] ?? '');

    if ($action === 'toggle') {
        $id = (int)($_POST['service_id'] ?? 0);
        $pdo->prepare("UPDATE services SET is_active=1-is_active WHERE id=?")->execute([$id]);
        flash('success', 'Service status updated.');
    } elseif ($name === '' || $fee === false || $fee < 0) {
        flash('error', 'Enter a service name and valid fee.');
    } elseif ($action === 'edit') {
        $id = (int)($_POST['service_id'] ?? 0);
        $uploadedImg = handle_service_image_upload('service_image');

        if ($uploadedImg !== null) {
            $oldSt = $pdo->prepare("SELECT image_path FROM services WHERE id=?");
            $oldSt->execute([$id]);
            $oldPath = $oldSt->fetchColumn();
            if ($oldPath && is_file(__DIR__ . '/' . $oldPath)) {
                @unlink(__DIR__ . '/' . $oldPath);
            }
            $st = $pdo->prepare("UPDATE services SET service_name=?, description=?, image_path=?, base_fee=? WHERE id=?");
            $st->execute([$name, $desc ?: null, $uploadedImg, $fee, $id]);
        } else {
            $st = $pdo->prepare("UPDATE services SET service_name=?, description=?, base_fee=? WHERE id=?");
            $st->execute([$name, $desc ?: null, $fee, $id]);
        }
        flash('success', 'Service updated.');
    } else {
        $uploadedImg = handle_service_image_upload('service_image');
        $st = $pdo->prepare("INSERT INTO services(service_name, description, image_path, base_fee) VALUES(?,?,?,?)");
        $st->execute([$name, $desc ?: null, $uploadedImg, $fee]);
        flash('success', 'Service added.');
    }
    redirect('services.php');
}

$rows = $pdo->query("SELECT * FROM services ORDER BY service_name")->fetchAll();
$editId = (int)($_GET['edit'] ?? 0);
$edit = null;
if ($editId && ($_SESSION['role'] ?? '') === 'admin') {
    foreach ($rows as $r) {
        if ((int)$r['id'] === $editId) $edit = $r;
    }
}

require 'includes/header.php';
?>
<div class="two-col">
  <section class="panel">
    <div class="panel-heading">
      <div>
        <h3>Service catalogue</h3>
        <p class="muted">Visible to Admin &amp; Operators (hidden from Customer Login).</p>
      </div>
    </div>
    <div class="service-list">
      <?php foreach ($rows as $r): ?>
        <div class="service-item">
          <div style="display:flex;align-items:center;gap:12px;min-width:0">
            <?php if (!empty($r['image_path']) && file_exists(__DIR__ . '/' . $r['image_path'])): ?>
              <img src="<?= e($r['image_path']) ?>" alt="<?= e($r['service_name']) ?>" class="service-thumb-img">
            <?php else: ?>
              <div class="service-thumb-placeholder">▤</div>
            <?php endif; ?>
            <div style="min-width:0">
              <strong><?= e($r['service_name']) ?></strong>
              <small><?= e($r['description'] ?? '') ?> · <span class="status <?= ((int)$r['is_active'] ? 'completed' : 'rejected') ?>"><?= ((int)$r['is_active'] ? 'Active' : 'Inactive') ?></span></small>
            </div>
          </div>
          <div style="text-align:right;flex-shrink:0">
            <strong><?= money($r['base_fee']) ?></strong>
            <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
              <div style="display:flex;gap:6px;margin-top:8px;justify-content:flex-end">
                <a class="btn light small" href="services.php?edit=<?= (int)$r['id'] ?>">Edit</a>
                <form method="post">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="service_id" value="<?= (int)$r['id'] ?>">
                  <button class="btn small <?= ((int)$r['is_active'] ? 'light' : 'primary') ?>"><?= ((int)$r['is_active'] ? 'Deactivate' : 'Activate') ?></button>
                </form>
              </div>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if (!$rows): ?>
        <p class="empty">No services added yet.</p>
      <?php endif; ?>
    </div>
  </section>

  <?php if (($_SESSION['role'] ?? '') === 'admin'): ?>
  <section class="panel">
    <div class="panel-heading"><h3><?= $edit ? 'Edit service' : 'Add new service' ?></h3></div>
    <form method="post" enctype="multipart/form-data" class="form-grid">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="<?= $edit ? 'edit' : 'add' ?>">
      <?php if ($edit): ?><input type="hidden" name="service_id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>

      <label class="span-2">Service name *
        <input name="service_name" required maxlength="150" value="<?= e($edit['service_name'] ?? '') ?>">
      </label>

      <label>Price (₹ / credits) *
        <input type="number" name="base_fee" min="0" step="0.01" required value="<?= e((string)($edit['base_fee'] ?? '0.00')) ?>">
      </label>

      <label>Service Image (JPG, PNG, WEBP · Max 6MB)
        <input type="file" name="service_image" accept=".jpg,.jpeg,.png,.webp,.gif">
      </label>

      <?php if ($edit && !empty($edit['image_path']) && file_exists(__DIR__ . '/' . $edit['image_path'])): ?>
        <div class="span-2" style="display:flex;align-items:center;gap:10px">
          <img src="<?= e($edit['image_path']) ?>" alt="Current service image" class="service-thumb-img">
          <small class="muted">Current uploaded service image (upload a new file above to replace it).</small>
        </div>
      <?php endif; ?>

      <label class="span-2">Description
        <textarea name="description" rows="3"><?= e($edit['description'] ?? '') ?></textarea>
      </label>

      <button class="btn primary"><?= $edit ? 'Save changes' : 'Add service' ?></button>
      <?php if ($edit): ?><a class="btn light" href="services.php">Cancel</a><?php endif; ?>
    </form>
    <p class="hint">Services and fees are shown to Admin &amp; Operators. Customers only see Advertisements &amp; Coupons on Customer Login.</p>
  </section>
  <?php endif; ?>
</div>
<?php require 'includes/footer.php'; ?>

<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_admin();
ensure_jk_schema($pdo);

$pageTitle = 'Manage Customer Schemes';
$userId = (int)$_SESSION['user_id'];

function handle_scheme_image_upload(string $fieldName = 'scheme_image'): ?string {
    if (!isset($_FILES[$fieldName]) || ($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($_FILES[$fieldName]['error'] !== UPLOAD_ERR_OK) {
        flash('error', 'Scheme photo upload failed. Please try again.');
        redirect('schemes.php');
    }
    if ((int)$_FILES[$fieldName]['size'] > 8 * 1024 * 1024) {
        flash('error', 'Scheme photo must be under 8 MB.');
        redirect('schemes.php');
    }
    $ext = strtolower(pathinfo((string)$_FILES[$fieldName]['name'], PATHINFO_EXTENSION));
    $imgInfo = @getimagesize($_FILES[$fieldName]['tmp_name']);
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) || $imgInfo === false) {
        flash('error', 'Invalid image file. Only JPG, PNG, WEBP, or GIF images are allowed.');
        redirect('schemes.php');
    }
    $dir = __DIR__ . '/uploads/schemes';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $fileName = 'scheme_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($_FILES[$fieldName]['tmp_name'], $dir . '/' . $fileName)) {
        flash('error', 'Could not save scheme photo.');
        redirect('schemes.php');
    }
    return 'uploads/schemes/' . $fileName;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add_scheme') {
        $name = trim((string)($_POST['scheme_name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));

        if ($name === '') {
            flash('error', 'Please enter the scheme name.');
            redirect('schemes.php');
        }
        $imgPath = handle_scheme_image_upload('scheme_image');
        $ins = $pdo->prepare("INSERT INTO schemes(scheme_name, description, image_path, is_active, created_by) VALUES(?,?,?,1,?)");
        $ins->execute([$name, $desc !== '' ? $desc : null, $imgPath, $userId]);
        flash('success', 'New Scheme added to Customer Panel!');
        redirect('schemes.php');
    }

    if ($action === 'edit_scheme') {
        $id   = (int)($_POST['scheme_id'] ?? 0);
        $name = trim((string)($_POST['scheme_name'] ?? ''));
        $desc = trim((string)($_POST['description'] ?? ''));

        if ($id <= 0 || $name === '') {
            flash('error', 'Enter a valid scheme name.');
            redirect('schemes.php');
        }
        $imgPath = handle_scheme_image_upload('scheme_image');
        if ($imgPath !== null) {
            $oldSt = $pdo->prepare("SELECT image_path FROM schemes WHERE id=?");
            $oldSt->execute([$id]);
            $oldPath = $oldSt->fetchColumn();
            if ($oldPath && is_file(__DIR__ . '/' . $oldPath)) {
                @unlink(__DIR__ . '/' . $oldPath);
            }
            $pdo->prepare("UPDATE schemes SET scheme_name=?, description=?, image_path=? WHERE id=?")
                ->execute([$name, $desc !== '' ? $desc : null, $imgPath, $id]);
        } else {
            $pdo->prepare("UPDATE schemes SET scheme_name=?, description=? WHERE id=?")
                ->execute([$name, $desc !== '' ? $desc : null, $id]);
        }
        flash('success', 'Scheme updated successfully!');
        redirect('schemes.php');
    }

    if ($action === 'toggle_scheme') {
        $id = (int)($_POST['scheme_id'] ?? 0);
        $pdo->prepare("UPDATE schemes SET is_active = 1 - is_active WHERE id=?")->execute([$id]);
        flash('success', 'Scheme status updated.');
        redirect('schemes.php');
    }

    if ($action === 'delete_scheme') {
        $id = (int)($_POST['scheme_id'] ?? 0);
        $st = $pdo->prepare("SELECT image_path FROM schemes WHERE id=?");
        $st->execute([$id]);
        $img = $st->fetchColumn();
        if ($img && is_file(__DIR__ . '/' . $img)) {
            @unlink(__DIR__ . '/' . $img);
        }
        $pdo->prepare("DELETE FROM schemes WHERE id=?")->execute([$id]);
        flash('success', 'Scheme deleted.');
        redirect('schemes.php');
    }
}

$schemes = $pdo->query("SELECT * FROM schemes ORDER BY id DESC")->fetchAll();
$editId = (int)($_GET['edit'] ?? 0);
$editScheme = null;
if ($editId > 0) {
    foreach ($schemes as $sc) {
        if ((int)$sc['id'] === $editId) {
            $editScheme = $sc;
            break;
        }
    }
}

require 'includes/header.php';
?>

<div class="two-col">
  <!-- ADD / EDIT SCHEME FORM -->
  <section class="panel">
    <div class="panel-heading">
      <div>
        <h3><?= $editScheme ? '✏️ Edit Scheme' : '🏛️ Add New Scheme for Customer Panel' ?></h3>
        <p class="muted">Schemes added here appear in the "Schemes" section when customers sign in.</p>
      </div>
    </div>

    <form method="post" enctype="multipart/form-data" class="form-grid">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="<?= $editScheme ? 'edit_scheme' : 'add_scheme' ?>">
      <?php if ($editScheme): ?>
        <input type="hidden" name="scheme_id" value="<?= (int)$editScheme['id'] ?>">
      <?php endif; ?>

      <label class="span-2">Scheme Name *
        <input type="text" name="scheme_name" required maxlength="150" value="<?= e($editScheme['scheme_name'] ?? '') ?>" placeholder="e.g. Ladki Bahin Yojana / PM Kisan Samman Nidhi">
      </label>

      <label class="span-2">Scheme Photo (JPG, PNG, WEBP, GIF · Max 8MB)
        <input type="file" name="scheme_image" accept=".jpg,.jpeg,.png,.webp,.gif">
      </label>

      <?php if ($editScheme && !empty($editScheme['image_path']) && file_exists(__DIR__ . '/' . $editScheme['image_path'])): ?>
        <div class="span-2" style="display:flex;align-items:center;gap:10px">
          <img src="<?= e($editScheme['image_path']) ?>" alt="Current Scheme Photo" class="admin-ad-thumb">
          <small class="muted">Current scheme photo (upload a new photo above to replace it).</small>
        </div>
      <?php endif; ?>

      <label class="span-2">Scheme Description &amp; Eligibility Details
        <textarea name="description" rows="4" placeholder="Enter scheme benefits, required documents, and eligibility details..."><?= e($editScheme['description'] ?? '') ?></textarea>
      </label>

      <button type="submit" class="btn primary"><?= $editScheme ? 'Save Scheme Changes' : 'Publish Scheme' ?></button>
      <?php if ($editScheme): ?>
        <a href="schemes.php" class="btn light">Cancel</a>
      <?php endif; ?>
    </form>
  </section>

  <!-- LIST OF PUBLISHED SCHEMES -->
  <section class="panel">
    <div class="panel-heading">
      <div>
        <h3>Published Customer Schemes (<?= count($schemes) ?>)</h3>
        <p class="muted">Manage visibility, edit details, or remove schemes.</p>
      </div>
    </div>

    <?php if ($schemes): ?>
      <div class="admin-ads-list">
        <?php foreach ($schemes as $sc): ?>
          <div class="admin-ad-row">
            <?php if (!empty($sc['image_path']) && file_exists(__DIR__ . '/' . $sc['image_path'])): ?>
              <img src="<?= e($sc['image_path']) ?>" alt="<?= e($sc['scheme_name']) ?>" class="admin-ad-thumb">
            <?php else: ?>
              <div class="service-thumb-placeholder" style="width:84px;height:64px">🏛️</div>
            <?php endif; ?>
            <div style="flex:1;min-width:0">
              <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                <strong><?= e($sc['scheme_name']) ?></strong>
                <span class="status <?= (int)$sc['is_active'] === 1 ? 'completed' : 'rejected' ?>">
                  <?= (int)$sc['is_active'] === 1 ? 'Active' : 'Hidden' ?>
                </span>
              </div>
              <?php if (!empty($sc['description'])): ?>
                <small class="subline" style="white-space:normal"><?= e($sc['description']) ?></small>
              <?php endif; ?>
              <div style="display:flex;gap:6px;margin-top:8px;flex-wrap:wrap">
                <a href="schemes.php?edit=<?= (int)$sc['id'] ?>" class="btn small light">Edit</a>
                <form method="post">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="toggle_scheme">
                  <input type="hidden" name="scheme_id" value="<?= (int)$sc['id'] ?>">
                  <button type="submit" class="btn small light"><?= (int)$sc['is_active'] === 1 ? 'Hide' : 'Show' ?></button>
                </form>
                <form method="post" onsubmit="return confirm('Delete this scheme?')">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete_scheme">
                  <input type="hidden" name="scheme_id" value="<?= (int)$sc['id'] ?>">
                  <button type="submit" class="btn small light" style="color:#ef4444">Delete</button>
                </form>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="empty">No schemes added yet. Use the form on the left to add schemes.</p>
    <?php endif; ?>
  </section>
</div>

<?php require 'includes/footer.php'; ?>

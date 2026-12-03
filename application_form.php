<?php
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/includes/functions.php';
require_staff();
ensure_jk_schema($pdo);

$role   = $_SESSION['role'] ?? 'operator';
$userId = (int)$_SESSION['user_id'];

$customers = $pdo->query("SELECT id,full_name,phone FROM customers ORDER BY full_name")->fetchAll();
$services  = $pdo->query("SELECT id,service_name,base_fee FROM services WHERE is_active=1 ORDER BY service_name")->fetchAll();

$uStmt = $pdo->prepare("SELECT wallet_balance FROM users WHERE id=?");
$uStmt->execute([$userId]);
$currentWallet = (float)($uStmt->fetchColumn() ?: 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $customer = (int)($_POST['customer_id'] ?? 0);
    $service  = (int)($_POST['service_id'] ?? 0);
    $fee      = (float)($_POST['fee'] ?? 0);
    $notes    = trim($_POST['notes'] ?? '');

    $validC = $pdo->prepare("SELECT id FROM customers WHERE id=?");
    $validC->execute([$customer]);
    $validS = $pdo->prepare("SELECT id,service_name,base_fee FROM services WHERE id=? AND is_active=1");
    $validS->execute([$service]);
    $svcRow = $validS->fetch();

    if (!$validC->fetch() || !$svcRow || $fee < 0) {
        flash('error', 'Select a valid customer, service and fee.');
        redirect('application_form.php');
    }

    // Re-fetch fresh wallet balance inside request
    $balCheck = $pdo->prepare("SELECT wallet_balance FROM users WHERE id=?");
    $balCheck->execute([$userId]);
    $freshWallet = (float)($balCheck->fetchColumn() ?: 0);

    // Operator MUST have enough credits; credits ALWAYS decrease automatically on submission
    if ($role === 'operator' && $fee > 0 && $freshWallet < $fee) {
        flash('error', 'Insufficient wallet credits (' . number_format($freshWallet, 2) . ' Credits available, ' . number_format($fee, 2) . ' Credits required). Please add credits via QR payment first.');
        redirect('application_form.php');
    }

    // Handle PDF / Document File Upload
    $docPath = null;
    if (isset($_FILES['customer_document']) && ($_FILES['customer_document']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if ($_FILES['customer_document']['error'] !== UPLOAD_ERR_OK) {
            flash('error', 'File upload failed. Please try again.');
            redirect('application_form.php');
        }
        $maxBytes = 10 * 1024 * 1024; // 10 MB
        if ((int)$_FILES['customer_document']['size'] > $maxBytes) {
            flash('error', 'Uploaded file is too large. Maximum allowed size is 10 MB.');
            redirect('application_form.php');
        }
        $origName = (string)$_FILES['customer_document']['name'];
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExt = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];
        if (!in_array($ext, $allowedExt, true)) {
            flash('error', 'Invalid file format. Only PDF, JPG, PNG, DOC, and DOCX files are allowed.');
            redirect('application_form.php');
        }
        $uploadDir = __DIR__ . '/uploads/documents';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }
        $safeFileName = 'app_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $targetAbs = $uploadDir . '/' . $safeFileName;
        if (!move_uploaded_file($_FILES['customer_document']['tmp_name'], $targetAbs)) {
            flash('error', 'Could not save uploaded document.');
            redirect('application_form.php');
        }
        $docPath = 'uploads/documents/' . $safeFileName;
    }

    try {
        $pdo->beginTransaction();

        // Lock operator row & deduct credits atomically if operator
        if ($role === 'operator' && $fee > 0) {
            $lockSt = $pdo->prepare("SELECT wallet_balance FROM users WHERE id=? FOR UPDATE");
            $lockSt->execute([$userId]);
            $lockedBal = (float)($lockSt->fetchColumn() ?: 0);
            if ($lockedBal < $fee) {
                $pdo->rollBack();
                flash('error', 'Insufficient wallet credits (' . number_format($lockedBal, 2) . ' Credits available).');
                redirect('application_form.php');
            }
            $upd = $pdo->prepare("UPDATE users SET wallet_balance = wallet_balance - ? WHERE id=?");
            $upd->execute([$fee, $userId]);
        }

        $code = generate_application_code();
        $stmt = $pdo->prepare("INSERT INTO applications(application_code,customer_id,service_id,fee,status,notes,document_path,created_by) VALUES(?,?,?,?,'submitted',?,?,?)");
        $stmt->execute([$code, $customer, $service, $fee, $notes ?: null, $docPath, $userId]);
        $appId = (int)$pdo->lastInsertId();

        if ($role === 'operator' && $fee > 0) {
            $pdo->prepare("INSERT INTO operator_wallet_transactions(user_id,type,amount,description,reference) VALUES(?,'debit',?,?,?)")
                ->execute([$userId, $fee, 'Application submitted: ' . $svcRow['service_name'] . ' (' . $code . ')', $code]);
            $pdo->prepare("INSERT INTO payments(application_id,amount,method,reference_no,received_by) VALUES(?,?,'wallet',?,?)")
                ->execute([$appId, $fee, 'WALLET-' . $code, $userId]);
        }

        $pdo->commit();
        if ($role === 'operator' && $fee > 0) {
            flash('success', "Application created: {$code}. " . number_format($fee, 2) . " Credits deducted from your wallet.");
        } else {
            flash('success', "Application created: {$code}" . ($docPath ? " (Document attached)" : ""));
        }
        redirect('applications.php');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('error', 'Failed to create application. Please try again.');
        redirect('application_form.php');
    }
}

$pageTitle = 'New application';
require 'includes/header.php';
?>
<section class="panel narrow">
  <div class="panel-heading">
    <div>
      <h3>Create service application</h3>
      <p class="muted">Register a customer request, upload PDF/documents, and generate a tracking ID.</p>
    </div>
    <?php if ($role === 'operator'): ?>
      <span class="wallet-pill">Wallet: <strong><?= number_format($currentWallet, 2) ?> Credits</strong></span>
    <?php endif; ?>
  </div>
  <?php if(!$customers||!$services):?>
    <div class="alert error">Add at least one customer and one service before creating an application.</div>
  <?php endif;?>
  <?php if ($role === 'operator'): ?>
    <div class="alert success" style="margin-bottom:14px">Note: Application submit karne par agreed fee ke barabar Credits (₹1 = 1 Credit) aapke wallet se automatically deduct honge.</div>
  <?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="form-grid">
    <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
    <label class="span-2">Customer *
      <select name="customer_id" required>
        <option value="">Choose customer</option>
        <?php foreach($customers as $c):?>
          <option value="<?=$c['id']?>"><?=e($c['full_name'].' — '.$c['phone'])?></option>
        <?php endforeach;?>
      </select>
    </label>
    <label class="span-2">Service *
      <select name="service_id" id="serviceSelect" required>
        <option value="">Choose service</option>
        <?php foreach($services as $s):?>
          <option value="<?=$s['id']?>" data-fee="<?=$s['base_fee']?>"><?=e($s['service_name'])?> — <?=money($s['base_fee'])?> (<?=number_format((float)$s['base_fee'],2)?> Credits)</option>
        <?php endforeach;?>
      </select>
    </label>
    <label>Agreed fee (₹ / Credits) *
      <input type="number" name="fee" id="feeInput" min="0" step="0.01" required <?= $role === 'operator' ? 'readonly' : '' ?>>
      <?php if ($role === 'operator'): ?>
        <small class="muted" style="font-weight:400">Auto-filled from selected service (₹1 = 1 Credit)</small>
      <?php endif; ?>
    </label>
    <label>Upload Customer PDF / File (Max 10MB)
      <input type="file" name="customer_document" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
      <small class="muted" style="font-weight:400">Supported: PDF, JPG, PNG, DOC, DOCX</small>
    </label>
    <label class="span-2">Notes
      <textarea name="notes" rows="3" placeholder="Optional notes; do not enter passwords, OTPs or full identity numbers."></textarea>
    </label>
    <button class="btn primary" <?=(!$customers||!$services)?'disabled':''?>>Create application</button>
  </form>
</section>
<?php require 'includes/footer.php';?>

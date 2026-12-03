<?php
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/includes/functions.php';
require_staff();
ensure_jk_schema($pdo);
$pageTitle = 'Applications';
$role   = $_SESSION['role'] ?? 'operator';
$userId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id     = (int)($_POST['id'] ?? 0);

    // 1. ONLY ADMIN can update application status & add rejection remark
    if ($action === 'status') {
        require_admin();
        $status = $_POST['status'] ?? '';
        $remark = trim((string)($_POST['rejection_remark'] ?? ''));
        $allowed = ['submitted','in_progress','completed','rejected'];

        if (!in_array($status, $allowed, true)) {
            flash('error', 'Invalid status.');
        } elseif ($status === 'rejected' && $remark === '') {
            flash('error', 'Please enter a rejection remark so the operator knows why the application was rejected.');
        } else {
            $finalRemark = ($status === 'rejected') ? $remark : null;
            $s = $pdo->prepare("UPDATE applications SET status=?, rejection_remark=? WHERE id=?");
            $s->execute([$status, $finalRemark, $id]);
            flash('success', $status === 'rejected' ? 'Application rejected and remark sent to operator.' : 'Application status updated.');
        }
        redirect('applications.php');
    }

    // 2. ONLY ADMIN can upload & send Receipt or Certificate to Operator (Operator CANNOT send to Admin)
    if ($action === 'upload_receipt' || $action === 'upload_certificate') {
        require_admin();
        $isReceipt = ($action === 'upload_receipt');
        $fieldName = $isReceipt ? 'receipt_file' : 'certificate_file';
        $subFolder = $isReceipt ? 'uploads/receipts' : 'uploads/certificates';
        $dbCol     = $isReceipt ? 'receipt_path' : 'certificate_path';
        $label     = $isReceipt ? 'Receipt' : 'Certificate';

        if (!isset($_FILES[$fieldName]) || ($_FILES[$fieldName]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            flash('error', "Please choose a valid {$label} file (PDF, JPG, PNG, DOC, DOCX).");
        } else {
            $ext = strtolower(pathinfo((string)$_FILES[$fieldName]['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'], true) || (int)$_FILES[$fieldName]['size'] > 12 * 1024 * 1024) {
                flash('error', 'Allowed formats: PDF, JPG, PNG, DOC, DOCX (Max 12MB).');
            } else {
                $targetDir = __DIR__ . '/' . $subFolder;
                if (!is_dir($targetDir)) mkdir($targetDir, 0775, true);
                $prefix   = $isReceipt ? 'rcpt_' : 'cert_';
                $safeName = $prefix . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                if (move_uploaded_file($_FILES[$fieldName]['tmp_name'], $targetDir . '/' . $safeName)) {
                    $relPath = $subFolder . '/' . $safeName;
                    $pdo->prepare("UPDATE applications SET {$dbCol}=? WHERE id=?")->execute([$relPath, $id]);
                    flash('success', "{$label} sent to operator successfully.");
                } else {
                    flash('error', "Could not save {$label} file.");
                }
            }
        }
        redirect('applications.php');
    }
}

$q = trim($_GET['q'] ?? '');
if ($role === 'admin') {
    $stmt = $pdo->prepare("SELECT a.*,c.full_name,c.phone,s.service_name,u.name AS operator_name FROM applications a JOIN customers c ON c.id=a.customer_id JOIN services s ON s.id=a.service_id LEFT JOIN users u ON u.id=a.created_by WHERE a.application_code LIKE ? OR c.full_name LIKE ? OR u.name LIKE ? ORDER BY a.id DESC LIMIT 150");
    $stmt->execute(["%$q%", "%$q%", "%$q%"]);
} else {
    $stmt = $pdo->prepare("SELECT a.*,c.full_name,c.phone,s.service_name FROM applications a JOIN customers c ON c.id=a.customer_id JOIN services s ON s.id=a.service_id WHERE a.created_by=? AND (a.application_code LIKE ? OR c.full_name LIKE ?) ORDER BY a.id DESC LIMIT 150");
    $stmt->execute([$userId, "%$q%", "%$q%"]);
}
$rows = $stmt->fetchAll();

require 'includes/header.php';
?>
<div class="page-actions">
  <form class="search-form">
    <input name="q" value="<?=e($q)?>" placeholder="<?= $role === 'admin' ? 'Search ID, customer or operator' : 'Search application ID or customer' ?>">
    <button class="btn light">Search</button>
  </form>
  <a class="btn primary" href="application_form.php">＋ New application</a>
</div>

<section class="panel">
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>Tracking ID</th>
          <th>Customer Details</th>
          <th>Service &amp; Fee</th>
          <th>Customer Docs</th>
          <th>1. Receipt &amp; 2. Certificate</th>
          <th>Status / Remark</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach($rows as $r):?>
        <tr>
          <td>
            <strong><?=e($r['application_code'])?></strong>
            <small class="subline"><?=e(date('d M Y, h:i A',strtotime($r['created_at'])))?></small>
            <?php if ($role === 'admin' && !empty($r['operator_name'])): ?>
              <small class="subline">By: <?=e($r['operator_name'])?></small>
            <?php endif; ?>
          </td>

          <td>
            <strong><?=e($r['full_name'])?></strong>
            <small class="subline">📞 <?=e($r['phone'])?></small>
            <?php if (!empty($r['notes'])): ?>
              <small class="subline" style="white-space:normal;max-width:190px">Note: <?=e($r['notes'])?></small>
            <?php endif; ?>
          </td>

          <td>
            <strong><?=e($r['service_name'])?></strong>
            <small class="subline"><?=money($r['fee'])?> (<?=number_format((float)$r['fee'],2)?> Credits)</small>
          </td>

          <td>
            <?php if(!empty($r['document_path'])): ?>
              <a class="btn small light" href="<?=e($r['document_path'])?>" target="_blank">📄 View Documents</a>
            <?php else: ?>
              <span class="status">No Documents</span>
            <?php endif; ?>
          </td>

          <!-- 1. RECEIPT & 2. CERTIFICATE COLUMN -->
          <td>
            <div class="doc-action-stack">
              <!-- 1. Receipt -->
              <div class="doc-slot">
                <span class="slot-tag">1. Receipt:</span>
                <?php if (!empty($r['receipt_path'])): ?>
                  <a class="btn small primary" href="<?=e($r['receipt_path'])?>" target="_blank">🧾 View Receipt</a>
                <?php elseif ($role !== 'admin'): ?>
                  <span class="muted" style="font-size:11px">Pending from Admin</span>
                <?php endif; ?>

                <?php if ($role === 'admin'): ?>
                  <form method="post" enctype="multipart/form-data" class="mini-upload-form">
                    <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
                    <input type="hidden" name="action" value="upload_receipt">
                    <input type="hidden" name="id" value="<?=$r['id']?>">
                    <input type="file" name="receipt_file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required class="mini-file-input">
                    <button class="btn small light" type="submit"><?= !empty($r['receipt_path']) ? 'Replace' : 'Send Receipt' ?></button>
                  </form>
                <?php endif; ?>
              </div>

              <!-- 2. Certificate -->
              <div class="doc-slot">
                <span class="slot-tag">2. Certificate:</span>
                <?php if (!empty($r['certificate_path'])): ?>
                  <a class="btn small primary" href="<?=e($r['certificate_path'])?>" target="_blank">🎓 View Certificate</a>
                <?php elseif ($role !== 'admin'): ?>
                  <span class="muted" style="font-size:11px">Pending from Admin</span>
                <?php endif; ?>

                <?php if ($role === 'admin'): ?>
                  <form method="post" enctype="multipart/form-data" class="mini-upload-form">
                    <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
                    <input type="hidden" name="action" value="upload_certificate">
                    <input type="hidden" name="id" value="<?=$r['id']?>">
                    <input type="file" name="certificate_file" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required class="mini-file-input">
                    <button class="btn small light" type="submit"><?= !empty($r['certificate_path']) ? 'Replace' : 'Send Certificate' ?></button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          </td>

          <!-- STATUS & REJECTION REMARK COLUMN -->
          <td>
            <?php if ($role === 'admin'): ?>
              <form method="post" class="admin-status-form">
                <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
                <input type="hidden" name="action" value="status">
                <input type="hidden" name="id" value="<?=$r['id']?>">
                <div class="inline-form">
                  <select name="status" class="status-select-box" onchange="toggleRemarkInput(this)">
                    <?php foreach(['submitted','in_progress','completed','rejected'] as $st):?>
                      <option value="<?=$st?>" <?=$r['status']===$st?'selected':''?>><?=e(ucwords(str_replace('_',' ',$st)))?></option>
                    <?php endforeach;?>
                  </select>
                  <button class="btn small primary" type="submit">Save</button>
                </div>
                <input
                  type="text"
                  name="rejection_remark"
                  value="<?=e($r['rejection_remark'] ?? '')?>"
                  placeholder="Enter rejection reason (required if rejected)"
                  class="remark-input-box"
                  style="margin-top:6px;display:<?= $r['status'] === 'rejected' ? 'block' : 'none' ?>;"
                  <?= $r['status'] === 'rejected' ? 'required' : '' ?>
                >
              </form>
            <?php else: ?>
              <!-- OPERATOR: Read-only Status + Rejection Remark if rejected -->
              <span class="status <?=e($r['status'])?>"><?=e(ucwords(str_replace('_',' ',$r['status'])))?></span>
              <?php if ($r['status'] === 'rejected' && !empty($r['rejection_remark'])): ?>
                <div class="rejection-remark-box">
                  <strong>Rejection Reason:</strong>
                  <span><?=e($r['rejection_remark'])?></span>
                </div>
              <?php endif; ?>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach;?>
      <?php if(!$rows):?>
        <tr><td colspan="6" class="empty">No applications found.</td></tr>
      <?php endif;?>
      </tbody>
    </table>
  </div>
</section>
<?php require 'includes/footer.php';?>

<?php
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/includes/functions.php';
require_admin();
ensure_jk_schema($pdo);
$pageTitle = 'Staff, Operator Approvals & Credits';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'create_staff';

    if ($action === 'approve_operator') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $decision = $_POST['decision'] ?? 'approve';
        if ($uid > 0 && $uid !== (int)$_SESSION['user_id']) {
            if ($decision === 'approve') {
                $pdo->prepare("UPDATE users SET approval_status='approved', is_active=1 WHERE id=? AND role='operator'")->execute([$uid]);
                flash('success', 'Operator ID approved and activated! Operator can now sign in.');
            } elseif ($decision === 'reject') {
                $pdo->prepare("UPDATE users SET approval_status='rejected', is_active=0 WHERE id=? AND role='operator'")->execute([$uid]);
                flash('success', 'Operator ID request rejected and access blocked.');
            } elseif ($decision === 'deactivate') {
                $pdo->prepare("UPDATE users SET is_active=0 WHERE id=? AND role='operator'")->execute([$uid]);
                flash('success', 'Operator ID access suspended.');
            }
        }
        redirect('staff.php');
    } elseif ($action === 'add_credits') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $amt = (float)($_POST['credits_amount'] ?? 0);
        $note = trim((string)($_POST['note'] ?? 'Admin credit top-up'));
        if ($uid <= 0 || $amt <= 0) {
            flash('error', 'Enter a valid credit amount (₹1 = 1 Credit).');
        } else {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE users SET wallet_balance = wallet_balance + ? WHERE id=?")->execute([$amt, $uid]);
            $pdo->prepare("INSERT INTO operator_wallet_transactions(user_id,type,amount,description,reference) VALUES(?,'credit',?,?,?)")
                ->execute([$uid, $amt, $note . ' (₹' . number_format($amt, 2) . ' = ' . number_format($amt, 2) . ' Credits)', 'STAFF-TOPUP-' . date('YmdHis')]);
            $pdo->commit();
            flash('success', number_format($amt, 2) . ' Credits added to operator wallet.');
        }
        redirect('staff.php');
    } elseif ($action === 'remove_credits') {
        $uid = (int)($_POST['user_id'] ?? 0);
        $amt = (float)($_POST['credits_amount'] ?? 0);
        $note = trim((string)($_POST['note'] ?? 'Admin credit removal / adjustment'));
        if ($uid <= 0 || $amt <= 0) {
            flash('error', 'Enter a valid credit amount to remove.');
        } else {
            $pdo->beginTransaction();
            $stBal = $pdo->prepare("SELECT wallet_balance FROM users WHERE id=? FOR UPDATE");
            $stBal->execute([$uid]);
            $currBal = (float)($stBal->fetchColumn() ?: 0);
            if ($currBal < $amt) {
                $pdo->rollBack();
                flash('error', 'Cannot remove ' . number_format($amt, 2) . ' Credits. Operator currently has only ' . number_format($currBal, 2) . ' Credits.');
            } else {
                $pdo->prepare("UPDATE users SET wallet_balance = wallet_balance - ? WHERE id=?")->execute([$amt, $uid]);
                $pdo->prepare("INSERT INTO operator_wallet_transactions(user_id,type,amount,description,reference) VALUES(?,'debit',?,?,?)")
                    ->execute([$uid, $amt, $note . ' (-' . number_format($amt, 2) . ' Credits)', 'STAFF-REMOVE-' . date('YmdHis')]);
                $pdo->commit();
                flash('success', number_format($amt, 2) . ' Credits removed from operator wallet.');
            }
        }
        redirect('staff.php');
    } else {
        $name     = trim($_POST['name'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $rawPhone = trim($_POST['phone'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $role     = $_POST['role'] ?? 'operator';
        $validMobile = normalize_valid_mobile($rawPhone);

        if ($name === '') {
            flash('error', 'Invalid name. Enter full name.');
        } elseif (!is_valid_email_format($email)) {
            flash('error', 'Invalid email format. Enter a valid email address.');
        } elseif ($validMobile === null) {
            flash('error', 'Invalid mobile number format. Enter a valid 10-digit Indian mobile number (required for mobile OTP).');
        } elseif (strlen($password) < 8 || !in_array($role, ['admin','operator'], true)) {
            flash('error', 'Invalid password (minimum 8 characters required).');
        } else {
            try {
                $s = $pdo->prepare("INSERT INTO users(name,email,phone,password_hash,role,wallet_balance,is_active,approval_status) VALUES(?,?,?,?,?,0.00,1,'approved')");
                $s->execute([$name, $email, $validMobile, password_hash($password, PASSWORD_DEFAULT), $role]);
                flash('success', ucfirst($role) . ' account created & approved.');
            } catch (PDOException $e) {
                flash('error', 'Could not create account. Email or mobile already exists.');
            }
        }
        redirect('staff.php');
    }
}

$rows = $pdo->query("SELECT id,name,email,phone,role,wallet_balance,is_active,approval_status,last_login,created_at FROM users ORDER BY FIELD(approval_status,'pending','approved','rejected'), id DESC")->fetchAll();
require 'includes/header.php';
?>
<div class="two-col">
  <section class="panel">
    <div class="panel-heading">
      <div>
        <h3>Create approved staff / operator</h3>
        <p class="muted">Accounts created directly by Admin are pre-approved.</p>
      </div>
    </div>
    <form method="post" class="form-grid" data-validate-contact="1">
      <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
      <input type="hidden" name="action" value="create_staff">
      <label class="span-2">Full name *<input name="name" required></label>
      <label>Email *<input type="email" name="email" required></label>
      <label>Mobile number (10-digit) *<input type="tel" name="phone" required maxlength="13" inputmode="numeric" placeholder="e.g. 9876543210"></label>
      <label>Password (min 8 chars) *<input type="password" name="password" minlength="8" required></label>
      <label>Role<select name="role"><option value="operator">Operator</option><option value="admin">Admin</option></select></label>
      <button class="btn primary">Create &amp; Approve</button>
    </form>
  </section>

  <section class="panel">
    <div class="panel-heading">
      <div>
        <h3>Operator ID Approvals &amp; Wallet Credits</h3>
        <p class="muted">Approve/reject Operator IDs · Add or Remove credits (₹1 = 1 Credit)</p>
      </div>
    </div>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Operator / Staff</th>
            <th>Approval &amp; Access</th>
            <th>ID Approval Action</th>
            <th>Wallet (Add / Remove Credits)</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach($rows as $r):?>
          <tr>
            <td>
              <strong><?=e($r['name'])?></strong>
              <small class="subline"><?=e($r['email'])?><?= !empty($r['phone']) ? ' · 📞 '.e($r['phone']) : '' ?></small>
              <small class="subline">Role: <?=e(ucfirst($r['role']))?></small>
            </td>
            <td>
              <?php
                $appr = $r['approval_status'] ?? 'approved';
                $badgeCls = ($appr === 'approved' && (int)$r['is_active'] === 1) ? 'completed' : ($appr === 'pending' ? 'submitted' : 'rejected');
                $badgeTxt = ($appr === 'approved' && (int)$r['is_active'] === 1) ? 'Approved & Active' : ($appr === 'pending' ? 'Pending Approval' : ($appr === 'rejected' ? 'Rejected' : 'Suspended'));
              ?>
              <span class="status <?=$badgeCls?>"><?=$badgeTxt?></span>
            </td>
            <td>
              <?php if ($r['role'] === 'operator'): ?>
                <form method="post" class="inline-form">
                  <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
                  <input type="hidden" name="action" value="approve_operator">
                  <input type="hidden" name="user_id" value="<?=$r['id']?>">
                  <?php if ($appr !== 'approved' || (int)$r['is_active'] !== 1): ?>
                    <button type="submit" name="decision" value="approve" class="btn small primary">✓ Approve</button>
                  <?php endif; ?>
                  <?php if ($appr === 'pending'): ?>
                    <button type="submit" name="decision" value="reject" class="btn small light">✕ Reject</button>
                  <?php elseif ((int)$r['is_active'] === 1): ?>
                    <button type="submit" name="decision" value="deactivate" class="btn small light">Block Access</button>
                  <?php endif; ?>
                </form>
              <?php else: ?>
                <small class="muted">Admin Account</small>
              <?php endif; ?>
            </td>
            <td>
              <?php if ($r['role'] === 'operator'): ?>
                <div style="margin-bottom:5px"><strong><?=number_format((float)$r['wallet_balance'], 2)?> Credits</strong></div>
                <form method="post" class="inline-form" style="flex-wrap:wrap">
                  <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
                  <input type="hidden" name="user_id" value="<?=$r['id']?>">
                  <input type="number" name="credits_amount" min="1" step="1" placeholder="Credits" required style="max-width:90px;padding:6px 8px">
                  <button type="submit" name="action" value="add_credits" class="btn small primary">+ Add</button>
                  <button type="submit" name="action" value="remove_credits" class="btn small danger">- Remove</button>
                </form>
              <?php else: ?>
                <small class="muted">—</small>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach;?>
        </tbody>
      </table>
    </div>
  </section>
</div>
<?php require 'includes/footer.php';?>

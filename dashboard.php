<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_staff();
ensure_jk_schema($pdo);
$pageTitle = 'Dashboard';
$role   = $_SESSION['role'] ?? 'operator';
$userId = (int)$_SESSION['user_id'];

if ($role === 'admin') {
    $customers    = (int)$pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn();
    $applications = (int)$pdo->query("SELECT COUNT(*) FROM applications")->fetchColumn();
    $pending      = (int)$pdo->query("SELECT COUNT(*) FROM applications WHERE status IN ('submitted','in_progress')")->fetchColumn();
    $todayIncome  = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE DATE(paid_at)=CURDATE()")->fetchColumn();
    $recent       = $pdo->query("SELECT a.application_code, a.status, a.rejection_remark, a.created_at, c.full_name, s.service_name FROM applications a JOIN customers c ON c.id=a.customer_id JOIN services s ON s.id=a.service_id ORDER BY a.id DESC LIMIT 7")->fetchAll();
} else {
    $customers    = (int)$pdo->query("SELECT COUNT(*) FROM customers")->fetchColumn();
    $stApp = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE created_by=?");
    $stApp->execute([$userId]);
    $applications = (int)$stApp->fetchColumn();

    $stPen = $pdo->prepare("SELECT COUNT(*) FROM applications WHERE created_by=? AND status IN ('submitted','in_progress')");
    $stPen->execute([$userId]);
    $pending = (int)$stPen->fetchColumn();

    $stBal = $pdo->prepare("SELECT wallet_balance FROM users WHERE id=?");
    $stBal->execute([$userId]);
    $walletCredits = (float)($stBal->fetchColumn() ?: 0);

    $stRec = $pdo->prepare("SELECT a.application_code, a.status, a.rejection_remark, a.created_at, c.full_name, s.service_name FROM applications a JOIN customers c ON c.id=a.customer_id JOIN services s ON s.id=a.service_id WHERE a.created_by=? ORDER BY a.id DESC LIMIT 7");
    $stRec->execute([$userId]);
    $recent = $stRec->fetchAll();
}
require 'includes/header.php';
?>
<div class="welcome-row">
  <div>
    <h2>Good day, <?= e($_SESSION['name']) ?> 👋</h2>
    <p class="muted">Here is what's happening at JK Solutions today.</p>
  </div>
  <a class="btn primary" href="application_form.php">＋ New application</a>
</div>

<?php
if ($role === 'admin') {
    $pendingOps = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='operator' AND approval_status='pending'")->fetchColumn();
    if ($pendingOps > 0) {
        echo '<div class="alert error" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px"><span>⚠️ <strong>' . $pendingOps . ' Operator ID request(s)</strong> waiting for your approval. Nobody can access an Operator ID until approved.</span><a href="staff.php" class="btn small primary">Review &amp; Approve →</a></div>';
    }
}
?>
<div class="stats-grid">
  <article class="stat-card"><span class="stat-icon violet">♙</span><span class="stat-label">Total customers</span><strong><?= number_format($customers) ?></strong><small>Registered customers</small></article>
  <article class="stat-card"><span class="stat-icon blue">▣</span><span class="stat-label"><?= $role === 'admin' ? 'All applications' : 'My applications' ?></span><strong><?= number_format($applications) ?></strong><small>Submitted service requests</small></article>
  <article class="stat-card"><span class="stat-icon amber">◷</span><span class="stat-label">Pending work</span><strong><?= number_format($pending) ?></strong><small>Submitted or in progress</small></article>
  <?php if ($role === 'admin'): ?>
  <article class="stat-card"><span class="stat-icon green">₹</span><span class="stat-label">Today's collection</span><strong><?= money($todayIncome) ?></strong><small>Payments received today</small></article>
  <?php else: ?>
  <article class="stat-card"><span class="stat-icon green">💳</span><span class="stat-label">Available Wallet</span><strong><?= number_format($walletCredits, 2) ?> Credits</strong><small>1 Rupee = 1 Credit</small></article>
  <?php endif; ?>
</div>

<div class="panel">
  <div class="panel-heading">
    <div><h3>Recent applications</h3><p class="muted">Latest customer service requests</p></div>
    <a href="applications.php" class="text-link">View all →</a>
  </div>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Application ID</th><th>Customer</th><th>Service</th><th>Date</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($recent as $r): ?>
        <tr>
          <td><strong><?= e($r['application_code']) ?></strong></td>
          <td><?= e($r['full_name']) ?></td>
          <td><?= e($r['service_name']) ?></td>
          <td><?= e(date('d M Y',strtotime($r['created_at']))) ?></td>
          <td>
            <span class="status <?= e($r['status']) ?>"><?= e(ucwords(str_replace('_',' ',$r['status']))) ?></span>
            <?php if ($r['status'] === 'rejected' && !empty($r['rejection_remark'])): ?>
              <small class="subline" style="color:#ef4444;white-space:normal;max-width:220px">Reason: <?= e($r['rejection_remark']) ?></small>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$recent): ?>
        <tr><td colspan="5" class="empty">No applications yet. Create your first application.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php require 'includes/footer.php'; ?>

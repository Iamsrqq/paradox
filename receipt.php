<?php
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/includes/functions.php';
require_staff();
$id=(int)($_GET['id']??0);
$stmt=$pdo->prepare("SELECT p.*,a.application_code,a.fee,c.full_name,c.phone,s.service_name,u.name AS receiver FROM payments p JOIN applications a ON a.id=p.application_id JOIN customers c ON c.id=a.customer_id JOIN services s ON s.id=a.service_id JOIN users u ON u.id=p.received_by WHERE p.id=?");
$stmt->execute([$id]);$p=$stmt->fetch();
if(!$p){http_response_code(404);exit('Receipt not found.');}
$pageTitle='Payment receipt';
require 'includes/header.php';
?>
<section class="panel narrow receipt">
  <div class="receipt-head"><?= jk_logo_svg(44) ?><div><h2>JK Solutions</h2><p class="muted">Digital Seva Kendra · Payment acknowledgement</p></div></div>
  <div class="receipt-number"><span>RECEIPT</span><strong>#<?=str_pad((string)$p['id'],6,'0',STR_PAD_LEFT)?></strong></div>
  <div class="receipt-grid">
    <div><small>Customer</small><strong><?=e($p['full_name'])?></strong></div>
    <div><small>Phone</small><strong><?=e($p['phone'])?></strong></div>
    <div><small>Application ID</small><strong><?=e($p['application_code'])?></strong></div>
    <div><small>Service</small><strong><?=e($p['service_name'])?></strong></div>
    <div><small>Payment date</small><strong><?=e(date('d M Y, h:i A',strtotime($p['paid_at'])))?></strong></div>
    <div><small>Payment method</small><strong><?=e(strtoupper(str_replace('_',' ',$p['method'])))?></strong></div>
    <div><small>Reference</small><strong><?=e($p['reference_no']?:'—')?></strong></div>
    <div><small>Received by</small><strong><?=e($p['receiver'])?></strong></div>
  </div>
  <div class="receipt-total"><span>Amount received</span><strong><?=money($p['amount'])?></strong></div>
  <p class="muted receipt-note">This receipt acknowledges the payment recorded by JK Solutions. It is not a government-issued receipt.</p>
  <button class="btn primary" onclick="window.print()">Print receipt</button>
  <a class="btn light" href="payments.php">Back to payments</a>
</section>
<?php require 'includes/footer.php'; ?>

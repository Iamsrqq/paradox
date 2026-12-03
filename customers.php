<?php
require_once __DIR__.'/config/database.php';
require_once __DIR__.'/includes/functions.php';
require_staff();
$pageTitle = 'Customers';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name     = trim($_POST['full_name'] ?? '');
    $rawPhone = trim($_POST['phone'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $address  = trim($_POST['address'] ?? '');

    $validMobile = normalize_valid_mobile($rawPhone);

    if ($name === '') {
        flash('error', 'Invalid customer name. Please enter full name.');
    } elseif ($validMobile === null) {
        flash('error', 'Invalid mobile number format. Enter a valid 10-digit Indian mobile number (starting with 6-9).');
    } elseif ($email !== '' && !is_valid_email_format($email)) {
        flash('error', 'Invalid email format. Please enter a valid email address (e.g. customer@gmail.com).');
    } else {
        $stmt = $pdo->prepare("INSERT INTO customers(full_name,phone,email,address,created_by) VALUES(?,?,?,?,?)");
        $stmt->execute([$name, $validMobile, $email !== '' ? $email : null, $address !== '' ? $address : null, $_SESSION['user_id']]);
        flash('success', 'Customer added successfully.');
    }
    redirect('customers.php');
}

$q = trim($_GET['q'] ?? '');
$stmt = $pdo->prepare("SELECT * FROM customers WHERE full_name LIKE ? OR phone LIKE ? ORDER BY id DESC LIMIT 100");
$stmt->execute(["%$q%", "%$q%"]);
$rows = $stmt->fetchAll();
require 'includes/header.php';
?>
<div class="page-actions">
  <form class="search-form" method="get">
    <input name="q" value="<?=e($q)?>" placeholder="Search name or mobile">
    <button class="btn light">Search</button>
  </form>
</div>
<div class="two-col">
  <section class="panel">
    <div class="panel-heading"><h3>Add customer</h3></div>
    <form method="post" class="form-grid" data-validate-contact="1">
      <input type="hidden" name="csrf_token" value="<?=e(csrf_token())?>">
      <label>Full name *<input name="full_name" required maxlength="120"></label>
      <label>Mobile number (10-digit) *<input type="tel" name="phone" required maxlength="13" inputmode="numeric" placeholder="e.g. 9876543210"></label>
      <label>Email<input type="email" name="email" maxlength="150" placeholder="e.g. customer@gmail.com"></label>
      <label class="span-2">Address<textarea name="address" rows="3"></textarea></label>
      <button class="btn primary">Save customer</button>
    </form>
  </section>
  <section class="panel">
    <div class="panel-heading"><div><h3>Customer directory</h3><p class="muted"><?=count($rows)?> result(s), latest 100</p></div></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Name</th><th>Mobile</th><th>Joined</th></tr></thead>
        <tbody>
        <?php foreach($rows as $r):?>
          <tr>
            <td><strong><?=e($r['full_name'])?></strong><small class="subline"><?=e($r['email']??'')?></small></td>
            <td><?=e($r['phone'])?></td>
            <td><?=e(date('d M Y',strtotime($r['created_at'])))?></td>
          </tr>
        <?php endforeach;?>
        <?php if(!$rows):?>
          <tr><td colspan="3" class="empty">No customers found.</td></tr>
        <?php endif;?>
        </tbody>
      </table>
    </div>
  </section>
</div>
<?php require 'includes/footer.php'; ?>

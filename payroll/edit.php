<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_auth('admin', 'hr');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM salaries WHERE id=?');
$stmt->execute([$id]);
$row = $stmt->fetch();
if (!$row) { http_response_code(404); exit('Salary record not found.'); }

$employees = $pdo->query("SELECT id, employee_code, first_name, last_name, basic_salary FROM employees WHERE employment_status='Active' OR id=" . (int)$row['employee_id'] . " ORDER BY last_name, first_name")->fetchAll();

$errors = [];
$f = array_merge($row, $_POST);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $eid=(int)$f['employee_id']; $m=(int)$f['pay_month']; $y=(int)$f['pay_year'];
    $basic=(float)$f['basic_salary']; $allow=(float)$f['allowances']; $ded=(float)$f['deductions'];
    if (!$eid || $m<1 || $m>12 || $y<2000 || $basic<0 || $allow<0 || $ded<0) $errors[]='Check the salary details.';
    elseif ($ded > $basic+$allow) $errors[]='Deductions cannot exceed gross salary.';
    else {
        $gross=$basic+$allow; $net=$gross-$ded;
        $ref = trim($f['payment_reference']) ?: ('SAL-'.str_pad((string)$eid,4,'0',STR_PAD_LEFT).'-'.$y.str_pad((string)$m,2,'0',STR_PAD_LEFT));
        $status = in_array($f['payment_status'] ?? 'Pending', ['Pending','Paid','Cancelled'], true) ? $f['payment_status'] : 'Pending';
        $payDate = $status==='Paid' ? ($f['payment_date'] ?: ($row['payment_date'] ?: date('Y-m-d'))) : null;
        try {
            $pdo->prepare('UPDATE salaries SET employee_id=?,pay_month=?,pay_year=?,basic_salary=?,allowances=?,deductions=?,gross_salary=?,net_salary=?,payment_status=?,payment_date=?,payment_reference=?,notes=? WHERE id=?')
                ->execute([$eid,$m,$y,$basic,$allow,$ded,$gross,$net,$status,$payDate,$ref,trim($f['notes']) ?: null,$id]);
            log_activity('update','salary',$id,"Salary #$id updated");
            flash('success','Salary record updated.');
            header('Location: index.php?year='.$y.'&month='.$m); exit;
        } catch (PDOException $ex) { $errors[]='Another record already exists for this employee and period.'; }
    }
}

$pageTitle = 'Edit salary record';
$activeNav = 'payroll';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h2>Edit salary record</h2><p>Record #<?= $id ?> · <?= e(date('M Y', mktime(0,0,0,$row['pay_month'],1,$row['pay_year']))) ?></p></div></div>
<div class="card card-pad" style="max-width:760px">
  <?php foreach ($errors as $m): ?><div class="alert alert-danger"><?= e($m) ?></div><?php endforeach; ?>
  <form method="post">
    <input type="hidden" name="id" value="<?= $id ?>">
    <div class="form-row">
      <div class="field"><label class="f_label">Employee <span class="req">*</span></label>
        <select class="form-select" name="employee_id" required>
          <?php foreach ($employees as $e): ?>
            <option value="<?= $e['id'] ?>" <?= (int)$f['employee_id']===(int)$e['id']?'selected':'' ?>><?= e(emp_name($e)) ?> (<?= e($e['employee_code']) ?>)</option>
          <?php endforeach; ?>
        </select></div>
      <div class="field"><label class="f_label">Pay period <span class="req">*</span></label>
        <div style="display:flex;gap:8px">
          <select class="form-select" name="pay_month" style="flex:1">
            <?php for($m=1;$m<=12;$m++): ?><option value="<?= $m ?>" <?= (int)$f['pay_month']===$m?'selected':'' ?>><?= date('F',mktime(0,0,0,$m,1)) ?></option><?php endfor; ?>
          </select>
          <input class="form-control" type="number" name="pay_year" min="2000" max="2100" value="<?= (int)$f['pay_year'] ?>" style="width:110px" required>
        </div></div>
    </div>
    <div class="form-row-3">
      <div class="field"><label class="f_label">Basic salary (RWF)</label>
        <input class="form-control" type="number" name="basic_salary" min="0" step="1000" value="<?= e($f['basic_salary']) ?>" required></div>
      <div class="field"><label class="f_label">Allowances (RWF)</label>
        <input class="form-control" type="number" name="allowances" min="0" step="1000" value="<?= e($f['allowances']) ?>"></div>
      <div class="field"><label class="f_label">Deductions (RWF)</label>
        <input class="form-control" type="number" name="deductions" min="0" step="1000" value="<?= e($f['deductions']) ?>"></div>
    </div>
    <div class="card card-pad" style="background:#f7f9fc;margin-bottom:14px">
      <div style="display:flex;justify-content:space-between;font-size:13px;padding:3px 0"><span>Gross salary</span><strong><?= rwf((float)$f['basic_salary'] + (float)$f['allowances']) ?></strong></div>
      <div style="display:flex;justify-content:space-between;font-size:13px;padding:3px 0"><span>Net salary</span><strong style="color:var(--brand)"><?= rwf(max(0,(float)$f['basic_salary']+(float)$f['allowances']-(float)$f['deductions'])) ?></strong></div>
    </div>
    <div class="form-row-3">
      <div class="field"><label class="f_label">Payment status</label>
        <select class="form-select" name="payment_status">
          <?php foreach (['Pending','Paid','Cancelled'] as $s): ?><option <?= ($f['payment_status'] ?? 'Pending')===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label class="f_label">Payment date</label>
        <input class="form-control" type="date" name="payment_date" value="<?= e($f['payment_date']) ?>"></div>
      <div class="field"><label class="f_label">Payment reference</label>
        <input class="form-control" name="payment_reference" value="<?= e($f['payment_reference']) ?>"></div>
    </div>
    <div class="field"><label class="f_label">Notes</label>
      <input class="form-control" name="notes" value="<?= e($f['notes']) ?>"></div>
    <div class="actions">
      <button class="btn btn-primary">Update record</button>
      <a class="btn btn-outline" href="slip.php?id=<?= $id ?>">View slip</a>
      <a class="btn btn-outline" href="index.php">Cancel</a>
    </div>
  </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

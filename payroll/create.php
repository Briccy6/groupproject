<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_auth('admin', 'hr');

$scope = scoped_employee_id();
$empSql = "SELECT id, employee_code, first_name, last_name, basic_salary FROM employees";
$empSql .= $scope !== null ? " WHERE user_id=" . (int)current_user()['id'] : " WHERE employment_status='Active'";
$employees = $pdo->query($empSql . ' ORDER BY last_name, first_name')->fetchAll();

$errors = [];
$f = array_merge([
    'employee_id' => $_GET['employee'] ?? '', 'pay_month' => date('n'), 'pay_year' => date('Y'),
    'basic_salary' => '', 'allowances' => 0, 'deductions' => 0,
    'payment_status' => 'Pending', 'payment_date' => '', 'payment_reference' => '', 'notes' => '',
], $_POST);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $eid = (int)$f['employee_id']; $m = (int)$f['pay_month']; $y = (int)$f['pay_year'];
    $basic = (float)$f['basic_salary']; $allow = (float)$f['allowances']; $ded = (float)$f['deductions'];
    if (!$eid || $m < 1 || $m > 12 || $y < 2000 || $basic < 0 || $allow < 0 || $ded < 0) {
        $errors[] = 'Check the employee, pay period and amounts.';
    } elseif ($ded > $basic + $allow) {
        $errors[] = 'Deductions cannot exceed gross salary.';
    } else {
        $gross = $basic + $allow; $net = $gross - $ded;
        $ref = trim($f['payment_reference']) ?: ('SAL-' . str_pad((string)$eid,4,'0',STR_PAD_LEFT) . '-' . $y . str_pad((string)$m,2,'0',STR_PAD_LEFT));
        try {
            $pdo->prepare('INSERT INTO salaries(employee_id,pay_month,pay_year,basic_salary,allowances,deductions,gross_salary,net_salary,payment_status,payment_date,payment_reference,notes)
                           VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$eid,$m,$y,$basic,$allow,$ded,$gross,$net,$f['payment_status'],
                           $f['payment_status']==='Paid' ? ($f['payment_date'] ?: date('Y-m-d')) : null,
                           $ref, trim($f['notes']) ?: null]);
            $newId = (int)$pdo->lastInsertId();
            log_activity('create', 'salary', $newId, "Salary for employee #$eid period $m/$y");
            flash('success', 'Salary record created.');
            header('Location: index.php?year=' . $y . '&month=' . $m); exit;
        } catch (PDOException $ex) {
            $errors[] = 'A salary record already exists for this employee and period.';
        }
    }
}

$empSalaries = [];
foreach ($employees as $e) $empSalaries[$e['id']] = (float)$e['basic_salary'];

$pageTitle = 'Add salary record';
$activeNav = 'payroll';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h2>Add salary record</h2><p>Gross = basic + allowances · Net = gross − deductions</p></div></div>
<div class="card card-pad" style="max-width:760px">
  <?php foreach ($errors as $m): ?><div class="alert alert-danger"><?= e($m) ?></div><?php endforeach; ?>
  <?php if (!$employees): ?><div class="alert alert-warning">No employees available.</div><?php else: ?>
  <form method="post">
    <div class="form-row">
      <div class="field"><label class="f_label">Employee <span class="req">*</span></label>
        <select class="form-select" name="employee_id" id="empSelect" required>
          <option value="">Choose employee…</option>
          <?php foreach ($employees as $e): ?>
            <option value="<?= $e['id'] ?>" data-basic="<?= (float)$e['basic_salary'] ?>"
              <?= (int)$f['employee_id'] === (int)$e['id'] ? 'selected' : '' ?>>
              <?= e(emp_name($e)) ?> (<?= e($e['employee_code']) ?>)</option>
          <?php endforeach; ?>
        </select></div>
      <div class="field"><label class="f_label">Pay period <span class="req">*</span></label>
        <div style="display:flex;gap:8px">
          <select class="form-select" name="pay_month" style="flex:1">
            <?php for ($m=1;$m<=12;$m++): ?><option value="<?= $m ?>" <?= (int)$f['pay_month']===$m?'selected':'' ?>><?= date('F',mktime(0,0,0,$m,1)) ?></option><?php endfor; ?>
          </select>
          <input class="form-control" type="number" name="pay_year" min="2000" max="2100" value="<?= (int)$f['pay_year'] ?>" style="width:110px" required>
        </div></div>
    </div>
    <div class="form-row-3">
      <div class="field"><label class="f_label">Basic salary (RWF) <span class="req">*</span></label>
        <input class="form-control" type="number" name="basic_salary" id="basicInput" min="0" step="1000" value="<?= e($f['basic_salary']) ?>" required></div>
      <div class="field"><label class="f_label">Allowances (RWF)</label>
        <input class="form-control" type="number" name="allowances" id="allowInput" min="0" step="1000" value="<?= e($f['allowances']) ?>"></div>
      <div class="field"><label class="f_label">Deductions (RWF)</label>
        <input class="form-control" type="number" name="deductions" id="dedInput" min="0" step="1000" value="<?= e($f['deductions']) ?>"></div>
    </div>
    <div class="card card-pad" style="background:#f7f9fc;margin-bottom:14px">
      <div style="display:flex;justify-content:space-between;font-size:13px;padding:3px 0"><span>Gross salary</span><strong id="grossOut">0 RWF</strong></div>
      <div style="display:flex;justify-content:space-between;font-size:13px;padding:3px 0"><span>Net salary</span><strong id="netOut" style="color:var(--brand)">0 RWF</strong></div>
    </div>
    <div class="form-row-3">
      <div class="field"><label class="f_label">Payment status</label>
        <select class="form-select" name="payment_status">
          <?php foreach (['Pending','Paid','Cancelled'] as $s): ?><option <?= $f['payment_status']===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label class="f_label">Payment date</label>
        <input class="form-control" type="date" name="payment_date" value="<?= e($f['payment_date']) ?>"></div>
      <div class="field"><label class="f_label">Payment reference</label>
        <input class="form-control" name="payment_reference" value="<?= e($f['payment_reference']) ?>" placeholder="Auto-generated if blank"></div>
    </div>
    <div class="field"><label class="f_label">Notes</label>
      <input class="form-control" name="notes" value="<?= e($f['notes']) ?>" placeholder="e.g. includes transport allowance"></div>
    <div class="actions"><button class="btn btn-primary">Save salary record</button>
      <a class="btn btn-outline" href="index.php">Cancel</a></div>
  </form>
  <?php endif; ?>
</div>
<script>
(function(){
  var emp=document.getElementById('empSelect'),b=document.getElementById('basicInput'),
      a=document.getElementById('allowInput'),d=document.getElementById('dedInput'),
      g=document.getElementById('grossOut'),n=document.getElementById('netOut');
  function calc(){var basic=+b.value||0,al=+a.value||0,de=+d.value||0;
    g.textContent=(basic+al).toLocaleString()+' RWF';
    n.textContent=Math.max(0,basic+al-de).toLocaleString()+' RWF';}
  [b,a,d].forEach(function(el){el.addEventListener('input',calc)});
  emp.addEventListener('change',function(){var o=emp.options[emp.selectedIndex];
    if(o&&o.dataset.basic&&(!b.value||b.dataset.auto==='1')){b.value=o.dataset.basic;b.dataset.auto='1';}calc();});
  calc();
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>

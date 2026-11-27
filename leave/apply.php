<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';

$scope = scoped_employee_id();
$meId = (int)(current_user()['id'] ?? 0);
$isEmployee = current_user()['role'] === 'employee';

// Employee role applies only for their own linked employee record
$defaultEmp = $scope ?? (int)($_GET['employee'] ?? 0);

if ($isEmployee && !$scope) {
    // employee account not linked to a staff record
    $pageTitle = 'Apply for leave'; $activeNav = 'leave';
    require __DIR__ . '/../includes/header.php';
    echo '<div class="alert alert-warning">Your account is not linked to an employee record. Contact HR.</div>';
    require __DIR__ . '/../includes/footer.php'; exit;
}

$types = $pdo->query('SELECT * FROM leave_types ORDER BY name')->fetchAll();
$employees = $isEmployee
    ? $pdo->query("SELECT id, employee_code, first_name, last_name FROM employees WHERE user_id=$meId")->fetchAll()
    : $pdo->query("SELECT id, employee_code, first_name, last_name FROM employees WHERE employment_status='Active' ORDER BY last_name")->fetchAll();

$errors = [];
$f = array_merge(['employee_id' => $defaultEmp, 'leave_type_id' => '', 'start_date' => date('Y-m-d'),
                  'end_date' => '', 'reason' => ''], $_POST);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $eid = (int)$f['employee_id']; $tid = (int)$f['leave_type_id'];
    $sd = $f['start_date']; $ed = $f['end_date'];
    if ($isEmployee) $eid = $scope; // cannot spoof
    if (!$eid || !$tid || !$sd || !$ed) $errors[] = 'All fields are required.';
    elseif (strtotime($ed) < strtotime($sd)) $errors[] = 'End date must be on or after the start date.';
    else {
        // weekdays count
        $days = 0; for ($d=strtotime($sd); $d<=strtotime($ed); $d=strtotime('+1 day',$d))
            if ((int)date('N',$d) <= 5) $days++;
        if ($days < 1) $errors[] = 'Selected range contains no working days.';
        else {
            try {
                $pdo->prepare('INSERT INTO leave_requests(employee_id,leave_type_id,start_date,end_date,days,reason,status) VALUES(?,?,?,?,?,?,\'Pending\')')
                    ->execute([$eid,$tid,$sd,$ed,$days,trim($f['reason']) ?: null]);
                $rid = (int)$pdo->lastInsertId();
                log_activity('apply', 'leave_request', $rid, "$sd → $ed ({$days}d)");
                flash('success', 'Leave request submitted and is pending approval.');
                header('Location: index.php'); exit;
            } catch (PDOException $ex) { $errors[] = 'Could not submit the request.'; }
        }
    }
}

$pageTitle = 'Apply for leave';
$activeNav = 'leave';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h2>Apply for leave</h2><p>Requests are reviewed by HR or an administrator.</p></div></div>
<div class="card card-pad" style="max-width:640px">
  <?php foreach ($errors as $m): ?><div class="alert alert-danger"><?= e($m) ?></div><?php endforeach; ?>
  <form method="post">
    <div class="field"><label class="f_label">Employee <span class="req">*</span></label>
      <?php if ($isEmployee): ?>
        <input class="form-control" readonly value="<?= e(emp_name($employees[0] ?? [])) ?>">
      <?php else: ?>
        <select class="form-select" name="employee_id" required>
          <option value="">Choose employee…</option>
          <?php foreach ($employees as $e): ?><option value="<?= $e['id'] ?>" <?= (int)$f['employee_id']===(int)$e['id']?'selected':'' ?>><?= e(emp_name($e)) ?> (<?= e($e['employee_code']) ?>)</option><?php endforeach; ?>
        </select>
      <?php endif; ?>
    </div>
    <div class="field"><label class="f_label">Leave type <span class="req">*</span></label>
      <select class="form-select" name="leave_type_id" id="typeSelect" required>
        <option value="">Choose type…</option>
        <?php foreach ($types as $t): ?><option value="<?= $t['id'] ?>" data-days="<?= (float)$t['annual_days'] ?>" <?= (int)$f['leave_type_id']===(int)$t['id']?'selected':'' ?>><?= e($t['name']) ?><?= $t['is_paid'] ? '' : ' (unpaid)' ?> — <?= rtrim(rtrim(number_format((float)$t['annual_days'],1),'0'),'.') ?> days/yr</option><?php endforeach; ?>
      </select></div>
    <div class="form-row">
      <div class="field"><label class="f_label">Start date <span class="req">*</span></label>
        <input class="form-control" type="date" name="start_date" id="startDate" value="<?= e($f['start_date']) ?>" required></div>
      <div class="field"><label class="f_label">End date <span class="req">*</span></label>
        <input class="form-control" type="date" name="end_date" id="endDate" value="<?= e($f['end_date']) ?>" required></div>
    </div>
    <div class="field"><label class="f_label">Working days</label>
      <input class="form-control" id="daysOut" readonly value="—"></div>
    <div class="field"><label class="f_label">Reason</label>
      <textarea class="form-control" name="reason" rows="3" placeholder="Brief reason for the leave"><?= e($f['reason']) ?></textarea></div>
    <div class="actions"><button class="btn btn-primary">Submit request</button>
      <a class="btn btn-outline" href="index.php">Cancel</a></div>
  </form>
</div>
<script>
(function(){
  var s=document.getElementById('startDate'),e2=document.getElementById('endDate'),o=document.getElementById('daysOut');
  function calc(){var a=s.value,b=e2.value;if(!a||!b||b<a){o.value='—';return}
    var d1=new Date(a),d2=new Date(b),n=0;
    for(var d=new Date(d1);d<=d2;d.setDate(d.getDate()+1)){var w=d.getDay();if(w!==0&&w!==6)n++;}
    o.value=n+' working day'+(n===1?'':'s');}
  s.addEventListener('change',calc);e2.addEventListener('change',calc);calc();
})();
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>

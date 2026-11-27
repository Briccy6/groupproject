<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';

$scope = scoped_employee_id();
$meId = (int)(current_user()['id'] ?? 0);
$canManage = is_hr();

// ---------- Register / update a record (admin & hr) ----------
if ($canManage && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $eid  = (int)$_POST['employee_id'];
    $date = $_POST['work_date'] ?? '';
    $status = $_POST['status'] ?? 'Present';
    if (!$eid || !strtotime($date)) {
        flash('danger', 'Choose an employee and a valid date.');
    } else {
        $in  = $_POST['check_in']  ?: null;
        $out = $_POST['check_out'] ?: null;
        if (!in_array($status, ['Present','Absent','Late','Half Day'], true)) $status = 'Present';
        if ($status === 'Absent') { $in = null; $out = null; }
        try {
            $pdo->prepare('INSERT INTO attendance(employee_id,work_date,check_in,check_out,status,notes,created_by)
                           VALUES(?,?,?,?,?,?,?)
                           ON DUPLICATE KEY UPDATE check_in=VALUES(check_in),check_out=VALUES(check_out),
                             status=VALUES(status),notes=VALUES(notes),created_by=VALUES(created_by)')
                ->execute([$eid, $date, $in, $out, $status, trim($_POST['notes'] ?? '') ?: null, $meId]);
            log_activity('save', 'attendance', null, "Attendance for employee #$eid on $date ($status)");
            flash('success', 'Attendance record saved.');
        } catch (PDOException $e) { flash('danger', 'Could not save attendance.'); }
    }
    header('Location: index.php?' . http_build_query(array_intersect_key($_GET, array_flip(['year','month','employee','status']))));
    exit;
}
if ($canManage && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $pdo->prepare('DELETE FROM attendance WHERE id=?')->execute([(int)$_POST['id']]);
    flash('success', 'Attendance record removed.');
    header('Location: index.php'); exit;
}

// ---------- Filters ----------
$year    = (int)($_GET['year'] ?? date('Y'));
$month   = (int)($_GET['month'] ?? date('n'));
$empF    = (int)($_GET['employee'] ?? 0);
$statusF = $_GET['status'] ?? '';
$deptF   = (int)($_GET['dept'] ?? 0);

$where = ['a.work_date >= ? AND a.work_date < ?'];
$params = [sprintf('%04d-%02d-01', $year, $month), date('Y-m-01', strtotime('+1 month', strtotime(sprintf('%04d-%02d-01', $year, $month))))];
if ($empF)    { $where[] = 'a.employee_id = ?'; $params[] = $empF; }
if ($statusF) { $where[] = 'a.status = ?';     $params[] = $statusF; }
if ($deptF)   { $where[] = 'e.department_id = ?'; $params[] = $deptF; }
if ($scope !== null) { $where[] = 'e.user_id = ?'; $params[] = $meId; }
$whereSql = implode(' AND ', $where);

$summary = $pdo->prepare("SELECT a.status, COUNT(*) c FROM attendance a JOIN employees e ON e.id=a.employee_id WHERE $whereSql GROUP BY a.status");
$summary->execute($params);
$sum = array_column($summary->fetchAll(), 'c', 'status');

$cnt = $pdo->prepare("SELECT COUNT(*) FROM attendance a JOIN employees e ON e.id=a.employee_id WHERE $whereSql");
$cnt->execute($params);
$attTotal = (int)$cnt->fetchColumn();
$perPage = 25;
$attPages = max(1, (int)ceil($attTotal / $perPage));
$page = min(max(1, (int)($_GET['page'] ?? 1)), $attPages);

$rows = $pdo->prepare("SELECT a.*, e.employee_code, e.first_name, e.last_name, d.name dept_name
    FROM attendance a JOIN employees e ON e.id=a.employee_id
    LEFT JOIN departments d ON d.id=e.department_id
    WHERE $whereSql ORDER BY a.work_date DESC, e.last_name LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
$rows->execute($params);
$rows = $rows->fetchAll();

// distinct dates in period for summary bar
$daysInMonth = (int)date('t', strtotime(sprintf('%04d-%02d-01', $year, $month)));

$employees = $pdo->query("SELECT id, employee_code, first_name, last_name FROM employees" . ($scope !== null ? " WHERE user_id=$meId" : '') . " ORDER BY last_name, first_name")->fetchAll();
$departments = $pdo->query('SELECT id,name FROM departments ORDER BY name')->fetchAll();
$years = $pdo->query('SELECT DISTINCT YEAR(work_date) y FROM attendance ORDER BY y DESC')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array($year, array_map('intval',$years))) array_unshift($years, $year);

// prefill for registration form
$preEmp = (int)($_GET['employee'] ?? 0);
$preDate = $_GET['date'] ?? date('Y-m-d');

$pageTitle = 'Attendance';
$activeNav = 'attendance';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div><h2>Attendance</h2><p><?= date('F Y', strtotime(sprintf('%04d-%02d-01',$year,$month))) ?> · <?= array_sum($sum) ?> records</p></div>
</div>

<?php foreach (['success'=>'alert-success','danger'=>'alert-danger'] as $k=>$cls):
    if ($m = flash($k)): ?><div class="alert <?= $cls ?>"><?= e($m) ?></div><?php endif; ?>
<?php endforeach; ?>

<div class="grid grid-4" style="margin-bottom:16px">
  <?php foreach ([['Present','tone-green'],['Late','tone-amber'],['Absent','tone-red'],['Half Day','tone-blue']] as [$s,$tone]): ?>
  <div class="card stat <?= $tone ?>"><div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 6v6l4 2"/></svg></div>
    <div><div class="stat-label"><?= $s ?></div><div class="stat-value"><?= (int)($sum[$s] ?? 0) ?></div></div></div>
  <?php endforeach; ?>
</div>

<?php if ($canManage): ?>
<div class="card card-pad" style="margin-bottom:16px">
  <h3 class="card-title">Register / update attendance</h3>
  <form method="post" class="filters" style="margin-bottom:0">
    <input type="hidden" name="action" value="save">
    <div class="field grow"><label class="f_label">Employee</label>
      <select class="form-select" name="employee_id" required>
        <option value="">Choose…</option>
        <?php foreach ($employees as $e): ?><option value="<?= $e['id'] ?>" <?= $preEmp===$e['id']?'selected':'' ?>><?= e(emp_name($e)) ?> (<?= e($e['employee_code']) ?>)</option><?php endforeach; ?>
      </select></div>
    <div class="field"><label class="f_label">Date</label>
      <input class="form-control" type="date" name="work_date" value="<?= e($preDate) ?>" required></div>
    <div class="field"><label class="f_label">Check-in</label>
      <input class="form-control" type="time" name="check_in"></div>
    <div class="field"><label class="f_label">Check-out</label>
      <input class="form-control" type="time" name="check_out"></div>
    <div class="field"><label class="f_label">Status</label>
      <select class="form-select" name="status">
        <?php foreach (['Present','Late','Half Day','Absent'] as $s): ?><option><?= $s ?></option><?php endforeach; ?>
      </select></div>
    <div class="field"><label class="f_label">Note</label>
      <input class="form-control" name="notes" placeholder="Optional"></div>
    <button class="btn btn-primary">Save</button>
  </form>
  <p class="hint">Saving the same employee + date updates the existing record.</p>
</div>
<?php endif; ?>

<div class="card card-pad" style="margin-bottom:16px">
  <form class="filters" method="get">
    <div class="field"><label class="f_label">Month</label>
      <select class="form-select" name="month"><?php for($m=1;$m<=12;$m++): ?><option value="<?= $m ?>" <?= $month===$m?'selected':'' ?>><?= date('F',mktime(0,0,0,$m,1)) ?></option><?php endfor; ?></select></div>
    <div class="field"><label class="f_label">Year</label>
      <select class="form-select" name="year"><?php foreach($years as $y): ?><option <?= $year===(int)$y?'selected':'' ?>><?= $y ?></option><?php endforeach; ?></select></div>
    <div class="field grow"><label class="f_label">Employee</label>
      <select class="form-select" name="employee"><option value="0">All employees</option>
        <?php foreach ($employees as $e): ?><option value="<?= $e['id'] ?>" <?= $empF===$e['id']?'selected':'' ?>><?= e(emp_name($e)) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label class="f_label">Department</label>
      <select class="form-select" name="dept"><option value="0">All</option>
        <?php foreach ($departments as $d): ?><option value="<?= $d['id'] ?>" <?= $deptF===$d['id']?'selected':'' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label class="f_label">Status</label>
      <select class="form-select" name="status"><option value="">All</option>
        <?php foreach (['Present','Late','Half Day','Absent'] as $s): ?><option <?= $statusF===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?></select></div>
    <button class="btn btn-outline">Filter</button>
    <a class="btn btn-outline" href="<?= e(url('reports/attendance.php?year='.$year.'&month='.$month)) ?>">Report</a>
  </form>
</div>

<div class="table-wrap"><div class="table-scroll"><table class="data">
  <thead><tr><th>Date</th><th>Employee</th><th>Department</th><th>Check-in</th><th>Check-out</th><th>Status</th><th>Note</th><?php if ($canManage): ?><th></th><?php endif; ?></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td class="text-nowrap"><?= fmt_date($r['work_date']) ?> <span class="text-muted"><?= date('D', strtotime($r['work_date'])) ?></span></td>
      <td><div class="person"><span class="avatar"><?= e(emp_initials($r)) ?></span><div><div class="p-name"><?= e(emp_name($r)) ?></div><div class="p-sub"><?= e($r['employee_code']) ?></div></div></div></td>
      <td><?= e($r['dept_name'] ?? '—') ?></td>
      <td class="mono"><?= $r['check_in'] ? substr($r['check_in'],0,5) : '—' ?></td>
      <td class="mono"><?= $r['check_out'] ? substr($r['check_out'],0,5) : '—' ?></td>
      <td><?= status_badge($r['status']) ?></td>
      <td class="text-muted"><?= e($r['notes'] ?? '') ?></td>
      <?php if ($canManage): ?><td><form class="inline-form" method="post" onsubmit="return confirm('Delete this attendance record?')">
        <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>">
        <button class="btn btn-danger btn-sm">✕</button></form></td><?php endif; ?>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="<?= $canManage?8:7 ?>"><div class="empty">No attendance records for this period.</div></td></tr><?php endif; ?>
  </tbody>
</table></div></div>
<p class="hint" style="margin-top:10px"><?= $attTotal ?> record<?= $attTotal === 1 ? '' : 's' ?> in <?= date('F Y', strtotime(sprintf('%04d-%02d-01',$year,$month))) ?>.</p>
<?= pagination_html(['year'=>$year,'month'=>$month,'employee'=>$empF,'dept'=>$deptF,'status'=>$statusF], $page, $attPages) ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>

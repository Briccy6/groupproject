<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_auth('admin', 'hr');

$year    = (int)($_GET['year'] ?? date('Y'));
$month   = (int)($_GET['month'] ?? date('n'));   // defaults to current month; 0 = all
$empId   = (int)($_GET['employee'] ?? 0);
$status  = $_GET['status'] ?? '';

$where = ['1=1']; $params = [];
if ($month >= 1 && $month <= 12) { $where[] = 's.pay_month = ?'; $params[] = $month; }
$where[] = 's.pay_year = ?'; $params[] = $year;
if ($empId)  { $where[] = 's.employee_id = ?'; $params[] = $empId; }
if ($status) { $where[] = 's.payment_status = ?'; $params[] = $status; }
$whereSql = implode(' AND ', $where);

$cnt = $pdo->prepare("SELECT COUNT(*) FROM salaries s WHERE $whereSql");
$cnt->execute($params);
$payTotal = (int)$cnt->fetchColumn();
$perPage = 25;
$payPages = max(1, (int)ceil($payTotal / $perPage));
$page = min(max(1, (int)($_GET['page'] ?? 1)), $payPages);

$rowsStmt = $pdo->prepare("SELECT s.*, e.employee_code, e.first_name, e.last_name, d.name dept_name, p.title pos_title
    FROM salaries s
    JOIN employees e ON e.id = s.employee_id
    LEFT JOIN departments d ON d.id = e.department_id
    LEFT JOIN positions p ON p.id = e.position_id
    WHERE $whereSql ORDER BY e.last_name, e.first_name
    LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
$rowsStmt->execute($params);
$rows = $rowsStmt->fetchAll();

$tot = $pdo->prepare("SELECT COUNT(*) n, COALESCE(SUM(s.gross_salary),0) gross, COALESCE(SUM(s.allowances),0) allow,
    COALESCE(SUM(s.deductions),0) ded, COALESCE(SUM(s.net_salary),0) net,
    COALESCE(SUM(s.payment_status='Paid'),0) paid_n, COALESCE(SUM(s.payment_status='Pending'),0) pend_n
    FROM salaries s WHERE $whereSql");
$tot->execute($params);
$sum = $tot->fetch();

$employees = $pdo->query("SELECT id, employee_code, first_name, last_name FROM employees ORDER BY last_name, first_name")->fetchAll();
$years = $pdo->query('SELECT DISTINCT pay_year FROM salaries ORDER BY pay_year DESC')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array(date('Y'), $years)) array_unshift($years, (int)date('Y'));

$pageTitle = 'Salary records';
$activeNav = 'payroll';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div><h2>Salary records</h2><p>Payroll for <?= $month ? date('F', mktime(0,0,0,$month,1)) . ' ' : 'all months of ' ?><?= $year ?> — amounts in RWF.</p></div>
  <a class="btn btn-primary" href="create.php">+ Add salary record</a>
</div>

<?php foreach (['success'=>'alert-success','danger'=>'alert-danger','warning'=>'alert-warning'] as $k=>$cls):
    if ($m = flash($k)): ?><div class="alert <?= $cls ?>"><?= e($m) ?></div><?php endif; ?>
<?php endforeach; ?>

<div class="grid grid-4" style="margin-bottom:16px">
  <div class="card stat tone-blue"><div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 2v20M17 7H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></div>
    <div><div class="stat-label">Gross payroll</div><div class="stat-value" style="font-size:19px"><?= number_format((float)$sum['gross']) ?></div></div></div>
  <div class="card stat tone-green"><div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 6L9 17l-5-5"/></svg></div>
    <div><div class="stat-label">Net payroll</div><div class="stat-value" style="font-size:19px"><?= number_format((float)$sum['net']) ?></div></div></div>
  <div class="card stat tone-slate"><div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8z"/></svg></div>
    <div><div class="stat-label">Records</div><div class="stat-value"><?= (int)$sum['n'] ?></div><div class="stat-sub"><?= (int)$sum['paid_n'] ?> paid · <?= (int)$sum['pend_n'] ?> pending</div></div></div>
  <div class="card stat tone-amber"><div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg></div>
    <div><div class="stat-label">Deductions</div><div class="stat-value" style="font-size:19px"><?= number_format((float)$sum['ded']) ?></div></div></div>
</div>

<div class="card card-pad" style="margin-bottom:16px">
  <form class="filters" method="get">
    <div class="field"><label class="f_label">Year</label>
      <select class="form-select" name="year"><?php foreach ($years as $y): ?><option <?= $year === (int)$y ? 'selected' : '' ?>><?= $y ?></option><?php endforeach; ?></select></div>
    <div class="field"><label class="f_label">Month</label>
      <select class="form-select" name="month"><option value="0">All months</option>
        <?php for ($m=1;$m<=12;$m++): ?><option value="<?= $m ?>" <?= $month===$m?'selected':'' ?>><?= date('F',mktime(0,0,0,$m,1)) ?></option><?php endfor; ?></select></div>
    <div class="field grow"><label class="f_label">Employee</label>
      <select class="form-select" name="employee"><option value="0">All employees</option>
        <?php foreach ($employees as $e): ?><option value="<?= $e['id'] ?>" <?= $empId===$e['id']?'selected':'' ?>><?= e(emp_name($e)) ?> (<?= e($e['employee_code']) ?>)</option><?php endforeach; ?></select></div>
    <div class="field"><label class="f_label">Status</label>
      <select class="form-select" name="status"><option value="">All</option>
        <?php foreach (['Pending','Paid','Cancelled'] as $s): ?><option <?= $status===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?></select></div>
    <button class="btn btn-outline">Apply</button>
    <a class="btn btn-outline" href="<?= e(url('reports/payroll.php?year='.$year.'&month='.$month)) ?>">Print report</a>
  </form>
</div>

<div class="table-wrap"><div class="table-scroll"><table class="data">
  <thead><tr><th>Employee</th><th>Period</th><th class="num">Basic</th><th class="num">Allowances</th>
    <th class="num">Deductions</th><th class="num">Gross</th><th class="num">Net</th><th>Status</th><th>Actions</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><div class="person"><span class="avatar"><?= e(emp_initials($r)) ?></span>
        <div><div class="p-name"><?= e(emp_name($r)) ?></div><div class="p-sub"><?= e($r['employee_code']) ?> · <?= e($r['dept_name'] ?? '') ?></div></div></div></td>
      <td class="text-nowrap"><?= date('M Y', mktime(0,0,0,$r['pay_month'],1,$r['pay_year'])) ?></td>
      <td class="num mono"><?= number_format((float)$r['basic_salary']) ?></td>
      <td class="num mono"><?= number_format((float)$r['allowances']) ?></td>
      <td class="num mono"><?= number_format((float)$r['deductions']) ?></td>
      <td class="num mono"><?= number_format((float)$r['gross_salary']) ?></td>
      <td class="num mono"><strong><?= number_format((float)$r['net_salary']) ?></strong></td>
      <td><?= status_badge($r['payment_status']) ?><?php if ($r['payment_date']): ?><div class="p-sub"><?= fmt_date($r['payment_date']) ?></div><?php endif; ?></td>
      <td class="text-nowrap"><div class="actions">
        <a class="btn btn-outline btn-sm" href="slip.php?id=<?= $r['id'] ?>">Slip</a>
        <a class="btn btn-outline btn-sm" href="edit.php?id=<?= $r['id'] ?>">Edit</a>
        <?php if ($r['payment_status'] === 'Pending'): ?>
        <form class="inline-form" method="post" action="mark.php">
          <input type="hidden" name="id" value="<?= $r['id'] ?>">
          <input type="hidden" name="status" value="Paid">
          <button class="btn btn-success btn-sm">Mark paid</button>
        </form>
        <?php endif; ?>
      </div></td>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="9"><div class="empty">No salary records for this selection.</div></td></tr><?php endif; ?>
  </tbody>
</table></div></div>
<p class="hint" style="margin-top:10px"><?= $payTotal ?> record<?= $payTotal === 1 ? '' : 's' ?> in this selection.</p>
<?= pagination_html(['year'=>$year,'month'=>$month,'employee'=>$empId,'status'=>$status], $page, $payPages) ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>

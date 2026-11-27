<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth_check.php';

$scope = scoped_employee_id();
$meId = (int)(current_user()['id'] ?? 0);
$scopeEmp = $scope !== null ? " AND e.user_id = $meId" : '';
$scopeLeave = $scope !== null ? " AND e.user_id = $meId" : '';

$stats = [];
$stats['employees']   = (int)$pdo->query("SELECT COUNT(*) FROM employees e WHERE 1=1$scopeEmp")->fetchColumn();
$stats['active']      = (int)$pdo->query("SELECT COUNT(*) FROM employees e WHERE e.employment_status='Active'$scopeEmp")->fetchColumn();
$stats['inactive']    = $stats['employees'] - $stats['active'];
$stats['departments'] = is_hr() ? (int)$pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn() : 0;
$stats['pending_leave'] = (int)$pdo->query(
    "SELECT COUNT(*) FROM leave_requests lr JOIN employees e ON e.id=lr.employee_id
     WHERE lr.status='Pending'$scopeLeave"
)->fetchColumn();

// Payroll this month
$payQ = "SELECT COALESCE(SUM(s.net_salary),0) FROM salaries s JOIN employees e ON e.id=s.employee_id
         WHERE s.pay_year=? AND s.pay_month=?$scopeEmp";
$ps = $pdo->prepare($payQ);
$ps->execute([(int)date('Y'), (int)date('n')]);
$stats['payroll_month'] = (float)$ps->fetchColumn();

// Attendance this month
$monthStart = date('Y-m-01');
$attQ = "SELECT
    SUM(a.status='Present') present, SUM(a.status='Late') late,
    SUM(a.status='Absent') absent, SUM(a.status='Half Day') halfday, COUNT(*) total
  FROM attendance a JOIN employees e ON e.id=a.employee_id
  WHERE a.work_date >= ?$scopeEmp";
$as = $pdo->prepare($attQ);
$as->execute([$monthStart]);
$att = $as->fetch();

// Headcount by department (admin/hr only)
$deptData = $scope === null && is_hr()
    ? $pdo->query("SELECT COALESCE(d.name,'Unassigned') dept, COUNT(*) c
                   FROM employees e LEFT JOIN departments d ON d.id=e.department_id
                   GROUP BY dept ORDER BY c DESC LIMIT 8")->fetchAll()
    : [];

// Payroll trend: last 6 months net totals
$trend = $pdo->query("SELECT s.pay_year y, s.pay_month m, SUM(s.net_salary) total
    FROM salaries s JOIN employees e ON e.id=s.employee_id
    WHERE s.payment_status='Paid'$scopeEmp
    GROUP BY s.pay_year, s.pay_month ORDER BY s.pay_year, s.pay_month")->fetchAll();
$trend = array_slice($trend, -6);

// Recent registrations (paginated)
$empPage = max(1, (int)($_GET['emp_page'] ?? 1));
$empPer  = 8;
$empTotal = (int)$pdo->query("SELECT COUNT(*) FROM employees e WHERE 1=1$scopeEmp")->fetchColumn();
$empPages = max(1, (int)ceil($empTotal / $empPer));
$empPage = min($empPage, $empPages);
$recent = $pdo->query("SELECT e.*, d.name dept_name, p.title pos_title FROM employees e
    LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN positions p ON p.id=e.position_id
    WHERE 1=1$scopeEmp ORDER BY e.id DESC LIMIT $empPer OFFSET " . (($empPage - 1) * $empPer))->fetchAll();

// Recent activity (paginated, admin only)
$logPage = max(1, (int)($_GET['log_page'] ?? 1));
$logPer  = 8;
$logs = []; $logPages = 1;
if (is_admin()) {
    $logTotal = (int)$pdo->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn();
    $logPages = max(1, (int)ceil($logTotal / $logPer));
    $logPage = min($logPage, $logPages);
    $logs = $pdo->query("SELECT l.*, u.name user_name FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.id DESC LIMIT $logPer OFFSET " . (($logPage - 1) * $logPer))->fetchAll();
}

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h2>Good <?= (int)date('H') < 12 ? 'morning' : ((int)date('H') < 17 ? 'afternoon' : 'evening') ?>, <?= e(explode(' ', $user['name'] ?? 'there')[0]) ?></h2>
    <p>Here is the current state of your workforce.</p>
  </div>
</div>

<div class="grid grid-4" style="margin-bottom:16px">
  <div class="card stat tone-blue">
    <div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></div>
    <div><div class="stat-label">Total employees</div><div class="stat-value"><?= $stats['employees'] ?></div></div>
  </div>
  <div class="card stat tone-green">
    <div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M20 6L9 17l-5-5"/></svg></div>
    <div><div class="stat-label">Active employees</div><div class="stat-value"><?= $stats['active'] ?></div><div class="stat-sub"><?= $stats['inactive'] ?> inactive</div></div>
  </div>
  <div class="card stat tone-purple">
    <div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M20 12V8H4a2 2 0 0 1-2-2c0-1.1.9-2 2-2h14v4M20 12a2 2 0 0 1 0 4H4M2 6v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2"/></svg></div>
    <div><div class="stat-label">Payroll · <?= date('M Y') ?></div><div class="stat-value" style="font-size:18px"><?= rwf($stats['payroll_month']) ?></div></div>
  </div>
  <div class="card stat tone-amber">
    <div class="stat-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/></svg></div>
    <div><div class="stat-label">Pending leave</div><div class="stat-value"><?= $stats['pending_leave'] ?></div></div>
  </div>
</div>

<?php if (is_hr()): ?>
<div class="grid" style="grid-template-columns:2fr 1fr;margin-bottom:16px">
  <div class="card card-pad">
    <h3 class="card-title">Net payroll — last <?= count($trend) ?> paid months</h3>
    <canvas id="payrollChart" height="110"></canvas>
  </div>
  <div class="card card-pad">
    <h3 class="card-title">Attendance · <?= date('F Y') ?></h3>
    <div class="kv">
      <div><div class="k">Present</div><div class="v" style="color:var(--success)"><?= (int)($att['present'] ?? 0) ?></div></div>
      <div><div class="k">Late</div><div class="v" style="color:var(--warning)"><?= (int)($att['late'] ?? 0) ?></div></div>
      <div><div class="k">Absent</div><div class="v" style="color:var(--danger)"><?= (int)($att['absent'] ?? 0) ?></div></div>
      <div><div class="k">Half day</div><div class="v" style="color:var(--info)"><?= (int)($att['halfday'] ?? 0) ?></div></div>
      <div><div class="k">Records</div><div class="v"><?= (int)($att['total'] ?? 0) ?></div></div>
    </div>
    <a class="btn btn-outline btn-sm mt-3" href="<?= e(url('reports/attendance.php')) ?>">Attendance report</a>
  </div>
</div>
<?php endif; ?>

<div class="grid" style="grid-template-columns:<?= is_hr() && $deptData ? '1.4fr 1fr' : '1fr' ?>;margin-bottom:16px">
  <div class="card">
    <div class="card-pad" style="border-bottom:1px solid var(--line);display:flex;justify-content:space-between;align-items:center">
      <h3 class="card-title" style="margin:0">Recent employee registrations</h3>
      <?php if (is_hr()): ?><a class="btn btn-outline btn-sm" href="<?= e(url('employees/index.php')) ?>">View all</a><?php endif; ?>
    </div>
    <div class="table-scroll"><table class="data">
      <thead><tr><th>Employee</th><th>Department</th><th>Position</th><th>Hired</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($recent as $r): ?>
        <tr>
          <td><div class="person"><span class="avatar"><?= e(emp_initials($r)) ?></span>
            <div><div class="p-name"><?= e(emp_name($r)) ?></div><div class="p-sub"><?= e($r['employee_code']) ?></div></div></div></td>
          <td><?= e($r['dept_name'] ?? '—') ?></td>
          <td><?= e($r['pos_title'] ?? '—') ?></td>
          <td><?= fmt_date($r['hire_date']) ?></td>
          <td><?= status_badge($r['employment_status']) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$recent): ?><tr><td colspan="5" class="empty">No employees yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <div class="card-pad" style="border-top:1px solid var(--line)">
      <?= pagination_html(['emp_page' => 1], $empPage, $empPages, 'emp_page') ?>
    </div>
  </div>

  <?php if (is_hr() && $deptData): ?>
  <div class="card card-pad">
    <h3 class="card-title">Headcount by department</h3>
    <?php foreach ($deptData as $d):
        $pct = $stats['employees'] ? round($d['c'] / $stats['employees'] * 100) : 0; ?>
      <div style="margin-bottom:12px">
        <div style="display:flex;justify-content:space-between;font-size:13px;margin-bottom:4px">
          <span><?= e($d['dept']) ?></span><strong><?= $d['c'] ?></strong>
        </div>
        <div class="progress"><span style="width:<?= $pct ?>%"></span></div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <?php if ($logs): ?>
  <div class="card" style="grid-column:1/-1">
    <div class="card-pad" style="border-bottom:1px solid var(--line)"><h3 class="card-title" style="margin:0">Recent system activity</h3></div>
    <div class="table-scroll"><table class="data">
      <thead><tr><th>When</th><th>User</th><th>Action</th><th>Details</th></tr></thead>
      <tbody>
      <?php foreach ($logs as $l): ?>
        <tr><td class="text-nowrap"><?= fmt_dt($l['created_at']) ?></td>
            <td><?= e($l['user_name'] ?? 'System') ?></td>
            <td><?= e($l['action']) ?><?= $l['entity'] ? ' <span class="text-muted">· '.e($l['entity']).'</span>' : '' ?></td>
            <td class="text-muted"><?= e($l['details'] ?? '') ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <div class="card-pad" style="border-top:1px solid var(--line)">
      <?= pagination_html(['log_page' => 1], $logPage, $logPages, 'log_page') ?>
      <a class="btn btn-outline btn-sm" href="<?= e(url('admin/logs.php')) ?>">Full log</a>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php if (is_hr() && $trend): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
new Chart(document.getElementById('payrollChart'), {
  type: 'bar',
  data: {
    labels: <?= json_encode(array_map(fn($t) => date('M y', mktime(0,0,0,$t['m'],1,$t['y'])), $trend)) ?>,
    datasets: [{
      label: 'Net payroll (RWF)',
      data: <?= json_encode(array_map(fn($t) => (float)$t['total'], $trend)) ?>,
      backgroundColor: '#1d5f8a', borderRadius: 4
    }]
  },
  options: { plugins: { legend: { display: false } },
    scales: { y: { ticks: { callback: v => v.toLocaleString() } } } }
});
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>

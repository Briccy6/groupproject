<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT e.*, d.name dept_name, p.title pos_title
    FROM employees e
    LEFT JOIN departments d ON d.id=e.department_id
    LEFT JOIN positions p ON p.id=e.position_id
    WHERE e.id=?');
$stmt->execute([$id]);
$emp = $stmt->fetch();
if (!$emp) { http_response_code(404); exit('Employee not found.'); }

// Self-service scoping: employee role may only view own record
$scope = scoped_employee_id();
if ($scope !== null && $scope !== $id) {
    header('Location: view.php?id=' . $scope); exit;
}
$isSelf = $scope !== null;
$isManager = is_hr();

$salaries = $pdo->prepare('SELECT * FROM salaries WHERE employee_id=? ORDER BY pay_year DESC, pay_month DESC LIMIT 12');
$salaries->execute([$id]);
$salaryRows = $isManager ? $salaries->fetchAll() : array_filter($salaries->fetchAll(), fn($s) => $s['payment_status'] !== 'Cancelled');
$totalNet = array_sum(array_column($salaryRows, 'net_salary'));

$att = $pdo->prepare("SELECT status, COUNT(*) c FROM attendance WHERE employee_id=? AND work_date >= DATE_FORMAT(CURDATE(),'%Y-%m-01') GROUP BY status");
$att->execute([$id]);
$attStats = array_column($att->fetchAll(), 'c', 'status');

$leaves = $pdo->prepare('SELECT lr.*, lt.name type_name FROM leave_requests lr JOIN leave_types lt ON lt.id=lr.leave_type_id WHERE lr.employee_id=? ORDER BY lr.start_date DESC LIMIT 10');
$leaves->execute([$id]);
$leaveRows = $leaves->fetchAll();

$photoUrl = !empty($emp['photo']) ? url('uploads/employees/' . basename($emp['photo'])) : null;
$canManage = is_hr() && !$isSelf;

$pageTitle = emp_name($emp);
$activeNav = 'employees';
require __DIR__ . '/../includes/header.php';

$info = [
    'Employee code' => $emp['employee_code'],
    'Email' => $emp['email'],
    'Phone' => $emp['phone'],
    'Gender' => $emp['gender'],
    'Date of birth' => fmt_date($emp['date_of_birth']),
    'National ID' => $emp['national_id'],
    'Province' => $emp['province'], 'District' => $emp['district'], 'Sector' => $emp['sector'],
    'Cell' => $emp['cell'], 'Village' => $emp['village'], 'Address' => $emp['address'],
    'Department' => $emp['dept_name'], 'Position' => $emp['pos_title'],
    'Employment type' => $emp['employment_type'], 'Status' => $emp['employment_status'],
    'Date hired' => fmt_date($emp['hire_date']), 'Basic salary' => $emp['basic_salary'] !== null ? number_format((float)$emp['basic_salary']) . ' RWF' : null,
    'Emergency contact' => trim(($emp['emergency_contact_name'] ?? '') . ' ' . ($emp['emergency_contact_phone'] ? '· ' . $emp['emergency_contact_phone'] : '')) ?: null,
];
?>
<div class="page-head">
  <div class="d-flex align-center gap-2">
    <?php if ($photoUrl): ?><img src="<?= e($photoUrl) ?>" alt="" style="width:52px;height:52px;border-radius:50%;object-fit:cover">
    <?php else: ?><span class="avatar avatar-lg"><?= e(emp_initials($emp)) ?></span><?php endif; ?>
    <div>
      <h2><?= e(emp_name($emp)) ?></h2>
      <p><?= e($emp['employee_code']) ?> · <?= e($emp['dept_name'] ?? 'No department') ?> · <?= e($emp['pos_title'] ?? 'No position') ?></p>
    </div>
    <div style="margin-left:8px"><?= status_badge($emp['employment_status']) ?></div>
  </div>
  <div class="actions no-print">
    <?php if ($canManage): ?>
      <a class="btn btn-outline" href="edit.php?id=<?= $id ?>">Edit</a>
    <?php endif; ?>
    <a class="btn btn-outline" href="<?= e(url($isManager ? 'employees/index.php' : 'dashboard.php')) ?>"><?= $isManager ? 'Back to list' : 'Dashboard' ?></a>
    <button class="btn btn-outline" onclick="window.print()">Print profile</button>
  </div>
</div>

<div class="grid" style="grid-template-columns:1.5fr 1fr">
  <div>
    <div class="card card-pad">
      <h3 class="card-title">Personal &amp; employment details</h3>
      <div class="kv">
        <?php foreach ($info as $k => $val): if ($val === null || $val === '') continue; ?>
          <div><div class="k"><?= e($k) ?></div><div class="v"><?= e($val) ?></div></div>
        <?php endforeach; ?>
      </div>
      <?php if (!empty($emp['notes'])): ?>
        <div class="section-title">Notes</div>
        <p class="text-muted" style="white-space:pre-wrap"><?= e($emp['notes']) ?></p>
      <?php endif; ?>
    </div>

    <?php if ($isManager): ?>
    <div class="card card-pad mt-3">
      <div class="d-flex justify-between align-center" style="margin-bottom:12px">
        <h3 class="card-title" style="margin:0">Recent salary records</h3>
        <a class="btn btn-outline btn-sm" href="<?= e(url('payroll/index.php?employee=' . $id)) ?>">Full payroll history</a>
      </div>
      <div class="table-scroll"><table class="data">
        <thead><tr><th>Period</th><th class="num">Basic</th><th class="num">Allowances</th><th class="num">Deductions</th><th class="num">Net</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($salaryRows as $s): ?>
          <tr>
            <td><?= date('M Y', mktime(0,0,0,$s['pay_month'],1,$s['pay_year'])) ?></td>
            <td class="num mono"><?= number_format((float)$s['basic_salary']) ?></td>
            <td class="num mono"><?= number_format((float)$s['allowances']) ?></td>
            <td class="num mono"><?= number_format((float)$s['deductions']) ?></td>
            <td class="num mono"><strong><?= number_format((float)$s['net_salary']) ?></strong></td>
            <td><?= status_badge($s['payment_status']) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$salaryRows): ?><tr><td colspan="6" class="empty">No salary records yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
      <?php if ($salaryRows): ?><p class="hint" style="margin-top:10px">Total net paid/recorded (last <?= count($salaryRows) ?> records): <strong><?= rwf($totalNet) ?></strong></p><?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="card card-pad mt-3">
      <h3 class="card-title">Leave history</h3>
      <div class="table-scroll"><table class="data">
        <thead><tr><th>Type</th><th>From</th><th>To</th><th class="num">Days</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($leaveRows as $l): ?>
          <tr><td><?= e($l['type_name']) ?></td><td><?= fmt_date($l['start_date']) ?></td>
              <td><?= fmt_date($l['end_date']) ?></td><td class="num"><?= rtrim(rtrim(number_format((float)$l['days'],1),'0'),'.') ?></td>
              <td><?= status_badge($l['status']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$leaveRows): ?><tr><td colspan="5" class="empty">No leave requests.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </div>
  </div>

  <div>
    <div class="card card-pad">
      <h3 class="card-title">Attendance — this month</h3>
      <div class="kv">
        <div><div class="k">Present</div><div class="v" style="color:var(--success)"><?= (int)($attStats['Present'] ?? 0) ?></div></div>
        <div><div class="k">Late</div><div class="v" style="color:var(--warning)"><?= (int)($attStats['Late'] ?? 0) ?></div></div>
        <div><div class="k">Absent</div><div class="v" style="color:var(--danger)"><?= (int)($attStats['Absent'] ?? 0) ?></div></div>
        <div><div class="k">Half day</div><div class="v" style="color:var(--info)"><?= (int)($attStats['Half Day'] ?? 0) ?></div></div>
      </div>
      <a class="btn btn-outline btn-sm mt-3" href="<?= e(url('attendance/index.php?employee=' . $id)) ?>">View attendance</a>
    </div>
    <div class="card card-pad mt-3">
      <h3 class="card-title">Quick links</h3>
      <div class="actions" style="flex-direction:column;align-items:stretch">
        <a class="btn btn-outline" href="<?= e(url('leave/apply.php?employee=' . $id)) ?>">Apply for leave</a>
        <a class="btn btn-outline" href="<?= e(url('payroll/index.php?employee=' . $id)) ?>">Salary history</a>
        <a class="btn btn-outline" href="<?= e(url('attendance/index.php?employee=' . $id)) ?>">Attendance record</a>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

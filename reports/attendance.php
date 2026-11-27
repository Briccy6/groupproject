<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';

$year  = (int)($_GET['year'] ?? date('Y'));
$month = (int)($_GET['month'] ?? date('n'));
$status = $_GET['status'] ?? '';
$dept  = (int)($_GET['dept'] ?? 0);
$scope = scoped_employee_id();

$where = ['a.work_date >= ? AND a.work_date < ?'];
$params = [sprintf('%04d-%02d-01',$year,$month), date('Y-m-01', strtotime('+1 month', strtotime(sprintf('%04d-%02d-01',$year,$month))))];
if ($status) { $where[]='a.status=?'; $params[]=$status; }
if ($dept)   { $where[]='e.department_id=?'; $params[]=$dept; }
if ($scope !== null) { $where[]='e.user_id=?'; $params[]=(int)current_user()['id']; }
$whereSql = implode(' AND ', $where);

$rows = $pdo->prepare("SELECT a.*, e.employee_code, e.first_name, e.last_name, d.name dept_name
    FROM attendance a JOIN employees e ON e.id=a.employee_id
    LEFT JOIN departments d ON d.id=e.department_id
    WHERE $whereSql ORDER BY a.work_date, e.last_name");
$rows->execute($params); $rows = $rows->fetchAll();

$sum = $pdo->prepare("SELECT a.status, COUNT(*) c FROM attendance a JOIN employees e ON e.id=a.employee_id WHERE $whereSql GROUP BY a.status");
$sum->execute($params); $sum = array_column($sum->fetchAll(),'c','status');

$period = date('F Y', mktime(0,0,0,$month,1,$year));
?><!doctype html>
<html><head><meta charset="utf-8"><title>Attendance report — <?= e($period) ?></title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>
  body{font-family:'Segoe UI',Arial,sans-serif;color:#1c2733;margin:0;background:#eef2f6}
  .sheet{max-width:980px;margin:24px auto;background:#fff;padding:32px;border:1px solid #dde3ea}
  .hd{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:3px solid #1d5f8a;padding-bottom:14px}
  .brand{font-size:19px;font-weight:700;color:#1d5f8a}.brand small{display:block;font-size:10.5px;color:#6b7684;font-weight:400;letter-spacing:.08em;text-transform:uppercase}
  h1{font-size:14px;margin:0;text-transform:uppercase;letter-spacing:.06em}
  .meta{font-size:12px;color:#6b7684;text-align:right}
  .totals{display:flex;gap:14px;margin:18px 0;flex-wrap:wrap}
  .t{flex:1;min-width:140px;background:#f7f9fc;border:1px solid #e3e8ef;border-radius:6px;padding:12px 14px}
  .t .k{font-size:10.5px;text-transform:uppercase;letter-spacing:.06em;color:#6b7684;font-weight:600}
  .t .v{font-size:20px;font-weight:700;margin-top:3px}
  table{width:100%;border-collapse:collapse;font-size:12.5px}
  th{background:#1d5f8a;color:#fff;text-align:left;padding:8px 10px;font-size:10.5px;text-transform:uppercase;letter-spacing:.05em}
  td{padding:8px 10px;border-bottom:1px solid #eef1f5}
  .bar{display:flex;gap:8px;justify-content:flex-end;margin-bottom:14px}
  .btn{padding:8px 14px;border-radius:6px;border:1px solid #ccd5df;background:#fff;cursor:pointer;font-size:13px;text-decoration:none;color:#1c2733}
  .btn.primary{background:#1d5f8a;color:#fff;border-color:#1d5f8a}
  @media print{.bar{display:none}body{background:#fff}.sheet{margin:0;border:none;max-width:none}}
</style></head><body>
<div class="bar">
  <a class="btn" href="<?= e(url('attendance/index.php?year='.$year.'&month='.$month)) ?>">← Back</a>
  <button class="btn primary" onclick="window.print()">Print report</button>
</div>
<div class="sheet">
  <div class="hd">
    <div class="brand">PeopleCore<small>Attendance report</small></div>
    <div><h1><?= e($period) ?></h1>
      <div class="meta">Generated <?= date('d M Y H:i') ?><?= $status ? ' · Status: '.e($status) : '' ?></div></div>
  </div>
  <div class="totals">
    <div class="t"><div class="k">Total records</div><div class="v"><?= array_sum($sum) ?></div></div>
    <div class="t"><div class="k" style="color:#1f8a5b">Present</div><div class="v" style="color:#1f8a5b"><?= (int)($sum['Present']??0) ?></div></div>
    <div class="t"><div class="k" style="color:#b7791f">Late</div><div class="v" style="color:#b7791f"><?= (int)($sum['Late']??0) ?></div></div>
    <div class="t"><div class="k" style="color:#2b6cb0">Half day</div><div class="v" style="color:#2b6cb0"><?= (int)($sum['Half Day']??0) ?></div></div>
    <div class="t"><div class="k" style="color:#c0392b">Absent</div><div class="v" style="color:#c0392b"><?= (int)($sum['Absent']??0) ?></div></div>
  </div>
  <table>
    <thead><tr><th>Date</th><th>Employee</th><th>Department</th><th>Check-in</th><th>Check-out</th><th>Status</th><th>Note</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><?= fmt_date($r['work_date']) ?></td><td><?= e(trim($r['first_name'].' '.$r['last_name'])) ?> <span style="color:#6b7684;font-size:11px">(<?= e($r['employee_code']) ?>)</span></td>
        <td><?= e($r['dept_name'] ?? '—') ?></td>
        <td><?= $r['check_in'] ? substr($r['check_in'],0,5) : '—' ?></td>
        <td><?= $r['check_out'] ? substr($r['check_out'],0,5) : '—' ?></td>
        <td><?= e($r['status']) ?></td><td><?= e($r['notes'] ?? '') ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="7" style="text-align:center;color:#6b7684;padding:30px">No records for this selection.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
</body></html>

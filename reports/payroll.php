<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_auth('admin', 'hr');

$year  = (int)($_GET['year'] ?? date('Y'));
$month = (int)($_GET['month'] ?? date('n'));
$status = $_GET['status'] ?? '';
$dept  = (int)($_GET['dept'] ?? 0);

$where = ['s.pay_year=?']; $params = [$year];
if ($month >= 1 && $month <= 12) { $where[]='s.pay_month=?'; $params[]=$month; }
if ($status) { $where[]='s.payment_status=?'; $params[]=$status; }
if ($dept)   { $where[]='e.department_id=?'; $params[]=$dept; }
$whereSql = implode(' AND ', $where);

$rows = $pdo->prepare("SELECT s.*, e.employee_code, e.first_name, e.last_name, d.name dept_name, p.title pos_title
    FROM salaries s JOIN employees e ON e.id=s.employee_id
    LEFT JOIN departments d ON d.id=e.department_id LEFT JOIN positions p ON p.id=e.position_id
    WHERE $whereSql ORDER BY e.last_name, e.first_name");
$rows->execute($params); $rows = $rows->fetchAll();

$sum = $pdo->prepare("SELECT COUNT(*) n, SUM(gross_salary) gross, SUM(allowances) allow, SUM(deductions) ded, SUM(net_salary) net
    FROM salaries s JOIN employees e ON e.id=s.employee_id WHERE $whereSql");
$sum->execute($params); $sum = $sum->fetch();

$period = $month ? date('F Y', mktime(0,0,0,$month,1,$year)) : "Full year $year";
$departments = $pdo->query('SELECT id,name FROM departments ORDER BY name')->fetchAll();
?><!doctype html>
<html><head><meta charset="utf-8"><title>Payroll report — <?= e($period) ?></title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>
  body{font-family:'Segoe UI',Arial,sans-serif;color:#1c2733;margin:0;background:#eef2f6}
  .sheet{max-width:980px;margin:24px auto;background:#fff;padding:32px;border:1px solid #dde3ea}
  .hd{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:3px solid #1d5f8a;padding-bottom:14px}
  .brand{font-size:19px;font-weight:700;color:#1d5f8a}.brand small{display:block;font-size:10.5px;color:#6b7684;font-weight:400;letter-spacing:.08em;text-transform:uppercase}
  h1{font-size:14px;margin:0;text-transform:uppercase;letter-spacing:.06em}
  .meta{font-size:12px;color:#6b7684;text-align:right}
  .totals{display:flex;gap:14px;margin:18px 0;flex-wrap:wrap}
  .t{flex:1;min-width:150px;background:#f7f9fc;border:1px solid #e3e8ef;border-radius:6px;padding:12px 14px}
  .t .k{font-size:10.5px;text-transform:uppercase;letter-spacing:.06em;color:#6b7684;font-weight:600}
  .t .v{font-size:17px;font-weight:700;margin-top:3px}
  table{width:100%;border-collapse:collapse;font-size:12.5px}
  th{background:#1d5f8a;color:#fff;text-align:left;padding:8px 10px;font-size:10.5px;text-transform:uppercase;letter-spacing:.05em}
  td{padding:8px 10px;border-bottom:1px solid #eef1f5}
  td.num,th.num{text-align:right;font-variant-numeric:tabular-nums}
  tfoot td{font-weight:700;background:#f7f9fc}
  .bar{display:flex;gap:8px;justify-content:flex-end;margin-bottom:14px;flex-wrap:wrap}
  .btn{padding:8px 14px;border-radius:6px;border:1px solid #ccd5df;background:#fff;cursor:pointer;font-size:13px;text-decoration:none;color:#1c2733}
  .btn.primary{background:#1d5f8a;color:#fff;border-color:#1d5f8a}
  select,input{padding:7px 10px;border:1px solid #ccd5df;border-radius:6px;font:inherit;font-size:13px}
  @media print{.bar,.filters{display:none}body{background:#fff}.sheet{margin:0;border:none;max-width:none}}
</style></head><body>
<div class="bar">
  <a class="btn" href="<?= e(url('payroll/index.php?year='.$year.'&month='.$month)) ?>">← Back</a>
  <button class="btn primary" onclick="window.print()">Print report</button>
</div>
<div class="sheet">
  <div class="hd">
    <div class="brand">PeopleCore<small>Payroll report</small></div>
    <div><h1><?= e($period) ?></h1>
      <div class="meta">Generated <?= date('d M Y H:i') ?><?= $status ? ' · Status: '.e($status) : '' ?><?= $dept ? ' · Dept #'.$dept : '' ?></div></div>
  </div>
  <div class="totals">
    <div class="t"><div class="k">Employees paid</div><div class="v"><?= (int)$sum['n'] ?></div></div>
    <div class="t"><div class="k">Gross</div><div class="v"><?= number_format((float)$sum['gross'],0,'.',',') ?></div></div>
    <div class="t"><div class="k">Allowances</div><div class="v"><?= number_format((float)$sum['allow'],0,'.',',') ?></div></div>
    <div class="t"><div class="k">Deductions</div><div class="v"><?= number_format((float)$sum['ded'],0,'.',',') ?></div></div>
    <div class="t"><div class="k">Net payroll (RWF)</div><div class="v" style="color:#1d5f8a"><?= number_format((float)$sum['net'],0,'.',',') ?></div></div>
  </div>
  <table>
    <thead><tr><th>Code</th><th>Employee</th><th>Department</th><th>Position</th>
      <th class="num">Basic</th><th class="num">Allow.</th><th class="num">Ded.</th><th class="num">Gross</th><th class="num">Net</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><?= e($r['employee_code']) ?></td><td><?= e(trim($r['first_name'].' '.$r['last_name'])) ?></td>
        <td><?= e($r['dept_name'] ?? '—') ?></td><td><?= e($r['pos_title'] ?? '—') ?></td>
        <td class="num"><?= number_format((float)$r['basic_salary'],0,'.',',') ?></td>
        <td class="num"><?= number_format((float)$r['allowances'],0,'.',',') ?></td>
        <td class="num"><?= number_format((float)$r['deductions'],0,'.',',') ?></td>
        <td class="num"><?= number_format((float)$r['gross_salary'],0,'.',',') ?></td>
        <td class="num"><strong><?= number_format((float)$r['net_salary'],0,'.',',') ?></strong></td>
        <td><?= e($r['payment_status']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="10" style="text-align:center;color:#6b7684;padding:30px">No records for this selection.</td></tr><?php endif; ?>
    </tbody>
    <?php if ($rows): ?><tfoot><tr><td colspan="4">Total (<?= count($rows) ?> records)</td>
      <td class="num"><?= number_format(array_sum(array_column($rows,'basic_salary')),0,'.',',') ?></td>
      <td class="num"><?= number_format(array_sum(array_column($rows,'allowances')),0,'.',',') ?></td>
      <td class="num"><?= number_format(array_sum(array_column($rows,'deductions')),0,'.',',') ?></td>
      <td class="num"><?= number_format(array_sum(array_column($rows,'gross_salary')),0,'.',',') ?></td>
      <td class="num"><?= number_format(array_sum(array_column($rows,'net_salary')),0,'.',',') ?></td><td></td></tr></tfoot><?php endif; ?>
  </table>
</div>
</body></html>

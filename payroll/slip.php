<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';

$id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT s.*, e.employee_code, e.first_name, e.last_name, e.email, e.phone,
    e.province, e.district, e.department_id, e.position_id, e.employment_type, e.hire_date, e.user_id,
    d.name dept_name, p.title pos_title
    FROM salaries s
    JOIN employees e ON e.id = s.employee_id
    LEFT JOIN departments d ON d.id = e.department_id
    LEFT JOIN positions p ON p.id = e.position_id
    WHERE s.id=?');
$stmt->execute([$id]);
$s = $stmt->fetch();
if (!$s) { http_response_code(404); exit('Salary record not found.'); }

// Employee self-service may only view own slips
$empUser = (int)$pdo->query('SELECT user_id FROM employees WHERE id=' . (int)$s['employee_id'])->fetchColumn();
if (current_user()['role'] === 'employee' && $empUser !== (int)current_user()['id']) {
    http_response_code(403); exit('Not authorized.');
}

$empName = trim($s['first_name'] . ' ' . $s['last_name']);
$period = date('F Y', mktime(0,0,0,$s['pay_month'],1,$s['pay_year']));
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>Payslip <?= e($period) ?> · <?= e($empName) ?></title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>
  body{font-family:'Segoe UI',Arial,sans-serif;color:#1c2733;margin:0;background:#eef2f6}
  .sheet{max-width:760px;margin:24px auto;background:#fff;padding:40px;border:1px solid #dde3ea}
  .hd{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:3px solid #1d5f8a;padding-bottom:16px}
  .brand{font-size:20px;font-weight:700;color:#1d5f8a}
  .brand small{display:block;font-size:11px;color:#6b7684;font-weight:400;letter-spacing:.08em;text-transform:uppercase}
  h1{font-size:15px;margin:0;color:#1c2733;letter-spacing:.06em;text-transform:uppercase}
  .meta{font-size:12px;color:#6b7684;text-align:right}
  .emp{display:flex;justify-content:space-between;margin:22px 0;padding:14px;background:#f7f9fc;border-radius:6px}
  .emp div{font-size:13px}.emp .k{font-size:10.5px;text-transform:uppercase;letter-spacing:.06em;color:#6b7684;font-weight:600}
  table{width:100%;border-collapse:collapse;font-size:13px;margin-top:8px}
  th{background:#1d5f8a;color:#fff;text-align:left;padding:9px 12px;font-size:11.5px;text-transform:uppercase;letter-spacing:.05em}
  td{padding:9px 12px;border-bottom:1px solid #eef1f5}
  td.num,th.num{text-align:right;font-variant-numeric:tabular-nums}
  .tot{margin-top:14px;display:flex;justify-content:flex-end}
  .tot table{width:280px}
  .tot td{border:none;padding:6px 12px}
  .tot .grand td{font-size:16px;font-weight:700;color:#1d5f8a;border-top:2px solid #1d5f8a}
  .status{display:inline-block;padding:3px 10px;border-radius:999px;font-size:11.5px;font-weight:600}
  .st-Paid{background:#e6f6ee;color:#1f8a5b}.st-Pending{background:#fdf3e0;color:#b7791f}.st-Cancelled{background:#fdeceb;color:#c0392b}
  .sigs{display:flex;justify-content:space-between;margin-top:48px;font-size:12px;color:#6b7684}
  .sigs div{border-top:1px solid #9aa7b4;padding-top:6px;width:200px;text-align:center}
  .bar{display:flex;gap:8px;justify-content:flex-end;margin-bottom:14px}
  .btn{padding:8px 14px;border-radius:6px;border:1px solid #ccd5df;background:#fff;cursor:pointer;font-size:13px;text-decoration:none;color:#1c2733}
  .btn.primary{background:#1d5f8a;color:#fff;border-color:#1d5f8a}
  @media print{.bar{display:none}body{background:#fff}.sheet{margin:0;border:none;max-width:none}}
</style></head><body>
<div class="bar no-print">
  <button class="btn" onclick="history.back()">Back</button>
  <button class="btn primary" onclick="window.print()">Print payslip</button>
</div>
<div class="sheet">
  <div class="hd">
    <div class="brand">PeopleCore<small>Human Resources Management</small></div>
    <div><h1>Payslip</h1><div class="meta">Period: <strong><?= e($period) ?></strong><br>
      Reference: <?= e($s['payment_reference'] ?: '—') ?><br>
      Generated: <?= date('d M Y') ?></div></div>
  </div>

  <div class="emp">
    <div><div class="k">Employee</div><strong><?= e($empName) ?></strong><br>
      <span style="color:#6b7684;font-size:12px"><?= e($s['employee_code']) ?> · <?= e($s['dept_name'] ?? '—') ?> · <?= e($s['pos_title'] ?? '—') ?></span></div>
    <div style="text-align:right"><div class="k">Contact</div><?= e($s['email']) ?><br>
      <span style="color:#6b7684;font-size:12px"><?= e($s['phone'] ?? '') ?></span></div>
    <div style="text-align:right"><div class="k">Payment status</div>
      <span class="status st-<?= e($s['payment_status']) ?>"><?= e($s['payment_status']) ?></span>
      <?php if ($s['payment_date']): ?><div class="meta" style="margin-top:4px">Paid <?= fmt_date($s['payment_date']) ?></div><?php endif; ?></div>
  </div>

  <table>
    <thead><tr><th>Description</th><th class="num">Amount (RWF)</th></tr></thead>
    <tbody>
      <tr><td>Basic salary</td><td class="num"><?= number_format((float)$s['basic_salary'], 0, '.', ',') ?></td></tr>
      <tr><td>Allowances<?= $s['notes'] ? ' <span style="color:#6b7684">('.e($s['notes']).')</span>' : '' ?></td>
          <td class="num"><?= number_format((float)$s['allowances'], 0, '.', ',') ?></td></tr>
      <tr><td><strong>Gross salary</strong></td><td class="num"><strong><?= number_format((float)$s['gross_salary'], 0, '.', ',') ?></strong></td></tr>
      <tr><td>Deductions</td><td class="num">-<?= number_format((float)$s['deductions'], 0, '.', ',') ?></td></tr>
    </tbody>
  </table>

  <div class="tot"><table>
    <tr class="grand"><td>Net pay</td><td class="num"><?= number_format((float)$s['net_salary'], 0, '.', ',') ?> RWF</td></tr>
  </table></div>

  <p style="font-size:11px;color:#6b7684;margin-top:18px">
    This is a computer-generated payslip and does not require a signature unless company policy states otherwise.
    Deductions shown are as recorded by the payroll administrator.
  </p>
  <div class="sigs"><div>Employee signature</div><div>Authorized signature</div><div>Date</div></div>
</div>
</body></html>

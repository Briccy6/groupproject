<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_auth('admin', 'hr');

$q = trim($_GET['q'] ?? '');
$dept = (int)($_GET['dept'] ?? 0);
$status = $_GET['status'] ?? '';

$where = ['1=1']; $params = [];
if ($q !== '') { $where[]='(e.first_name LIKE ? OR e.last_name LIKE ? OR e.employee_code LIKE ?)';
    array_push($params, "%$q%","%$q%","%$q%"); }
if ($dept)   { $where[]='e.department_id=?'; $params[]=$dept; }
if ($status) { $where[]='e.employment_status=?'; $params[]=$status; }
$whereSql = implode(' AND ',$where);

$rows = $pdo->prepare("SELECT e.*, d.name dept_name, p.title pos_title
    FROM employees e LEFT JOIN departments d ON d.id=e.department_id
    LEFT JOIN positions p ON p.id=e.position_id WHERE $whereSql
    ORDER BY d.name, e.last_name");
$rows->execute($params); $rows = $rows->fetchAll();
?><!doctype html>
<html><head><meta charset="utf-8"><title>Staff directory</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<style>
  body{font-family:'Segoe UI',Arial,sans-serif;color:#1c2733;margin:0;background:#eef2f6}
  .sheet{max-width:980px;margin:24px auto;background:#fff;padding:32px;border:1px solid #dde3ea}
  .hd{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:3px solid #1d5f8a;padding-bottom:14px}
  .brand{font-size:19px;font-weight:700;color:#1d5f8a}.brand small{display:block;font-size:10.5px;color:#6b7684;font-weight:400;letter-spacing:.08em;text-transform:uppercase}
  table{width:100%;border-collapse:collapse;font-size:12.5px;margin-top:18px}
  th{background:#1d5f8a;color:#fff;text-align:left;padding:8px 10px;font-size:10.5px;text-transform:uppercase;letter-spacing:.05em}
  td{padding:8px 10px;border-bottom:1px solid #eef1f5}
  .bar{display:flex;gap:8px;justify-content:flex-end;margin-bottom:14px}
  .btn{padding:8px 14px;border-radius:6px;border:1px solid #ccd5df;background:#fff;cursor:pointer;font-size:13px;text-decoration:none;color:#1c2733}
  .btn.primary{background:#1d5f8a;color:#fff;border-color:#1d5f8a}
  input,select{padding:7px 10px;border:1px solid #ccd5df;border-radius:6px;font:inherit;font-size:13px}
  @media print{.bar,.filters{display:none}body{background:#fff}.sheet{margin:0;border:none;max-width:none}}
</style></head><body>
<div class="bar">
  <a class="btn" href="<?= e(url('employees/index.php')) ?>">← Back</a>
  <button class="btn primary" onclick="window.print()">Print directory</button>
</div>
<div class="sheet">
  <div class="hd"><div class="brand">PeopleCore<small>Staff directory</small></div>
    <div style="font-size:12px;color:#6b7684;text-align:right">Generated <?= date('d M Y') ?><br><?= count($rows) ?> employees</div></div>
  <form class="filters bar" method="get" style="justify-content:flex-start;margin-top:14px">
    <input name="q" value="<?= e($q) ?>" placeholder="Search name or code">
    <select name="dept"><option value="0">All departments</option>
      <?php foreach($pdo->query('SELECT id,name FROM departments ORDER BY name') as $d): ?>
        <option value="<?= $d['id'] ?>" <?= $dept===(int)$d['id']?'selected':'' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
    <select name="status"><option value="">All statuses</option>
      <?php foreach(['Active','Inactive','On Leave','Suspended'] as $s): ?><option <?= $status===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?></select>
    <button class="btn">Filter</button>
  </form>
  <table>
    <thead><tr><th>Code</th><th>Name</th><th>Department</th><th>Position</th><th>Email</th><th>Phone</th><th>Location</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><?= e($r['employee_code']) ?></td><td><strong><?= e(trim($r['first_name'].' '.$r['last_name'])) ?></strong></td>
        <td><?= e($r['dept_name'] ?? '—') ?></td><td><?= e($r['pos_title'] ?? '—') ?></td>
        <td><?= e($r['email']) ?></td><td><?= e($r['phone'] ?? '—') ?></td>
        <td><?= e(trim(($r['district'] ?? '') . ', ' . ($r['province'] ?? ''), ', ')) ?: '—' ?></td>
        <td><?= e($r['employment_status']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
</body></html>

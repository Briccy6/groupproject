<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_auth('admin', 'hr');

$q       = trim($_GET['q'] ?? '');
$dept    = (int)($_GET['dept'] ?? 0);
$status  = $_GET['status'] ?? '';
$type    = $_GET['type'] ?? '';
$page    = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;

$where = ['1=1']; $params = [];
if ($q !== '') {
    $where[] = '(e.first_name LIKE ? OR e.last_name LIKE ? OR e.email LIKE ? OR e.employee_code LIKE ? OR e.phone LIKE ?)';
    $like = "%$q%";
    array_push($params, $like, $like, $like, $like, $like);
}
if ($dept)   { $where[] = 'e.department_id = ?'; $params[] = $dept; }
if ($status) { $where[] = 'e.employment_status = ?'; $params[] = $status; }
if ($type)   { $where[] = 'e.employment_type = ?'; $params[] = $type; }
$whereSql = implode(' AND ', $where);

$count = $pdo->prepare("SELECT COUNT(*) FROM employees e WHERE $whereSql");
$count->execute($params);
$total = (int)$count->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page = min($page, $pages);

$stmt = $pdo->prepare("SELECT e.*, d.name dept_name, p.title pos_title
    FROM employees e
    LEFT JOIN departments d ON d.id = e.department_id
    LEFT JOIN positions p ON p.id = e.position_id
    WHERE $whereSql ORDER BY e.last_name, e.first_name
    LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
$stmt->execute($params);
$rows = $stmt->fetchAll();

$departments = $pdo->query('SELECT id,name FROM departments ORDER BY name')->fetchAll();

$pageTitle = 'Employees';
$activeNav = 'employees';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div><h2>Employees</h2><p><?= $total ?> record<?= $total === 1 ? '' : 's' ?><?= $q || $dept || $status || $type ? ' matching current filters' : '' ?></p></div>
  <a class="btn btn-primary" href="create.php">+ Register employee</a>
</div>

<?php foreach (['success' => 'alert-success', 'danger' => 'alert-danger', 'warning' => 'alert-warning'] as $k => $cls):
    if ($m = flash($k)): ?><div class="alert <?= $cls ?>"><?= e($m) ?></div><?php endif; ?>
<?php endforeach; ?>

<div class="card card-pad" style="margin-bottom:16px">
  <form class="filters" method="get">
    <div class="field grow">
      <label class="f_label">Search</label>
      <input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Name, code, email or phone">
    </div>
    <div class="field">
      <label class="f_label">Department</label>
      <select class="form-select" name="dept">
        <option value="">All departments</option>
        <?php foreach ($departments as $d): ?>
          <option value="<?= $d['id'] ?>" <?= $dept == $d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label class="f_label">Status</label>
      <select class="form-select" name="status">
        <option value="">All statuses</option>
        <?php foreach (['Active','Inactive','On Leave','Suspended'] as $s): ?>
          <option <?= $status === $s ? 'selected' : '' ?>><?= $s ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label class="f_label">Type</label>
      <select class="form-select" name="type">
        <option value="">All types</option>
        <?php foreach (['Permanent','Contract','Part-time','Intern','Probation'] as $t): ?>
          <option <?= $type === $t ? 'selected' : '' ?>><?= $t ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <button class="btn btn-outline">Filter</button>
    <a class="btn btn-outline" href="index.php">Reset</a>
  </form>
</div>

<div class="table-wrap">
  <div class="table-scroll"><table class="data">
    <thead><tr>
      <th>Employee</th><th>Code</th><th>Department</th><th>Position</th>
      <th>Type</th><th>Status</th><th>Hired</th><th class="num">Basic salary</th><th>Actions</th>
    </tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><div class="person"><span class="avatar"><?= e(emp_initials($r)) ?></span>
          <div><div class="p-name"><?= e(emp_name($r)) ?></div><div class="p-sub"><?= e($r['email']) ?></div></div></div></td>
        <td class="mono"><?= e($r['employee_code']) ?></td>
        <td><?= e($r['dept_name'] ?? '—') ?></td>
        <td><?= e($r['pos_title'] ?? '—') ?></td>
        <td><?= e($r['employment_type']) ?></td>
        <td><?= status_badge($r['employment_status']) ?></td>
        <td class="text-nowrap"><?= fmt_date($r['hire_date']) ?></td>
        <td class="num mono"><?= number_format((float)$r['basic_salary']) ?></td>
        <td class="text-nowrap">
          <div class="actions">
            <a class="btn btn-outline btn-sm" href="view.php?id=<?= $r['id'] ?>">View</a>
            <a class="btn btn-outline btn-sm" href="edit.php?id=<?= $r['id'] ?>">Edit</a>
            <form class="inline-form" method="post" action="delete.php"
                  onsubmit="return confirm('<?= $r['employment_status'] === 'Active' ? 'Deactivate' : 'Delete' ?> <?= e(emp_name($r)) ?>? This affects payroll and attendance visibility.') ?>">
              <input type="hidden" name="id" value="<?= $r['id'] ?>">
              <input type="hidden" name="mode" value="<?= $r['employment_status'] === 'Active' ? 'deactivate' : 'delete' ?>">
              <button class="btn btn-sm <?= $r['employment_status'] === 'Active' ? 'btn-outline' : 'btn-danger' ?>">
                <?= $r['employment_status'] === 'Active' ? 'Deactivate' : 'Delete' ?>
              </button>
            </form>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?>
      <tr><td colspan="9"><div class="empty">No employees found. Try adjusting the filters or register a new employee.</div></td></tr>
    <?php endif; ?>
    </tbody>
  </table></div>
</div>

<?php if ($pages > 1): ?>
<div class="d-flex justify-between align-center mt-3">
  <span class="text-muted" style="font-size:13px">Page <?= $page ?> of <?= $pages ?></span>
  <div class="actions">
    <?php for ($p = max(1, $page - 2); $p <= min($pages, $page + 2); $p++): ?>
      <a class="btn btn-sm <?= $p === $page ? 'btn-primary' : 'btn-outline' ?>"
         href="?<?= http_build_query(array_merge($_GET, ['page' => $p])) ?>"><?= $p ?></a>
    <?php endfor; ?>
  </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>

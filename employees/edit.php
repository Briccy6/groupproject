<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_auth('admin', 'hr');
require_once __DIR__ . '/_save.php';

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM employees WHERE id=?');
$stmt->execute([$id]);
$emp = $stmt->fetch();
if (!$emp) { http_response_code(404); exit('Employee not found.'); }

$departments = $pdo->query('SELECT id,name FROM departments ORDER BY name')->fetchAll();
$positions   = $pdo->query('SELECT id,title,department_id FROM positions ORDER BY title')->fetchAll();

$errors = [];
$f = $emp;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$data, $errors] = employee_validate_post($pdo, $_POST, $id);
    [$photo, $photoErr] = employee_handle_photo($_FILES['photo'] ?? []);
    if ($photoErr) $errors['photo'] = $photoErr;
    if (!$errors) {
        if ($photo) {
            if (!empty($emp['photo'])) @unlink(__DIR__ . '/../uploads/employees/' . basename($emp['photo']));
            $data['photo'] = $photo;
        }
        $sets = implode(',', array_map(fn($c) => "$c=?", array_keys($data)));
        $pdo->prepare("UPDATE employees SET $sets WHERE id=?")->execute(array_merge(array_values($data), [$id]));
        log_activity('update', 'employee', $id, emp_name($data));
        flash('success', 'Employee record updated.');
        header('Location: view.php?id=' . $id); exit;
    }
    $f = array_merge($emp, $data);
}

$photoUrl = !empty($emp['photo']) ? url('uploads/employees/' . basename($emp['photo'])) : null;
$pageTitle = 'Edit ' . emp_name($emp);
$activeNav = 'employees';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h2>Edit employee</h2><p><?= e($emp['employee_code']) ?> · <?= e(emp_name($emp)) ?></p></div></div>
<div class="card card-pad" style="max-width:960px">
  <?php foreach ($errors as $k => $m): ?><div class="alert alert-danger"><?= e($m) ?></div><?php endforeach; ?>
  <input type="hidden" name="id" value="<?= $id ?>" form="empForm">
  <?php $empId = $id; require __DIR__ . '/_form.php'; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

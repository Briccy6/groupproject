<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_auth('admin', 'hr');
require_once __DIR__ . '/_save.php';

$departments = $pdo->query('SELECT id,name FROM departments ORDER BY name')->fetchAll();
$positions   = $pdo->query('SELECT id,title,department_id FROM positions ORDER BY title')->fetchAll();

$errors = [];
$f = array_merge([
    'first_name'=>'','last_name'=>'','gender'=>'','date_of_birth'=>'','national_id'=>'',
    'email'=>'','phone'=>'','province'=>'','district'=>'','sector'=>'','cell'=>'','village'=>'',
    'department_id'=>'','position_id'=>'','employment_type'=>'Permanent','employment_status'=>'Active',
    'hire_date'=>date('Y-m-d'),'basic_salary'=>'','emergency_contact_name'=>'',
    'emergency_contact_phone'=>'','address'=>'','notes'=>'',
], $_POST);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$data, $errors] = employee_validate_post($pdo, $_POST);
    [$photo, $photoErr] = employee_handle_photo($_FILES['photo'] ?? []);
    if ($photoErr) $errors['photo'] = $photoErr;
    if (!$errors) {
        if ($photo) $data['photo'] = $photo;
        $cols = array_keys($data);
        $code = 'EMP-' . str_pad((string)((int)$pdo->query('SELECT COALESCE(MAX(id),0)+1 FROM employees')->fetchColumn()), 4, '0', STR_PAD_LEFT);
        $stmt = $pdo->prepare('INSERT INTO employees(employee_code,' . implode(',', $cols) . ') VALUES(?,' . rtrim(str_repeat('?,', count($cols)), ',') . ')');
        $stmt->execute(array_merge([$code], array_values($data)));
        $newId = (int)$pdo->lastInsertId();
        log_activity('create', 'employee', $newId, emp_name($data) . ' (' . $data['email'] . ')');
        flash('success', 'Employee ' . emp_name($data) . ' registered successfully.');
        header('Location: index.php'); exit;
    }
    $f = array_merge($f, $data);
}

$pageTitle = 'Register employee';
$activeNav = 'employees';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h2>Register employee</h2><p>Add a new staff member to the system.</p></div></div>
<div class="card card-pad" style="max-width:960px">
  <?php foreach ($errors as $k => $m): ?><div class="alert alert-danger"><?= e($m) ?></div><?php endforeach; ?>
  <?php require __DIR__ . '/_form.php'; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

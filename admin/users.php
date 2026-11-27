<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_auth('admin');

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'create') {
        $name = trim($_POST['name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? ''));
        $pass = $_POST['password'] ?? ''; $role = $_POST['role'] ?? 'employee';
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 8) {
            $errors[] = 'Name, valid email and password (min 8 chars) are required.';
        } elseif (!in_array($role, ['admin','hr','employee'], true)) {
            $errors[] = 'Invalid role.';
        } else {
            try {
                $pdo->prepare('INSERT INTO users(name,email,password,role,is_active) VALUES(?,?,?,?,1)')
                    ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT), $role]);
                log_activity('create', 'user', (int)$pdo->lastInsertId(), "$name ($role)");
                flash('success', 'User account created.');
            } catch (PDOException $e) { $errors[] = 'That email is already registered.'; }
        }
    } elseif ($action === 'toggle') {
        $uid = (int)$_POST['id'];
        if ($uid !== (int)current_user()['id']) {
            $pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE id=?')->execute([$uid]);
            log_activity('toggle_user', 'user', $uid);
            flash('success', 'Account status updated.');
        } else $errors[] = 'You cannot deactivate your own account.';
    } elseif ($action === 'reset') {
        $uid = (int)$_POST['id']; $pass = $_POST['password'] ?? '';
        if (strlen($pass) >= 8) {
            $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([password_hash($pass, PASSWORD_DEFAULT), $uid]);
            log_activity('reset_password', 'user', $uid);
            flash('success', 'Password updated.');
        } else $errors[] = 'Password must be at least 8 characters.';
    } elseif ($action === 'role') {
        $uid = (int)$_POST['id']; $role = $_POST['role'] ?? '';
        if (in_array($role, ['admin','hr','employee'], true) && $uid !== (int)current_user()['id']) {
            $pdo->prepare('UPDATE users SET role=? WHERE id=?')->execute([$role, $uid]);
            log_activity('change_role', 'user', $uid, "role=$role");
            flash('success', 'Role updated.');
        } else $errors[] = 'Cannot change your own role.';
    } elseif ($action === 'link') {
        $uid = (int)$_POST['user_id']; $eid = (int)$_POST['employee_id'];
        $pdo->prepare('UPDATE employees SET user_id=NULL WHERE user_id=?')->execute([$uid]);
        $pdo->prepare('UPDATE employees SET user_id=? WHERE id=?')->execute([$uid, $eid]);
        $pdo->prepare("UPDATE users SET employee_id=?, role='employee' WHERE id=?")->execute([$eid, $uid]);
        log_activity('link_employee', 'user', $uid, "linked employee #$eid");
        flash('success', 'Employee account linked.');
    }
    header('Location: users.php'); exit;
}

$users = $pdo->query('SELECT u.*, e.employee_code FROM users u LEFT JOIN employees e ON e.id=u.employee_id ORDER BY u.id')->fetchAll();
$employees = $pdo->query("SELECT id, employee_code, first_name, last_name FROM employees WHERE user_id IS NULL ORDER BY last_name")->fetchAll();

$pageTitle = 'User accounts';
$activeNav = 'users';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h2>User accounts</h2><p>Roles: <strong>admin</strong> (full access), <strong>hr</strong> (HR operations), <strong>employee</strong> (self-service).</p></div></div>
<?php foreach (['success'=>'alert-success','danger'=>'alert-danger','warning'=>'alert-warning'] as $k=>$cls):
    if ($m = flash($k)): ?><div class="alert <?= $cls ?>"><?= e($m) ?></div><?php endif; ?>
<?php endforeach; ?>
<?php foreach ($errors as $m): ?><div class="alert alert-danger"><?= e($m) ?></div><?php endforeach; ?>

<div class="grid" style="grid-template-columns:1fr 2fr">
  <div class="card card-pad">
    <h3 class="card-title">Create account</h3>
    <form method="post">
      <input type="hidden" name="action" value="create">
      <div class="field"><label class="f_label">Full name</label><input class="form-control" name="name" required></div>
      <div class="field"><label class="f_label">Email</label><input class="form-control" type="email" name="email" required></div>
      <div class="field"><label class="f_label">Temporary password</label><input class="form-control" type="password" name="password" minlength="8" required><div class="hint">Min. 8 characters.</div></div>
      <div class="field"><label class="f_label">Role</label>
        <select class="form-select" name="role">
          <option value="employee">Employee (self-service)</option>
          <option value="hr">HR Manager</option>
          <option value="admin">Super Administrator</option>
        </select></div>
      <button class="btn btn-primary btn-block">Create account</button>
    </form>
  </div>

  <div class="card">
    <div class="table-scroll"><table class="data">
      <thead><tr><th>User</th><th>Email</th><th>Role</th><th>Linked employee</th><th>Status</th><th>Last login</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($users as $u): ?>
        <tr>
          <td><div class="person"><span class="avatar"><?= e(emp_initials(['first_name'=>$u['name'],'last_name'=>''])) ?></span><div class="p-name"><?= e($u['name']) ?></div></div></td>
          <td><?= e($u['email']) ?></td>
          <td><form class="inline-form" method="post" style="display:flex;gap:6px">
            <input type="hidden" name="action" value="role"><input type="hidden" name="id" value="<?= $u['id'] ?>">
            <select class="form-select" name="role" style="width:auto;padding:4px 8px;font-size:12.5px" <?= $u['id']===(int)current_user()['id']?'disabled':'' ?>>
              <?php foreach (['admin'=>'Admin','hr'=>'HR','employee'=>'Employee'] as $rv=>$rl): ?>
                <option value="<?= $rv ?>" <?= $u['role']===$rv?'selected':'' ?>><?= $rl ?></option>
              <?php endforeach; ?>
            </select>
            <?php if ($u['id'] !== (int)current_user()['id']): ?><button class="btn btn-outline btn-sm">Set</button><?php endif; ?>
          </form></td>
          <td><?= $u['employee_code'] ? e($u['employee_code']) : '<span class="text-muted">—</span>' ?></td>
          <td><?= $u['is_active'] ? '<span class="badge badge-success">Active</span>' : '<span class="badge badge-danger">Disabled</span>' ?></td>
          <td class="text-muted" style="font-size:12px"><?= fmt_dt($u['last_login_at']) ?></td>
          <td><div class="actions">
            <?php if ($u['id'] !== (int)current_user()['id']): ?>
            <form class="inline-form" method="post" onsubmit="return confirm('<?= $u['is_active']?'Deactivate':'Reactivate' ?> this account?')">
              <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $u['id'] ?>">
              <button class="btn btn-outline btn-sm"><?= $u['is_active']?'Disable':'Enable' ?></button></form>
            <form class="inline-form" method="post" onsubmit="var p=prompt('Enter new password (min 8 chars):');if(!p||p.length<8){alert('Password must be at least 8 characters.');return false;}this.password.value=p;return true;">
              <input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= $u['id'] ?>">
              <input type="hidden" name="password" value="">
              <button class="btn btn-outline btn-sm">Reset pwd</button></form>
            <?php endif; ?>
          </div></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  </div>
</div>

<?php if ($employees): ?>
<div class="card card-pad mt-3">
  <h3 class="card-title">Link an employee record to a user account</h3>
  <form method="post" class="filters">
    <input type="hidden" name="action" value="link">
    <div class="field"><label class="f_label">User</label>
      <select class="form-select" name="user_id" required>
        <?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>"><?= e($u['name']) ?> (<?= e($u['email']) ?>)</option><?php endforeach; ?>
      </select></div>
    <div class="field grow"><label class="f_label">Employee</label>
      <select class="form-select" name="employee_id" required>
        <?php foreach ($employees as $e): ?><option value="<?= $e['id'] ?>"><?= e(emp_name($e)) ?> — <?= e($e['employee_code']) ?></option><?php endforeach; ?>
      </select></div>
    <button class="btn btn-outline">Link</button>
  </form>
  <p class="hint">Linked employee accounts get self-service access to their own profile, leave and payslips.</p>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>

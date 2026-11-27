<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_auth('admin', 'hr');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $desc = trim($_POST['description'] ?? '') ?: null;
        if ($name === '') flash('danger', 'Department name is required.');
        else {
            try {
                if ($id) {
                    $pdo->prepare('UPDATE departments SET name=?, description=? WHERE id=?')->execute([$name,$desc,$id]);
                } else {
                    $pdo->prepare('INSERT INTO departments(name,description) VALUES(?,?)')->execute([$name,$desc]);
                }
                log_activity($id?'update':'create','department',$id ?: (int)$pdo->lastInsertId(),$name);
                flash('success','Department saved.');
            } catch (PDOException $e) { flash('danger','A department with that name already exists.'); }
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        $used = (int)$pdo->query("SELECT COUNT(*) FROM employees WHERE department_id=$id")->fetchColumn()
              + (int)$pdo->query("SELECT COUNT(*) FROM positions WHERE department_id=$id")->fetchColumn();
        if ($used > 0) flash('warning','Cannot delete: department is in use.');
        else { $pdo->prepare('DELETE FROM departments WHERE id=?')->execute([$id]); log_activity('delete','department',$id); flash('success','Department deleted.'); }
    }
    header('Location: departments.php'); exit;
}

$edit = null;
if (isset($_GET['edit'])) {
    $s = $pdo->prepare('SELECT * FROM departments WHERE id=?'); $s->execute([(int)$_GET['edit']]); $edit = $s->fetch();
}
$rows = $pdo->query('SELECT d.*, (SELECT COUNT(*) FROM employees e WHERE e.department_id=d.id) emp_count,
    (SELECT COUNT(*) FROM positions p WHERE p.department_id=d.id) pos_count
    FROM departments d ORDER BY d.name')->fetchAll();

$pageTitle = 'Departments'; $activeNav = 'departments';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h2>Departments</h2><p><?= count($rows) ?> departments</p></div></div>
<?php foreach (['success'=>'alert-success','danger'=>'alert-danger','warning'=>'alert-warning'] as $k=>$cls):
    if ($m = flash($k)): ?><div class="alert <?= $cls ?>"><?= e($m) ?></div><?php endif; ?>
<?php endforeach; ?>
<div class="grid" style="grid-template-columns:1fr 2fr">
  <div class="card card-pad">
    <h3 class="card-title"><?= $edit ? 'Edit department' : 'New department' ?></h3>
    <form method="post">
      <input type="hidden" name="action" value="save">
      <?php if ($edit): ?><input type="hidden" name="id" value="<?= $edit['id'] ?>"><?php endif; ?>
      <div class="field"><label class="f_label">Name</label><input class="form-control" name="name" value="<?= e($edit['name'] ?? '') ?>" required></div>
      <div class="field"><label class="f_label">Description</label><input class="form-control" name="description" value="<?= e($edit['description'] ?? '') ?>"></div>
      <div class="actions"><button class="btn btn-primary"><?= $edit ? 'Save' : 'Add' ?></button>
        <?php if ($edit): ?><a class="btn btn-outline" href="departments.php">Cancel</a><?php endif; ?></div>
    </form>
  </div>
  <div class="card"><div class="table-scroll"><table class="data">
    <thead><tr><th>Name</th><th>Description</th><th class="num">Employees</th><th class="num">Positions</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><strong><?= e($r['name']) ?></strong></td><td class="text-muted"><?= e($r['description'] ?? '—') ?></td>
        <td class="num"><?= $r['emp_count'] ?></td><td class="num"><?= $r['pos_count'] ?></td>
        <td class="text-nowrap"><div class="actions">
          <a class="btn btn-outline btn-sm" href="?edit=<?= $r['id'] ?>">Edit</a>
          <form class="inline-form" method="post" onsubmit="return confirm('Delete this department?')">
            <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>">
            <button class="btn btn-danger btn-sm">Delete</button></form>
        </div></td></tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

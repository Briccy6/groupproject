<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_auth('admin', 'hr');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $dept = (int)($_POST['department_id'] ?? 0) ?: null;
        $desc = trim($_POST['description'] ?? '') ?: null;
        if ($title === '') flash('danger', 'Position title is required.');
        else {
            try {
                if ($id) $pdo->prepare('UPDATE positions SET title=?, department_id=?, description=? WHERE id=?')->execute([$title,$dept,$desc,$id]);
                else $pdo->prepare('INSERT INTO positions(title,department_id,description) VALUES(?,?,?)')->execute([$title,$dept,$desc]);
                log_activity($id?'update':'create','position',$id ?: (int)$pdo->lastInsertId(),$title);
                flash('success','Position saved.');
            } catch (PDOException $e) { flash('danger','A position with that title already exists.'); }
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        $used = (int)$pdo->query("SELECT COUNT(*) FROM employees WHERE position_id=$id")->fetchColumn();
        if ($used > 0) flash('warning','Cannot delete: position is assigned to employees.');
        else { $pdo->prepare('DELETE FROM positions WHERE id=?')->execute([$id]); log_activity('delete','position',$id); flash('success','Position deleted.'); }
    }
    header('Location: positions.php'); exit;
}

$edit = null;
if (isset($_GET['edit'])) {
    $s = $pdo->prepare('SELECT * FROM positions WHERE id=?'); $s->execute([(int)$_GET['edit']]); $edit = $s->fetch();
}
$departments = $pdo->query('SELECT id,name FROM departments ORDER BY name')->fetchAll();
$rows = $pdo->query('SELECT p.*, d.name dept_name, (SELECT COUNT(*) FROM employees e WHERE e.position_id=p.id) emp_count
    FROM positions p LEFT JOIN departments d ON d.id=p.department_id ORDER BY d.name, p.title')->fetchAll();

$pageTitle = 'Positions'; $activeNav = 'positions';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h2>Positions</h2><p><?= count($rows) ?> positions</p></div></div>
<?php foreach (['success'=>'alert-success','danger'=>'alert-danger','warning'=>'alert-warning'] as $k=>$cls):
    if ($m = flash($k)): ?><div class="alert <?= $cls ?>"><?= e($m) ?></div><?php endif; ?>
<?php endforeach; ?>
<div class="grid" style="grid-template-columns:1fr 2fr">
  <div class="card card-pad">
    <h3 class="card-title"><?= $edit ? 'Edit position' : 'New position' ?></h3>
    <form method="post">
      <input type="hidden" name="action" value="save">
      <?php if ($edit): ?><input type="hidden" name="id" value="<?= $edit['id'] ?>"><?php endif; ?>
      <div class="field"><label class="f_label">Title</label><input class="form-control" name="title" value="<?= e($edit['title'] ?? '') ?>" required></div>
      <div class="field"><label class="f_label">Department</label>
        <select class="form-select" name="department_id"><option value="">—</option>
          <?php foreach ($departments as $d): ?><option value="<?= $d['id'] ?>" <?= (int)($edit['department_id'] ?? 0)===(int)$d['id']?'selected':'' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
        </select></div>
      <div class="field"><label class="f_label">Description</label><input class="form-control" name="description" value="<?= e($edit['description'] ?? '') ?>"></div>
      <div class="actions"><button class="btn btn-primary"><?= $edit ? 'Save' : 'Add' ?></button>
        <?php if ($edit): ?><a class="btn btn-outline" href="positions.php">Cancel</a><?php endif; ?></div>
    </form>
  </div>
  <div class="card"><div class="table-scroll"><table class="data">
    <thead><tr><th>Title</th><th>Department</th><th>Description</th><th class="num">Employees</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><strong><?= e($r['title']) ?></strong></td><td><?= e($r['dept_name'] ?? '—') ?></td>
        <td class="text-muted"><?= e($r['description'] ?? '—') ?></td><td class="num"><?= $r['emp_count'] ?></td>
        <td class="text-nowrap"><div class="actions">
          <a class="btn btn-outline btn-sm" href="?edit=<?= $r['id'] ?>">Edit</a>
          <form class="inline-form" method="post" onsubmit="return confirm('Delete this position?')">
            <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>">
            <button class="btn btn-danger btn-sm">Delete</button></form>
        </div></td></tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

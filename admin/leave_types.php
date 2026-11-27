<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_auth('admin', 'hr');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $paid = isset($_POST['is_paid']) ? 1 : 0;
        $days = max(0, (float)($_POST['annual_days'] ?? 0));
        if ($name === '') flash('danger', 'Leave type name is required.');
        else {
            try {
                if ($id) $pdo->prepare('UPDATE leave_types SET name=?,is_paid=?,annual_days=? WHERE id=?')->execute([$name,$paid,$days,$id]);
                else $pdo->prepare('INSERT INTO leave_types(name,is_paid,annual_days) VALUES(?,?,?)')->execute([$name,$paid,$days]);
                log_activity($id?'update':'create','leave_type',$id ?: (int)$pdo->lastInsertId(),$name);
                flash('success','Leave type saved.');
            } catch (PDOException $e) { flash('danger','A leave type with that name already exists.'); }
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['id'];
        $used = (int)$pdo->query("SELECT COUNT(*) FROM leave_requests WHERE leave_type_id=$id")->fetchColumn();
        if ($used > 0) flash('warning','Cannot delete: leave type has requests.');
        else { $pdo->prepare('DELETE FROM leave_types WHERE id=?')->execute([$id]); log_activity('delete','leave_type',$id); flash('success','Leave type deleted.'); }
    }
    header('Location: leave_types.php'); exit;
}

$edit = null;
if (isset($_GET['edit'])) {
    $s = $pdo->prepare('SELECT * FROM leave_types WHERE id=?'); $s->execute([(int)$_GET['edit']]); $edit = $s->fetch();
}
$rows = $pdo->query('SELECT lt.*, (SELECT COUNT(*) FROM leave_requests lr WHERE lr.leave_type_id=lt.id) req_count FROM leave_types lt ORDER BY lt.name')->fetchAll();

$pageTitle = 'Leave types'; $activeNav = 'leave_types';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h2>Leave types</h2><p>Paid flag and annual allowance per type.</p></div></div>
<?php foreach (['success'=>'alert-success','danger'=>'alert-danger','warning'=>'alert-warning'] as $k=>$cls):
    if ($m = flash($k)): ?><div class="alert <?= $cls ?>"><?= e($m) ?></div><?php endif; ?>
<?php endforeach; ?>
<div class="grid" style="grid-template-columns:1fr 2fr">
  <div class="card card-pad">
    <h3 class="card-title"><?= $edit ? 'Edit leave type' : 'New leave type' ?></h3>
    <form method="post">
      <input type="hidden" name="action" value="save">
      <?php if ($edit): ?><input type="hidden" name="id" value="<?= $edit['id'] ?>"><?php endif; ?>
      <div class="field"><label class="f_label">Name</label><input class="form-control" name="name" value="<?= e($edit['name'] ?? '') ?>" required></div>
      <div class="field"><label class="f_label">Annual days allowed</label><input class="form-control" type="number" step="0.5" min="0" name="annual_days" value="<?= e($edit['annual_days'] ?? 0) ?>"></div>
      <div class="field"><label style="display:flex;gap:8px;align-items:center;font-size:13.5px;font-weight:500">
        <input type="checkbox" name="is_paid" <?= !empty($edit['is_paid']) || !$edit ? 'checked' : '' ?>> Paid leave</label></div>
      <div class="actions"><button class="btn btn-primary"><?= $edit ? 'Save' : 'Add' ?></button>
        <?php if ($edit): ?><a class="btn btn-outline" href="leave_types.php">Cancel</a><?php endif; ?></div>
    </form>
  </div>
  <div class="card"><div class="table-scroll"><table class="data">
    <thead><tr><th>Name</th><th class="num">Days / year</th><th>Paid</th><th class="num">Requests</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><strong><?= e($r['name']) ?></strong></td>
        <td class="num"><?= rtrim(rtrim(number_format((float)$r['annual_days'],1),'0'),'.') ?></td>
        <td><?= $r['is_paid'] ? '<span class="badge badge-success">Paid</span>' : '<span class="badge badge-secondary">Unpaid</span>' ?></td>
        <td class="num"><?= $r['req_count'] ?></td>
        <td class="text-nowrap"><div class="actions">
          <a class="btn btn-outline btn-sm" href="?edit=<?= $r['id'] ?>">Edit</a>
          <form class="inline-form" method="post" onsubmit="return confirm('Delete this leave type?')">
            <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>">
            <button class="btn btn-danger btn-sm">Delete</button></form>
        </div></td></tr>
    <?php endforeach; ?>
    </tbody></table></div></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>

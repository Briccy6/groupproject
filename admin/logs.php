<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_auth('admin');

$q = trim($_GET['q'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;

$where = ['1=1']; $params = [];
if ($q !== '') { $where[] = '(l.action LIKE ? OR l.details LIKE ? OR u.name LIKE ?)';
    array_push($params, "%$q%","%$q%","%$q%"); }
$whereSql = implode(' AND ', $where);

$c = $pdo->prepare("SELECT COUNT(*) FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id WHERE $whereSql");
$c->execute($params); $total = (int)$c->fetchColumn();
$pages = max(1, (int)ceil($total/$perPage)); $page = min($page,$pages);

$rows = $pdo->prepare("SELECT l.*, u.name user_name, u.role user_role
    FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id
    WHERE $whereSql ORDER BY l.id DESC LIMIT $perPage OFFSET " . (($page-1)*$perPage));
$rows->execute($params); $rows = $rows->fetchAll();

$pageTitle = 'Activity log'; $activeNav = 'logs';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head"><div><h2>Activity log</h2><p><?= $total ?> entries — audit trail of system actions.</p></div></div>
<div class="card card-pad" style="margin-bottom:16px">
  <form class="filters" method="get">
    <div class="field grow"><label class="f_label">Search</label>
      <input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Action, details or user"></div>
    <button class="btn btn-outline">Filter</button>
  </form>
</div>
<div class="table-wrap"><div class="table-scroll"><table class="data">
  <thead><tr><th>When</th><th>User</th><th>Role</th><th>Action</th><th>Entity</th><th>Details</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td class="text-nowrap"><?= fmt_dt($r['created_at']) ?></td>
        <td><?= e($r['user_name'] ?? 'System') ?></td>
        <td><span class="badge badge-secondary"><?= e(ucfirst($r['user_role'] ?? '—')) ?></span></td>
        <td><code style="font-size:12px"><?= e($r['action']) ?></code></td>
        <td><?= $r['entity'] ? e($r['entity']) . ($r['entity_id'] ? ' #'.$r['entity_id'] : '') : '—' ?></td>
        <td class="text-muted"><?= e($r['details'] ?? '') ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6"><div class="empty">No activity recorded yet.</div></td></tr><?php endif; ?>
  </tbody></table></div></div>
<?php if ($pages > 1): ?>
<div class="d-flex justify-between align-center mt-3">
  <span class="text-muted" style="font-size:13px">Page <?= $page ?> of <?= $pages ?></span>
  <div class="actions">
    <?php for ($p=max(1,$page-2);$p<=min($pages,$page+2);$p++): ?>
      <a class="btn btn-sm <?= $p===$page?'btn-primary':'btn-outline' ?>" href="?<?= http_build_query(array_merge($_GET,['page'=>$p])) ?>"><?= $p ?></a>
    <?php endfor; ?>
  </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>

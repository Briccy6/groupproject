<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';

$scope = scoped_employee_id();
$meId = (int)(current_user()['id'] ?? 0);
$canReview = is_hr();
$isEmployee = current_user()['role'] === 'employee';

// ---------- Approve / reject ----------
if ($canReview && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review_id'])) {
    $rid = (int)$_POST['review_id'];
    $decision = $_POST['decision'] ?? '';
    $note = trim($_POST['review_note'] ?? '');
    if (in_array($decision, ['Approved','Rejected'], true)) {
        $pdo->prepare('UPDATE leave_requests SET status=?, reviewed_by=?, reviewed_at=NOW(), review_note=? WHERE id=? AND status=\'Pending\'')
            ->execute([$decision, $meId, $note ?: null, $rid]);
        log_activity(strtolower($decision), 'leave_request', $rid, $note ?: null);
        flash('success', 'Leave request ' . strtolower($decision) . '.');
        // keep employee status in sync when leave is current/upcoming
        $lv = $pdo->prepare('SELECT employee_id,start_date,end_date,status FROM leave_requests WHERE id=?');
        $lv->execute([$rid]);
        if ($l = $lv->fetch()) {
            $today = date('Y-m-d');
            if ($decision === 'Approved' && $l['start_date'] <= $today && $l['end_date'] >= $today) {
                $pdo->prepare("UPDATE employees SET employment_status='On Leave' WHERE id=?")->execute([$l['employee_id']]);
            } elseif ($l['end_date'] < $today || $decision === 'Rejected') {
                $pdo->prepare("UPDATE employees SET employment_status='Active' WHERE id=? AND employment_status='On Leave'")->execute([$l['employee_id']]);
            }
        }
    }
    header('Location: index.php?' . http_build_query(array_intersect_key($_GET, array_flip(['status','type','employee']))));
    exit;
}

// ---------- Filters ----------
$statusF = $_GET['status'] ?? '';
$typeF   = (int)($_GET['type'] ?? 0);
$empF    = (int)($_GET['employee'] ?? 0);

$where = ['1=1']; $params = [];
if ($statusF) { $where[] = 'lr.status = ?'; $params[] = $statusF; }
if ($typeF)   { $where[] = 'lr.leave_type_id = ?'; $params[] = $typeF; }
if ($empF && !$isEmployee) { $where[] = 'lr.employee_id = ?'; $params[] = $empF; }
if ($scope !== null) { $where[] = 'e.user_id = ?'; $params[] = $meId; }
$whereSql = implode(' AND ', $where);

$cnt = $pdo->prepare("SELECT COUNT(*) FROM leave_requests lr JOIN employees e ON e.id=lr.employee_id WHERE $whereSql");
$cnt->execute($params);
$leaveTotal = (int)$cnt->fetchColumn();
$perPage = 25;
$leavePages = max(1, (int)ceil($leaveTotal / $perPage));
$page = min(max(1, (int)($_GET['page'] ?? 1)), $leavePages);

$rows = $pdo->prepare("SELECT lr.*, lt.name type_name, lt.is_paid, e.employee_code, e.first_name, e.last_name,
    u.name reviewer_name
    FROM leave_requests lr
    JOIN leave_types lt ON lt.id = lr.leave_type_id
    JOIN employees e ON e.id = lr.employee_id
    LEFT JOIN users u ON u.id = lr.reviewed_by
    WHERE $whereSql ORDER BY lr.status='Pending' DESC, lr.start_date DESC
    LIMIT $perPage OFFSET " . (($page - 1) * $perPage));
$rows->execute($params);
$rows = $rows->fetchAll();

$counts = $pdo->query("SELECT status, COUNT(*) c FROM leave_requests lr JOIN employees e ON e.id=lr.employee_id
    WHERE 1=1" . ($scope !== null ? " AND e.user_id=$meId" : '') . " GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);

$types = $pdo->query('SELECT id,name FROM leave_types ORDER BY name')->fetchAll();
$employees = $pdo->query("SELECT id, employee_code, first_name, last_name FROM employees" . ($scope !== null ? " WHERE user_id=$meId" : '') . " ORDER BY last_name")->fetchAll();

$pageTitle = 'Leave requests';
$activeNav = 'leave';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div><h2>Leave requests</h2>
    <p><?= (int)($counts['Pending'] ?? 0) ?> pending · <?= (int)($counts['Approved'] ?? 0) ?> approved · <?= (int)($counts['Rejected'] ?? 0) ?> rejected</p></div>
  <a class="btn btn-primary" href="apply.php">+ Apply for leave</a>
</div>

<?php if ($m = flash('success')): ?><div class="alert alert-success"><?= e($m) ?></div><?php endif; ?>

<div class="card card-pad" style="margin-bottom:16px">
  <form class="filters" method="get">
    <div class="field"><label class="f_label">Status</label>
      <select class="form-select" name="status"><option value="">All</option>
        <?php foreach (['Pending','Approved','Rejected'] as $s): ?><option <?= $statusF===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?></select></div>
    <div class="field"><label class="f_label">Type</label>
      <select class="form-select" name="type"><option value="0">All types</option>
        <?php foreach ($types as $t): ?><option value="<?= $t['id'] ?>" <?= $typeF===(int)$t['id']?'selected':'' ?>><?= e($t['name']) ?></option><?php endforeach; ?></select></div>
    <?php if (!$isEmployee): ?>
    <div class="field grow"><label class="f_label">Employee</label>
      <select class="form-select" name="employee"><option value="0">All employees</option>
        <?php foreach ($employees as $e): ?><option value="<?= $e['id'] ?>" <?= $empF===$e['id']?'selected':'' ?>><?= e(emp_name($e)) ?></option><?php endforeach; ?></select></div>
    <?php endif; ?>
    <button class="btn btn-outline">Filter</button>
  </form>
</div>

<div class="table-wrap"><div class="table-scroll"><table class="data">
  <thead><tr><th>Employee</th><th>Type</th><th>From</th><th>To</th><th class="num">Days</th><th>Reason</th><th>Status</th><th>Reviewed</th><?php if ($canReview): ?><th>Actions</th><?php endif; ?></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td><div class="person"><span class="avatar"><?= e(emp_initials($r)) ?></span><div><div class="p-name"><?= e(emp_name($r)) ?></div><div class="p-sub"><?= e($r['employee_code']) ?></div></div></div></td>
      <td><?= e($r['type_name']) ?><?= !$r['is_paid'] ? ' <span class="badge badge-secondary">unpaid</span>' : '' ?></td>
      <td class="text-nowrap"><?= fmt_date($r['start_date']) ?></td>
      <td class="text-nowrap"><?= fmt_date($r['end_date']) ?></td>
      <td class="num"><?= rtrim(rtrim(number_format((float)$r['days'],1),'0'),'.') ?></td>
      <td class="text-muted" style="max-width:220px"><?= e($r['reason'] ?? '') ?></td>
      <td><?= status_badge($r['status']) ?></td>
      <td class="text-muted" style="font-size:12px"><?= $r['reviewer_name'] ? e($r['reviewer_name']) . '<br>' . fmt_dt($r['reviewed_at']) : '—' ?>
        <?= $r['review_note'] ? '<br><em>'.e($r['review_note']).'</em>' : '' ?></td>
      <?php if ($canReview): ?>
      <td class="text-nowrap">
        <?php if ($r['status'] === 'Pending'): ?>
        <div class="actions">
          <form class="inline-form" method="post">
            <input type="hidden" name="review_id" value="<?= $r['id'] ?>">
            <input type="hidden" name="decision" value="Approved">
            <button class="btn btn-success btn-sm">Approve</button>
          </form>
          <form class="inline-form" method="post" onsubmit="return confirm('Reject this leave request?')">
            <input type="hidden" name="review_id" value="<?= $r['id'] ?>">
            <input type="hidden" name="decision" value="Rejected">
            <input type="hidden" name="review_note" value="Rejected by administrator">
            <button class="btn btn-danger btn-sm">Reject</button>
          </form>
        </div>
        <?php else: ?>—<?php endif; ?>
      </td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="<?= $canReview?9:8 ?>"><div class="empty">No leave requests found.</div></td></tr><?php endif; ?>
  </tbody>
</table></div></div>
<?= pagination_html(['status'=>$statusF,'type'=>$typeF,'employee'=>$empF], $page, $leavePages) ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>

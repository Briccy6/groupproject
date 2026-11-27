<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_auth('admin', 'hr');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index.php'); exit; }
$id = (int)($_POST['id'] ?? 0);
$status = $_POST['status'] ?? '';
if (!in_array($status, ['Pending','Paid','Cancelled'], true)) { header('Location: index.php'); exit; }

$s = $pdo->prepare('SELECT * FROM salaries WHERE id=?');
$s->execute([$id]);
$row = $s->fetch();
if (!$row) { header('Location: index.php'); exit; }

if ($status === 'Paid') {
    $ref = $row['payment_reference'] ?: ('SAL-' . $row['pay_year'] . str_pad($row['pay_month'],2,'0',STR_PAD_LEFT) . '-' . $row['employee_id']);
    $pdo->prepare("UPDATE salaries SET payment_status='Paid', payment_date=CURDATE(), payment_reference=? WHERE id=?")
        ->execute([$ref, $id]);
    log_activity('mark_paid', 'salary', $id, 'Salary #' . $id . ' marked paid');
    flash('success', 'Salary record marked as paid.');
} elseif ($status === 'Cancelled') {
    $pdo->prepare("UPDATE salaries SET payment_status='Cancelled', payment_date=NULL WHERE id=?")->execute([$id]);
    log_activity('cancel', 'salary', $id, 'Salary #' . $id . ' cancelled');
    flash('warning', 'Salary record cancelled.');
} else {
    $pdo->prepare("UPDATE salaries SET payment_status='Pending', payment_date=NULL WHERE id=?")->execute([$id]);
    log_activity('reopen', 'salary', $id, 'Salary #' . $id . ' set back to pending');
    flash('success', 'Salary record set back to pending.');
}
header('Location: index.php?year=' . $row['pay_year'] . '&month=' . $row['pay_month']);
exit;

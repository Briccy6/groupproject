<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth_check.php';
require_auth('admin', 'hr');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header('Location: index.php'); exit; }

$id = (int)($_POST['id'] ?? 0);
$mode = $_POST['mode'] ?? 'deactivate';
$stmt = $pdo->prepare('SELECT * FROM employees WHERE id=?');
$stmt->execute([$id]);
$emp = $stmt->fetch();
if (!$emp) { header('Location: index.php'); exit; }

if ($mode === 'delete') {
    // Only allow hard delete when no financial/attendance history exists.
    $deps = (int)$pdo->query("SELECT (SELECT COUNT(*) FROM salaries WHERE employee_id=$id)
        + (SELECT COUNT(*) FROM attendance WHERE employee_id=$id)
        + (SELECT COUNT(*) FROM leave_requests WHERE employee_id=$id)")->fetchColumn();
    if ($deps > 0) {
        flash('warning', 'This employee has payroll, attendance or leave records and cannot be deleted. The record was deactivated instead.');
        $pdo->prepare("UPDATE employees SET employment_status='Inactive' WHERE id=?")->execute([$id]);
    } else {
        $pdo->prepare('DELETE FROM employees WHERE id=?')->execute([$id]);
        log_activity('delete', 'employee', $id, emp_name($emp));
        flash('success', 'Employee ' . emp_name($emp) . ' deleted.');
    }
} else {
    $pdo->prepare("UPDATE employees SET employment_status='Inactive' WHERE id=?")->execute([$id]);
    log_activity('deactivate', 'employee', $id, emp_name($emp));
    flash('success', emp_name($emp) . ' deactivated.');
}
header('Location: index.php');
exit;

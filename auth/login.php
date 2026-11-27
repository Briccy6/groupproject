<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (!empty($_SESSION['user_id'])) { header('Location: ' . url('dashboard.php')); exit; }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ? AND is_active = 1');
    $stmt->execute([trim($_POST['email'] ?? '')]);
    $user = $stmt->fetch();
    if ($user && password_verify($_POST['password'] ?? '', $user['password'])) {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['user_role'] = $user['role'];
        $_SESSION['employee_id'] = $user['employee_id'];
        $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
        log_activity('login', 'user', $user['id']);
        header('Location: ' . url('dashboard.php')); exit;
    }
    $error = 'Invalid email or password.';
}
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in · PeopleCore HRMS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body>
<div class="auth-wrap">
  <div class="auth-card">
    <div class="auth-brand"><span class="brand-mark">HR</span><span>PeopleCore</span></div>
    <div class="card"><div class="card-pad">
      <h2 style="margin:0 0 4px;font-size:19px">Sign in</h2>
      <p class="text-muted" style="margin:0 0 20px;font-size:13px">Employee Management System</p>
      <?php if (isset($_GET['inactive'])): ?><div class="alert alert-warning">This account has been deactivated.</div><?php endif; ?>
      <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
      <form method="post">
        <div class="field"><label class="f_label">Work email</label>
          <input class="form-control" type="email" name="email" required autofocus></div>
        <div class="field"><label class="f_label">Password</label>
          <input class="form-control" type="password" name="password" required></div>
        <button class="btn btn-primary btn-block" style="padding:10px">Sign in</button>
      </form>
    </div></div>
    <p class="hint" style="text-align:center;margin-top:14px">Accounts are created by the system administrator.</p>
  </div>
</div>
</body>
</html>

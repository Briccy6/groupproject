<?php
// Expects: $pageTitle (string), $activeNav (string, optional)
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/functions.php';
$user = current_user();
$role = $user['role'] ?? 'employee';
$activeNav = $activeNav ?? '';
$base = app_base();

$nav = [
    ['section' => 'Overview', 'items' => [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'grid', 'href' => 'dashboard.php'],
    ]],
    ['section' => 'Workforce', 'items' => [
        ['key' => 'employees',  'label' => 'Employees',  'icon' => 'users',  'href' => 'employees/index.php',  'roles' => ['admin','hr']],
        ['key' => 'attendance', 'label' => 'Attendance', 'icon' => 'clock',  'href' => 'attendance/index.php'],
        ['key' => 'leave',      'label' => 'Leave',      'icon' => 'calendar','href' => 'leave/index.php'],
    ]],
    ['section' => 'Payroll', 'items' => [
        ['key' => 'payroll', 'label' => 'Salary Records', 'icon' => 'wallet', 'href' => 'payroll/index.php', 'roles' => ['admin','hr']],
    ]],
    ['section' => 'Insights', 'items' => [
        ['key' => 'rep_payroll',    'label' => 'Payroll Report',    'icon' => 'report', 'href' => 'reports/payroll.php'],
        ['key' => 'rep_attendance', 'label' => 'Attendance Report', 'icon' => 'report', 'href' => 'reports/attendance.php'],
        ['key' => 'rep_directory',  'label' => 'Staff Directory',   'icon' => 'report', 'href' => 'reports/directory.php', 'roles' => ['admin','hr']],
    ]],
    ['section' => 'Administration', 'items' => [
        ['key' => 'users',       'label' => 'User Accounts', 'icon' => 'key',      'href' => 'admin/users.php',       'roles' => ['admin']],
        ['key' => 'departments', 'label' => 'Departments',   'icon' => 'building', 'href' => 'admin/departments.php', 'roles' => ['admin','hr']],
        ['key' => 'positions',   'label' => 'Positions',     'icon' => 'briefcase','href' => 'admin/positions.php',   'roles' => ['admin','hr']],
        ['key' => 'leave_types', 'label' => 'Leave Types',   'icon' => 'tag',      'href' => 'admin/leave_types.php', 'roles' => ['admin','hr']],
        ['key' => 'logs',        'label' => 'Activity Log',  'icon' => 'list',     'href' => 'admin/logs.php',        'roles' => ['admin']],
    ]],
];

$icons = [
    'grid'     => 'M3 3h7v7H3zM14 3h7v7h-7zM14 14h7v7h-7zM3 14h7v7H3z',
    'users'    => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75',
    'clock'    => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20zM12 6v6l4 2',
    'calendar' => 'M8 2v4M16 2v4M3 10h18M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z',
    'wallet'   => 'M20 12V8H4a2 2 0 0 1-2-2c0-1.1.9-2 2-2h14v4M20 12a2 2 0 0 1 0 4H4M2 6v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2',
    'report'   => 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M16 13H8M16 17H8M10 9H8',
    'key'      => 'M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0 3 3L22 7l-3-3m-3.5 3.5L19 4',
    'building' => 'M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18zM2 22h20M9 6h1m4 0h1M9 10h1m4 0h1M9 14h1m4 0h1M10 22v-4h4v4',
    'briefcase'=> 'M20 7H4a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2zM16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16',
    'tag'      => 'M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.83zM7 7h.01',
    'list'     => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',
];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle ?? 'Dashboard') ?> · HRMS</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
      <span class="brand-mark">HR</span>
      <span class="brand-text">PeopleCore<small>Human Resources</small></span>
    </div>
    <nav class="sidebar-nav">
      <?php foreach ($nav as $section): ?>
        <?php
        $visible = array_filter($section['items'], function ($i) use ($role) {
            return empty($i['roles']) || in_array($role, $i['roles'], true);
        });
        if (!$visible) continue;
        ?>
        <div class="nav-section"><?= e($section['section']) ?></div>
        <?php foreach ($visible as $item): ?>
          <a class="nav-link <?= $activeNav === $item['key'] ? 'active' : '' ?>" href="<?= e(url($item['href'])) ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="<?= $icons[$item['icon']] ?>"/></svg>
            <span><?= e($item['label']) ?></span>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-user">
      <span class="avatar"><?= e(emp_initials(['first_name' => $user['name'] ?? 'U', 'last_name' => ''])) ?></span>
      <span class="sidebar-user-info">
        <strong><?= e($user['name'] ?? 'User') ?></strong>
        <small><?= e(ucfirst($role)) ?></small>
      </span>
    </div>
  </aside>
  <div class="sidebar-overlay" id="sidebarOverlay"></div>

  <div class="main">
    <header class="topbar">
      <button class="icon-btn" id="menuToggle" aria-label="Menu">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
      </button>
      <h1 class="topbar-title"><?= e($pageTitle ?? 'Dashboard') ?></h1>
      <div class="topbar-right">
        <span class="topbar-date"><?= date('l, d F Y') ?></span>
        <div class="dropdown">
          <button class="user-chip" id="userChip">
            <span class="avatar avatar-sm"><?= e(emp_initials(['first_name' => $user['name'] ?? 'U', 'last_name' => ''])) ?></span>
            <span class="user-chip-name"><?= e($user['name'] ?? 'User') ?></span>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="caret"><path d="M6 9l6 6 6-6"/></svg>
          </button>
          <div class="dropdown-menu" id="userMenu">
            <?php if (!empty($user['employee_id'])): ?>
            <a href="<?= e(url('employees/view.php?id=' . $user['employee_id'])) ?>">My Profile</a>
            <?php endif; ?>
            <a href="<?= e(url('auth/logout.php')) ?>" class="text-danger">Sign out</a>
          </div>
        </div>
      </div>
    </header>
    <main class="content">

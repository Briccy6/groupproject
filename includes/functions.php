<?php
// Shared helpers. config/database.php must be loaded before this file.

function e($v) { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }

/** Base URL path of the application (e.g. /project or /project/sub). */
function app_base() {
    static $base = null;
    if ($base !== null) return $base;
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    $subdirs = ['auth','employees','payroll','attendance','leave','admin','reports','includes','assets','uploads','database','config'];
    while ($dir !== '/' && in_array(basename($dir), $subdirs, true)) {
        $dir = dirname($dir);
    }
    $base = ($dir === '/' || $dir === '.') ? '' : $dir;
    return $base;
}
function url($path = '') { return app_base() . '/' . ltrim($path, '/'); }

function rwf($n) { return number_format((float)$n, 0, '.', ',') . ' RWF'; }
function fmt_date($d) { return $d ? date('d M Y', strtotime($d)) : '—'; }
function fmt_dt($d) { return $d ? date('d M Y H:i', strtotime($d)) : '—'; }

function emp_name(array $e) {
    $n = trim(($e['first_name'] ?? '') . ' ' . ($e['last_name'] ?? ''));
    return $n !== '' ? $n : ($e['full_name'] ?? 'Unknown');
}
function emp_initials(array $e) {
    $f = $e['first_name'] ?? ''; $l = $e['last_name'] ?? '';
    return strtoupper(substr($f,0,1) . substr($l,0,1)) ?: '?';
}

function status_badge($status) {
    $map = [
        'Active' => 'success', 'Inactive' => 'secondary', 'On Leave' => 'info', 'Suspended' => 'danger',
        'Paid' => 'success', 'Pending' => 'warning', 'Cancelled' => 'danger',
        'Present' => 'success', 'Absent' => 'danger', 'Late' => 'warning', 'Half Day' => 'info',
        'Approved' => 'success', 'Rejected' => 'danger',
    ];
    $cls = $map[$status] ?? 'secondary';
    return '<span class="badge badge-' . $cls . '">' . e($status) . '</span>';
}

function flash($key, $msg = null) {
    if ($msg !== null) { $_SESSION['flash'][$key] = $msg; return; }
    if (!empty($_SESSION['flash'][$key])) {
        $m = $_SESSION['flash'][$key]; unset($_SESSION['flash'][$key]); return $m;
    }
    return null;
}

function log_activity($action, $entity = null, $entityId = null, $details = null) {
    global $pdo;
    try {
        $pdo->prepare('INSERT INTO activity_logs(user_id,action,entity,entity_id,details) VALUES(?,?,?,?,?)')
            ->execute([$_SESSION['user_id'] ?? null, $action, $entity, $entityId, $details]);
    } catch (Throwable $t) { /* logging must never break the app */ }
}

function current_user() {
    static $u = null;
    if ($u === null && !empty($_SESSION['user_id'])) {
        global $pdo;
        $s = $pdo->prepare('SELECT * FROM users WHERE id=?');
        $s->execute([$_SESSION['user_id']]);
        $u = $s->fetch() ?: false;
    }
    return $u ?: null;
}

function is_admin() { $u = current_user(); return $u && $u['role'] === 'admin'; }
function is_hr()    { $u = current_user(); return $u && in_array($u['role'], ['admin','hr'], true); }

/** Render pagination links. $params = query params to preserve (page key managed here). */
function pagination_html(array $params, int $page, int $pages, string $paramName = 'page') {
    if ($pages <= 1) return '';
    $page = max(1, min($page, $pages));
    $url = function ($p) use ($params, $paramName) {
        $q = array_merge($params, [$paramName => $p]);
        return '?' . http_build_query($q);
    };
    $html = '<div class="d-flex justify-between align-center mt-3 pagination">';
    $html .= '<span class="text-muted" style="font-size:13px">Page ' . $page . ' of ' . $pages . '</span><div class="actions">';
    $start = max(1, $page - 2); $end = min($pages, $page + 2);
    if ($page > 1) $html .= '<a class="btn btn-sm btn-outline" href="' . e($url($page - 1)) . '">← Prev</a>';
    for ($p = $start; $p <= $end; $p++) {
        $html .= '<a class="btn btn-sm ' . ($p === $page ? 'btn-primary' : 'btn-outline') . '" href="' . e($url($p)) . '">' . $p . '</a>';
    }
    if ($page < $pages) $html .= '<a class="btn btn-sm btn-outline" href="' . e($url($page + 1)) . '">Next →</a>';
    $html .= '</div></div>';
    return $html;
}

/** Abort with 403 unless the current user has one of the given roles. */
function require_auth(...$roles) {
    $u = current_user();
    if (!$u || ($roles && !in_array($u['role'], $roles, true))) {
        http_response_code(403);
        exit('You do not have permission to access this page.');
    }
}

/** Employee id this session is restricted to (employee self-service), or null. */
function scoped_employee_id() {
    $u = current_user();
    if ($u && $u['role'] === 'employee' && !empty($u['employee_id'])) return (int)$u['employee_id'];
    return null;
}

/** Fetch one employee row, enforcing self-service scope. */
function get_employee($id) {
    global $pdo;
    $scope = scoped_employee_id();
    if ($scope !== null && (int)$id !== $scope) return null;
    $s = $pdo->prepare('SELECT e.*, d.name AS department_name, p.title AS position_title
                        FROM employees e
                        LEFT JOIN departments d ON d.id=e.department_id
                        LEFT JOIN positions p ON p.id=e.position_id
                        WHERE e.id=?');
    $s->execute([(int)$id]);
    return $s->fetch() ?: null;
}

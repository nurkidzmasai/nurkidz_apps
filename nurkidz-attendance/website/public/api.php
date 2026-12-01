<?php
// ===== API: every request from the website comes through this file =====
require __DIR__ . '/../app/config.php';
foreach (['db', 'util', 'auth', 'timecalc'] as $f) require __DIR__ . "/../app/$f.php";
foreach (glob(__DIR__ . '/../app/routes/*.php') as $f) require $f;

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// action name => [function, method]
$routes = [];
foreach (['session', 'home', 'leave_feed', 'graphs', 'timesheet', 'day_entries', 'leave_options', 'calendar', 'leave_overview', 'balances', 'my_leave', 'leave_approvals', 'exit_list', 'exit_file', 'people', 'settings', 'payroll', 'export', 'backup'] as $a) $routes[$a] = 'GET';
foreach (['setup', 'login', 'logout', 'change_password', 'clock', 'approve', 'entry_add', 'entry_edit', 'entry_delete', 'leave_add', 'leave_decide', 'leave_edit', 'leave_cancel', 'leave_delete', 'exit_save', 'exit_decide', 'exit_delete', 'sysettings_save', 'entitlement_save', 'person_save', 'person_delete', 'item_save', 'item_delete', 'org_save'] as $a) $routes[$a] = 'POST';

try {
    $action = $_GET['action'] ?? '';
    if (!isset($routes[$action]) || $_SERVER['REQUEST_METHOD'] !== $routes[$action]) fail('Unknown request', 404);
    start_session();
    // Security token check for every change
    if ($routes[$action] === 'POST' && !hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))
        fail('Your page is out of date. Please refresh.', 419);
    // New accounts must change the temporary password first
    $u = me();
    if ($u && $u['must_change_password'] && !in_array($action, ['session', 'change_password', 'logout', 'login']))
        fail('Please change your temporary password first', 403);
    $result = ('r_' . $action)();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($result);
} catch (Throwable $e) {
    $known = $e instanceof ApiError;
    if (!$known) error_log((string)$e);
    http_response_code($known ? $e->getCode() : 500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => $known ? $e->getMessage() : 'Server problem. Please check the PHP error log.']);
}

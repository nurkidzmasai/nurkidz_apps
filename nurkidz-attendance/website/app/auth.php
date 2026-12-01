<?php
// ===== LOGIN, SESSIONS AND PERMISSIONS =====
function start_session(): void {
    $dir = DATA_DIR . '/sessions';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $life = SESSION_DAYS * 86400;
    ini_set('session.gc_maxlifetime', (string)$life);
    ini_set('session.use_strict_mode', '1');
    session_save_path($dir);
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    session_name('nurkidz');
    session_set_cookie_params(['lifetime' => $life, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
    session_start();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(24));
}

// The logged-in person, or null
function me(): ?array {
    if (empty($_SESSION['uid'])) return null;
    $u = row('SELECT * FROM users WHERE id=? AND active=1', [$_SESSION['uid']]);
    return ($u && $u['session_version'] == ($_SESSION['ver'] ?? 0)) ? $u : null;
}
function require_login(): array { return me() ?? fail('Please log in', 401); }
function require_admin(): array {
    $u = require_login();
    if ($u['role'] !== 'admin') fail('Only admin can do this', 403);
    return $u;
}
// Approval roles. Admin can always do everything a supervisor or HR can do.
function is_hr(array $u): bool { return $u['role'] === 'admin' || !empty($u['is_hr']); }
function is_supervisor(array $u): bool { return $u['role'] === 'admin' || !empty($u['is_supervisor']); }
function is_approver(array $u): bool { return is_hr($u) || is_supervisor($u); }
function can_record_exit(array $u): bool { return is_approver($u); }   // supervisor, HR or admin
function require_hr(): array {
    $u = require_login();
    if (!is_hr($u)) fail('Only admin or HR can do this', 403);
    return $u;
}
function check_password_rules(string $p): void {
    if (strlen($p) < 8 || !preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p))
        fail('Password needs at least 8 characters with letters and numbers');
    if (strlen($p) > 72) fail('Password is too long (maximum 72 characters)');
}
function check_username(string $u): void {
    if (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $u)) fail('Username: 3-40 letters, numbers, dot, dash or underscore');
}
function sign_in(array $u): void {
    session_regenerate_id(true);
    $_SESSION['uid'] = $u['id'];
    $_SESSION['ver'] = $u['session_version'];
    $_SESSION['csrf'] = bin2hex(random_bytes(24));
}
// One-time code (saved in data/setup-code.txt) so strangers cannot create the first admin
function setup_code(): string {
    $f = DATA_DIR . '/setup-code.txt';
    if (!file_exists($f)) file_put_contents($f, strtoupper(bin2hex(random_bytes(4))) . "\n");
    return trim(file_get_contents($f));
}

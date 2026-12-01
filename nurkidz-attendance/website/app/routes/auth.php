<?php
// ===== LOGIN PAGE ACTIONS =====
function public_me(?array $u): ?array {
    if (!$u) return null;
    return ['id' => (int)$u['id'], 'full_name' => $u['full_name'], 'username' => $u['username'], 'role' => $u['role'],
            'must_change_password' => (bool)$u['must_change_password'],
            'can_apply_leave' => in_array($u['role'], ROLES_CAN_APPLY_LEAVE, true),
            'is_supervisor' => !empty($u['is_supervisor']), 'is_hr' => !empty($u['is_hr']),
            'is_approver' => is_approver($u), 'can_record_exit' => can_record_exit($u)];
}

// What the website needs when it opens
function r_session(): array {
    $needs = !val("SELECT COUNT(*) FROM users WHERE role='admin'");
    if ($needs) setup_code();
    $u = me();
    return ['user' => public_me($u), 'needs_setup' => $needs, 'csrf' => $_SESSION['csrf'], 'server_time' => time(),
            'app' => ['name' => setting('app_name'), 'exit_form_url' => setting('exit_form_url')],
            'badges' => $u ? badge_counts($u) : null];
}

// First run: create the first admin account
function r_setup(): array {
    return locked(function () {
        if (val("SELECT COUNT(*) FROM users WHERE role='admin'")) fail('Setup is already done', 403);
        if (!hash_equals(setup_code(), strtoupper(str_in('setup_code', true)))) { sleep(1); fail('Wrong setup code', 403); }
        $name = str_in('full_name', true, 100); $user = str_in('username', true, 40); $pass = (string)(body()['password'] ?? '');
        check_username($user); check_password_rules($pass);
        run("INSERT INTO users (full_name,username,password_hash,role,schedule_id,created_at) VALUES (?,?,?,'admin',(SELECT MIN(id) FROM schedules),?)",
            [$name, $user, password_hash($pass, PASSWORD_DEFAULT), now()]);
        @unlink(DATA_DIR . '/setup-code.txt');
        sign_in(row('SELECT * FROM users WHERE id=?', [db()->lastInsertId()]));
        return r_session();
    });
}

function r_login(): array {
    $name = strtolower(str_in('username', true, 40)); $pass = (string)(body()['password'] ?? '');
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    run('DELETE FROM login_attempts WHERE at < ?', [time() - 900]);
    // Block after 5 wrong tries in 15 minutes
    if (val('SELECT COUNT(*) FROM login_attempts WHERE username=? AND ip=?', [$name, $ip]) >= 5)
        fail('Too many wrong tries. Please wait 15 minutes.', 429);
    $u = row('SELECT * FROM users WHERE username=? AND active=1', [$name]);
    if (!$u || !password_verify($pass, $u['password_hash'])) {
        run('INSERT INTO login_attempts VALUES (?,?,?)', [$name, $ip, time()]);
        fail('Wrong username or password', 401);
    }
    run('DELETE FROM login_attempts WHERE username=? AND ip=?', [$name, $ip]);
    sign_in($u);
    return r_session();
}

function r_logout(): array { $_SESSION = []; session_destroy(); return ['ok' => true]; }

function r_change_password(): array {
    $u = require_login(); $new = (string)(body()['new_password'] ?? '');
    if (!password_verify((string)(body()['current_password'] ?? ''), $u['password_hash'])) fail('Current password is wrong');
    check_password_rules($new);
    if (password_verify($new, $u['password_hash'])) fail('Choose a different password');
    run('UPDATE users SET password_hash=?, must_change_password=0, session_version=session_version+1 WHERE id=?',
        [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
    sign_in(row('SELECT * FROM users WHERE id=?', [$u['id']]));
    return r_session();
}

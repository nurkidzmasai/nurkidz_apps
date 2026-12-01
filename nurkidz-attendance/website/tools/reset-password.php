<?php
// ===== FORGOT THE ADMIN PASSWORD? Run on the server computer only =====
// Usage: php reset-password.php USERNAME
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../app/config.php';
require __DIR__ . '/../app/db.php';

$name = $argv[1] ?? '';
$u = row('SELECT id FROM users WHERE username=?', [$name]);
if (!$u) { echo "Username not found.\n"; exit(1); }
$pass = 'nk' . bin2hex(random_bytes(4)) . '7';
run('UPDATE users SET password_hash=?, must_change_password=1, active=1, session_version=session_version+1 WHERE id=?',
    [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
run('DELETE FROM login_attempts');
echo "Temporary password for $name: $pass\n";

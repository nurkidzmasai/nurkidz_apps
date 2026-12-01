<?php
// ===== DATABASE CONNECTION =====
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0700, true);
    $pdo = new PDO('sqlite:' . DB_FILE, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA busy_timeout = 5000');   // wait if another person is saving
    // First run only: create tables and starting data (all or nothing)
    if (!$pdo->query("SELECT 1 FROM sqlite_master WHERE name='organization'")->fetch()) {
        $pdo->exec('BEGIN IMMEDIATE');
        if (!$pdo->query("SELECT 1 FROM sqlite_master WHERE name='organization'")->fetch()) {
            $pdo->exec(file_get_contents(__DIR__ . '/../../database/schema.sql'));
            $pdo->exec(file_get_contents(__DIR__ . '/../../database/seed.sql'));
        }
        $pdo->exec('COMMIT');
    }
    migrate($pdo);
    return $pdo;
}

// Upgrades an older database automatically (adds the new tables and columns, keeps all old data).
// Runs once, then remembers the version in the "organization" table.
function migrate(PDO $pdo): void {
    $version = fn() => (int)$pdo->query("SELECT value FROM organization WHERE key='schema_version'")->fetchColumn();
    if ($version() >= SCHEMA_VERSION) return;
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        if ($version() < SCHEMA_VERSION) {
            $pdo->exec(file_get_contents(__DIR__ . '/../../database/schema.sql'));   // creates any missing table
            $cols = fn(string $t) => array_column($pdo->query("PRAGMA table_info($t)")->fetchAll(), 'name');
            $add = function (string $t, string $c, string $def) use ($pdo, $cols): bool {
                if (in_array($c, $cols($t), true)) return false;
                $pdo->exec("ALTER TABLE $t ADD COLUMN $c $def");
                return true;
            };
            $add('users', 'is_supervisor', 'INTEGER NOT NULL DEFAULT 0');
            $add('users', 'is_hr', 'INTEGER NOT NULL DEFAULT 0');
            $add('users', 'supervisor_id', 'INTEGER REFERENCES users(id) ON DELETE SET NULL');
            $fresh = $add('leave_requests', 'sup_status', "TEXT NOT NULL DEFAULT 'pending'");
            $add('leave_requests', 'sup_by', 'INTEGER REFERENCES users(id) ON DELETE SET NULL');
            $add('leave_requests', 'sup_at', 'TEXT');
            $add('leave_requests', 'sup_note', "TEXT NOT NULL DEFAULT ''");
            $add('leave_requests', 'hr_status', "TEXT NOT NULL DEFAULT 'pending'");
            $add('leave_requests', 'hr_by', 'INTEGER REFERENCES users(id) ON DELETE SET NULL');
            $add('leave_requests', 'hr_at', 'TEXT');
            $add('leave_requests', 'hr_note', "TEXT NOT NULL DEFAULT ''");
            if ($fresh) {   // leave decided before the upgrade keeps its result
                $pdo->exec("UPDATE leave_requests SET sup_status='approved', hr_status='approved', sup_by=decided_by, hr_by=decided_by, sup_at=created_at, hr_at=created_at WHERE status='approved'");
                $pdo->exec("UPDATE leave_requests SET sup_status='rejected', sup_by=decided_by, sup_at=created_at WHERE status='rejected'");
            }
            // Leave type names in English only
            $rename = $pdo->prepare('UPDATE leave_types SET name=? WHERE name=?');
            foreach (['Annual leave (Cuti Tahunan)' => 'Annual leave', 'Medical leave (Cuti Sakit)' => 'Medical leave',
                      'Emergency leave (Cuti Kecemasan)' => 'Emergency leave', 'Maternity leave (Cuti Bersalin)' => 'Maternity leave',
                      'Paternity leave (Cuti Isteri Bersalin)' => 'Paternity leave', 'Unpaid leave (Cuti Tanpa Gaji)' => 'Unpaid leave'] as $old => $new)
                $rename->execute([$new, $old]);
            $set = $pdo->prepare('INSERT OR IGNORE INTO organization (key,value) VALUES (?,?)');
            foreach (DEFAULT_SETTINGS as $k => $v) $set->execute([$k, $v]);
            $pdo->prepare('INSERT OR REPLACE INTO organization (key,value) VALUES (?,?)')->execute(['schema_version', (string)SCHEMA_VERSION]);
        }
        $pdo->exec('COMMIT');
    } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
}

// Short helpers for queries (values are always bound, which blocks SQL injection)
function run(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function rows(string $sql, array $p = []): array { return run($sql, $p)->fetchAll(); }
function row(string $sql, array $p = []): ?array { return run($sql, $p)->fetch() ?: null; }
function val(string $sql, array $p = []) { return run($sql, $p)->fetchColumn(); }
function now(): string { return date('Y-m-d H:i:s'); }

// Run several changes together, locking so double clicks cannot clash
function locked(callable $fn) {
    db()->exec('BEGIN IMMEDIATE');
    try { $r = $fn(); db()->exec('COMMIT'); return $r; }
    catch (Throwable $e) { db()->exec('ROLLBACK'); throw $e; }
}

// A value saved by admin in Settings > System settings (falls back to the starting value)
function setting(string $key, ?string $default = null): string {
    static $all = null;
    $all ??= array_column(rows('SELECT key,value FROM organization'), 'value', 'key');
    return $all[$key] ?? $default ?? (DEFAULT_SETTINGS[$key] ?? '');
}
function max_shift_secs(): int { return (int)(max(1, (float)setting('max_shift_hours')) * 3600); }

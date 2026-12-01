<?php
// ===== SETTINGS: PEOPLE, SCHEDULES, HOLIDAYS, LOCATIONS, ACTIVITIES, PROJECTS, ORGANIZATION =====

// People list. Private details are sent only to admin (or to the person themselves).
function r_people(): array {
    $me = require_login();
    $list = rows('SELECT u.*, b.name branch, s.name schedule FROM users u LEFT JOIN branches b ON b.id=u.branch_id
                  LEFT JOIN schedules s ON s.id=u.schedule_id ORDER BY u.active DESC, u.full_name COLLATE NOCASE');
    $public = ['id','staff_code','full_name','role','active','email','position','branch','schedule'];
    $out = [];
    foreach ($list as $u) {
        unset($u['password_hash'], $u['session_version']);
        if ($me['role'] !== 'admin') {
            if (!$u['active']) continue;
            if ($u['id'] != $me['id']) $u = array_intersect_key($u, array_flip($public));
        }
        $out[] = $u;
    }
    return ['people' => $out, 'branches' => rows('SELECT id,name FROM branches'), 'schedules' => rows('SELECT id,name FROM schedules')];
}

// Add or edit a member, including their login details
function r_person_save(): array {
    $me = require_admin(); $id = int_in('id');
    $role = str_in('role', true);
    if (!in_array($role, ['admin', 'staff', 'user'], true)) fail('Invalid role');
    $active = !empty(body()['active']) ? 1 : 0;
    $f = ['staff_code' => str_in('staff_code', false, 30), 'full_name' => str_in('full_name', true, 100),
          'username' => str_in('username', true, 40), 'role' => $role, 'active' => $active,
          'email' => str_in('email', false, 120), 'phone' => str_in('phone', false, 30), 'ic_no' => str_in('ic_no', false, 30),
          'position' => str_in('position', false, 80), 'join_date' => str_in('join_date'),
          'branch_id' => int_in('branch_id') ?: null, 'schedule_id' => int_in('schedule_id') ?: null,
          'basic_salary' => max(0, (float)(body()['basic_salary'] ?? 0)),
          'emergency_name' => str_in('emergency_name', false, 100), 'emergency_phone' => str_in('emergency_phone', false, 30),
          'is_supervisor' => !empty(body()['is_supervisor']) ? 1 : 0, 'is_hr' => !empty(body()['is_hr']) ? 1 : 0,
          'supervisor_id' => int_in('supervisor_id') ?: null];
    if ($f['supervisor_id'] && ($f['supervisor_id'] == $id || !val('SELECT 1 FROM users WHERE id=?', [$f['supervisor_id']]))) fail('Please choose a different supervisor');
    check_username($f['username']);
    if ($f['join_date'] !== '') check_date($f['join_date']);
    if ($f['email'] !== '' && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) fail('Email is not valid');
    if ($f['branch_id'] && !val('SELECT 1 FROM branches WHERE id=?', [$f['branch_id']])) fail('Branch not found');
    if ($f['schedule_id'] && !val('SELECT 1 FROM schedules WHERE id=?', [$f['schedule_id']])) fail('Schedule not found');
    $pass = (string)(body()['password'] ?? '');
    if (!$id && $pass === '') fail('Please set a temporary password');
    if ($pass !== '') check_password_rules($pass);
    locked(function () use ($id, $f, $pass, $me) {
        if (val('SELECT 1 FROM users WHERE username=? AND id<>?', [$f['username'], $id])) fail('This username is already used');
        if ($id) {
            $old = row('SELECT * FROM users WHERE id=?', [$id]) ?? fail('Member not found', 404);
            if ($id == $me['id'] && ($f['role'] !== 'admin' || !$f['active'])) fail('You cannot remove your own admin access');
            $set = implode(',', array_map(fn($k) => "$k=?", array_keys($f)));
            run("UPDATE users SET $set WHERE id=?", [...array_values($f), $id]);
            if ($pass !== '' && $id != $me['id'])   // reset password: logs that person out
                run('UPDATE users SET password_hash=?, must_change_password=1, session_version=session_version+1 WHERE id=?',
                    [password_hash($pass, PASSWORD_DEFAULT), $id]);
            elseif ($pass !== '') fail('To change your own password, use "My password" in the menu');
        } else {
            $f += ['password_hash' => password_hash($pass, PASSWORD_DEFAULT), 'must_change_password' => 1, 'created_at' => now()];
            run('INSERT INTO users (' . implode(',', array_keys($f)) . ') VALUES (' . implode(',', array_fill(0, count($f), '?')) . ')', array_values($f));
        }
    });
    return ['ok' => true];
}
function r_person_delete(): array {
    $me = require_admin(); $id = int_in('id');
    if ($id == $me['id']) fail('You cannot delete your own account');
    run('DELETE FROM users WHERE id=?', [$id]);
    return ['ok' => true];
}

// Lists used by the other settings pages
function r_settings(): array {
    require_login(); $org = array_column(rows('SELECT key,value FROM organization'), 'value', 'key');
    return ['schedules' => rows('SELECT * FROM schedules ORDER BY id'), 'holidays' => rows('SELECT * FROM holidays ORDER BY date'),
            'branches' => rows('SELECT * FROM branches ORDER BY id'), 'activities' => rows('SELECT * FROM activities ORDER BY name'),
            'projects' => rows('SELECT * FROM projects ORDER BY name'), 'leave_types' => rows('SELECT * FROM leave_types ORDER BY id'),
            'organization' => $org, 'member_count' => (int)val('SELECT COUNT(*) FROM users WHERE active=1')];
}

// One save and delete function for the simple lists
const LISTS = [
    'schedules'   => ['name', 'start_time', 'end_time', 'break_minutes', 'work_days'],
    'holidays'    => ['date', 'name'],
    'branches'    => ['name', 'address', 'map_query', 'phone'],
    'activities'  => ['name', 'description'],
    'projects'    => ['name', 'description'],
    'leave_types' => ['name', 'days_per_year', 'limited', 'paid', 'calendar_days'],
];
function r_item_save(): array {
    require_admin(); $table = str_in('table', true); $cols = LISTS[$table] ?? fail('Unknown list');
    $item = body()['item'] ?? []; $v = [];
    foreach ($cols as $c) $v[$c] = str_in($c, !in_array($c, ['description', 'phone']), 300, $item);
    if (isset($v['date'])) check_date($v['date']);
    if ($table === 'schedules') {
        foreach (['start_time', 'end_time'] as $c) if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v[$c])) fail('Invalid time');
        if (!preg_match('/^[0-6](,[0-6])*$/', $v['work_days'])) fail('Choose at least one working day');
        $v['break_minutes'] = max(0, min(600, (int)$v['break_minutes']));
    }
    if ($table === 'leave_types') {
        $v['days_per_year'] = max(0, min(366, (float)$v['days_per_year']));
        foreach (['limited', 'paid', 'calendar_days'] as $c) $v[$c] = $v[$c] === '1' ? 1 : 0;
    }
    $id = (int)($item['id'] ?? 0);
    if ($table === 'holidays' && val('SELECT 1 FROM holidays WHERE date=? AND id<>?', [$v['date'], $id])) fail('There is already a holiday on this date');
    if ($id) run("UPDATE $table SET " . implode(',', array_map(fn($c) => "$c=?", $cols)) . ' WHERE id=?', [...array_values($v), $id]);
    else run("INSERT INTO $table (" . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')', array_values($v));
    return r_settings();
}
function r_item_delete(): array {
    require_admin(); $table = str_in('table', true); if (!isset(LISTS[$table])) fail('Unknown list');
    if ($table === 'leave_types' && val('SELECT 1 FROM leave_requests WHERE leave_type_id=?', [int_in('id')])) fail('This leave type is already used, so it cannot be deleted');
    run("DELETE FROM $table WHERE id=?", [int_in('id')]);
    return r_settings();
}
function r_org_save(): array {
    require_admin();
    foreach (['name', 'registration_no', 'email', 'phone', 'website', 'about'] as $k)
        run('INSERT OR REPLACE INTO organization VALUES (?,?)', [$k, str_in($k, $k === 'name', 2000)]);
    return r_settings();
}

// Admin edits these in Settings > System settings instead of changing the code
function r_sysettings_save(): array {
    require_admin();
    $num = function (string $k, string $label, float $min, float $max): string {
        $v = body()[$k] ?? '';
        if (!is_numeric($v) || $v < $min || $v > $max) fail("$label must be a number from $min to $max");
        return (string)(float)$v;
    };
    $v = ['app_name' => str_in('app_name', true, 60),
          'payroll_days' => $num('payroll_days', 'Days per month for payroll', 1, 31),
          'ot_rate' => $num('ot_rate', 'Overtime rate', 1, 5),
          'hours_per_day' => $num('hours_per_day', 'Hours per day', 1, 24),
          'max_shift_hours' => $num('max_shift_hours', 'Forgot-to-clock-out limit', 4, 48),
          'exit_form_url' => str_in('exit_form_url', false, 300)];
    if ($v['exit_form_url'] !== '' && !preg_match('#^https?://#i', $v['exit_form_url'])) fail('The exit form link must start with http:// or https://');
    foreach ($v as $k => $x) run('INSERT OR REPLACE INTO organization (key,value) VALUES (?,?)', [$k, $x]);
    return r_settings();
}

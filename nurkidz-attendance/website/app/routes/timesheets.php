<?php
// ===== TIMESHEETS (Sunday to Saturday) AND APPROVALS =====
function week_data(string $start): array {
    $end = add_days($start, 6);
    $users = active_users();
    $sum = summarize($users, $start, $end);
    $appr = [];
    foreach (rows('SELECT a.*, u.full_name by_name FROM approvals a LEFT JOIN users u ON u.id=a.decided_by WHERE week_start=?', [$start]) as $a) $appr[$a['user_id']] = $a;
    $leave = rows("SELECT r.user_id,r.start_date,r.end_date,r.half_day,t.name type FROM leave_requests r JOIN leave_types t ON t.id=r.leave_type_id
                   WHERE r.status='approved' AND r.start_date<=? AND r.end_date>=?", [$end, $start]);
    $projects = array_column(rows('SELECT id,name FROM projects'), 'name', 'id');
    $list = [];
    foreach ($users as $u) {
        $days = []; $tot = ['total' => 0, 'break' => 0, 'overtime' => 0]; $pt = []; $missing = false;
        foreach (date_list($start, $end) as $d) {
            $v = $sum['days'][$u['id']][$d] ?? null; $lv = null;
            foreach ($leave as $l) if ($l['user_id'] == $u['id'] && $d >= $l['start_date'] && $d <= $l['end_date']) $lv = $l['type'] . ($l['half_day'] ? ' (half day)' : '');
            $days[] = ['date' => $d, 'total' => $v['total'] ?? 0, 'missing' => $v['missing'] ?? false, 'leave' => $lv];
            if ($v) {
                foreach ($tot as $k => $_) $tot[$k] += $v[$k];
                $missing = $missing || $v['missing'];
                foreach ($v['projects'] as $pid => $sec) { $n = $projects[$pid] ?? 'Not selected'; $pt[$n] = ($pt[$n] ?? 0) + $sec; }
            }
        }
        $list[] = ['id' => $u['id'], 'name' => $u['full_name'], 'position' => $u['position'], 'days' => $days] + $tot
                + ['missing' => $missing, 'projects' => $pt, 'approval' => $appr[$u['id']] ?? null];
    }
    return ['start' => $start, 'end' => $end, 'members' => $list, 'holidays' => (object)$sum['holidays']];
}
function r_timesheet(): array {
    $u = require_login();
    $waiting = array_values(array_filter(leave_list($u, '2000-01-01', '2100-12-31'), fn($l) => $l['status'] === 'pending'));   // each one says which approval buttons this person may use
    return week_data(week_start(check_date($_GET['week'] ?? date('Y-m-d')))) + ['pending_leave' => $waiting];
}

// Approve, reject or reset one week
function r_approve(): array {
    $me = require_admin();
    $uid = int_in('user_id'); $week = week_start(check_date(str_in('week', true))); $status = str_in('status', true);
    if (!val('SELECT 1 FROM users WHERE id=?', [$uid])) fail('Member not found', 404);
    if ($status === 'pending') run('DELETE FROM approvals WHERE user_id=? AND week_start=?', [$uid, $week]);
    elseif (in_array($status, ['approved', 'rejected'], true))
        run('INSERT OR REPLACE INTO approvals VALUES (?,?,?,?,?,?)', [$uid, $week, $status, str_in('note'), $me['id'], now()]);
    else fail('Invalid status');
    return ['ok' => true];
}

// Clock records of one person on one day (everyone may view)
function r_day_entries(): array {
    require_login(); $d = check_date($_GET['date'] ?? ''); $uid = (int)($_GET['user_id'] ?? 0);
    return ['entries' => rows('SELECT e.id,e.type,e.at,e.activity_id,e.project_id,a.name activity,p.name project,e.added_by FROM time_entries e
        LEFT JOIN activities a ON a.id=e.activity_id LEFT JOIN projects p ON p.id=e.project_id
        WHERE e.user_id=? AND e.at>=? AND e.at<? ORDER BY e.at,e.id', [$uid, "$d 00:00:00", add_days($d, 1) . ' 00:00:00'])];
}

// Admin corrections
function r_entry_add(): array {
    $me = require_admin();
    $uid = int_in('user_id'); $d = check_date(str_in('date', true)); $t = str_in('time', true); $type = str_in('type', true);
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t)) fail('Invalid time');
    if (!in_array($type, ['in', 'break_start', 'break_end', 'out'], true)) fail('Invalid type');
    if (!val('SELECT 1 FROM users WHERE id=?', [$uid])) fail('Member not found', 404);
    if ("$d $t:00" > now()) fail('Time cannot be in the future');
    run('INSERT INTO time_entries (user_id,type,at,activity_id,project_id,added_by) VALUES (?,?,?,?,?,?)',
        [$uid, $type, "$d $t:00", int_in('activity_id') ?: null, int_in('project_id') ?: null, $me['id']]);
    run('DELETE FROM approvals WHERE user_id=? AND week_start IN (?,?)', [$uid, week_start($d), week_start(add_days($d, -1))]);
    return ['ok' => true];
}
// Admin: change the time, type, activity or project of one clock record
function r_entry_edit(): array {
    require_admin();
    $e = row('SELECT * FROM time_entries WHERE id=?', [int_in('id')]) ?? fail('Record not found', 404);
    $d = check_date(str_in('date', true)); $t = str_in('time', true, 5); $type = str_in('type', true, 20);
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t)) fail('Invalid time');
    if (!in_array($type, ['in', 'break_start', 'break_end', 'out'], true)) fail('Invalid type');
    if ("$d $t:00" > now()) fail('Time cannot be in the future');
    run('UPDATE time_entries SET type=?, at=?, activity_id=?, project_id=? WHERE id=?', [$type, "$d $t:00", int_in('activity_id') ?: null, int_in('project_id') ?: null, $e['id']]);
    $was = substr($e['at'], 0, 10);   // hours changed, so the weeks need approving again
    run('DELETE FROM approvals WHERE user_id=? AND week_start IN (?,?,?,?)', [$e['user_id'], week_start($d), week_start(add_days($d, -1)), week_start($was), week_start(add_days($was, -1))]);
    return ['ok' => true];
}
function r_entry_delete(): array {
    require_admin();
    $e = row('SELECT * FROM time_entries WHERE id=?', [int_in('id')]) ?? fail('Record not found', 404);
    run('DELETE FROM time_entries WHERE id=?', [$e['id']]);
    $d = substr($e['at'], 0, 10);
    run('DELETE FROM approvals WHERE user_id=? AND week_start IN (?,?)', [$e['user_id'], week_start($d), week_start(add_days($d, -1))]);
    return ['ok' => true];
}

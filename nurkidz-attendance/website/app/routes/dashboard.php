<?php
// ===== DASHBOARD: CLOCK, TEAM STATUS, LEAVE LIST, GRAPHS =====
function active_users(): array {
    return rows('SELECT u.id,u.full_name,u.position,u.schedule_id,u.branch_id,b.name branch FROM users u
                 LEFT JOIN branches b ON b.id=u.branch_id WHERE u.active=1 ORDER BY u.full_name COLLATE NOCASE');
}

// Right column: everyone with In / Break / Out status
function team_status(): array {
    return array_map(function ($u) {
        $s = user_state($u['id']);
        return ['id' => $u['id'], 'name' => $u['full_name'], 'position' => $u['position'], 'branch' => $u['branch'],
                'state' => $s['state'], 'since' => $s['since']];
    }, active_users());
}

function r_home(): array {
    $u = require_login(); $today = date('Y-m-d');
    $s = user_state($u['id']);
    $sum = summarize([$u], $today, $today);
    // An overnight shift counts on the day it started
    if ($s['state'] !== 'out' && substr($s['since'], 0, 10) < $today) {
        $sum = summarize([$u], add_days($today, -1), $today);
    }
    $d = $sum['days'][$u['id']] ?? [];
    return ['state' => $s['state'], 'since' => $s['since'], 'server_time' => time(),
        'today' => ['worked' => array_sum(array_column($d, 'total')), 'break' => array_sum(array_column($d, 'break'))],
        'events' => rows('SELECT type,at FROM time_entries WHERE user_id=? AND at>=? ORDER BY at,id', [$u['id'], "$today 00:00:00"]),
        'holiday' => val('SELECT name FROM holidays WHERE date=?', [$today]) ?: null,
        'badges' => badge_counts($u),
        'team' => team_status(),
        'activities' => rows('SELECT id,name FROM activities ORDER BY name'),
        'projects' => rows('SELECT id,name FROM projects ORDER BY name')];
}

// Clock in, start break, end break, clock out (server time is used, not phone time)
function r_clock(): array {
    $u = require_login(); $type = str_in('type', true, 20);
    locked(function () use ($u, $type) {
        $state = user_state($u['id']);
        $allowed = ['out' => ['in'], 'in' => ['break_start', 'out'], 'break' => ['break_end', 'out']];
        if (!in_array($type, $allowed[$state['state']], true)) fail('Your status has changed. Please refresh the page.', 409);
        $a = $type === 'in' ? (int_in('activity_id') ?: null) : null;
        $p = $type === 'in' ? (int_in('project_id') ?: null) : null;
        if ($a && !val('SELECT 1 FROM activities WHERE id=?', [$a])) fail('Activity not found');
        if ($p && !val('SELECT 1 FROM projects WHERE id=?', [$p])) fail('Project not found');
        run('INSERT INTO time_entries (user_id,type,at,activity_id,project_id) VALUES (?,?,?,?,?)', [$u['id'], $type, now(), $a, $p]);
        run('DELETE FROM approvals WHERE user_id=? AND week_start=?', [$u['id'], week_start(date('Y-m-d'))]);  // hours changed
    });
    return r_home();
}

// Leave list. Details (reason, notes) are shown only to admin, HR, the supervisor and the person who applied.
const LEAVE_SELECT = 'SELECT r.*, u.full_name name, u.position, u.supervisor_id, sv.full_name supervisor_name, t.name type,
        sb.full_name sup_by_name, hb.full_name hr_by_name
        FROM leave_requests r JOIN users u ON u.id=r.user_id JOIN leave_types t ON t.id=r.leave_type_id
        LEFT JOIN users sv ON sv.id=u.supervisor_id LEFT JOIN users sb ON sb.id=r.sup_by LEFT JOIN users hb ON hb.id=r.hr_by';

// Adds can_sup / can_hr (buttons this viewer may press) and hides private details from other people
function leave_present(array $viewer, array $list): array {
    foreach ($list as &$l) {
        $private = $viewer['role'] === 'admin' || !empty($viewer['is_hr']) || (int)$viewer['id'] === (int)$l['user_id']
                || (int)$l['supervisor_id'] === (int)$viewer['id'];
        $l = array_merge($l, leave_can($viewer, $l));
        if (!$private) {
            $l['reason'] = ''; $l['sup_note'] = ''; $l['hr_note'] = '';
            if ($l['status'] === 'rejected') $l['status'] = 'hidden';
        }
    }
    unset($l);
    return array_values(array_filter($list, fn($l) => $l['status'] !== 'hidden'));
}
function leave_list(array $viewer, string $from, string $to, bool $withRejected = false): array {
    return leave_present($viewer, rows(LEAVE_SELECT . ' WHERE r.start_date<=? AND r.end_date>=? ' . ($withRejected ? '' : "AND r.status<>'rejected'") . ' ORDER BY r.start_date, u.full_name', [$to, $from]));
}

// Day / Week / Month tabs
function r_leave_feed(): array {
    $u = require_login(); [$from, $to] = range_in();
    return ['leaves' => leave_list($u, $from, $to),
            'holidays' => rows('SELECT * FROM holidays WHERE date BETWEEN ? AND ? ORDER BY date', [$from, $to])];
}

// Data for the graphs
function graph_data(string $from, string $to): array {
    $users = rows('SELECT id,schedule_id FROM users');
    $sum = summarize($users, $from, $to);
    $daily = [];
    foreach (date_list($from, $to) as $d) {
        $x = ['date' => $d, 'worked' => 0, 'break' => 0, 'overtime' => 0, 'holiday' => $sum['holidays'][$d] ?? null];
        foreach ($sum['days'] as $byDate) if (isset($byDate[$d]))
            foreach (['worked', 'break', 'overtime'] as $k) $x[$k] += $byDate[$d][$k];
        $daily[] = $x;
    }
    $named = function (string $table, array $totals) {
        $names = array_column(rows("SELECT id,name FROM $table"), 'name', 'id'); $out = [];
        arsort($totals);
        foreach ($totals as $id => $sec) $out[] = ['name' => $names[$id] ?? 'Not selected', 'seconds' => $sec];
        return $out;
    };
    return ['daily' => $daily, 'activities' => $named('activities', $sum['activities']), 'projects' => $named('projects', $sum['projects'])];
}
function r_graphs(): array { require_login(); [$from, $to] = range_in(); return graph_data($from, $to); }

<?php
// ===== LEAVE: REQUESTS, TWO APPROVALS (SUPERVISOR + HR) AND BALANCES =====
// A leave request needs TWO approvals: the supervisor of the person and HR.
//   - It stays "pending" until both have approved.
//   - It becomes "rejected" as soon as one of them rejects.
// Admin can act as supervisor or HR for anyone.

function r_leave_options(): array {
    $u = require_login();
    $sv = $u['supervisor_id'] ? val('SELECT full_name FROM users WHERE id=?', [$u['supervisor_id']]) : null;
    return ['types' => rows('SELECT * FROM leave_types ORDER BY id'),
            'members' => $u['role'] === 'admin' ? rows('SELECT id,full_name FROM users WHERE active=1 ORDER BY full_name') : [],
            'supervisor' => $sv ?: null];
}

// Days left for one person and leave type in one year (pending requests are reserved)
function balance(int $uid, array $type, string $year): array {
    $own = val('SELECT days FROM leave_entitlements WHERE user_id=? AND leave_type_id=?', [$uid, $type['id']]);
    $ent = $own === false ? (float)$type['days_per_year'] : (float)$own;
    $q = 'SELECT COALESCE(SUM(days),0) FROM leave_requests WHERE user_id=? AND leave_type_id=? AND status=? AND substr(start_date,1,4)=?';
    $used = (float)val($q, [$uid, $type['id'], 'approved', $year]);
    $pend = (float)val($q, [$uid, $type['id'], 'pending', $year]);
    return ['entitled' => $ent, 'used' => $used, 'pending' => $pend, 'left' => $type['limited'] ? $ent - $used - $pend : null];
}

// Overall result from the two approvals
function leave_overall(string $sup, string $hr): string {
    if ($sup === 'rejected' || $hr === 'rejected') return 'rejected';
    return ($sup === 'approved' && $hr === 'approved') ? 'approved' : 'pending';
}

// Which approval steps this viewer may decide now. $l needs: user_id, supervisor_id, status, sup_status, hr_status
function leave_can(array $viewer, array $l): array {
    $admin = $viewer['role'] === 'admin';
    $open = $l['status'] === 'pending' && ($admin || (int)$viewer['id'] !== (int)$l['user_id']);   // nobody approves their own leave (except admin)
    return [
        'can_sup' => $open && $l['sup_status'] === 'pending' && ($admin || (int)$l['supervisor_id'] === (int)$viewer['id']),
        'can_hr'  => $open && $l['hr_status'] === 'pending' && ($admin || !empty($viewer['is_hr'])),
    ];
}

// Add a request. Admin adds for anyone (approved straight away). Staff add their own (needs supervisor + HR).
function r_leave_add(): array {
    $me = require_login();
    if (!in_array($me['role'], ROLES_CAN_APPLY_LEAVE, true)) fail('Your account can view only. Please ask an admin to add your leave.', 403);
    $admin = $me['role'] === 'admin';
    $uid = $admin ? (int_in('user_id') ?: $me['id']) : $me['id'];
    $from = check_date(str_in('start_date', true)); $to = check_date(str_in('end_date', true));
    $half = !empty(body()['half_day']);
    if ($to < $from) fail('End date is before start date');
    if (substr($from, 0, 4) !== substr($to, 0, 4)) fail('Please make one request for each year');
    if ($half && $from !== $to) fail('Half day must start and end on the same date');
    $reason = str_in('reason');
    locked(function () use ($uid, $from, $to, $half, $reason, $admin, $me) {
        $user = row('SELECT * FROM users WHERE id=? AND active=1', [$uid]) ?? fail('Member not found', 404);
        $type = row('SELECT * FROM leave_types WHERE id=?', [int_in('leave_type_id')]) ?? fail('Choose a leave type');
        if (val("SELECT 1 FROM leave_requests WHERE user_id=? AND status<>'rejected' AND start_date<=? AND end_date>=?", [$uid, $to, $from]))
            fail('There is already leave on these dates');
        $days = leave_days($user, $type, $from, $to, $half);
        if ($days <= 0) fail('These dates are all rest days or holidays');
        $left = balance($uid, $type, substr($from, 0, 4))['left'];
        if ($left !== null && $days > $left) fail("Not enough balance: $left day(s) left");
        $st = $admin ? 'approved' : 'pending'; $by = $admin ? $me['id'] : null; $at = $admin ? now() : null;
        run('INSERT INTO leave_requests (user_id,leave_type_id,start_date,end_date,half_day,days,reason,status,decided_by,created_at,sup_status,sup_by,sup_at,hr_status,hr_by,hr_at)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$uid, $type['id'], $from, $to, (int)$half, $days, $reason, $st, $by, now(), $st, $by, $at, $st, $by, $at]);
    });
    return ['ok' => true];
}

// One approval step: stage = supervisor or hr
function r_leave_decide(): array {
    $me = require_login();
    $stage = str_in('stage', true, 20); $status = str_in('status', true, 20); $note = str_in('note', false, 300);
    if (!in_array($stage, ['supervisor', 'hr'], true)) fail('Invalid approval step');
    if (!in_array($status, ['approved', 'rejected'], true)) fail('Invalid status');
    $id = int_in('id');
    locked(function () use ($me, $stage, $status, $note, $id) {
        $l = row('SELECT r.*, u.supervisor_id FROM leave_requests r JOIN users u ON u.id=r.user_id WHERE r.id=?', [$id]) ?? fail('Request not found', 404);
        $can = leave_can($me, $l);
        if (!$can[$stage === 'hr' ? 'can_hr' : 'can_sup']) fail('You cannot decide this step. It may already be decided, or it is not yours to approve.', 403);
        $p = $stage === 'hr' ? 'hr' : 'sup';
        $sup = $p === 'sup' ? $status : $l['sup_status'];
        $hr = $p === 'hr' ? $status : $l['hr_status'];
        run("UPDATE leave_requests SET {$p}_status=?, {$p}_by=?, {$p}_at=?, {$p}_note=?, status=?, decided_by=? WHERE id=?",
            [$status, $me['id'], now(), $note, leave_overall($sup, $hr), $me['id'], $id]);
    });
    return ['ok' => true];
}

// Admin can correct any leave record
function r_leave_edit(): array {
    require_admin();
    $id = int_in('id');
    $from = check_date(str_in('start_date', true)); $to = check_date(str_in('end_date', true));
    $half = !empty(body()['half_day']); $reason = str_in('reason'); $reset = !empty(body()['reset']);
    if ($to < $from) fail('End date is before start date');
    if (substr($from, 0, 4) !== substr($to, 0, 4)) fail('Please make one request for each year');
    if ($half && $from !== $to) fail('Half day must start and end on the same date');
    locked(function () use ($id, $from, $to, $half, $reason, $reset) {
        $r = row('SELECT * FROM leave_requests WHERE id=?', [$id]) ?? fail('Request not found', 404);
        $user = row('SELECT * FROM users WHERE id=?', [$r['user_id']]) ?? fail('Member not found', 404);
        $type = row('SELECT * FROM leave_types WHERE id=?', [int_in('leave_type_id')]) ?? fail('Choose a leave type');
        if (val("SELECT 1 FROM leave_requests WHERE user_id=? AND id<>? AND status<>'rejected' AND start_date<=? AND end_date>=?", [$r['user_id'], $id, $to, $from]))
            fail('There is already leave on these dates');
        $days = leave_days($user, $type, $from, $to, $half);
        if ($days <= 0) fail('These dates are all rest days or holidays');
        run('UPDATE leave_requests SET leave_type_id=?, start_date=?, end_date=?, half_day=?, days=?, reason=? WHERE id=?',
            [$type['id'], $from, $to, (int)$half, $days, $reason, $id]);
        if ($reset)   // send it back to both approvers
            run("UPDATE leave_requests SET status='pending', decided_by=NULL, sup_status='pending', sup_by=NULL, sup_at=NULL, sup_note='',
                 hr_status='pending', hr_by=NULL, hr_at=NULL, hr_note='' WHERE id=?", [$id]);
    });
    return ['ok' => true];
}
function r_leave_delete(): array { require_admin(); run('DELETE FROM leave_requests WHERE id=?', [int_in('id')]); return ['ok' => true]; }

// A person can cancel their own request while it is still waiting
function r_leave_cancel(): array {
    $me = require_login();
    $n = run("DELETE FROM leave_requests WHERE id=? AND user_id=? AND status='pending'", [int_in('id'), $me['id']])->rowCount();
    if (!$n) fail('Only your own waiting requests can be cancelled', 409);
    return ['ok' => true];
}

// Tab "My requests"
function r_my_leave(): array {
    $u = require_login();
    return ['requests' => leave_present($u, rows(LEAVE_SELECT . ' WHERE r.user_id=? ORDER BY r.start_date DESC', [$u['id']]))];
}

// Tab "Approvals": supervisors see their team, HR and admin see everyone
function r_leave_approvals(): array {
    $u = require_login();
    if (!is_approver($u)) fail('Only supervisors, HR and admin can open this tab', 403);
    $since = date('Y-m-d', strtotime('-90 days'));
    $all = is_hr($u);
    $list = rows(LEAVE_SELECT . " WHERE (r.status='pending' OR r.created_at>=?)" . ($all ? '' : ' AND u.supervisor_id=?') . ' ORDER BY r.start_date DESC',
                 $all ? [$since] : [$since, $u['id']]);
    $list = array_values(array_filter(leave_present($u, $list), fn($l) => $u['role'] === 'admin' || (int)$l['user_id'] !== (int)$u['id']));
    return ['requests' => $list];
}

// Numbers shown beside the menu names (waiting for THIS person to approve)
function badge_counts(array $u): array {
    $leave = 0;
    if (is_approver($u)) {
        foreach (rows("SELECT r.*, u.supervisor_id FROM leave_requests r JOIN users u ON u.id=r.user_id WHERE r.status='pending'") as $l) {
            $c = leave_can($u, $l);
            if ($c['can_sup'] || $c['can_hr']) $leave++;
        }
    }
    $exit = $u['role'] === 'admin' ? (int)val("SELECT COUNT(*) FROM exit_permissions WHERE status='pending'") : 0;
    return ['leave' => $leave, 'exit' => $exit];
}

// Calendar: visible to everyone
function r_calendar(): array { return r_leave_feed(); }

// Overview tab: admin and HR
function r_leave_overview(): array {
    $u = require_hr(); $y = (int)($_GET['year'] ?? date('Y'));
    return ['requests' => leave_list($u, "$y-01-01", "$y-12-31", true), 'today' => date('Y-m-d')];
}

// Leave balances tab: admin and HR can look, only admin can change
function balance_table(string $year): array {
    $types = rows('SELECT * FROM leave_types ORDER BY id'); $out = [];
    foreach (active_users() as $u) {
        $b = [];
        foreach ($types as $t) $b[$t['id']] = balance($u['id'], $t, $year);
        $out[] = ['id' => $u['id'], 'name' => $u['full_name'], 'balances' => $b];
    }
    return ['types' => $types, 'members' => $out];
}
function r_balances(): array { require_hr(); return balance_table((string)(int)($_GET['year'] ?? date('Y'))); }
function r_entitlement_save(): array {
    require_admin(); $days = (float)(body()['days'] ?? -1);
    if ($days < 0 || $days > 366) fail('Days must be between 0 and 366');
    if (!val('SELECT 1 FROM users WHERE id=?', [int_in('user_id')]) || !val('SELECT 1 FROM leave_types WHERE id=?', [int_in('leave_type_id')])) fail('Not found', 404);
    run('INSERT OR REPLACE INTO leave_entitlements VALUES (?,?,?)', [int_in('user_id'), int_in('leave_type_id'), $days]);
    return ['ok' => true];
}

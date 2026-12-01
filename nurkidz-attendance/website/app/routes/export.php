<?php
// ===== CSV EXPORT AND DATABASE BACKUP (admin only) =====
function hrs(int $s): string { return number_format($s / 3600, 2, '.', ''); }

function send_csv(string $name, array $head, array $data): never {
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"nurkidz-$name.csv\"");
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // so Excel reads Malay and other characters correctly
    foreach ([$head, ...$data] as $line) {
        // Stop spreadsheet formulas hidden inside text
        $line = array_map(fn($c) => is_string($c) && preg_match('/^[=+\-@\t\r]/', $c) && !is_numeric($c) ? "'$c" : $c, $line);
        fputcsv($out, $line, ',', '"', '');
    }
    exit;
}

function r_export(): never {
    $me = require_admin(); $type = $_GET['type'] ?? '';
    if (in_array($type, ['tracked', 'activities', 'projects'])) {
        [$from, $to] = range_in(); $g = graph_data($from, $to);
        if ($type === 'tracked') send_csv("tracked-hours-$from-to-$to", ['Date', 'Worked hours', 'Break hours', 'Overtime hours', 'Holiday'],
            array_map(fn($d) => [$d['date'], hrs($d['worked']), hrs($d['break']), hrs($d['overtime']), $d['holiday'] ?? ''], $g['daily']));
        send_csv("$type-$from-to-$to", ['Name', 'Hours'], array_map(fn($x) => [$x['name'], hrs($x['seconds'])], $g[$type]));
    }
    if ($type === 'leaves') {
        [$from, $to] = range_in();
        send_csv("leave-$from-to-$to", ['Name', 'Leave type', 'Start', 'End', 'Days', 'Status', 'Supervisor approval', 'HR approval', 'Reason'],
            array_map(fn($l) => [$l['name'], $l['type'], $l['start_date'], $l['end_date'], $l['days'], $l['status'], $l['sup_status'], $l['hr_status'], $l['reason']], leave_list($me, $from, $to, true)));
    }
    if ($type === 'exit') send_csv('exit-permission', ['Date', 'Name', 'Start', 'End', 'Purpose', 'Supervisor who signed', 'Doctor note', 'Status', 'Decided by', 'Decided at', 'Admin note'],
        array_map(fn($e) => [$e['exit_date'], $e['name'], $e['start_time'], $e['end_time'], $e['purpose'], $e['supervisor_name'], $e['has_doctor_note'] ? 'Yes' : 'No', $e['status'], $e['admin_by_name'] ?? '', $e['admin_at'] ?? '', $e['admin_note']],
            rows(EXIT_SELECT . ' ORDER BY e.exit_date DESC, e.start_time DESC')));
    if ($type === 'status') send_csv('team-status', ['Name', 'Position', 'Branch', 'Status', 'Since'],
        array_map(fn($t) => [$t['name'], $t['position'], $t['branch'] ?? '', $t['state'], $t['since'] ?? ''], team_status()));
    if ($type === 'timesheet' || $type === 'approvals') {
        $w = week_data(week_start(check_date($_GET['week'] ?? date('Y-m-d'))));
        if ($type === 'timesheet') send_csv("timesheet-week-{$w['start']}", ['Name', 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Total hours', 'Overtime hours'],
            array_map(fn($m) => [$m['name'], ...array_map(fn($d) => hrs($d['total']), $m['days']), hrs($m['total']), hrs($m['overtime'])], $w['members']));
        send_csv("approvals-week-{$w['start']}", ['Name', 'Total hours', 'Overtime hours', 'Projects', 'Status', 'Note', 'Decided by'],
            array_map(fn($m) => [$m['name'], hrs($m['total']), hrs($m['overtime']),
                implode('; ', array_map(fn($k, $v) => "$k: " . hrs($v), array_keys($m['projects']), $m['projects'])),
                $m['approval']['status'] ?? 'pending', $m['approval']['note'] ?? '', $m['approval']['by_name'] ?? ''], $w['members']));
    }
    if ($type === 'balances') {
        $year = (string)(int)($_GET['year'] ?? date('Y')); $b = balance_table($year); $data = [];
        foreach ($b['members'] as $m) foreach ($b['types'] as $t) { $x = $m['balances'][$t['id']];
            $data[] = [$m['name'], $t['name'], $x['entitled'], $x['used'], $x['pending'], $x['left'] ?? 'No limit']; }
        send_csv("leave-balances-$year", ['Name', 'Leave type', 'Allowance', 'Used', 'Pending', 'Left'], $data);
    }
    if ($type === 'payroll') {
        $p = payroll_data($me, $_GET['month'] ?? date('Y-m'));
        send_csv("payroll-estimate-{$p['month']}", ['Staff ID', 'Name', 'Basic RM', 'Worked hours', 'Break hours', 'OT hours (work day)', 'Rest day or holiday hours', 'Paid leave days', 'Unpaid leave days', 'OT pay RM', 'Unpaid deduction RM', 'Gross estimate RM'],
            array_map(fn($r) => [$r['staff_code'], $r['name'], $r['basic'], hrs($r['worked']), hrs($r['break']), hrs($r['ot_normal']), hrs($r['ot_rest']), $r['paid_leave'], $r['unpaid_leave'], $r['ot_pay'], $r['deduction'], $r['gross']], $p['rows']));
    }
    if ($type === 'people') send_csv('members', ['Staff ID', 'Name', 'Username', 'Role', 'Active', 'Email', 'Phone', 'IC no', 'Position', 'Branch', 'Schedule', 'Join date', 'Basic salary', 'Emergency contact', 'Emergency phone'],
        array_map(fn($u) => [$u['staff_code'], $u['full_name'], $u['username'], $u['role'], $u['active'] ? 'Yes' : 'No', $u['email'], $u['phone'], $u['ic_no'], $u['position'], $u['branch'] ?? '', $u['schedule'] ?? '', $u['join_date'], $u['basic_salary'], $u['emergency_name'], $u['emergency_phone']], r_people()['people']));
    if (isset(LISTS[$type])) send_csv(str_replace('_', '-', $type), LISTS[$type],
        array_map(fn($r) => array_map(fn($c) => $r[$c], LISTS[$type]), rows("SELECT * FROM $type ORDER BY id")));
    if ($type === 'organization') send_csv('organization', ['Field', 'Value'], array_map('array_values', rows('SELECT key,value FROM organization')));
    fail('Unknown export');
}

// Download a full copy of the database
function r_backup(): never {
    require_admin();
    $tmp = DATA_DIR . '/backup-' . bin2hex(random_bytes(6)) . '.sqlite';
    db()->exec('VACUUM INTO ' . db()->quote($tmp));   // safe copy even while people are using it
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="nurkidz-backup-' . date('Y-m-d-His') . '.sqlite"');
    header('Content-Length: ' . filesize($tmp));
    readfile($tmp); unlink($tmp); exit;
}

<?php
// ===== PAYROLL ESTIMATE =====
// Gross estimate only. EPF, SOCSO, EIS, PCB and rest day / holiday pay rates are NOT calculated.
function payroll_data(array $viewer, string $month): array {
    if (!preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month)) fail('Invalid month');
    $from = "$month-01"; $to = date('Y-m-t', strtotime($from));
    $users = rows('SELECT id,full_name,staff_code,schedule_id,basic_salary FROM users WHERE active=1' .
        ($viewer['role'] === 'admin' ? '' : ' AND id=' . (int)$viewer['id']) . ' ORDER BY full_name');
    $sum = summarize($users, $from, $to); $out = [];
    $days = max(1, (float)setting('payroll_days')); $hours = max(1, (float)setting('hours_per_day')); $otRate = (float)setting('ot_rate');
    foreach ($users as $u) {
        $w = 0; $otNormal = 0; $otRest = 0; $br = 0;
        foreach ($sum['days'][$u['id']] ?? [] as $v) {
            $w += $v['total']; $br += $v['break'];
            if ($v['rest']) $otRest += $v['overtime']; else $otNormal += $v['overtime'];
        }
        $leave = ['paid' => 0.0, 'unpaid' => 0.0];
        foreach (rows("SELECT r.*, t.paid, t.calendar_days FROM leave_requests r JOIN leave_types t ON t.id=r.leave_type_id
                       WHERE r.user_id=? AND r.status='approved' AND r.start_date<=? AND r.end_date>=?", [$u['id'], $to, $from]) as $l) {
            // count only the days that fall inside this month
            $leave[$l['paid'] ? 'paid' : 'unpaid'] += leave_days($u, $l, max($from, $l['start_date']), min($to, $l['end_date']), (bool)$l['half_day']);
        }
        $daily = $u['basic_salary'] / $days; $hourly = $daily / $hours;
        $otPay = round($otNormal / 3600 * $hourly * $otRate, 2);
        $cut = round(min($u['basic_salary'], $leave['unpaid'] * $daily), 2);
        $out[] = ['name' => $u['full_name'], 'staff_code' => $u['staff_code'], 'basic' => (float)$u['basic_salary'], 'worked' => $w, 'break' => $br,
                  'ot_normal' => $otNormal, 'ot_rest' => $otRest, 'paid_leave' => $leave['paid'], 'unpaid_leave' => $leave['unpaid'],
                  'ot_pay' => $otPay, 'deduction' => $cut, 'gross' => round($u['basic_salary'] + $otPay - $cut, 2)];
    }
    return ['month' => $month, 'rows' => $out, 'rules' => ['days' => $days, 'hours' => $hours, 'ot_rate' => $otRate]];
}
function r_payroll(): array { $u = require_login(); return payroll_data($u, $_GET['month'] ?? date('Y-m')); }

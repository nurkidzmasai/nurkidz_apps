<?php
// ===== WORKING HOURS CALCULATION =====

// Current state of a person: out, in or break
function user_state(int $uid): array {
    $e = row('SELECT * FROM time_entries WHERE user_id=? ORDER BY at DESC, id DESC LIMIT 1', [$uid]);
    if (!$e || $e['type'] === 'out') return ['state' => 'out', 'since' => $e['at'] ?? null, 'entry' => $e];
    if (time() - strtotime($e['at']) > max_shift_secs()) return ['state' => 'out', 'since' => null, 'entry' => $e];
    return ['state' => $e['type'] === 'break_start' ? 'break' : 'in', 'since' => $e['at'], 'entry' => $e];
}

// Turn clock events into shifts. A shift belongs to the day it started.
function build_shifts(array $entries): array {
    $shifts = []; $cur = null; $mark = null; $mode = null;
    $close = function (bool $missing) use (&$shifts, &$cur) {
        if ($cur) { $cur['missing_out'] = $missing; $shifts[] = $cur; $cur = null; }
    };
    foreach ($entries as $e) {
        $t = strtotime($e['at']);
        if ($cur && $t - $cur['start'] > max_shift_secs()) $close(true);
        if ($e['type'] === 'in') {
            $close(true);
            $cur = ['start' => $t, 'end' => null, 'date' => substr($e['at'], 0, 10), 'work' => 0, 'break' => 0,
                    'activity_id' => $e['activity_id'], 'project_id' => $e['project_id']];
            $mark = $t; $mode = 'work';
            continue;
        }
        if (!$cur) continue;
        $cur[$mode] += max(0, $t - $mark); $mark = $t;
        if ($e['type'] === 'break_start') $mode = 'break';
        if ($e['type'] === 'break_end') $mode = 'work';
        if ($e['type'] === 'out') { $cur['end'] = $t; $close(false); }
    }
    if ($cur) {   // still working now
        if (time() - $cur['start'] <= max_shift_secs()) { $cur[$mode] += max(0, time() - $mark); $close(false); }
        else $close(true);
    }
    return $shifts;
}

function holiday_map(string $from, string $to): array {
    return array_column(rows('SELECT date,name FROM holidays WHERE date BETWEEN ? AND ?', [$from, $to]), 'name', 'date');
}
function all_schedules(): array {
    $out = [];
    foreach (rows('SELECT * FROM schedules') as $s) $out[$s['id']] = $s;
    return $out;
}
function work_days(?array $s): array { return array_map('intval', explode(',', $s['work_days'] ?? '1,2,3,4,5')); }
function normal_seconds(?array $s): int {   // expected paid time for one day
    if (!$s) return 8 * 3600;
    $len = strtotime($s['end_time']) - strtotime($s['start_time']);
    if ($len <= 0) $len += 86400;
    return max(0, $len - $s['break_minutes'] * 60);
}

/* Daily totals for each person (seconds).
   worked = normal hours, overtime = extra hours (all hours on rest days and holidays).
   Returns [days][user_id][date] and activity/project totals. */
function summarize(array $users, string $from, string $to): array {
    $sched = all_schedules(); $hol = holiday_map($from, $to);
    $all = rows('SELECT * FROM time_entries WHERE at >= ? AND at < ? ORDER BY user_id, at, id',
                [add_days($from, -1) . ' 00:00:00', add_days($to, 2) . ' 00:00:00']);
    $by = [];
    foreach ($all as $e) $by[$e['user_id']][] = $e;
    $days = []; $act = []; $proj = [];
    foreach ($users as $u) {
        $s = $sched[$u['schedule_id']] ?? null;
        foreach (build_shifts($by[$u['id']] ?? []) as $sh) {
            $d = $sh['date'];
            if ($d < $from || $d > $to) continue;
            $days[$u['id']][$d] ??= ['total' => 0, 'break' => 0, 'missing' => false, 'projects' => []];
            $days[$u['id']][$d]['total'] += $sh['work'];
            $days[$u['id']][$d]['break'] += $sh['break'];
            if ($sh['missing_out']) $days[$u['id']][$d]['missing'] = true;
            $a = (int)$sh['activity_id']; $p = (int)$sh['project_id'];
            $act[$a] = ($act[$a] ?? 0) + $sh['work'];
            $proj[$p] = ($proj[$p] ?? 0) + $sh['work'];
            $days[$u['id']][$d]['projects'][$p] = ($days[$u['id']][$d]['projects'][$p] ?? 0) + $sh['work'];
        }
        // Split each day into normal hours and overtime
        foreach (array_keys($days[$u['id']] ?? []) as $d) {
            $rest = isset($hol[$d]) || !in_array((int)date('w', strtotime($d)), work_days($s), true);
            $limit = $rest ? 0 : normal_seconds($s);
            $total = $days[$u['id']][$d]['total'];
            $days[$u['id']][$d] += ['worked' => min($total, $limit), 'overtime' => max(0, $total - $limit), 'rest' => $rest];
        }
    }
    return ['days' => $days, 'activities' => $act, 'projects' => $proj, 'holidays' => $hol];
}

// Number of leave days between two dates for one person
function leave_days(array $user, array $type, string $from, string $to, bool $half): float {
    $s = $user['schedule_id'] ? row('SELECT * FROM schedules WHERE id=?', [$user['schedule_id']]) : null;
    $hol = holiday_map($from, $to); $n = 0;
    foreach (date_list($from, $to) as $d) {
        if ($type['calendar_days'] || (!isset($hol[$d]) && in_array((int)date('w', strtotime($d)), work_days($s), true))) $n++;
    }
    return ($half && $n == 1) ? 0.5 : (float)$n;
}

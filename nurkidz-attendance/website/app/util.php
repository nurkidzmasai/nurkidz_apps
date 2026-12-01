<?php
// ===== INPUT AND OUTPUT HELPERS =====
class ApiError extends Exception {}
function fail(string $msg, int $code = 400): never { throw new ApiError($msg, $code); }

// Read the JSON sent by the website
function body(): array {
    static $b = null;
    if ($b === null) $b = json_decode(file_get_contents('php://input'), true) ?: [];
    return $b;
}
function str_in(string $key, bool $required = false, int $max = 500, ?array $src = null): string {
    $src ??= body();
    $v = trim(is_scalar($src[$key] ?? '') ? (string)($src[$key] ?? '') : '');
    if ($required && $v === '') fail('Please fill in: ' . str_replace('_', ' ', $key));
    if (mb_strlen($v) > $max) fail('Text is too long: ' . str_replace('_', ' ', $key));
    return $v;
}
function int_in(string $key): int { return (int)(body()[$key] ?? 0); }

// Dates must look like YYYY-MM-DD and really exist
function check_date(string $d): string {
    $x = DateTime::createFromFormat('!Y-m-d', $d);
    if (!$x || $x->format('Y-m-d') !== $d || $d < '2000-01-01' || $d > '2100-12-31') fail('Invalid date');
    return $d;
}
function add_days(string $d, int $n): string { return date('Y-m-d', strtotime("$d $n day")); }
function week_start(string $d): string { return add_days($d, -(int)date('w', strtotime($d))); }  // Sunday
function date_list(string $from, string $to): array {
    $out = [];
    for ($d = $from; $d <= $to; $d = add_days($d, 1)) $out[] = $d;
    return $out;
}
// Date range chosen on screen (limited to about 1 year)
function range_in(): array {
    $from = check_date($_GET['from'] ?? date('Y-m-d'));
    $to = check_date($_GET['to'] ?? $from);
    if ($to < $from || strtotime($to) - strtotime($from) > 370 * 86400) fail('Invalid date range');
    return [$from, $to];
}

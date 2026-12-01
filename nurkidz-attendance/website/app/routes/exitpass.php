<?php
// ===== EXIT PERMISSION (staff leaving the workplace during working hours) =====
// How it works:
//   1. The staff member fills in the request form (the separate website, link in Settings > System settings).
//   2. The supervisor approves and signs the form first.
//   3. The supervisor (or HR or admin) records the signed form here. Admin is notified (number beside the menu).
//   4. Admin gives the final approval. Approved and rejected records stay in the list.

const EXIT_SELECT = 'SELECT e.*, u.full_name name, u.position, rb.full_name recorded_by_name, ab.full_name admin_by_name
        FROM exit_permissions e JOIN users u ON u.id=e.user_id
        LEFT JOIN users rb ON rb.id=e.recorded_by LEFT JOIN users ab ON ab.id=e.admin_by';

function exit_dir(): string {
    $d = DATA_DIR . '/exitpass';
    if (!is_dir($d)) mkdir($d, 0700, true);
    return $d;
}

// Supervisors, HR and admin see every record. Other people see only their own.
function r_exit_list(): array {
    $u = require_login(); $all = can_record_exit($u);
    $items = rows(EXIT_SELECT . ($all ? '' : ' WHERE e.user_id=' . (int)$u['id']) .
        " ORDER BY (e.status='pending') DESC, e.exit_date DESC, e.start_time DESC LIMIT 300");
    foreach ($items as &$e) { $e['has_image'] = $e['form_image'] !== ''; unset($e['form_image']); }
    unset($e);
    return ['items' => $items, 'can_record' => $all,
            'members' => $all ? rows('SELECT id,full_name FROM users WHERE active=1 ORDER BY full_name COLLATE NOCASE') : []];
}

// Picture of the signed form: sent from the browser as a small JPG/PNG/WEBP (data URL)
function save_exit_image(string $data): string {
    if (strlen($data) > 4500000) fail('The form picture is too big (maximum 3 MB)');
    $comma = strpos($data, ',');
    if ($comma === false || !preg_match('#^data:image/(jpeg|png|webp);base64$#', substr($data, 0, $comma))) fail('The form picture must be a JPG, PNG or WEBP image');
    $bin = base64_decode(substr($data, $comma + 1), true);
    if ($bin === false || strlen($bin) > 3 * 1024 * 1024) fail('The form picture is too big (maximum 3 MB)');
    $info = @getimagesizefromstring($bin);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) fail('This file is not a valid picture');
    $name = bin2hex(random_bytes(12)) . '.' . $types[$info[2]];
    file_put_contents(exit_dir() . '/' . $name, $bin);
    return $name;
}
function drop_exit_image(string $file): void { if ($file !== '') @unlink(exit_dir() . '/' . basename($file)); }

// Add (supervisor, HR, admin) or edit (admin only)
function r_exit_save(): array {
    $me = require_login(); $id = int_in('id');
    if ($id) require_admin();
    elseif (!can_record_exit($me)) fail('Only supervisors, HR or admin can record an exit permission', 403);
    $uid = int_in('user_id'); $date = check_date(str_in('exit_date', true));
    $start = str_in('start_time', true, 5); $end = str_in('end_time', true, 5);
    foreach ([$start, $end] as $t) if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t)) fail('Invalid time');
    if ($end <= $start) fail('End time must be after start time');
    $purpose = str_in('purpose', true, 240);
    $doctor = !empty(body()['has_doctor_note']) ? 1 : 0;
    $supName = str_in('supervisor_name', false, 100);
    $adminNote = str_in('admin_note', false, 300);
    $image = (string)(body()['image'] ?? ''); $removeImage = !empty(body()['remove_image']);
    $wanted = $id ? str_in('status', true, 20) : 'pending';
    if (!in_array($wanted, ['pending', 'approved', 'rejected'], true)) fail('Invalid status');
    if (!$id && $me['role'] === 'admin' && !empty(body()['approve_now'])) $wanted = 'approved';

    locked(function () use ($me, $id, $uid, $date, $start, $end, $purpose, $doctor, $supName, $adminNote, $image, $removeImage, $wanted) {
        if (!val('SELECT 1 FROM users WHERE id=?', [$uid])) fail('Choose a member', 404);
        $old = $id ? (row('SELECT * FROM exit_permissions WHERE id=?', [$id]) ?? fail('Record not found', 404)) : null;
        if (val("SELECT 1 FROM exit_permissions WHERE user_id=? AND exit_date=? AND start_time=? AND end_time=? AND status<>'rejected' AND id<>?", [$uid, $date, $start, $end, $id]))
            fail('This exit permission is already recorded');
        $file = $old['form_image'] ?? ''; $oldFile = '';
        if ($image !== '') { $oldFile = $file; $file = save_exit_image($image); }
        elseif ($removeImage) { $oldFile = $file; $file = ''; }
        $sameStatus = $old && $old['status'] === $wanted;
        $by = $wanted === 'pending' ? null : ($sameStatus ? $old['admin_by'] : $me['id']);
        $at = $wanted === 'pending' ? null : ($sameStatus ? $old['admin_at'] : now());
        $supName = $supName !== '' ? $supName : ($old['supervisor_name'] ?? $me['full_name']);
        if ($id) {
            run('UPDATE exit_permissions SET user_id=?, exit_date=?, start_time=?, end_time=?, purpose=?, has_doctor_note=?, supervisor_name=?,
                 form_image=?, status=?, admin_by=?, admin_at=?, admin_note=? WHERE id=?',
                [$uid, $date, $start, $end, $purpose, $doctor, $supName, $file, $wanted, $by, $at, $adminNote, $id]);
        } else {
            run('INSERT INTO exit_permissions (user_id,exit_date,start_time,end_time,purpose,has_doctor_note,supervisor_name,recorded_by,form_image,status,admin_by,admin_at,admin_note,created_at)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                [$uid, $date, $start, $end, $purpose, $doctor, $supName, $me['id'], $file, $wanted, $by, $at, $adminNote, now()]);
        }
        if ($oldFile !== '' && $oldFile !== $file) drop_exit_image($oldFile);
    });
    return ['ok' => true];
}

// Admin: final approval or rejection of a waiting record
function r_exit_decide(): array {
    $me = require_admin(); $status = str_in('status', true, 20);
    if (!in_array($status, ['approved', 'rejected'], true)) fail('Invalid status');
    $n = run("UPDATE exit_permissions SET status=?, admin_by=?, admin_at=?, admin_note=? WHERE id=? AND status='pending'",
        [$status, $me['id'], now(), str_in('note', false, 300), int_in('id')])->rowCount();
    if (!$n) fail('This request was already decided', 409);
    return ['ok' => true];
}

function r_exit_delete(): array {
    require_admin();
    $e = row('SELECT * FROM exit_permissions WHERE id=?', [int_in('id')]) ?? fail('Record not found', 404);
    run('DELETE FROM exit_permissions WHERE id=?', [$e['id']]);
    drop_exit_image($e['form_image']);
    return ['ok' => true];
}

// Shows the saved picture of the signed form (admin, HR, supervisors and the person themselves)
function r_exit_file(): never {
    $u = require_login();
    $e = row('SELECT * FROM exit_permissions WHERE id=?', [(int)($_GET['id'] ?? 0)]) ?? fail('Not found', 404);
    if (!can_record_exit($u) && (int)$e['user_id'] !== (int)$u['id']) fail('Not allowed', 403);
    $f = exit_dir() . '/' . basename($e['form_image']);
    if ($e['form_image'] === '' || !is_file($f)) fail('There is no picture for this record', 404);
    $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][strtolower(pathinfo($f, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($f));
    readfile($f);
    exit;
}

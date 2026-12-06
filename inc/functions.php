<?php
// Shared helpers used by every module. See docs/core-api.md.

/** Escape for HTML output. */
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
/** GET / POST value (trimmed). */
function g($k, $d = '') { return isset($_GET[$k]) ? (is_array($_GET[$k]) ? $_GET[$k] : trim($_GET[$k])) : $d; }
function p($k, $d = '') { return isset($_POST[$k]) ? (is_array($_POST[$k]) ? $_POST[$k] : trim($_POST[$k])) : $d; }
function is_post() { return $_SERVER['REQUEST_METHOD'] === 'POST'; }
function redirect($url) { header('Location: ' . $url); exit; }
function back($fallback = 'index.php') { redirect(!empty($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : $fallback); }
function now() { return date('Y-m-d H:i:s'); }
function today() { return date('Y-m-d'); }

/** Build a URL from a base ("page.php?t=x") and extra params. */
function u($base, array $params = [])
{
    $params = array_filter($params, function ($v) { return $v !== null && $v !== ''; });
    if (!$params) return $base;
    return $base . (strpos($base, '?') === false ? '?' : '&') . http_build_query($params);
}

/** Flash messages: flash('Saved') to set, flash() to read all. */
function flash($msg = null, $type = 'ok')
{
    if ($msg !== null) { $_SESSION['flash'][] = [$type, $msg]; return null; }
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function csrf_token()
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return $_SESSION['csrf'];
}
function csrf_field() { return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check()
{
    if (!hash_equals(csrf_token(), (string)($_POST['_csrf'] ?? ''))) {
        http_response_code(400);
        echo '<!doctype html><meta charset="utf-8"><body style="font-family:system-ui;max-width:600px;margin:60px auto">'
           . '<h2>Your session has expired</h2><p>For your security the form could not be submitted. Please go back, reload the page and try again.</p>'
           . '<p><a href="javascript:history.back()">Go back</a></p></body>';
        exit;
    }
}

function setting($k, $d = null) { $v = val('SELECT v FROM settings WHERE k=?', [$k]); return $v === null ? $d : $v; }
function set_setting($k, $v) { db_upsert('settings', ['k' => $k, 'v' => (string)$v], ['v']); }
/** Stored secrets (SMTP password, WhatsApp token) are encrypted with APP_KEY from inc/config.php when it is set. */
function secret_put($k, $v)
{
    $v = (string)$v;
    if ($v !== '' && defined('APP_KEY') && APP_KEY !== '' && function_exists('openssl_encrypt')) {
        $iv = random_bytes(12);
        $c = openssl_encrypt($v, 'aes-256-gcm', hash('sha256', APP_KEY, true), OPENSSL_RAW_DATA, $iv, $tag);
        $v = 'enc:' . base64_encode($iv . $tag . $c);
    }
    set_setting($k, $v);
}
function secret_get($k)
{
    $v = (string)setting($k, '');
    if (strpos($v, 'enc:') !== 0) return $v;
    if (!defined('APP_KEY') || !function_exists('openssl_decrypt')) return '';
    $raw = base64_decode(substr($v, 4));
    $out = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hash('sha256', APP_KEY, true), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    return $out === false ? '' : $out;
}

/** Next unique record number, e.g. next_number('CAN') => CAN-2026-00001. */
function next_number($prefix)
{
    $y = date('Y');
    $key = $prefix . '-' . $y;
    db_insert_ignore('counters', ['prefix' => $key, 'n' => 0]);
    q('UPDATE counters SET n=n+1 WHERE prefix=?', [$key]);
    return sprintf('%s-%s-%05d', $prefix, $y, (int)val('SELECT n FROM counters WHERE prefix=?', [$key]));
}

/** Audit trail entry. */
function audit($action, $tbl = null, $id = null, $old = null, $new = null, $reason = null)
{
    $u = function_exists('me') ? me() : null;
    if (!$u && !empty($_SESSION['uid'])) $u = row('SELECT * FROM users WHERE id=?', [$_SESSION['uid']]);
    $actor = $u ? $u['name'] . ' (' . $u['username'] . ')' : (isset($_SESSION['portal']) ? $_SESSION['portal']['type'] . ' portal: ' . $_SESSION['portal']['name'] : 'system');
    ins('audit', [
        'at' => now(), 'actor' => $actor, 'actor_type' => $u ? 'staff' : (isset($_SESSION['portal']) ? $_SESSION['portal']['type'] : 'system'),
        'actor_id' => $u ? $u['id'] : ($_SESSION['portal']['id'] ?? null), 'action' => $action, 'tbl' => $tbl, 'rec_id' => $id,
        'old_v' => $old === null ? null : (is_string($old) ? $old : json_encode($old, JSON_UNESCAPED_UNICODE)),
        'new_v' => $new === null ? null : (is_string($new) ? $new : json_encode($new, JSON_UNESCAPED_UNICODE)),
        'reason' => $reason, 'ip' => PHP_SAPI === 'cli' ? 'cli' : client_ip(),
    ]);
}

function money($v, $cur = null) { return ($cur ?: setting('currency', 'AED')) . ' ' . number_format((float)$v, 2); }
function num($v) { return number_format((float)$v, (float)$v == (int)$v ? 0 : 2); }
function dfmt($d) { return $d ? date('d M Y', strtotime($d)) : ''; }
function dtfmt($d) { return $d ? date('d M Y, H:i', strtotime($d)) : ''; }
function ago($d)
{
    if (!$d) return '';
    $s = time() - strtotime($d);
    if ($s < 60) return 'just now';
    if ($s < 3600) return floor($s / 60) . ' min ago';
    if ($s < 86400) return floor($s / 3600) . ' h ago';
    if ($s < 86400 * 30) return floor($s / 86400) . ' d ago';
    return dfmt($d);
}

/** Staff name by id (memoised). */
function user_name($id)
{
    static $m = [];
    if (!$id) return '';
    if (!isset($m[$id])) $m[$id] = (string)val('SELECT name FROM users WHERE id=?', [$id]);
    return $m[$id];
}
function staff_list($rolePrefix = null)
{
    if ($rolePrefix) {
        $l = rows('SELECT u.id, u.name, u.username FROM users u JOIN roles r ON r.id=u.role_id WHERE u.active=1 AND r.name LIKE ? ORDER BY u.name', [$rolePrefix . '%']);
        if ($l) return $l;
    }
    return rows('SELECT id, name, username FROM users WHERE active=1 ORDER BY name');
}

/** Configurable dropdown values (Admin Control Centre > Custom options). */
$GLOBALS['OPT_DEFAULTS'] = [];
function opt_defaults($list, array $values) { $GLOBALS['OPT_DEFAULTS'][$list] = $values; }
function options($list)
{
    static $cache = [];
    if (isset($cache[$list])) return $cache[$list];
    $v = array_column(rows('SELECT value FROM options WHERE list=? AND active=1 ORDER BY sort, value', [$list]), 'value');
    if (!$v && !val('SELECT COUNT(*) FROM options WHERE list=?', [$list]) && !empty($GLOBALS['OPT_DEFAULTS'][$list])) {
        foreach ($GLOBALS['OPT_DEFAULTS'][$list] as $i => $x) ins('options', ['list' => $list, 'value' => $x, 'sort' => $i, 'active' => 1]);
        $v = $GLOBALS['OPT_DEFAULTS'][$list];
    }
    return $cache[$list] = $v;
}

/** Badge with a tone picked from the word. */
function badge($text)
{
    if ($text === null || $text === '') return '';
    $t = strtolower($text);
    $tone = 'muted';
    $map = [
        'ok' => ['active', 'approved', 'selected', 'paid', 'done', 'completed', 'verified', 'joined', 'deployed', 'won', 'present', 'pass', 'published', 'yes', 'travelled', 'resolved', 'received', 'accepted', 'placed', 'issued', 'confirmed', 'answered', 'open file'],
        'bad' => ['rejected', 'not selected', 'cancelled', 'closed', 'lost', 'absent', 'fail', 'declined', 'critical', 'overdue', 'did not travel', 'terminated', 'missing', 'expired', 'no show', 'suspended', 'reversed', 'no'],
        'warn' => ['pending', 'on hold', 'issue', 'high', 'urgent', 'draft', 'in progress', 'partially', 'needs review', 'rescheduled', 'late', 'documentation', 'visa', 'processing', 'requested', 'half'],
        'info' => ['new', 'hr assigned', 'interviewed', 'file opened', 'in deployment', 'submitted', 'open', 'scheduled', 'sent', 'assigned', 'prospect', 'proposal', 'qualified', 'contacted', 'to do', 'ready'],
    ];
    foreach ($map as $k => $words) foreach ($words as $w) if (strpos($t, $w) !== false) { $tone = $k; break 2; }
    return '<span class="badge b-' . $tone . '">' . e($text) . '</span>';
}

/** File types allowed in the private chat: documents, photos and voice messages. */
const CHAT_TYPES = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webm', 'ogg', 'm4a', 'mp3'];
/** Validate and store an uploaded file. Returns [relative path or null, error or null]. */
function upload_file($field, $sub = 'files', $required = false, $types = null, $maxMb = 10)
{
    $types = $types ?: ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return [null, $required ? 'Please attach the file.' : null];
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) return [null, 'The file could not be uploaded (error ' . (int)$f['error'] . ').'];
    if ($f['size'] > $maxMb * 1024 * 1024) return [null, 'The file is larger than ' . $maxMb . ' MB.'];
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $types, true)) return [null, 'Allowed file types: ' . strtoupper(implode(', ', $types)) . '.'];
    // check the real content, not only the name (stops disguised files)
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $mime = (string)finfo_file($fi, $f['tmp_name']);
        $okMime = ['pdf' => ['application/pdf'], 'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
            'doc' => ['application/msword', 'application/x-ole-storage', 'application/CDFV2', 'application/vnd.ms-office'],
            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'], 'csv' => ['text/plain', 'text/csv'],
            'webm' => ['audio/webm', 'video/webm'], 'ogg' => ['audio/ogg', 'video/ogg', 'application/ogg'], 'm4a' => ['audio/mp4', 'audio/x-m4a', 'video/mp4', 'audio/m4a'], 'mp3' => ['audio/mpeg', 'audio/mp3']];
        if (isset($okMime[$ext]) && !in_array($mime, $okMime[$ext], true)) return [null, 'The file content does not match a real ' . strtoupper($ext) . ' file.'];
    }
    $dir = ROOT . '/uploads/' . $sub;
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $name = date('Ymd-His') . '-' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
        if (!@rename($f['tmp_name'], $dir . '/' . $name)) return [null, 'The file could not be saved. Check that uploads/ is writable.'];
    }
    return [$sub . '/' . $name, null];
}
function file_link($path, $label = 'Download')
{
    if (!$path) return '';
    return '<a class="file-link" href="file.php?f=' . rawurlencode($path) . '">' . icon('download', 14) . ' ' . e($label) . '</a>';
}

/** Notification for a staff user. */
function notify($uid, $text, $link = '', $kind = 'system', $key = null, array $vars = [])
{
    if (!$uid) return;
    $tail = $key && isset(VOICE_TAILS[$key]) ? voice_fill(VOICE_TAILS[$key], $vars) : null;
    ins('notifications', ['user_id' => $uid, 'kind' => $kind, 'text' => $text, 'link' => $link, 'is_read' => 0, 'at' => now(), 'msg_key' => $key, 'say_tail' => $tail]);
}
/** Notification types: label, default sound and icon (the Super Admin changes them in Admin → Notification sounds). */
const NOTIF_KINDS = [
    'assigned' => ['Candidate assigned to me', 'chime', 'user-plus'], 'file' => ['File confirmed — ready for deployment', 'ding', 'folder'],
    'deploy' => ['Candidate sent to my deployment team', 'bell', 'send'], 'chat' => ['New chat message', 'pop', 'chat'],
    'lead' => ['New enquiry, lead or WhatsApp message', 'soft', 'target'], 'approval' => ['Approval needed', 'alert', 'check-circle'],
    'payment' => ['Payment received', 'cash', 'dollar'], 'task' => ['Task, issue or ticket', 'alert', 'alert'],
    'call' => ['Called to the office', 'alert', 'bell'], 'announce' => ['Announcement from the management', 'chime', 'megaphone'],
    'entry' => ['New entry anywhere (Super Admin)', 'soft', 'activity'], 'system' => ['Other notifications', 'soft', 'bell']];
const NOTIF_SOUNDS = ['chime' => 'Chime', 'bell' => 'Bell', 'ding' => 'Ding', 'pop' => 'Pop', 'soft' => 'Soft', 'alert' => 'Alert', 'cash' => 'Cash register', 'none' => 'Silent'];
function notif_config()
{
    static $c = null;
    if ($c !== null) return $c;
    $saved = json_decode((string)setting('notif_config', ''), true) ?: [];
    $c = [];
    foreach (NOTIF_KINDS as $k => $d) $c[$k] = ['on' => (bool)($saved[$k]['on'] ?? true), 'sound' => $saved[$k]['sound'] ?? $d[1], 'icon' => $saved[$k]['icon'] ?? $d[2], 'label' => $d[0],
        'voice' => (bool)($saved[$k]['voice'] ?? in_array($k, ['assigned', 'file', 'deploy', 'chat', 'lead', 'payment', 'call', 'announce'], true))];
    return $c;
}
/** Spoken / written alert messages. The Super Admin edits the wording in Admin → Notification sounds. [who/when, alert type, default text] */
const VOICE_MSGS = [
    'hr_new' => ['HR — new candidate assigned', 'assigned', 'New candidate assigned to you: {name}, ready for {position}.'],
    'reception_new' => ['Reception — candidate registered online', 'lead', 'New online registration: {name}, applying for {position}. Please assign an HR officer.'],
    'reception_file' => ['Reception — HR finished the file', 'file', 'File done: {name}, {position}. Please assign the deployment team.'],
    'deploy_new' => ['Deployment — new file assigned', 'deploy', 'New file ready for deployment: {name}, {position}.'],
    'deploy_portal' => ['Deployment — candidate activated the portal', 'deploy', '{name} has activated the candidate portal. You can message the candidate now.'],
    'deploy_chat' => ['Deployment — new message from a candidate', 'chat', 'New message from {name}.'],
    'deploy_response' => ['Deployment — candidate answered an interview', 'deploy', '{name} replied to the {seq} interview: {response}.'],
    'admin_file' => ['Super Admin — new file opened', 'payment', 'New file opened: {name}, {position}. Payment received: {amount}.'],
    'admin_lead' => ['Super Admin — new enquiry or lead', 'lead', 'New {type} received: {name}.'],
    'admin_payment' => ['Super Admin — payment received', 'payment', 'Payment received: {amount} from {party}.'],
    'admin_deal' => ['Super Admin — deal won', 'payment', 'Deal done: {name}, value {amount}.'],
];
/** Ten voice styles for spoken alerts (Admin → Notification sounds). [name, description]; the browser picks the closest real voice. */
const VOICE_STYLES = [
    0 => ['Professional recorded voice (No. 1)', 'Warm American woman, studio-quality recording. Recommended.'],
    1 => ['Clear British — female', 'Calm UK English woman, normal speed.'],
    2 => ['Clear British — male', 'Calm UK English man, normal speed.'],
    3 => ['American — female', 'US English woman, natural and bright.'],
    4 => ['American — male', 'US English man, natural.'],
    5 => ['Indian English — female', 'Familiar accent for most staff, a little slower.'],
    6 => ['Indian English — male', 'Familiar accent, a little slower.'],
    7 => ['Slow & extra clear', 'UK woman, slow speed, short pause before the message.'],
    8 => ['Office announcement', 'UK man, deeper and slower, starts with "Attention please".'],
    9 => ['Australian — female', 'AU English woman, friendly.'],
    10 => ['Soft & friendly', 'US woman, gentle higher tone, relaxed speed.'],
];
function voice_style() { $v = (int)setting('voice_style', '0'); return isset(VOICE_STYLES[$v]) ? $v : 0; }
/** With the recorded voice, the fixed words are a recording and these details (name, position…) follow in the device voice. */
const VOICE_TAILS = ['hr_new' => '{name}, ready for {position}.', 'reception_new' => '{name}, {position}.', 'reception_file' => '{name}, {position}.', 'deploy_new' => '{name}, {position}.',
    'deploy_portal' => '{name}.', 'deploy_chat' => '{name}.', 'deploy_response' => '{name}: {seq} interview, {response}.', 'admin_file' => '{name}, {position}. {amount}.',
    'admin_lead' => '{name}.', 'admin_payment' => '{amount}, from {party}.', 'admin_deal' => '{name}, {amount}.'];
function voice_fill($t, array $vars)
{
    $t = preg_replace_callback('/\{(\w+)\}/', function ($m) use ($vars) { return (string)($vars[$m[1]] ?? ''); }, (string)$t);
    $t = preg_replace(['/\s+([,.:])/', '/,\s*,/', '/,\s*\./', '/:\s*\./', '/\s{2,}/', '/^[\s,.:]+/'], ['$1', ',', '.', '.', ' ', ''], $t);
    return trim($t, " ,");
}
/** Recording for an alert, when the recorded voice is chosen and the Super Admin has not changed that message's words. */
function voice_clip($key)
{
    static $custom = null;
    if (!$key || voice_style() !== 0 || !is_file(ROOT . '/assets/voice/' . $key . '.mp3')) return '';
    if ($custom === null) $custom = json_decode((string)setting('voice_msgs', ''), true) ?: [];
    if (!empty($custom[$key])) return '';
    return 'assets/voice/' . $key . '.mp3?v=' . APP_VERSION;
}
/** Pieces of a spoken message: a recording, or text read by the device voice. */
function vclip($key) { return ['c' => 'assets/voice/' . $key . '.mp3?v=' . APP_VERSION]; }
/** A person's name: their recorded name (assets/voice/names/full-name.mp3 or first-name.mp3) when it exists, otherwise read aloud. */
function vname($name)
{
    $name = trim((string)$name); $first = explode(' ', $name)[0];
    foreach (array_unique([$name, $first]) as $n) {
        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($n)), '-');
        if ($slug !== '' && is_file(ROOT . '/assets/voice/names/' . $slug . '.mp3')) return ['c' => 'assets/voice/names/' . $slug . '.mp3?v=' . APP_VERSION];
    }
    return ['s' => $first];
}
/** Speak to the person who just did something (played when the next page opens). */
function say_now(array $seq, $text)
{
    if (setting('action_voice', '1') !== '1') return;
    $_SESSION['say_now'] = ['seq' => $seq, 'text' => $text];
}
function greeting() { $h = (int)date('G'); return $h < 12 ? 'morning' : ($h < 17 ? 'afternoon' : 'evening'); }
/** data-* attributes for a "Repeat" button. */
function voice_attrs($text, $key = null, $tail = null)
{
    $clip = voice_clip($key);
    if (!$clip && !$key && ($clip = voice_clip('general'))) $tail = $text;
    return ' data-say="' . e($text) . '"' . ($clip ? ' data-clip="' . e($clip) . '" data-tail="' . e(setting('voice_tail', '1') === '1' ? (string)$tail : '') . '"' : '');
}
/** Text of an alert with {placeholders} filled in. */
function voice_text($key, array $vars = [])
{
    static $saved = null;
    if ($saved === null) $saved = json_decode((string)setting('voice_msgs', ''), true) ?: [];
    return voice_fill(trim((string)($saved[$key] ?? '')) ?: (VOICE_MSGS[$key][2] ?? ''), $vars);
}
/** Notify one user with a configurable message. */
function notify_msg($uid, $key, array $vars, $link = '')
{
    if ($uid) notify($uid, voice_text($key, $vars), $link, VOICE_MSGS[$key][1] ?? 'system', $key, $vars);
}
/** System task (Tasks & Alerts). $key avoids duplicates for the same auto task. */
function add_task($title, $severity = 'Medium', $due = null, $owner = null, $link = '', $key = null)
{
    if ($key && val('SELECT id FROM tasks WHERE auto_key=? AND status<>?', [$key, 'Done'])) return;
    ins('tasks', ['ref_no' => next_number('TSK'), 'title' => $title, 'severity' => $severity, 'due_date' => $due, 'owner' => $owner,
        'status' => 'Open', 'source' => 'System', 'link' => $link, 'auto_key' => $key, 'created_at' => now(), 'archived' => 0]);
    if ($owner) notify($owner, 'New task: ' . $title, 'tasks.php', 'task');
}

/** Forward-only stage change through one function. $stages is the ordered list. */
function stage_advance($table, $id, $to, $reason = '', $field = 'stage')
{
    $d = entdef($table);
    $stages = $d['fields'][$field]['choices'] ?? [];
    $cur = val("SELECT $field FROM $table WHERE id=?", [$id]);
    $ci = array_search($cur, $stages, true);
    $ti = array_search($to, $stages, true);
    if ($ti === false) return 'Unknown stage.';
    if ($cur === $to) return null;
    if ($ci !== false && $ti < $ci) return 'Stages only move forward. Use an authorised edit with a reason to correct a record.';
    q("UPDATE $table SET $field=?, updated_at=? WHERE id=?", [$to, now(), $id]);
    $u = me();
    ins('stage_history', ['entity' => $table, 'entity_id' => $id, 'from_stage' => $cur, 'to_stage' => $to, 'reason' => $reason,
        'by_user' => $u['id'] ?? null, 'by_name' => $u['name'] ?? 'system', 'at' => now()]);
    audit('stage', $table, $id, [$field => $cur], [$field => $to], $reason);
    return null;
}

// ---------------------------------------------------------------- money (one shared payment logic)

/** GL account id by code. */
function acct($code) { return (int)val('SELECT id FROM accounts WHERE code=?', [$code]); }

/** Post a double-entry journal. $lines = [[account code or id, debit, credit, note], ...]. Returns entry id. */
function post_journal($date, $memo, array $lines, $source = 'manual', $sourceId = null, $reversalOf = null)
{
    $dr = 0; $cr = 0;
    foreach ($lines as $l) { $dr += round((float)$l[1], 2); $cr += round((float)$l[2], 2); }
    if (abs($dr - $cr) > 0.005 || $dr <= 0) throw new RuntimeException('Journal does not balance (debit ' . $dr . ' / credit ' . $cr . ').');
    $u = function_exists('me') ? me() : null;
    $id = ins('journal_entries', ['ref_no' => next_number('JE'), 'entry_date' => $date ?: today(), 'memo' => $memo, 'source' => $source,
        'source_id' => $sourceId, 'reversal_of' => $reversalOf, 'created_by' => $u['id'] ?? null, 'created_at' => now()]);
    foreach ($lines as $l) {
        // an int is an account id; a string is an account code
        $acc = is_int($l[0]) ? $l[0] : (int)val('SELECT id FROM accounts WHERE code=?', [(string)$l[0]]);
        if (!$acc) throw new RuntimeException('Unknown account ' . $l[0] . '.');
        ins('journal_lines', ['entry_id' => $id, 'account_id' => $acc, 'debit' => round((float)$l[1], 2), 'credit' => round((float)$l[2], 2), 'note' => $l[3] ?? null]);
    }
    return $id;
}
/** Reverse a journal entry (never edited in place). */
function reverse_journal($entryId, $reason)
{
    $lines = rows('SELECT account_id, debit, credit FROM journal_lines WHERE entry_id=?', [$entryId]);
    $je = row('SELECT * FROM journal_entries WHERE id=?', [$entryId]);
    if (!$je || $je['reversed']) return null;
    $rev = [];
    foreach ($lines as $l) $rev[] = [(int)$l['account_id'], $l['credit'], $l['debit'], 'Reversal'];
    $id = post_journal(today(), 'Reversal of ' . $je['ref_no'] . ': ' . $reason, $rev, 'reversal', $entryId, $entryId);
    q('UPDATE journal_entries SET reversed=1 WHERE id=?', [$entryId]);
    audit('reverse', 'journal_entries', $entryId, null, null, $reason);
    return $id;
}

/** Income / expense GL account used when a payment is recorded for an entity. */
function payment_account($entity, $direction)
{
    $map = setting('pay_accounts') ? json_decode(setting('pay_accounts'), true) : [];
    if (isset($map[$entity . ':' . $direction])) return $map[$entity . ':' . $direction];
    $in = ['inside_files' => '4000', 'previous_files' => '4000', 'invoices' => '1100', 'companies' => '4100', 'travel_bookings' => '4200', 'paybook_files' => '4300', 'pos_sales' => '4300'];
    $out = ['agents' => '5000', 'wages' => '5100', 'payroll' => '5100', 'travel_bookings' => '5500', 'vendor_bills' => '5200', 'inside_files' => '5400', 'paybook_files' => '5400'];
    return $direction === 'in' ? ($in[$entity] ?? '4300') : ($out[$entity] ?? '5200');
}

/**
 * Record a payment against any record (file, invoice, agent, booking...).
 * $o: direction (in|out), method, pay_type, pay_date, note, party.
 * Returns payment id. Posts a balanced journal entry.
 */
function record_payment($entity, $id, $amount, array $o = [])
{
    $amount = round((float)$amount, 2);
    if ($amount <= 0) throw new RuntimeException('Amount must be greater than zero.');
    $dir = $o['direction'] ?? 'in';
    $method = $o['method'] ?? 'Cash';
    $cash = in_array($method, ['Cash'], true) ? '1000' : '1010';
    $gl = payment_account($entity, $dir);
    $u = function_exists('me') ? me() : null;
    $ref = next_number($dir === 'in' ? 'RCT' : 'PAY');
    $pid = ins('payments', ['ref_no' => $ref, 'entity' => $entity, 'entity_id' => $id, 'section' => $o['section'] ?? section_of_entity($entity, $id), 'party' => $o['party'] ?? null, 'direction' => $dir,
        'amount' => $amount, 'method' => $method, 'pay_type' => $o['pay_type'] ?? null, 'pay_date' => ($o['pay_date'] ?? '') ?: today(),
        'note' => $o['note'] ?? null, 'reversed' => 0, 'created_by' => $u['id'] ?? null, 'created_at' => now()]);
    $lines = $dir === 'in' ? [[$cash, $amount, 0], [$gl, 0, $amount]] : [[$gl, $amount, 0], [$cash, 0, $amount]];
    $jid = post_journal($o['pay_date'] ?? today(), ($dir === 'in' ? 'Receipt ' : 'Payment ') . $ref . ' - ' . $entity . ' #' . $id, $lines, 'payment', $pid);
    q('UPDATE payments SET journal_id=? WHERE id=?', [$jid, $pid]);
    audit('payment', $entity, $id, null, ['ref' => $ref, 'amount' => $amount, 'direction' => $dir, 'type' => $o['pay_type'] ?? null]);
    if ($dir === 'in' && empty($o['silent']) && function_exists('notify_super') && function_exists('me') && me()) notify_super(voice_text('admin_payment', $pv = ['amount' => money($amount), 'party' => ($o['party'] ?? '') ?: 'a customer', 'ref' => $ref]), 'finance.php?t=ledger', 'payment', 'admin_payment', $pv);
    return $pid;
}
/** Reverse a payment: new negative entry with reason; original kept and flagged. */
function reverse_payment($pid, $reason)
{
    $pmt = row('SELECT * FROM payments WHERE id=?', [$pid]);
    if (!$pmt) return 'Payment not found.';
    if ($pmt['reversed'] || $pmt['reversal_of']) return 'This entry has already been reversed or is itself a reversal.';
    if (trim($reason) === '') return 'A reason is required for a reversal.';
    $u = me();
    $rid = ins('payments', ['ref_no' => next_number('REV'), 'entity' => $pmt['entity'], 'entity_id' => $pmt['entity_id'], 'section' => $pmt['section'], 'party' => $pmt['party'],
        'direction' => $pmt['direction'], 'amount' => -$pmt['amount'], 'method' => $pmt['method'], 'pay_type' => 'Reversal',
        'pay_date' => today(), 'note' => 'Reversal of ' . $pmt['ref_no'], 'reversal_of' => $pid, 'reason' => $reason, 'reversed' => 0,
        'created_by' => $u['id'] ?? null, 'created_at' => now()]);
    q('UPDATE payments SET reversed=1 WHERE id=?', [$pid]);
    if ($pmt['journal_id']) { $j = reverse_journal($pmt['journal_id'], $reason); q('UPDATE payments SET journal_id=? WHERE id=?', [$j, $rid]); }
    audit('reverse', 'payments', $pid, ['amount' => $pmt['amount']], ['reversal' => $rid], $reason);
    return null;
}
/** Business sections used for accounts, dashboards and staff teams. */
const SECTIONS = ['Inside Hiring', 'Outside Hiring', 'Travel & Tour', 'Marriage Bureau', 'Marketing', 'IT & Business Development', 'General'];
/** Which business section a payment belongs to (set when the payment is recorded). */
function section_of_entity($entity, $id)
{
    switch ($entity) {
        case 'inside_files': case 'previous_files': return 'Inside Hiring';
        case 'agents': return 'Outside Hiring';
        case 'travel_bookings': return 'Travel & Tour';
        case 'paybook_files': return 'Marriage Bureau';
        case 'wages': return val('SELECT worker_id FROM wages WHERE id=?', [$id]) ? 'Outside Hiring' : 'General';
        case 'invoices': case 'pos_sales':
            $bl = (string)val("SELECT business_line FROM $entity WHERE id=?", [$id]);
            return $bl === 'Chairman Services' || $bl === '' ? 'General' : $bl;
    }
    return 'General';
}
/** Net amount paid (reversals included) for a record. */
function paid_total($entity, $id, $dir = 'in')
{
    $t = (float)val('SELECT COALESCE(SUM(amount),0) FROM payments WHERE entity=? AND entity_id=? AND direction=?', [$entity, $id, $dir]);
    // a file moved in from previous data carries what was paid before the system (not a receipt, so not in the books)
    if ($entity === 'inside_files' && $dir === 'in') $t += (float)val('SELECT COALESCE(opening_paid,0) FROM inside_files WHERE id=?', [$id]);
    return $t;
}
function payments_for($entity, $id) { return rows('SELECT * FROM payments WHERE entity=? AND entity_id=? ORDER BY id', [$entity, $id]); }

/** CSV download (logged). */
function csv_out($filename, array $headers, array $data, $tbl = null)
{
    audit('export', $tbl, null, null, ['file' => $filename, 'rows' => count($data)]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($data as $r) fputcsv($out, array_values($r));
    fclose($out);
    exit;
}

// ---------------------------------------------------------------- staff attendance (check-in / check-out)

/** Staff who check in and out (the Super Admin / owner does not). */
const ATT_STAFF = "SELECT u.id, u.name, u.username FROM users u WHERE u.active=1 AND u.role_id NOT IN (SELECT id FROM roles WHERE is_super=1) ORDER BY u.name";
function attendance_users() { return rows(ATT_STAFF); }
function attendance_staff_count() { return (int)val("SELECT COUNT(*) FROM users u WHERE u.active=1 AND u.role_id NOT IN (SELECT id FROM roles WHERE is_super=1)"); }
function attendance_present_count($day) { return (int)val("SELECT COUNT(*) FROM staff_attendance a JOIN users u ON u.id=a.user_id WHERE a.day=? AND u.role_id NOT IN (SELECT id FROM roles WHERE is_super=1)", [$day]); }
function attendance_today($uid) { return row('SELECT * FROM staff_attendance WHERE user_id=? AND day=?', [$uid, today()]); }
// ---- office network: check-in / check-out only from the office Wi-Fi (Admin → Office network)
/** The visitor's IP address (or the proxy header the Super Admin chose, when the site sits behind a CDN). */
function client_ip()
{
    $h = (string)setting('ip_header', '');
    if (in_array($h, ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP'], true) && !empty($_SERVER[$h])) {
        $v = trim(explode(',', (string)$_SERVER[$h])[0]);
        if (filter_var($v, FILTER_VALIDATE_IP)) return ip_norm($v);
    }
    return ip_norm((string)($_SERVER['REMOTE_ADDR'] ?? ''));
}
function ip_norm($ip) { return stripos($ip, '::ffff:') === 0 && strpos($ip, '.') !== false ? substr($ip, 7) : $ip; }
/** A single address (203.0.113.7) or a range in CIDR form (203.0.113.0/24, 2001:db8:1::/48). */
function ip_rule_valid($rule)
{
    $rule = trim($rule);
    if (strpos($rule, '/') === false) return (bool)filter_var($rule, FILTER_VALIDATE_IP);
    list($net, $bits) = explode('/', $rule, 2);
    if (!filter_var($net, FILTER_VALIDATE_IP) || !ctype_digit($bits)) return false;
    return (int)$bits <= (strpos($net, ':') !== false ? 128 : 32);
}
function ip_match($ip, $rule)
{
    $rule = trim($rule);
    $a = @inet_pton(ip_norm($ip));
    if ($a === false || $rule === '' || !ip_rule_valid($rule)) return false;
    // a single IPv6 address stands for its whole office network (/64): every device on the same Wi-Fi gets its own address
    if (strpos($rule, '/') === false) { if (strpos($rule, ':') === false) return $a === @inet_pton($rule); $rule = ip_office_rule($rule); }
    list($net, $bits) = explode('/', $rule, 2);
    $b = @inet_pton($net);
    if ($b === false || strlen($a) !== strlen($b)) return false;
    $bits = (int)$bits; $full = intdiv($bits, 8); $rem = $bits % 8;
    if (substr($a, 0, $full) !== substr($b, 0, $full)) return false;
    if (!$rem) return true;
    $m = (0xFF << (8 - $rem)) & 0xFF;
    return (ord($a[$full]) & $m) === (ord($b[$full]) & $m);
}
/** The rule saved for an address: IPv4 as it is, IPv6 as its /64 network (shared by all devices on the same Wi-Fi). */
function ip_office_rule($ip)
{
    $ip = ip_norm(trim($ip));
    if (strpos($ip, '/') !== false || strpos($ip, ':') === false) return $ip;
    $b = @inet_pton($ip); if ($b === false || strlen($b) !== 16) return $ip;
    return inet_ntop(substr($b, 0, 8) . str_repeat("\0", 8)) . '/64';
}
function office_networks() { return json_decode((string)setting('office_networks', ''), true) ?: []; }
function office_lock_on() { return setting('office_lock', '0') === '1' && office_networks(); }
function office_anywhere_users() { return array_map('intval', json_decode((string)setting('office_anywhere', ''), true) ?: []); }
/** Name of the office network the visitor is on, or null. */
function office_network_name($ip = null)
{
    $ip = $ip ?? client_ip();
    foreach (office_networks() as $n) if (ip_match($ip, $n['ip'])) return $n['label'] ?: $n['ip'];
    return null;
}
/** May this user check in / out right now? (Always yes when the office lock is off or the user may check in from anywhere.) */
function att_allowed($uid = null)
{
    if (!office_lock_on()) return true;
    if (in_array((int)($uid ?? (me()['id'] ?? 0)), office_anywhere_users(), true)) return true;
    if (office_network_name() !== null) return true;
    return office_learn_now();
}
/** "Learn office network": for a few minutes, the network of every staff member who opens the system is added to the office list. */
function office_learning() { $u = (string)setting('office_learn_until', ''); return $u !== '' && $u > now(); }
function office_learn_now()
{
    if (!office_learning() || !me() || is_super()) return false;
    $ip = client_ip(); if ($ip === '') return false;
    $rule = ip_office_rule($ip); $nets = office_networks();
    foreach ($nets as $n) if (ip_match($ip, $n['ip'])) return true;
    $nets[] = ['ip' => $rule, 'label' => 'Learned from ' . explode(' ', me()['name'])[0], 'by' => 'Learn office network', 'at' => now()];
    set_setting('office_networks', json_encode($nets));
    audit('office-network-learned', 'settings', null, null, ['ip' => $rule, 'from' => me()['name']]);
    return true;
}
const ATT_LOCK_MSG = 'Check-in and check-out are locked at the moment.';
/** Handles the check-in box and the Reception manual box (posted with _att). */
function attendance_handle()
{
    $u = me();
    if (!$u) return;
    $ajax = ($_SERVER['HTTP_X_RH_AJAX'] ?? '') === '1';
    // finish: JSON for the check-in button (so the sound plays at once), or a normal message + redirect
    $done = function ($msg, $type = 'ok', $sound = null, $seq = null, $text = '') use ($ajax) {
        $voice = $seq && setting('att_voice', '1') === '1';
        if ($ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => $type === 'ok', 'msg' => $msg, 'type' => $type, 'sound' => $sound ? 'assets/voice/' . $sound . '.mp3?v=' . APP_VERSION : null, 'seq' => $voice ? $seq : null, 'text' => $voice ? $text : '', 'repeat' => $voice && setting('att_repeat', '1') === '1']); exit; }
        if ($voice) say_now($seq, $text);
        flash(e($msg), $type); back();
    };
    $target = (int)p('att_user', $u['id']);
    if ((int)val('SELECT r.is_super FROM users x JOIN roles r ON r.id=x.role_id WHERE x.id=?', [$target]) === 1) $done('The Super Admin does not check in or out.', 'warn');
    if ($target !== (int)$u['id'] && !can('reception', 'edit') && !can('hrm', 'edit')) $done('You cannot mark attendance for other staff.', 'bad');
    $a = p('_att');
    if (!att_allowed((int)$u['id'])) {
        audit('attendance-blocked', 'staff_attendance', $target, null, ['ip' => client_ip(), 'action' => $a, 'by' => $u['id']]);
        $done(ATT_LOCK_MSG, 'bad');
    }
    $rec = attendance_today($target);
    $self = $target === (int)$u['id'];
    $cfg = att_cfg();
    if ($a === 'in') {
        if ($rec && $rec['check_out'] && att_testing()) { att_reset_today($target, 'Testing mode: checked in again'); $rec = null; }
        if ($rec) $done('Already checked in today at ' . substr($rec['check_in'], 11, 5) . '.', 'warn');
        ins('staff_attendance', ['user_id' => $target, 'day' => today(), 'check_in' => now(), 'marked_by' => $u['id'], 'in_ip' => client_ip()]);
        audit('check-in', 'staff_attendance', $target);
        $late = att_minutes(date('H:i')) - att_minutes($cfg['start']);
        $note = $late > $cfg['grace'] ? ' (' . att_dur($late) . ' late)' : ' (on time)';
        $g = greeting(); $nm = user_name($target);
        $done(($self ? 'Checked in' : $nm . ' checked in') . ' at ' . date('H:i') . $note . '.', 'ok', null, [vclip('good_' . $g), vname($nm), vclip('checkin_tail')], 'Good ' . $g . ', ' . explode(' ', $nm)[0] . '. Have a great day at work. You are checked in.');
    }
    if ($a === 'out') {
        if (!$rec) $done('Check in first.', 'warn');
        if ($rec['check_out']) $done('Already checked out today.', 'warn');
        q('UPDATE staff_attendance SET check_out=?, out_ip=? WHERE id=?', [now(), client_ip(), $rec['id']]);
        audit('check-out', 'staff_attendance', $target);
        $worked = (int)round((time() - strtotime($rec['check_in'])) / 60);
        $done(($self ? 'Checked out' : user_name($target) . ' checked out') . ' at ' . date('H:i') . ' · worked ' . att_dur($worked) . '.', 'ok', null, [vclip('check_out')], 'Checked out. Thank you for your work today. See you tomorrow.');
    }
    back();
}
/** Testing mode (Staff Attendance → Testing): staff may check in again after checking out. */
function att_testing() { return setting('att_test', '0') === '1'; }
/** Remove today's check-in of one person so they can check in again. The old times stay in the audit log. */
function att_reset_today($uid, $reason)
{
    $rec = attendance_today($uid);
    if (!$rec) return false;
    q('DELETE FROM staff_attendance WHERE id=?', [$rec['id']]);
    audit('attendance-reset', 'staff_attendance', $uid, ['check_in' => $rec['check_in'], 'check_out' => $rec['check_out']], null, $reason);
    return true;
}
/** Office hours and working days (Staff Attendance → Settings). */
function att_cfg()
{
    $c = json_decode((string)setting('att_cfg', ''), true) ?: [];
    return ['start' => $c['start'] ?? '09:00', 'end' => $c['end'] ?? '18:00', 'grace' => (int)($c['grace'] ?? 0), 'days' => $c['days'] ?? [1, 2, 3, 4, 5, 6], 'holidays' => $c['holidays'] ?? []];
}
function att_minutes($hm) { $p = explode(':', (string)$hm); return (int)$p[0] * 60 + (int)($p[1] ?? 0); }
function att_dur($min) { $min = max(0, (int)$min); return $min >= 60 ? intdiv($min, 60) . 'h ' . str_pad((string)($min % 60), 2, '0', STR_PAD_LEFT) . 'm' : $min . 'm'; }

// ---------------------------------------------------------------- charts (SVG, no library)

/** Horizontal bar chart. $data = [label => value]. */
function chart_bars(array $data, $fmt = null)
{
    if (!$data) return '<p class="muted small">No data yet.</p>';
    $max = max(array_map('floatval', $data)) ?: 1;
    $h = '<div class="hbars">';
    $i = 0;
    foreach ($data as $k => $v) {
        $w = max(1.5, round($v / $max * 100, 1));
        $h .= '<div class="hbar"><span class="hb-l">' . e($k) . '</span><span class="hb-t"><i style="--w:' . $w . '%;--d:' . ($i++ * 60) . 'ms"></i></span><b>' . e($fmt ? $fmt($v) : num($v)) . '</b></div>';
    }
    return $h . '</div>';
}
/** Vertical column chart (SVG). */
function chart_cols(array $data, $height = 160)
{
    if (!$data) return '<p class="muted small">No data yet.</p>';
    $max = max(array_map('floatval', $data)) ?: 1;
    $n = count($data);
    $w = 100 / $n;
    $s = '<svg class="cols" viewBox="0 0 100 ' . ($height / 2) . '" preserveAspectRatio="none" role="img">';
    $i = 0;
    $labels = '';
    foreach ($data as $k => $v) {
        $bh = $v / $max * ($height / 2 - 4);
        $x = $i * $w + $w * .18;
        $s .= '<rect x="' . round($x, 2) . '" y="' . round($height / 2 - $bh, 2) . '" width="' . round($w * .64, 2) . '" height="' . round($bh, 2) . '" rx="1.2" style="--d:' . ($i * 50) . 'ms"><title>' . e($k . ': ' . num($v)) . '</title></rect>';
        $labels .= '<span>' . e($k) . '</span>';
        $i++;
    }
    return '<div class="colchart">' . $s . '</svg><div class="col-labels" style="grid-template-columns:repeat(' . $n . ',1fr)">' . $labels . '</div></div>';
}
/** Donut chart. */
function chart_donut(array $data)
{
    $data = array_filter($data, function ($v) { return $v > 0; });
    $total = array_sum($data);
    if (!$total) return '<p class="muted small">No data yet.</p>';
    $colors = ['#3d6bff', '#dcaa48', '#22c08a', '#e5566f', '#8b5cf6', '#14b8c4', '#f08a3c', '#64748b'];
    $r = 15.915; $off = 25; $i = 0; $seg = ''; $leg = '';
    foreach ($data as $k => $v) {
        $pct = $v / $total * 100;
        $c = $colors[$i % count($colors)];
        $seg .= '<circle r="' . $r . '" cx="21" cy="21" fill="none" stroke="' . $c . '" stroke-width="6" stroke-dasharray="' . round($pct, 3) . ' ' . round(100 - $pct, 3) . '" stroke-dashoffset="' . round($off, 3) . '"><title>' . e($k . ': ' . num($v)) . '</title></circle>';
        $off -= $pct;
        $leg .= '<li><i style="background:' . $c . '"></i>' . e($k) . ' <b>' . num($v) . '</b></li>';
        $i++;
    }
    return '<div class="donut"><svg viewBox="0 0 42 42">' . $seg . '<text x="21" y="22.5" text-anchor="middle">' . num($total) . '</text></svg><ul>' . $leg . '</ul></div>';
}
/** Small stat tile (same look as the dashboards). Tones: ok, bad, warn, brand, info, gold. */
function stat_tile($label, $value, $iconName, $tone = 'brand', $href = null)
{
    $t = ['ok' => 'green', 'bad' => 'red', 'warn' => 'amber', 'brand' => 'blue', 'info' => 'violet', 'gold' => 'gold'][$tone] ?? 'blue';
    return '<' . ($href ? 'a href="' . e($href) . '"' : 'div') . ' class="stat t-' . $t . '"><span class="stat-i">' . icon($iconName, 20) . '</span><span class="stat-v' . (mb_strlen((string)$value) > 9 ? ' long' : '') . '">' . e((string)$value) . '</span><span class="stat-l">' . e($label) . '</span></' . ($href ? 'a' : 'div') . '>';
}
function progress($pct, $label = '')
{
    $pct = max(0, min(100, round($pct)));
    return '<div class="progress" title="' . $pct . '%"><i style="--w:' . $pct . '%"></i></div>' . ($label ? '<small class="muted">' . e($label) . '</small>' : '');
}

/** Code 39 barcode as SVG (for POS labels). */
function barcode39($text)
{
    $codes = ['0' => 'nnnwwnwnn', '1' => 'wnnwnnnnw', '2' => 'nnwwnnnnw', '3' => 'wnwwnnnnn', '4' => 'nnnwwnnnw', '5' => 'wnnwwnnnn', '6' => 'nnwwwnnnn', '7' => 'nnnwnnwnw', '8' => 'wnnwnnwnn', '9' => 'nnwwnnwnn',
        'A' => 'wnnnnwnnw', 'B' => 'nnwnnwnnw', 'C' => 'wnwnnwnnn', 'D' => 'nnnnwwnnw', 'E' => 'wnnnwwnnn', 'F' => 'nnwnwwnnn', 'G' => 'nnnnnwwnw', 'H' => 'wnnnnwwnn', 'I' => 'nnwnnwwnn', 'J' => 'nnnnwwwnn',
        'K' => 'wnnnnnnww', 'L' => 'nnwnnnnww', 'M' => 'wnwnnnnwn', 'N' => 'nnnnwnnww', 'O' => 'wnnnwnnwn', 'P' => 'nnwnwnnwn', 'Q' => 'nnnnnnwww', 'R' => 'wnnnnnwwn', 'S' => 'nnwnnnwwn', 'T' => 'nnnnwnwwn',
        'U' => 'wwnnnnnnw', 'V' => 'nwwnnnnnw', 'W' => 'wwwnnnnnn', 'X' => 'nwnnwnnnw', 'Y' => 'wwnnwnnnn', 'Z' => 'nwwnwnnnn', '-' => 'nwnnnnwnw', '.' => 'wwnnnnwnn', ' ' => 'nwwnnnwnn', '*' => 'nwnnwnwnn'];
    $t = '*' . preg_replace('/[^0-9A-Z\-. ]/', '', strtoupper($text)) . '*';
    $x = 0; $bars = '';
    foreach (str_split($t) as $ch) {
        $p = $codes[$ch];
        for ($i = 0; $i < 9; $i++) {
            $w = $p[$i] === 'w' ? 3 : 1;
            if ($i % 2 === 0) $bars .= '<rect x="' . $x . '" y="0" width="' . $w . '" height="40"/>';
            $x += $w;
        }
        $x += 1;
    }
    return '<svg class="barcode" viewBox="0 0 ' . $x . ' 40" preserveAspectRatio="none">' . $bars . '</svg>';
}

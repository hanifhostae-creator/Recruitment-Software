<?php
// WhatsApp Inbox for the Super Admins (owner and partner): all business WhatsApp numbers (Marketing, Travel & Tour, …)
// in one screen like WhatsApp Web. Uses the official WhatsApp Business Platform (Cloud API): each number is connected
// once in Meta and stays connected (permanent access token, no QR session that logs out).
// Numbers marked "Candidate chats" (e.g. the Deployment number) are also shown to the teams the admin allows
// (module 'wacand': Deployment and Reception by default); all other numbers stay Super Admin only.

ent('wa_numbers', ['label' => 'WhatsApp Numbers', 'one' => 'WhatsApp number', 'title' => 'name', 'icon' => 'whatsapp', 'related' => false,
    'fields' => ['name' => ['Name (e.g. Marketing, Travel & Tour)', 'text', 'req'], 'phone' => ['WhatsApp number', 'phone'], 'phone_number_id' => ['Phone Number ID (from Meta)', 'text', 'req'],
        'waba_id' => ['WhatsApp Business Account ID', 'text'], 'color' => ['Colour', 'text'], 'active' => ['Active', 'bool', 'default' => 1], 'shared' => ['Candidate chats (show to allowed teams)', 'bool'], 'last_at' => ['Last message', 'datetime']]]);
ent('wa_contacts', ['label' => 'WhatsApp Chats', 'one' => 'WhatsApp chat', 'title' => 'name', 'icon' => 'chat', 'related' => false,
    'fields' => ['number_id' => ['Number', 'int', 'req'], 'contact' => ['Contact number', 'text', 'req'], 'name' => ['Name', 'text'], 'last_id' => ['Last message', 'int'], 'last_at' => ['Last at', 'datetime'],
        'last_in' => ['Last received', 'datetime'], 'unread' => ['Unread', 'int'], 'note' => ['Note', 'text']]]);
ent('wa_chat', ['label' => 'WhatsApp Messages', 'one' => 'WhatsApp message', 'title' => 'body', 'icon' => 'chat', 'related' => false,
    'fields' => ['number_id' => ['Number', 'int', 'req'], 'contact_id' => ['Chat', 'int', 'req'], 'direction' => ['Direction', 'enum:in|out'], 'kind' => ['Type', 'text'], 'body' => ['Message', 'textarea'],
        'media_id' => ['Media id', 'text'], 'media_mime' => ['Media type', 'text'], 'media_name' => ['File name', 'text'], 'media_file' => ['Saved file', 'text'],
        'wa_message_id' => ['WhatsApp message id', 'text'], 'status' => ['Status', 'text'], 'error' => ['Error', 'text'], 'sent_by' => ['Sent by', 'user'], 'via' => ['Sent from', 'text'], 'at' => ['Time', 'datetime']]]);

const WA_COLORS = ['#25d366', '#3d6bff', '#dcaa48', '#e0445f', '#8b5cf6', '#0ea5e9', '#f97316', '#14b8a6'];

/** Full inbox (every number + setup): Super Admins. */
function wa_full() { return is_super() && can('wainbox'); }
/** Can open the inbox at all: Super Admins, or a team allowed to see candidate chats. */
function wa_allowed() { return wa_full() || (!is_super() && can('wacand')); }
function wa_can_reply() { return wa_full() || (!is_super() && can('wacand', 'add')); }
/** Number ids this user may see (null = all). */
function wa_num_ids()
{
    static $ids = false;
    if ($ids !== false) return $ids;
    return $ids = wa_full() ? null : array_map('intval', array_column(rows('SELECT id FROM wa_numbers WHERE archived=0 AND active=1 AND shared=1'), 'id'));
}
function wa_scope($col = 'number_id')
{
    $ids = wa_num_ids();
    if ($ids === null) return '';
    return $ids ? ' AND ' . $col . ' IN (' . implode(',', $ids) . ')' : ' AND 1=0';
}
function wa_sees_number($numberId) { $ids = wa_num_ids(); return $ids === null || in_array((int)$numberId, $ids, true); }
function wa_numbers($active = true) { return rows('SELECT * FROM wa_numbers WHERE archived=0' . ($active ? ' AND active=1' : '') . wa_scope('id') . ' ORDER BY id'); }
function wa_token($num) { $t = secret_get('wa_tok_' . (int)$num['id']); return $t !== '' ? $t : secret_get('wa_token'); }
function wa_digits($n) { return preg_replace('/\D/', '', (string)$n); }
function wa_unread_total() { return wa_allowed() ? (int)val('SELECT COALESCE(SUM(unread),0) FROM wa_contacts WHERE archived=0' . wa_scope()) : 0; }
/** The WhatsApp chat (on a number this user may see) with the same phone as a candidate. */
function wa_contact_for_candidate($cid)
{
    if (!function_exists('wa_allowed') || !wa_allowed()) return null;
    $c = row('SELECT phone, whatsapp FROM candidates WHERE id=?', [$cid]);
    if (!$c) return null;
    foreach ([$c['whatsapp'] ?? '', $c['phone'] ?? ''] as $ph) {
        $d = substr(wa_digits($ph), -9);
        if (strlen($d) === 9 && ($r = row('SELECT * FROM wa_contacts WHERE archived=0 AND contact LIKE ?' . wa_scope() . ' ORDER BY last_at DESC LIMIT 1', ['%' . $d]))) return $r;
    }
    return null;
}

/** Call the WhatsApp Cloud API. Returns [http code, decoded body or raw string]. */
function wa_graph($method, $path, $token, $body = null, $multipart = false, $raw = false)
{
    if (!function_exists('curl_init')) return [0, ['error' => ['message' => 'The PHP curl extension is off on this server.']]];
    $base = rtrim((string)setting('wa_graph_base', 'https://graph.facebook.com/v21.0'), '/');
    $url = preg_match('~^https?://~', $path) ? $path : $base . '/' . ltrim($path, '/');
    $ch = curl_init($url);
    $h = ['Authorization: Bearer ' . $token];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_USERAGENT => 'RH-Management']);
    if ($body !== null) {
        if ($multipart) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        else { $h[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); }
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $h);
    $out = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($out === false) return [0, ['error' => ['message' => 'Could not reach WhatsApp: ' . $err]]];
    if ($raw) return [$code, $out];
    $j = json_decode($out, true);
    return [$code, is_array($j) ? $j : ['raw' => $out]];
}
function wa_err($res) { return (string)($res['error']['error_data']['details'] ?? ($res['error']['message'] ?? 'WhatsApp did not accept the message.')); }

/** Find or create the chat row for a contact on one of our numbers. */
function wa_contact($numberId, $contact, $name = '')
{
    $contact = wa_digits($contact);
    $c = row('SELECT * FROM wa_contacts WHERE number_id=? AND contact=?', [$numberId, $contact]);
    if ($c) { if ($name !== '' && $name !== $c['name']) { q('UPDATE wa_contacts SET name=? WHERE id=?', [mb_substr($name, 0, 120), $c['id']]); $c['name'] = $name; } return $c; }
    $id = ins('wa_contacts', ['number_id' => $numberId, 'contact' => $contact, 'name' => $name !== '' ? mb_substr($name, 0, 120) : null, 'unread' => 0, 'created_at' => now(), 'archived' => 0]);
    return row('SELECT * FROM wa_contacts WHERE id=?', [$id]);
}
/** Save one message and update the chat list. */
function wa_store($num, $contact, array $m, $count = true)
{
    $m += ['kind' => 'text', 'body' => null, 'status' => null, 'at' => now()];
    $id = ins('wa_chat', $m + ['number_id' => $num['id'], 'contact_id' => $contact['id'], 'created_at' => now(), 'archived' => 0]);
    $in = $m['direction'] === 'in' && $count;
    if (!$count) { // older history: keep the newest message as the chat's last one
        $lastAt = (string)val('SELECT last_at FROM wa_contacts WHERE id=?', [$contact['id']]);
        if ($lastAt !== '' && $lastAt > $m['at']) return $id;
        if ($m['direction'] === 'in') q('UPDATE wa_contacts SET last_in=? WHERE id=? AND (last_in IS NULL OR last_in<?)', [$m['at'], $contact['id'], $m['at']]);
    }
    q('UPDATE wa_contacts SET last_id=?, last_at=?' . ($in ? ', last_in=?, unread=unread+1' : '') . ', archived=0 WHERE id=?', $in ? [$id, $m['at'], $m['at'], $contact['id']] : [$id, $m['at'], $contact['id']]);
    q('UPDATE wa_numbers SET last_at=? WHERE id=?', [$m['at'], $num['id']]);
    return $id;
}
/** Is the 24-hour customer service window open? (WhatsApp allows free text only within 24 hours of the customer's last message.) */
function wa_window_open($contact) { return $contact['last_in'] && strtotime($contact['last_in']) > time() - 24 * 3600 + 60; }

function wa_send($num, $contact, array $payload, array $store)
{
    $payload = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $contact['contact']] + $payload;
    list($code, $res) = wa_graph('POST', $num['phone_number_id'] . '/messages', wa_token($num), $payload);
    $ok = $code >= 200 && $code < 300 && !empty($res['messages'][0]['id']);
    $id = wa_store($num, $contact, $store + ['direction' => 'out', 'wa_message_id' => $ok ? $res['messages'][0]['id'] : null, 'status' => $ok ? 'sent' : 'failed', 'error' => $ok ? null : mb_substr(wa_err($res), 0, 250), 'sent_by' => me()['id'] ?? null]);
    audit('wa-send', 'wa_contacts', $contact['id'], null, ['number' => $num['name'], 'to' => $contact['contact'], 'kind' => $store['kind'] ?? 'text', 'ok' => $ok]);
    return $ok ? null : wa_err($res);
}
function wa_send_text($num, $contact, $text) { return wa_send($num, $contact, ['type' => 'text', 'text' => ['body' => $text, 'preview_url' => true]], ['kind' => 'text', 'body' => $text]); }
function wa_send_template($num, $contact, $name, $lang) { return wa_send($num, $contact, ['type' => 'template', 'template' => ['name' => $name, 'language' => ['code' => $lang ?: 'en']]], ['kind' => 'template', 'body' => 'Template: ' . $name]); }
/** Upload a file to WhatsApp, then send it as a photo or document. */
function wa_send_file($num, $contact, $rel, $orig, $caption)
{
    $path = ROOT . '/uploads/' . $rel;
    $mime = function_exists('mime_content_type') ? (string)mime_content_type($path) : 'application/octet-stream';
    if ($mime === 'application/zip' && preg_match('/\.docx$/i', $orig)) $mime = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';
    if (preg_match('/\.(webm)$/i', $orig) || $mime === 'video/webm') return 'WhatsApp does not accept this voice format. Send a photo, PDF or Word file.';
    $kind = preg_match('~^image/(jpe?g|png)$~', $mime) ? 'image' : (preg_match('~^audio/~', $mime) ? 'audio' : 'document');
    list($code, $res) = wa_graph('POST', $num['phone_number_id'] . '/media', wa_token($num), ['messaging_product' => 'whatsapp', 'type' => $mime, 'file' => new CURLFile($path, $mime, $orig)], true);
    if (empty($res['id'])) return 'The file could not be uploaded to WhatsApp: ' . wa_err($res);
    $media = ['id' => $res['id']];
    if ($kind !== 'audio' && $caption !== '') $media['caption'] = $caption;
    if ($kind === 'document') $media['filename'] = $orig;
    return wa_send($num, $contact, ['type' => $kind, $kind => $media], ['kind' => $kind, 'body' => $caption !== '' ? $caption : null, 'media_id' => $res['id'], 'media_mime' => $mime, 'media_name' => $orig, 'media_file' => $rel]);
}
/** Download a received photo / document / voice note once and keep it in uploads/wa/. Returns the relative path or null. */
function wa_media_file($msg)
{
    if ($msg['media_file'] && is_file(ROOT . '/uploads/' . $msg['media_file'])) return $msg['media_file'];
    if (!$msg['media_id']) return null;
    $num = row('SELECT * FROM wa_numbers WHERE id=?', [$msg['number_id']]);
    if (!$num) return null;
    list($code, $info) = wa_graph('GET', $msg['media_id'], wa_token($num));
    if (empty($info['url'])) return null;
    list($code, $bin) = wa_graph('GET', $info['url'], wa_token($num), null, false, true);
    if ($code !== 200 || !is_string($bin) || $bin === '') return null;
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf', 'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'video/mp4' => 'mp4',
        'application/msword' => 'doc', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx', 'application/vnd.ms-excel' => 'xls', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx'][explode(';', (string)($info['mime_type'] ?? $msg['media_mime']))[0]] ?? 'bin';
    $dir = ROOT . '/uploads/wa'; if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $name = 'wa-' . (int)$msg['id'] . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (@file_put_contents($dir . '/' . $name, $bin) === false) return null;
    q('UPDATE wa_chat SET media_file=? WHERE id=?', ['wa/' . $name, $msg['id']]);
    return 'wa/' . $name;
}

/** Turn one WhatsApp message object into wa_chat fields. */
function wa_parse_msg(array $m)
{
    $type = (string)($m['type'] ?? 'text');
    $row = ['kind' => $type, 'wa_message_id' => $m['id'] ?? null, 'at' => isset($m['timestamp']) ? date('Y-m-d H:i:s', (int)$m['timestamp']) : now()];
    if ($type === 'text') $row['body'] = (string)($m['text']['body'] ?? '');
    elseif (in_array($type, ['image', 'document', 'audio', 'video', 'sticker'], true)) {
        $md = $m[$type] ?? [];
        $row += ['media_id' => $md['id'] ?? null, 'media_mime' => $md['mime_type'] ?? null, 'media_name' => $md['filename'] ?? null, 'body' => $md['caption'] ?? null];
    } elseif ($type === 'location') { $l = $m['location'] ?? []; $row['body'] = trim(($l['name'] ?? '') . ' ' . ($l['address'] ?? '')) . "\nhttps://maps.google.com/?q=" . ($l['latitude'] ?? '') . ',' . ($l['longitude'] ?? ''); }
    elseif ($type === 'button') $row['body'] = (string)($m['button']['text'] ?? '');
    elseif ($type === 'interactive') $row['body'] = (string)($m['interactive']['button_reply']['title'] ?? ($m['interactive']['list_reply']['title'] ?? ''));
    elseif ($type === 'reaction') $row['body'] = 'Reacted ' . ($m['reaction']['emoji'] ?? '');
    elseif ($type === 'contacts') $row['body'] = 'Contact card: ' . ($m['contacts'][0]['name']['formatted_name'] ?? '') . ' ' . ($m['contacts'][0]['phones'][0]['phone'] ?? '');
    else $row['body'] = '[' . $type . ' message — open WhatsApp on the phone to see it]';
    return $row;
}

/**
 * Webhook: store messages and delivery ticks for the numbers added here. Returns how many messages were stored.
 * messages = received; message_echoes = sent from the WhatsApp Business app on the phone (coexistence);
 * history = older chats shared once when a phone number is connected with coexistence.
 */
function wa_webhook_value(array $v)
{
    $pnid = (string)($v['metadata']['phone_number_id'] ?? '');
    $num = $pnid !== '' ? row('SELECT * FROM wa_numbers WHERE phone_number_id=? AND archived=0', [$pnid]) : null;
    if (!$num) return 0;
    $names = []; foreach ($v['contacts'] ?? [] as $c) $names[$c['wa_id'] ?? ''] = (string)($c['profile']['name'] ?? '');
    $seen = function ($id) { return $id && val('SELECT id FROM wa_chat WHERE wa_message_id=?', [$id]); };
    $n = 0;
    foreach ($v['messages'] ?? [] as $m) {
        $from = (string)($m['from'] ?? '');
        if ($from === '' || $seen($m['id'] ?? null)) continue;
        wa_store($num, wa_contact($num['id'], $from, $names[$from] ?? ''), ['direction' => 'in'] + wa_parse_msg($m));
        $n++;
    }
    foreach ($v['message_echoes'] ?? [] as $m) {
        $to = (string)($m['to'] ?? '');
        if ($to === '' || $seen($m['id'] ?? null)) continue;
        wa_store($num, wa_contact($num['id'], $to), ['direction' => 'out', 'status' => 'sent', 'via' => 'phone'] + wa_parse_msg($m));
        $n++;
    }
    foreach ($v['history'] ?? [] as $h) foreach ($h['threads'] ?? [] as $t) {
        $cust = wa_digits($t['id'] ?? ''); if ($cust === '') continue;
        $contact = wa_contact($num['id'], $cust);
        $msgs = $t['messages'] ?? [];
        usort($msgs, function ($a, $b) { return (int)($a['timestamp'] ?? 0) <=> (int)($b['timestamp'] ?? 0); });
        foreach ($msgs as $m) {
            if ($seen($m['id'] ?? null)) continue;
            $in = wa_digits($m['from'] ?? '') === $cust;
            $st = strtolower((string)($m['history_context']['status'] ?? ''));
            wa_store($num, $contact, ['direction' => $in ? 'in' : 'out', 'status' => $in ? null : (in_array($st, ['read', 'delivered', 'sent'], true) ? $st : 'sent'), 'via' => $in ? null : 'phone'] + wa_parse_msg($m), false);
            $n++;
        }
    }
    foreach ($v['statuses'] ?? [] as $s) {
        if (empty($s['id'])) continue;
        $order = ['sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 9];
        $cur = row('SELECT id, status FROM wa_chat WHERE wa_message_id=?', [$s['id']]);
        if (!$cur) continue;
        $new = (string)($s['status'] ?? '');
        if (($order[$new] ?? 0) > ($order[$cur['status']] ?? 0)) q('UPDATE wa_chat SET status=?, error=? WHERE id=?', [$new, $new === 'failed' ? mb_substr((string)($s['errors'][0]['title'] ?? 'Failed'), 0, 250) : null, $cur['id']]);
    }
    return $n;
}

// ---------------------------------------------------------------- screens

function wa_time($at)
{
    $t = strtotime((string)$at); if (!$t) return '';
    if (date('Y-m-d', $t) === today()) return date('H:i', $t);
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) return 'Yesterday';
    return date('d/m/y', $t);
}
function wa_preview($m)
{
    if (!$m) return '';
    $p = ['image' => '📷 Photo', 'document' => '📄 ' . ($m['media_name'] ?: 'Document'), 'audio' => '🎤 Voice message', 'video' => '🎬 Video', 'sticker' => 'Sticker', 'location' => '📍 Location'][$m['kind']] ?? '';
    $t = $p !== '' ? $p . ($m['body'] && $m['kind'] !== 'location' ? ': ' . $m['body'] : '') : (string)$m['body'];
    return ($m['direction'] === 'out' ? '✓ ' : '') . $t;
}
/** Candidate with the same phone (last 9 digits), for a quick link. */
function wa_candidate($contact)
{
    $d = substr(wa_digits($contact), -9);
    return strlen($d) === 9 ? row("SELECT id, ref_no, full_name FROM candidates WHERE archived=0 AND (replace(replace(phone,' ',''),'-','') LIKE ? OR replace(replace(COALESCE(whatsapp,''),' ',''),'-','') LIKE ?) LIMIT 1", ['%' . $d, '%' . $d]) : null;
}
function wa_list_html($numFilter, $q, $open)
{
    $nums = []; foreach (wa_numbers(false) as $n) $nums[$n['id']] = $n;
    $sql = 'SELECT * FROM wa_contacts WHERE archived=0 AND last_id IS NOT NULL' . wa_scope(); $p = [];
    if ($numFilter) { $sql .= ' AND number_id=?'; $p[] = $numFilter; }
    if ($q !== '') { $sql .= ' AND (name LIKE ? OR contact LIKE ?)'; $p[] = '%' . $q . '%'; $p[] = '%' . (wa_digits($q) !== '' ? wa_digits($q) : $q) . '%'; }
    $list = rows($sql . ' ORDER BY last_at DESC LIMIT 300', $p);
    $last = []; $ids = array_filter(array_map('intval', array_column($list, 'last_id')));
    if ($ids) foreach (rows('SELECT * FROM wa_chat WHERE id IN (' . implode(',', $ids) . ')') as $m) $last[$m['id']] = $m;
    if (!$list) return '<div class="wa-empty-list">' . icon('chat', 28) . '<p>' . ($q !== '' ? 'No chat found.' : 'No messages yet. New WhatsApp messages appear here automatically.') . '</p></div>';
    $h = '';
    foreach ($list as $c) {
        $n = $nums[$c['number_id']] ?? null; $m = $last[$c['last_id']] ?? null;
        $name = $c['name'] ?: '+' . $c['contact'];
        $h .= '<a class="wa-conv' . ((int)$open === (int)$c['id'] ? ' on' : '') . ($c['unread'] ? ' unread' : '') . '" href="wainbox.php?c=' . (int)$c['id'] . ($numFilter ? '&n=' . (int)$numFilter : '') . '" data-wa-conv="' . (int)$c['id'] . '">'
            . '<span class="wa-av" style="--c:' . e($n['color'] ?? '#25d366') . '">' . e(mb_strtoupper(mb_substr(preg_replace('/^\+/', '', $name), 0, 1))) . '</span>'
            . '<span class="wa-cv"><span class="wa-cv-top"><b>' . e($name) . '</b><small>' . e(wa_time($c['last_at'])) . '</small></span>'
            . '<span class="wa-cv-bot"><span class="wa-prev">' . e(mb_strimwidth(wa_preview($m), 0, 60, '…')) . '</span>' . ($c['unread'] ? '<em>' . (int)$c['unread'] . '</em>' : '') . '</span>'
            . ($n ? '<span class="wa-tag" style="--c:' . e($n['color'] ?: '#25d366') . '">' . e($n['name']) . '</span>' : '') . '</span></a>';
    }
    return $h;
}
function wa_ticks($s)
{
    if ($s === 'failed') return '<span class="wa-tick bad" title="Not delivered">!</span>';
    if ($s === 'read') return '<span class="wa-tick read" title="Read">✓✓</span>';
    if ($s === 'delivered') return '<span class="wa-tick" title="Delivered">✓✓</span>';
    return '<span class="wa-tick" title="Sent">✓</span>';
}
function wa_thread_html($contact)
{
    $ms = rows('SELECT * FROM wa_chat WHERE contact_id=? AND archived=0 ORDER BY id DESC LIMIT 300', [$contact['id']]);
    $ms = array_reverse($ms);
    if (!$ms) return '<div class="wa-day"><span>No messages yet</span></div>';
    $h = ''; $day = '';
    foreach ($ms as $m) {
        $d = substr($m['at'], 0, 10);
        if ($d !== $day) { $day = $d; $h .= '<div class="wa-day"><span>' . e($d === today() ? 'Today' : ($d === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : date('d F Y', strtotime($d)))) . '</span></div>'; }
        $media = '';
        if ($m['media_id'] || $m['media_file']) {
            $src = 'wainbox.php?media=' . (int)$m['id'];
            if (in_array($m['kind'], ['image', 'sticker'], true)) $media = '<a class="wa-img" href="' . $src . '" target="_blank" rel="noopener"><img src="' . $src . '" alt="Photo" loading="lazy"></a>';
            elseif ($m['kind'] === 'audio') $media = '<audio controls preload="none" src="' . $src . '"></audio>';
            elseif ($m['kind'] === 'video') $media = '<video controls preload="none" src="' . $src . '"></video>';
            else $media = '<a class="wa-doc" href="' . $src . '" target="_blank" rel="noopener">' . icon('file-text', 22) . '<span>' . e($m['media_name'] ?: 'Document') . '</span></a>';
        }
        $who = $m['direction'] !== 'out' ? '' : ($m['sent_by'] ? '<small class="wa-by">' . e(user_name($m['sent_by'])) . '</small>' : ($m['via'] === 'phone' ? '<small class="wa-by phone">' . icon('phone', 11) . ' Sent from the phone</small>' : ''));
        $h .= '<div class="wa-msg ' . ($m['direction'] === 'out' ? 'out' : 'in') . ($m['status'] === 'failed' ? ' failed' : '') . '">' . $who . $media
            . ($m['body'] !== null && $m['body'] !== '' ? '<div class="wa-txt">' . (function_exists('chat_linkify') ? chat_linkify($m['body']) : nl2br(e($m['body']))) . '</div>' : '')
            . '<span class="wa-meta">' . e(substr($m['at'], 11, 5)) . ($m['direction'] === 'out' ? ' ' . wa_ticks($m['status']) : '') . '</span>'
            . ($m['status'] === 'failed' && $m['error'] ? '<small class="wa-err">' . icon('alert', 12) . ' ' . e($m['error']) . '</small>' : '') . '</div>';
    }
    return $h;
}

mod('wainbox', ['label' => 'WhatsApp Inbox', 'icon' => 'whatsapp', 'area' => 'Control', 'page' => 'wainbox.php', 'order' => 0, 'menu' => true,
    'desc' => 'All business WhatsApp numbers in one inbox for the Super Admins.']);
// Teams (Deployment, Reception, or any role the admin ticks) see the WhatsApp chats of the "Candidate chats" numbers.
// Open = read the chats; Add = reply from the system.
mod('wacand', ['label' => 'WhatsApp Chats', 'icon' => 'whatsapp', 'area' => 'Inside Hiring', 'page' => 'wainbox.php', 'order' => 60, 'menu' => true,
    'desc' => 'WhatsApp conversations with candidates on the company Deployment number (read; Add = reply).']);

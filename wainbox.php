<?php
// WhatsApp Inbox: every business WhatsApp number in one screen (Super Admins); teams allowed by the admin
// (module 'wacand') see only the "Candidate chats" numbers.
require __DIR__ . '/inc/boot.php';
require_login();
if (!wa_allowed()) deny('Your role does not include the WhatsApp chats. The Super Admin can allow it in Admin → Team access.');
$full = wa_full();
$active_mod = $full ? 'wainbox' : 'wacand';
$setupAct = in_array(p('do'), ['savenum', 'delnum', 'test', 'hook'], true);
if ((g('v') === 'setup' || (is_post() && $setupAct)) && !$full) deny('Only the Super Admins can connect WhatsApp numbers.');
if (is_post() && in_array(p('do'), ['send', 'template', 'new', 'note'], true) && !wa_can_reply()) deny('Your role can read the WhatsApp chats but not reply. The Super Admin can allow replies in Admin → Team access.');
$cid = (int)g('c');
$nf = (int)g('n');
$q = trim((string)g('q'));

// ---- media (photos, documents, voice notes) — downloaded from WhatsApp once, then served from uploads/wa/
if (g('media')) {
    $m = row('SELECT * FROM wa_chat WHERE id=?', [(int)g('media')]);
    if ($m && !wa_sees_number($m['number_id'])) { http_response_code(403); exit('You do not have access to this file.'); }
    $rel = $m ? wa_media_file($m) : null;
    $base = realpath(ROOT . '/uploads/wa');
    $path = $rel ? realpath(ROOT . '/uploads/' . $rel) : false;
    if (!$path || !$base || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0) { http_response_code(404); exit('This file is not available any more.'); }
    $mime = function_exists('mime_content_type') ? (string)mime_content_type($path) : 'application/octet-stream';
    $inline = (bool)preg_match('~^(image/(jpeg|png|webp)|application/pdf|audio/|video/mp4)~', $mime);
    header('Content-Type: ' . ($inline ? $mime : 'application/octet-stream'));
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . preg_replace('/[^\w.\- ]/', '_', $m['media_name'] ?: basename($path)) . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=86400');
    readfile($path);
    exit;
}

// ---- live refresh (called every few seconds by assets/wainbox.js)
if (g('frag')) {
    session_write_close();
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    $out = ['list' => wa_list_html($nf, $q, $cid), 'unread' => wa_unread_total(), 'nums' => []];
    foreach (rows('SELECT number_id, COALESCE(SUM(unread),0) AS u FROM wa_contacts WHERE archived=0' . wa_scope() . ' GROUP BY number_id') as $r) $out['nums'][$r['number_id']] = (int)$r['u'];
    if ($cid && ($c = row('SELECT * FROM wa_contacts WHERE id=?' . wa_scope(), [$cid]))) {
        $last = (int)val('SELECT COALESCE(MAX(id),0) FROM wa_chat WHERE contact_id=?', [$cid]) . ':' . (string)val("SELECT COUNT(*) FROM wa_chat WHERE contact_id=? AND status IN ('delivered','read','failed')", [$cid]);
        if ($last !== (string)g('last')) { $out['thread'] = wa_thread_html($c); $out['last'] = $last; }
        if ($c['unread']) q('UPDATE wa_contacts SET unread=0 WHERE id=?', [$cid]);
        $out['window'] = wa_window_open($c);
    }
    echo json_encode($out);
    exit;
}

// ---- send a reply
if (is_post() && in_array(p('do'), ['send', 'template'], true)) {
    $c = row('SELECT * FROM wa_contacts WHERE id=?' . wa_scope(), [(int)p('c')]);
    $num = $c ? row('SELECT * FROM wa_numbers WHERE id=? AND archived=0', [$c['number_id']]) : null;
    $back = 'wainbox.php?c=' . (int)p('c') . ($nf ? '&n=' . $nf : '');
    $ajax = p('ajax') === '1';
    $err = null;
    if (!$c || !$num) $err = 'This chat or number no longer exists.';
    elseif (p('do') === 'template') {
        $tpl = trim(p('tpl'));
        $err = preg_match('/^[a-z0-9_]{1,250}$/', $tpl) ? wa_send_template($num, $c, $tpl, trim(p('lang')) ?: 'en') : 'Type the approved template name (small letters, numbers and _ only).';
    } else {
        $body = trim(mb_substr(p('body'), 0, 4000));
        list($rel, $uerr) = upload_file('file', 'wa', false, ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'mp3', 'ogg', 'm4a'], 16);
        if ($uerr) $err = $uerr;
        elseif (!wa_window_open($c)) $err = 'More than 24 hours have passed since this customer last wrote. WhatsApp only allows an approved template message now — use "Send template".';
        elseif ($rel) $err = wa_send_file($num, $c, $rel, $_FILES['file']['name'] ?? basename($rel), $body);
        elseif ($body !== '') $err = wa_send_text($num, $c, $body);
        else $err = 'Write a message or attach a file.';
    }
    if ($ajax) { header('Content-Type: application/json'); echo json_encode(['ok' => $err === null, 'error' => $err]); exit; }
    if ($err) flash(e($err), 'bad');
    redirect($back);
}
if (is_post() && p('do') === 'note') {
    $c = row('SELECT * FROM wa_contacts WHERE id=?' . wa_scope(), [(int)p('c')]);
    if ($c) { q('UPDATE wa_contacts SET name=?, note=? WHERE id=?', [mb_substr(trim(p('name')), 0, 120) ?: $c['name'], mb_substr(trim(p('note')), 0, 500), $c['id']]); audit('wa-contact', 'wa_contacts', $c['id'], ['name' => $c['name'], 'note' => $c['note']], ['name' => p('name'), 'note' => p('note')]); flash('Contact saved.'); }
    redirect('wainbox.php?c=' . (int)p('c'));
}
if (is_post() && p('do') === 'new') {
    $num = row('SELECT * FROM wa_numbers WHERE id=? AND archived=0' . wa_scope('id'), [(int)p('number')]);
    $to = wa_digits(p('to'));
    if (!$num || strlen($to) < 8) { flash('Choose the number and type the full WhatsApp number with country code (e.g. 971501234567).', 'bad'); redirect('wainbox.php'); }
    $c = wa_contact($num['id'], $to, trim(p('name')));
    $err = wa_send_template($num, $c, preg_match('/^[a-z0-9_]{1,250}$/', trim(p('tpl'))) ? trim(p('tpl')) : 'hello_world', trim(p('lang')) ?: 'en');
    if ($err) flash(e($err), 'bad'); else flash('Template sent. When the customer replies you can chat freely for 24 hours.');
    redirect('wainbox.php?c=' . $c['id']);
}

// ---- setup: numbers, webhook, test
if (is_post() && p('do') === 'savenum') {
    $id = (int)p('id');
    $d = ['name' => mb_substr(trim(p('name')), 0, 60), 'phone' => mb_substr(trim(p('phone')), 0, 30), 'phone_number_id' => preg_replace('/\D/', '', p('phone_number_id')), 'waba_id' => preg_replace('/\D/', '', p('waba_id')),
        'color' => preg_match('/^#[0-9a-f]{6}$/i', p('color')) ? p('color') : WA_COLORS[0], 'active' => p('active') ? 1 : 0, 'shared' => p('shared') ? 1 : 0];
    if ($d['name'] === '' || $d['phone_number_id'] === '') { flash('Name and Phone Number ID are required.', 'bad'); redirect('wainbox.php?v=setup' . ($id ? '&edit=' . $id : '&add=1')); }
    $dup = val('SELECT id FROM wa_numbers WHERE phone_number_id=? AND archived=0 AND id<>?', [$d['phone_number_id'], $id]);
    if ($dup) { flash('This Phone Number ID is already added.', 'bad'); redirect('wainbox.php?v=setup'); }
    if ($id) { $old = row('SELECT * FROM wa_numbers WHERE id=?', [$id]); q('UPDATE wa_numbers SET name=?, phone=?, phone_number_id=?, waba_id=?, color=?, active=?, shared=? WHERE id=?', [$d['name'], $d['phone'], $d['phone_number_id'], $d['waba_id'], $d['color'], $d['active'], $d['shared'], $id]); audit('update', 'wa_numbers', $id, $old, $d); }
    else { $id = ins('wa_numbers', $d + ['created_at' => now(), 'archived' => 0]); audit('create', 'wa_numbers', $id, null, $d); }
    $tok = trim(p('token'));
    if ($tok !== '' && strpos($tok, '••') === false) { secret_put('wa_tok_' . $id, $tok); audit('wa-token', 'wa_numbers', $id, null, ['token' => 'changed']); }
    if (!setting('wa_verify_token')) set_setting('wa_verify_token', bin2hex(random_bytes(12)));
    flash('WhatsApp number saved. Press "Test" to check the connection.');
    redirect('wainbox.php?v=setup');
}
if (is_post() && p('do') === 'delnum') {
    $id = (int)p('id');
    q('UPDATE wa_numbers SET archived=1, active=0 WHERE id=?', [$id]);
    secret_put('wa_tok_' . $id, '');
    audit('archive', 'wa_numbers', $id);
    flash('Number removed from the inbox. Its old messages are kept.');
    redirect('wainbox.php?v=setup');
}
if (is_post() && p('do') === 'test') {
    $num = row('SELECT * FROM wa_numbers WHERE id=?', [(int)p('id')]);
    if ($num) {
        list($code, $res) = wa_graph('GET', $num['phone_number_id'] . '?fields=display_phone_number,verified_name,quality_rating', wa_token($num));
        if ($code === 200 && !empty($res['display_phone_number'])) {
            if (!$num['phone']) q('UPDATE wa_numbers SET phone=? WHERE id=?', [$res['display_phone_number'], $num['id']]);
            flash('Connected: ' . e($res['verified_name'] ?? '') . ' · ' . e($res['display_phone_number']) . (isset($res['quality_rating']) ? ' · quality ' . e($res['quality_rating']) : '') . '.');
            if ($num['waba_id']) wa_graph('POST', $num['waba_id'] . '/subscribed_apps', wa_token($num), []);
        } else flash('Not connected: ' . e(wa_err($res)), 'bad');
        audit('wa-test', 'wa_numbers', $num['id'], null, ['ok' => $code === 200]);
    }
    redirect('wainbox.php?v=setup');
}
if (is_post() && p('do') === 'hook') {
    $sec = trim(p('app_secret'));
    if ($sec !== '' && strpos($sec, '••') === false) secret_put('wa_app_secret', $sec);
    if (p('clear_secret')) secret_put('wa_app_secret', '');
    if (p('newtoken') || !setting('wa_verify_token')) set_setting('wa_verify_token', bin2hex(random_bytes(12)));
    audit('wa-webhook', 'settings');
    flash('Webhook settings saved.');
    redirect('wainbox.php?v=setup');
}

$nums = wa_numbers(false);
$active = array_values(array_filter($nums, function ($n) { return (int)$n['active'] === 1; }));

// =============================================================== setup screen
if (!$nums && !$full) {
    page_start('WhatsApp Chats', $active_mod);
    page_head('WhatsApp Chats', 'whatsapp', 'WhatsApp conversations with candidates.');
    echo '<div class="card"><div class="empty big">' . icon('whatsapp', 40) . '<p>No WhatsApp number is shared with your team yet. The Super Admin connects the Deployment WhatsApp number and ticks <b>Candidate chats</b>.</p></div></div>';
    page_end();
    exit;
}
if (g('v') === 'setup' || !$nums) {
    page_start('WhatsApp Inbox — Connect numbers', 'wainbox');
    page_head('Connect WhatsApp numbers', 'whatsapp', 'Add each business number once (Marketing, Travel & Tour, Recruitment…). It stays connected — no QR code, no logging out.', $nums ? '<a class="btn ghost" href="wainbox.php">' . icon('arrow-left', 15) . ' Back to inbox</a>' : '');
    $edit = g('edit') ? row('SELECT * FROM wa_numbers WHERE id=? AND archived=0', [(int)g('edit')]) : null;
    echo '<div class="grid g2 wa-setup"><div>';
    echo '<div class="card"><div class="card-h"><h3>' . icon('whatsapp', 17) . ' Connected numbers</h3>' . (!$edit && !g('add') ? '<a class="btn sm" href="wainbox.php?v=setup&add=1">' . icon('plus', 14) . ' Add number</a>' : '') . '</div>';
    if (!$nums) echo '<p class="muted">No number added yet. Follow the steps on the right, then press <b>Add number</b>.</p>';
    else {
        echo '<div class="wa-nums">';
        foreach ($nums as $n) {
            $cnt = (int)val('SELECT COUNT(*) FROM wa_contacts WHERE number_id=?', [$n['id']]);
            $hasTok = secret_get('wa_tok_' . $n['id']) !== '' || secret_get('wa_token') !== '';
            echo '<div class="wa-num"><span class="wa-av" style="--c:' . e($n['color'] ?: '#25d366') . '">' . icon('whatsapp', 18) . '</span><div class="wa-num-i"><b>' . e($n['name']) . '</b><small>' . e($n['phone'] ?: 'Number not checked yet') . ' · ID ' . e($n['phone_number_id']) . '</small>'
                . '<small>' . ($n['active'] ? '<span class="wa-ok">● Active</span>' : '<span class="muted">○ Paused</span>') . ($n['shared'] ? ' · <span class="wa-shared">' . icon('users', 11) . ' Candidate chats — teams can see</span>' : ' · Super Admins only') . ' · ' . $cnt . ' chats' . ($n['last_at'] ? ' · last message ' . e(wa_time($n['last_at'])) : '') . (!$hasTok ? ' · <span class="wa-bad">token missing</span>' : '') . '</small></div>'
                . '<div class="wa-num-a"><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="test"><input type="hidden" name="id" value="' . (int)$n['id'] . '"><button class="btn ghost sm">' . icon('refresh', 14) . ' Test</button></form>'
                . '<a class="btn ghost sm" href="wainbox.php?v=setup&edit=' . (int)$n['id'] . '">' . icon('edit', 14) . ' Edit</a>'
                . '<form method="post" data-confirm="Remove ' . e($n['name']) . ' from the inbox? Old messages are kept.">' . csrf_field() . '<input type="hidden" name="do" value="delnum"><input type="hidden" name="id" value="' . (int)$n['id'] . '"><button class="btn ghost sm danger" aria-label="Remove">' . icon('trash', 14) . '</button></form></div></div>';
        }
        echo '</div>';
    }
    echo '</div>';
    if ($edit || g('add') || !$nums) {
        $n = $edit ?: ['id' => 0, 'name' => '', 'phone' => '', 'phone_number_id' => '', 'waba_id' => '', 'color' => WA_COLORS[count($nums) % count(WA_COLORS)], 'active' => 1, 'shared' => 0];
        $tok = $edit ? secret_get('wa_tok_' . $edit['id']) : '';
        echo '<div class="card"><div class="card-h"><h3>' . icon($edit ? 'edit' : 'plus', 17) . ' ' . ($edit ? 'Edit ' . e($edit['name']) : 'Add a WhatsApp number') . '</h3></div><form method="post" class="grid-form">' . csrf_field() . '<input type="hidden" name="do" value="savenum"><input type="hidden" name="id" value="' . (int)$n['id'] . '">'
            . '<div class="fld"><label>Name *</label><input name="name" required maxlength="60" value="' . e($n['name']) . '" placeholder="e.g. Marketing, Travel &amp; Tour"></div>'
            . '<div class="fld"><label>WhatsApp number</label><input name="phone" value="' . e($n['phone']) . '" placeholder="+971 50 123 4567"></div>'
            . '<div class="fld"><label>Phone Number ID *</label><input name="phone_number_id" required inputmode="numeric" value="' . e($n['phone_number_id']) . '" placeholder="From Meta → WhatsApp → API Setup"></div>'
            . '<div class="fld"><label>WhatsApp Business Account ID</label><input name="waba_id" inputmode="numeric" value="' . e($n['waba_id']) . '"></div>'
            . '<div class="fld wide"><label>Permanent access token' . ($edit ? '' : ' *') . '</label><input type="password" name="token" autocomplete="off" value="' . e($tok !== '' ? '••••••••' . substr($tok, -4) : '') . '" placeholder="' . (secret_get('wa_token') !== '' ? 'Leave empty to use the shared token' : 'System User token from Meta Business Settings') . '"><small class="muted">Saved encrypted. One System User token can be used for all numbers in the same business account.</small></div>'
            . '<div class="fld"><label>Colour</label><div class="wa-colors">';
        foreach (WA_COLORS as $col) echo '<label><input type="radio" name="color" value="' . $col . '"' . (strcasecmp($n['color'], $col) === 0 ? ' checked' : '') . '><span style="--c:' . $col . '"></span></label>';
        echo '</div></div><div class="fld"><label class="check"><input type="checkbox" name="active" value="1"' . ($n['active'] ? ' checked' : '') . '> Show in the inbox</label></div>'
            . '<div class="fld wide"><label class="check"><input type="checkbox" name="shared" value="1"' . (!empty($n['shared']) ? ' checked' : '') . '> <span><b>Candidate chats</b> — this is the number the deployment team uses with candidates. Its chats are also shown to the teams allowed in Admin → Team access (Deployment, Reception…). Leave off for Marketing, Travel and other private numbers.</span></label></div>'
            . '<div class="form-actions fld wide"><button class="btn">' . icon('check', 15) . ' Save number</button>' . ($nums ? ' <a class="btn ghost" href="wainbox.php?v=setup">Cancel</a>' : '') . '</div></form></div>';
    }
    $url = app_url() . 'webhook.php';
    $sec = secret_get('wa_app_secret');
    echo '<div class="card"><div class="card-h"><h3>' . icon('link', 17) . ' Webhook (one for all numbers)</h3></div>'
        . '<label>Callback URL</label><div class="copybox"><input id="wahurl" readonly value="' . e($url) . '"><button type="button" class="btn ghost" data-copy="wahurl">Copy</button></div>'
        . '<label style="margin-top:12px">Verify token</label><div class="copybox"><input id="wahtok" readonly value="' . e(setting('wa_verify_token') ?: 'Add a number first') . '"><button type="button" class="btn ghost" data-copy="wahtok">Copy</button></div>'
        . '<form method="post" style="margin-top:14px">' . csrf_field() . '<input type="hidden" name="do" value="hook"><div class="fld"><label>App secret (recommended)</label><input type="password" name="app_secret" autocomplete="off" value="' . e($sec !== '' ? '••••••••' . substr($sec, -4) : '') . '" placeholder="Meta app → App settings → Basic → App secret"><small class="muted">With the app secret, only messages really sent by WhatsApp are accepted.</small></div>'
        . '<div class="form-actions"><button class="btn sm">Save</button>' . ($sec !== '' ? ' <button class="btn ghost sm" name="clear_secret" value="1">Remove secret</button>' : '') . ' <button class="btn ghost sm" name="newtoken" value="1" data-confirm="Make a new verify token? You must paste it again in Meta.">New verify token</button></div></form>';
    $log = rows('SELECT at, method, result FROM wa_webhook_log ORDER BY id DESC LIMIT 5');
    if ($log) { echo '<p class="small muted" style="margin:14px 0 4px">Last webhook calls</p><ul class="wa-log">'; foreach ($log as $l) echo '<li><span>' . e(substr($l['at'], 5, 11)) . '</span> ' . e($l['method']) . ' — ' . e($l['result']) . '</li>'; echo '</ul>'; }
    echo '</div></div>';
    // guide
    echo '<div class="card wa-guide"><div class="card-h"><h3>' . icon('book', 17) . ' One-time setup in Meta (about 20 minutes per business)</h3></div><ol>'
        . '<li><b>Meta Business account.</b> Open <code>business.facebook.com</code> and log in with the company Facebook account. Verify the business if Meta asks.</li>'
        . '<li><b>Create an app.</b> Go to <code>developers.facebook.com</code> → My Apps → Create app → type <i>Business</i> → add the <b>WhatsApp</b> product.</li>'
        . '<li><b>Add each number.</b> WhatsApp → API Setup → <i>Add phone number</i>. Numbers already used in the WhatsApp Business app on a phone can be connected with <b>coexistence</b> (the phone app keeps working and chats appear here too). A brand-new number can also be used.</li>'
        . '<li><b>Copy the IDs.</b> For each number copy the <b>Phone Number ID</b> and the <b>WhatsApp Business Account ID</b> into "Add number" here.</li>'
        . '<li><b>Permanent token.</b> Business Settings → Users → <b>System users</b> → Add (Admin) → Assign assets: the app and the WhatsApp account (full control) → <b>Generate token</b> with expiry <i>Never</i> and the permissions <code>whatsapp_business_messaging</code> and <code>whatsapp_business_management</code>. Paste it in the token field. This is why the inbox never logs out.</li>'
        . '<li><b>Webhook.</b> In the app → WhatsApp → Configuration → Webhook: paste the Callback URL and Verify token from this page → Verify and save → subscribe to <code>messages</code>. For a number that stays on the phone app (coexistence) also subscribe to <code>smb_message_echoes</code> and <code>history</code>, so replies typed on the phone and the older chats appear here too.</li>'
        . '<li><b>Test.</b> Press <b>Test</b> next to the number, then send a WhatsApp message to it from any phone — it appears in the inbox within seconds.</li>'
        . '<li><b>Cost.</b> Receiving messages and replying within 24 hours of the customer\'s last message is free. Only template messages that you start (outside the 24 hours) are charged by Meta — for those add a card in WhatsApp Manager. Without a card, everything else still works.</li></ol>'
        . '<p class="muted small">Rule from WhatsApp: you can reply freely for 24 hours after the customer\'s last message. After that, or to start a new chat, send an approved <b>template</b> (create templates in WhatsApp Manager → Message templates).</p></div>';
    echo '</div>';
    page_end();
    exit;
}

// =============================================================== inbox
$c = $cid ? row('SELECT * FROM wa_contacts WHERE id=? AND archived=0' . wa_scope(), [$cid]) : null;
$reply = wa_can_reply();
$title = $full ? 'WhatsApp Inbox' : 'WhatsApp Chats';
if ($c) { q('UPDATE wa_contacts SET unread=0 WHERE id=?', [$c['id']]); if (empty($_SESSION['wa_seen'][$c['id']])) { audit('wa-view', 'wa_contacts', $c['id']); $_SESSION['wa_seen'][$c['id']] = 1; } }
$counts = []; foreach (rows('SELECT number_id, COALESCE(SUM(unread),0) AS u FROM wa_contacts WHERE archived=0' . wa_scope() . ' GROUP BY number_id') as $r) $counts[$r['number_id']] = (int)$r['u'];

page_start($title, $active_mod);
echo '<div class="wa-app' . ($c ? ' has-open' : '') . '" data-wa data-c="' . (int)$cid . '" data-n="' . (int)$nf . '">';
// left: numbers + conversations
echo '<aside class="wa-side"><div class="wa-side-h"><div class="wa-brand">' . icon('whatsapp', 22) . '<b>' . e($title) . '</b></div><div class="wa-side-a">'
    . ($reply ? '<button type="button" class="icon-btn" data-wa-new title="New chat (template)" aria-label="New chat">' . icon('plus', 18) . '</button>' : '')
    . ($full ? '<a class="icon-btn" href="wainbox.php?v=setup" title="Connect numbers" aria-label="Connect numbers">' . icon('settings', 18) . '</a>' : '') . '</div></div>';
echo '<div class="wa-chips"><a class="wa-chip' . (!$nf ? ' on' : '') . '" href="wainbox.php">All' . (array_sum($counts) ? ' <em data-wa-n="0">' . array_sum($counts) . '</em>' : ' <em data-wa-n="0" hidden></em>') . '</a>';
foreach ($active as $n) echo '<a class="wa-chip' . ($nf === (int)$n['id'] ? ' on' : '') . '" style="--c:' . e($n['color'] ?: '#25d366') . '" href="wainbox.php?n=' . (int)$n['id'] . '"><i></i>' . e($n['name']) . ' <em data-wa-n="' . (int)$n['id'] . '"' . (empty($counts[$n['id']]) ? ' hidden' : '') . '>' . (int)($counts[$n['id']] ?? 0) . '</em></a>';
echo '</div><form class="wa-search" method="get">' . ($nf ? '<input type="hidden" name="n" value="' . $nf . '">' : '') . icon('search', 15) . '<input name="q" value="' . e($q) . '" placeholder="Search name or number" data-wa-q autocomplete="off"></form>';
echo '<div class="wa-list" data-wa-list>' . wa_list_html($nf, $q, $cid) . '</div></aside>';

// right: thread
echo '<section class="wa-main">';
if (!$c) {
    echo '<div class="wa-welcome">' . icon('whatsapp', 56) . '<h2>' . e($title) . '</h2><p>' . count($active) . ' business number' . (count($active) === 1 ? '' : 's') . ' connected. Choose a chat on the left.</p><div class="wa-welcome-n">';
    foreach ($active as $n) echo '<span style="--c:' . e($n['color'] ?: '#25d366') . '"><i></i>' . e($n['name']) . ($n['phone'] ? ' · ' . e($n['phone']) : '') . '</span>';
    echo '</div><p class="muted small">' . icon('lock', 13) . ($full ? ' Numbers marked "Candidate chats" are also shown to the teams allowed in Admin → Team access; all other numbers only to the Super Admins.' : ' WhatsApp conversations with candidates on the company number.') . ' Every reply is recorded with the sender\'s name.</p></div>';
} else {
    $num = row('SELECT * FROM wa_numbers WHERE id=?', [$c['number_id']]);
    $cand = wa_candidate($c['contact']);
    $open = wa_window_open($c);
    $name = $c['name'] ?: '+' . $c['contact'];
    echo '<header class="wa-th"><a class="icon-btn wa-back" href="wainbox.php' . ($nf ? '?n=' . $nf : '') . '" aria-label="Back to chats">' . icon('arrow-left', 18) . '</a>'
        . '<span class="wa-av" style="--c:' . e($num['color'] ?? '#25d366') . '">' . e(mb_strtoupper(mb_substr(preg_replace('/^\+/', '', $name), 0, 1))) . '</span>'
        . '<div class="wa-th-i"><b>' . e($name) . '</b><small>+' . e($c['contact']) . ' · via <span class="wa-tag" style="--c:' . e($num['color'] ?? '#25d366') . '">' . e($num['name'] ?? 'Removed number') . '</span>' . ($c['note'] ? ' · ' . e($c['note']) : '') . '</small></div><div class="wa-th-a">'
        . ($cand && can('candidates') ? '<a class="btn ghost sm" href="candidates.php?id=' . (int)$cand['id'] . '" title="' . e($cand['full_name']) . '">' . icon('user', 14) . '<span> ' . e($cand['ref_no']) . '</span></a>' : '')
        . ($cand && function_exists('chat_can') && chat_can($cand['id']) ? '<a class="btn ghost sm" href="chat.php?c=' . (int)$cand['id'] . '" title="Portal chat with ' . e($cand['full_name']) . '">' . icon('chat', 14) . '<span> Portal chat</span></a>' : '')
        . '<a class="icon-btn" href="tel:+' . e($c['contact']) . '" title="Call" aria-label="Call">' . icon('phone', 17) . '</a>'
        . '<details class="wa-more"><summary class="icon-btn" aria-label="Contact details">' . icon('edit', 17) . '</summary><form method="post" class="wa-pop">' . csrf_field() . '<input type="hidden" name="do" value="note"><input type="hidden" name="c" value="' . (int)$c['id'] . '"><label>Name</label><input name="name" value="' . e($c['name']) . '"><label>Note</label><input name="note" value="' . e($c['note']) . '" placeholder="e.g. Visa enquiry, Umrah package"><button class="btn sm">Save</button></form></details></div></header>';
    echo '<div class="wa-thread" data-wa-thread>' . wa_thread_html($c) . '</div>';
    if (!$reply) echo '<div class="wa-readonly">' . icon('eye', 15) . ' Read only — your role can see this chat but not reply.</div>';
    else {
    echo '<div class="wa-closed" data-wa-closed' . ($open ? ' hidden' : '') . '>' . icon('clock', 15) . ' The 24-hour reply window is closed. Send an approved template to restart the chat.</div>';
    echo '<form class="wa-compose" method="post" enctype="multipart/form-data" data-wa-form>' . csrf_field() . '<input type="hidden" name="do" value="send"><input type="hidden" name="c" value="' . (int)$c['id'] . '">'
        . '<label class="icon-btn wa-attach" title="Attach photo or document">' . icon('paperclip', 19) . '<input type="file" name="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png,.mp3,.ogg,.m4a" hidden data-wa-file></label>'
        . '<div class="wa-input"><span class="wa-file" data-wa-fname hidden></span><textarea name="body" rows="1" placeholder="Type a message" data-wa-body maxlength="4000"></textarea></div>'
        . '<button class="wa-send" aria-label="Send">' . icon('send', 19) . '</button></form>';
    echo '<details class="wa-tpl"' . ($open ? '' : ' open') . '><summary>' . icon('file-text', 14) . ' Send template</summary><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="template"><input type="hidden" name="c" value="' . (int)$c['id'] . '">'
        . '<input name="tpl" placeholder="Template name, e.g. hello_world" pattern="[a-z0-9_]+" required><input name="lang" value="en" placeholder="Language" style="max-width:90px"><button class="btn sm">Send</button></form></details>';
    }
}
echo '</section></div>';
// new chat dialog
echo '<div class="modal" data-wa-modal hidden><div class="modal-box" role="dialog" aria-modal="true"><h3>Start a new WhatsApp chat</h3><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="new">'
    . '<div class="fld"><label>From number</label><select name="number">';
foreach ($active as $n) echo '<option value="' . (int)$n['id'] . '"' . ($nf === (int)$n['id'] ? ' selected' : '') . '>' . e($n['name']) . '</option>';
echo '</select></div><div class="fld"><label>Customer WhatsApp number (with country code)</label><input name="to" required inputmode="tel" placeholder="971501234567"></div><div class="fld"><label>Name</label><input name="name"></div>'
    . '<div class="fld"><label>Approved template</label><input name="tpl" value="hello_world" pattern="[a-z0-9_]+" required></div><div class="fld"><label>Language</label><input name="lang" value="en_US"></div>'
    . '<p class="muted small">WhatsApp requires an approved template to start a chat. After the customer replies you can write freely for 24 hours.</p>'
    . '<div class="modal-a"><button type="button" class="btn ghost" data-wa-close>Cancel</button><button class="btn">Send</button></div></form></div></div>';
echo '<script src="assets/wainbox.js?v=' . APP_VERSION . '"></script>';
page_end();

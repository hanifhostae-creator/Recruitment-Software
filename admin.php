<?php
require __DIR__ . '/inc/boot.php';
require_module('admin');
$t = g('t', 'options');

if (g('a') === 'backup') {
    audit('backup-download', 'settings');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="rh-backup-' . date('Ymd-His') . '.sqlite"');
    readfile(ROOT . '/data/rh.sqlite');
    exit;
}
if (is_post()) {
    if ($t === 'options') {
        $list = preg_replace('/[^a-z_]/', '', g('list'));
        if (p('add') !== '') { ins('options', ['list' => $list, 'value' => p('add'), 'sort' => 999, 'active' => 1]); audit('option-add', 'options', null, null, ['list' => $list, 'value' => p('add')]); flash('Option added.'); }
        foreach ((array)($_POST['val'] ?? []) as $id => $v) {
            $old = row('SELECT * FROM options WHERE id=?', [(int)$id]);
            $act = isset($_POST['on'][$id]) ? 1 : 0;
            if ($old && ($old['value'] !== trim($v) || (int)$old['active'] !== $act)) { upd('options', (int)$id, ['value' => trim($v), 'active' => $act, 'sort' => (int)($_POST['sort'][$id] ?? 0)]); audit('option-update', 'options', (int)$id, $old, ['value' => $v, 'active' => $act]); }
            elseif ($old) upd('options', (int)$id, ['sort' => (int)($_POST['sort'][$id] ?? 0)]);
        }
        flash('Options saved.');
        redirect('admin.php?t=options&list=' . $list);
    }
    if ($t === 'fields') {
        if (p('label') && entdef(p('entity'))) { $id = ins('custom_fields', ['entity' => p('entity'), 'label' => p('label'), 'type' => p('type'), 'options' => p('options'), 'required' => p('required') ? 1 : 0, 'active' => 1]); audit('create', 'custom_fields', $id, null, $_POST); flash('Custom field defined.'); }
        if (p('toggle')) { q('UPDATE custom_fields SET active=1-active WHERE id=?', [(int)p('toggle')]); flash('Custom field updated.'); }
        redirect('admin.php?t=fields');
    }
    if ($t === 'sounds') {
        $cfg = [];
        foreach (NOTIF_KINDS as $k => $d) $cfg[$k] = ['on' => !empty($_POST['on'][$k]), 'sound' => isset(NOTIF_SOUNDS[$_POST['sound'][$k] ?? '']) ? $_POST['sound'][$k] : $d[1], 'icon' => preg_replace('/[^a-z-]/', '', (string)($_POST['icon'][$k] ?? $d[2])), 'voice' => !empty($_POST['voice'][$k])];
        set_setting('notif_config', json_encode($cfg));
        audit('notification-settings', 'settings', null, null, $cfg);
        $vm = [];
        foreach (VOICE_MSGS as $k => $d) { $v = trim(mb_substr((string)($_POST['msg'][$k] ?? ''), 0, 300)); if ($v !== '' && $v !== $d[2]) $vm[$k] = $v; }
        $oldVm = json_decode((string)setting('voice_msgs', ''), true) ?: [];
        if ($vm != $oldVm) { set_setting('voice_msgs', json_encode($vm)); audit('voice-messages', 'settings', null, $oldVm, $vm); }
        $vs = p('voice_style') === '' ? voice_style() : (int)p('voice_style');
        if (isset(VOICE_STYLES[$vs]) && $vs !== voice_style()) { audit('voice-style', 'settings', null, ['voice_style' => voice_style()], ['voice_style' => $vs]); set_setting('voice_style', (string)$vs); }
        foreach (['att_voice', 'att_repeat', 'action_voice'] as $sw) { $nv = p($sw) ? '1' : '0'; if ($nv !== setting($sw, '1')) { set_setting($sw, $nv); audit('voice-switch', 'settings', null, null, [$sw => $nv]); } }
        $vt = p('voice_tail') ? '1' : '0';
        if ($vt !== setting('voice_tail', '1')) { set_setting('voice_tail', $vt); audit('voice-tail', 'settings', null, null, ['voice_tail' => $vt]); }
        flash('Notification sounds and icons saved. Everyone hears the new settings from their next alert.');
        redirect('admin.php?t=sounds');
    }
    if ($t === 'owner') {
        $superRole = (int)val('SELECT id FROM roles WHERE is_super=1 ORDER BY id LIMIT 1');
        $fullLeft = function ($exceptId) use ($superRole) { return (int)val("SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.active=1 AND (u.view_mods IS NULL OR u.view_mods='') AND u.id<>?", [$exceptId]); };
        $mods = function () { return array_values(array_intersect(array_map('strval', (array)($_POST['mods'] ?? [])), array_keys($GLOBALS['MODS']))); };
        if (p('do') === 'create') {
            $name = trim(p('name')); $user = strtolower(trim(p('username'))); $pw = (string)($_POST['password'] ?? '');
            if ($name === '' || !preg_match('/^[a-z0-9._-]{3,30}$/', $user)) flash('Enter a full name and a username (3–30 letters or numbers, no spaces).', 'bad');
            elseif (val('SELECT id FROM users WHERE lower(username)=?', [$user])) flash('This username is already used.', 'bad');
            elseif ($e = password_problem($pw)) flash($e, 'bad');
            else {
                $view = p('view') === 'full' ? null : json_encode(p('view') === 'simple' ? OWNER_PRESET : OWNER_PRESET);
                $id = ins('users', ['username' => $user, 'name' => $name, 'email' => strtolower(trim(p('email'))) ?: null, 'role_id' => $superRole, 'team' => 'Management', 'password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'must_change' => 1, 'active' => 1, 'view_mods' => $view, 'created_at' => now()]);
                audit('create', 'users', $id, null, ['username' => $user, 'role' => 'Super Admin', 'view' => $view ? 'simple' : 'full']);
                flash(e($name) . ' can now sign in as <b>' . e($user) . '</b> with the password you chose (it must be changed at the first sign-in).' . ($view ? ' Simple view is on — choose the sections below.' : ''));
                redirect('admin.php?t=owner' . ($view ? '&u=' . $id : ''));
            }
            redirect('admin.php?t=owner');
        }
        if (in_array(p('do'), ['password', 'active', 'delete'], true)) {
            $id = (int)p('uid'); $u = row('SELECT u.* FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND r.is_super=1', [$id]);
            if (!$u || $id === (int)me()['id']) { flash($id === (int)me()['id'] ? 'To change your own account use Change password in your user menu.' : 'Choose a Super Admin.', 'bad'); redirect('admin.php?t=owner'); }
            $isFull = empty($u['view_mods']);
            if (p('do') === 'password') {
                $pw = (string)($_POST['password'] ?? '');
                if ($e = password_problem($pw, (string)($_POST['confirm'] ?? ''))) { flash($e, 'bad'); redirect('admin.php?t=owner&u=' . $id); }
                upd('users', $id, ['password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'must_change' => p('force') === '1' ? 1 : 0]);
                audit('password-set', 'users', $id, null, ['by' => me()['name'], 'must_change' => p('force') === '1']);
                flash('New password saved for ' . e($u['name']) . '.' . (p('force') === '1' ? ' They will choose their own password at the next sign-in.' : ''));
            } elseif (p('do') === 'active') {
                $on = p('on') === '1';
                if (!$on && $isFull && $fullLeft($id) < 1) { flash('At least one Super Admin with the full view must stay active.', 'bad'); redirect('admin.php?t=owner&u=' . $id); }
                upd('users', $id, ['active' => $on ? 1 : 0]);
                audit($on ? 'user-activate' : 'user-deactivate', 'users', $id);
                flash(e($u['name']) . ($on ? ' can sign in again.' : ' can no longer sign in (signed out straight away). Their history is kept.'));
            } else {
                if ($isFull && $fullLeft($id) < 1) { flash('At least one Super Admin with the full view must remain.', 'bad'); redirect('admin.php?t=owner&u=' . $id); }
                if (strtolower(trim(p('confirm_name'))) !== strtolower($u['username'])) { flash('Type the username <b>' . e($u['username']) . '</b> to confirm the delete.', 'bad'); redirect('admin.php?t=owner&u=' . $id); }
                // the account is removed from use; its history (audit, records it created) stays and the username becomes free again
                upd('users', $id, ['active' => 0, 'username' => $u['username'] . '.deleted.' . $id, 'email' => null, 'password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), 'view_mods' => null]);
                audit('user-delete', 'users', $id, ['username' => $u['username'], 'name' => $u['name']], null);
                flash(e($u['name']) . ' was deleted. The username <b>' . e($u['username']) . '</b> is free again, so you can create a new account with it.');
                redirect('admin.php?t=owner');
            }
            redirect('admin.php?t=owner&u=' . $id);
        }
        if (p('do') === 'view') {
            $id = (int)p('uid'); $u = row('SELECT u.* FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND r.is_super=1', [$id]);
            if (!$u) { flash('Choose a Super Admin.', 'bad'); redirect('admin.php?t=owner'); }
            $mode = p('mode');
            $new = $mode === 'full' ? null : json_encode($mode === 'preset' ? OWNER_PRESET : $mods());
            if ($new !== null && $fullLeft($id) < 1) { flash('At least one Super Admin must keep the full view (with settings), so the system can still be managed.', 'bad'); redirect('admin.php?t=owner&u=' . $id); }
            if ($new !== null && $new === '[]') { flash('Tick at least one section.', 'bad'); redirect('admin.php?t=owner&u=' . $id); }
            upd('users', $id, ['view_mods' => $new]);
            audit('owner-view', 'users', $id, ['view_mods' => $u['view_mods']], ['view_mods' => $new]);
            flash($new === null ? e($u['name']) . ' now has the full view.' : e($u['name']) . ' now sees only the ticked sections.');
            redirect('admin.php?t=owner&u=' . $id);
        }
        redirect('admin.php?t=owner');
    }
    if ($t === 'travel') {
        $b = travel_brand();
        foreach (['name' => 80, 'address' => 200, 'phone' => 60, 'email' => 120, 'website' => 120, 'trn' => 40, 'prefix' => 20, 'note' => 300, 'bank' => 600] as $k => $max) $b[$k] = mb_substr(trim((string)p($k)), 0, $max);
        if ($b['name'] === '') $b['name'] = 'RH Travel & Tours';
        if ($b['email'] !== '' && !filter_var($b['email'], FILTER_VALIDATE_EMAIL)) { flash('The email address is not valid.', 'bad'); redirect('admin.php?t=travel'); }
        $b['digits'] = max(1, min(8, (int)p('digits') ?: 5)); $b['next'] = max(1, (int)p('next'));
        set_setting('travel_brand', json_encode($b)); audit('travel-invoice-settings', 'settings', null, null, $b);
        flash('Travel invoice details saved. New invoices use them straight away.'); redirect('admin.php?t=travel');
    }
    if ($t === 'privacy' && p('do') === 'amounts') {
        $valid = array_map('intval', array_column(rows('SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE u.active=1 AND r.is_super=0'), 'id'));
        $ids = array_values(array_intersect($valid, array_map('intval', (array)($_POST['amount_users'] ?? []))));
        $old = setting('amount_users', '[]');
        set_setting('amount_users', json_encode($ids)); audit('privacy-amounts', 'settings', null, ['amount_users' => $old], ['amount_users' => implode(', ', array_map('user_name', $ids))]);
        flash('Saved. ' . (count($ids) ? count($ids) . ' staff member(s) can see the amounts in Open File Data.' : 'Only the Super Admin can see the amounts in Open File Data.')); redirect('admin.php?t=privacy');
    }
    if ($t === 'privacy') {
        $on = p('reception_money') === '1';
        set_setting('reception_money', $on ? '1' : '0'); audit('privacy-setting', 'settings', null, null, ['reception_money' => $on]);
        flash($on ? 'Reception can now see payment amounts.' : 'Payment amounts are hidden from Reception.'); redirect('admin.php?t=privacy');
    }
    if ($t === 'office') {
        $nets = office_networks();
        $do = p('do');
        if ($do === 'learn') {
            $on = p('on') === '1';
            set_setting('office_learn_until', $on ? date('Y-m-d H:i:s', time() + 15 * 60) : '');
            audit('office-learn', 'settings', null, null, ['on' => $on]);
            flash($on ? 'Learning for 15 minutes: ask every staff member in the office to open the system now (any page). Their network is added automatically.' : 'Learning stopped.');
            redirect('admin.php?t=office');
        }
        if ($do === 'add') {
            $ip = ip_office_rule(trim(p('ip'))); $label = mb_substr(trim(p('label')), 0, 60);
            if (!ip_rule_valid($ip)) flash('Enter a valid IP address (for example 203.0.113.7) or a range (for example 203.0.113.0/24).', 'bad');
            elseif (in_array($ip, array_column($nets, 'ip'), true)) flash('This address is already in the list.', 'warn');
            elseif (array_filter($nets, function ($n) use ($ip) { return strpos($ip, '/') === false && ip_match($ip, $n['ip']); })) flash('This address is already covered by an office network.', 'warn');
            else { $nets[] = ['ip' => $ip, 'label' => $label ?: 'Office', 'by' => me()['name'], 'at' => now()]; set_setting('office_networks', json_encode($nets)); audit('office-network-add', 'settings', null, null, ['ip' => $ip, 'label' => $label]); flash('Office network added: ' . e($label ?: $ip) . '.'); }
        } elseif ($do === 'remove') {
            $ip = p('ip'); $left = array_values(array_filter($nets, function ($n) use ($ip) { return $n['ip'] !== $ip; }));
            set_setting('office_networks', json_encode($left)); audit('office-network-remove', 'settings', null, ['ip' => $ip], null);
            if (!$left && setting('office_lock') === '1') { set_setting('office_lock', '0'); flash('Network removed. The list is empty, so the office Wi-Fi rule was switched off.', 'warn'); } else flash('Network removed.');
        } elseif ($do === 'lock') {
            $on = p('on') === '1';
            if ($on && !$nets) flash('Add the office network first, then switch the rule on.', 'bad');
            else { set_setting('office_lock', $on ? '1' : '0'); audit('office-lock', 'settings', null, null, ['on' => $on]); flash($on ? 'Done. Staff can now check in and out only on the office Wi-Fi.' : 'The office Wi-Fi rule is off. Staff can check in from anywhere.'); }
        } elseif ($do === 'anywhere') {
            $ids = array_values(array_unique(array_map('intval', (array)($_POST['uid'] ?? []))));
            set_setting('office_anywhere', json_encode($ids)); audit('office-anywhere', 'settings', null, null, ['users' => $ids]); flash('Saved.');
        } elseif ($do === 'header') {
            $h = p('ip_header'); if (!in_array($h, ['', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP'], true)) $h = '';
            set_setting('ip_header', $h); audit('ip-header', 'settings', null, null, ['header' => $h]); flash('Saved.');
        }
        redirect('admin.php?t=office');
    }
    if ($t === 'access') {
        // per role: WhatsApp candidate chats (read / reply) and Open File Data entry (add / edit)
        $chg = [];
        foreach (rows('SELECT * FROM roles WHERE is_super=0') as $r) {
            $m = json_decode($r['modules'], true) ?: []; $a = json_decode($r['actions'], true) ?: [];
            $oldM = $m; $oldA = $a;
            $x = $_POST['acc'][$r['id']] ?? [];
            $waSee = !empty($x['wa_see']) || !empty($x['wa_reply']);
            $m = array_values(array_diff($m, ['wacand'])); if ($waSee) $m[] = 'wacand';
            $a['wacand'] = !empty($x['wa_reply']) ? ['add'] : [];
            $reg = array_values(array_diff($a['register'] ?? [], ['add', 'edit']));
            if (!empty($x['reg_add'])) $reg[] = 'add';
            if (!empty($x['reg_edit'])) $reg[] = 'edit';
            if (($reg || !empty($x['reg_add'])) && !in_array('register', $m, true)) $m[] = 'register';
            $a['register'] = $reg;
            if ($oldM != $m || ($oldA['wacand'] ?? []) != $a['wacand'] || ($oldA['register'] ?? []) != $a['register']) {
                upd('roles', $r['id'], ['modules' => json_encode(array_values($m)), 'actions' => json_encode((object)$a)]);
                $chg[$r['name']] = ['whatsapp' => $waSee ? (!empty($x['wa_reply']) ? 'read + reply' : 'read') : 'off', 'file entry' => implode('+', $reg) ?: 'off'];
            }
        }
        if ($chg) audit('team-access', 'roles', null, null, $chg);
        flash($chg ? 'Team access saved: ' . e(implode(', ', array_keys($chg))) . '. It applies straight away.' : 'Nothing changed.');
        redirect('admin.php?t=access');
    }
    if ($t === 'chatfeat') {
        $old = setting('chat_features', '');
        $new = [];
        foreach (CHAT_FEATURES as $k => $x) foreach (['staff', 'candidate'] as $side) if (!($side === 'candidate' && in_array($k, CHAT_STAFF_ONLY, true))) $new[$k][$side] = isset($_POST['f'][$k][$side]) ? 1 : 0;
        set_setting('chat_features', json_encode($new));
        $turn = ['url' => mb_substr(trim((string)p('turn_url')), 0, 300), 'user' => mb_substr(trim((string)p('turn_user')), 0, 120)];
        $oldTurn = json_decode((string)setting('call_turn', ''), true) ?: [];
        $turn['pass'] = p('turn_pass') !== '' ? mb_substr((string)p('turn_pass'), 0, 200) : (string)($oldTurn['pass'] ?? '');
        if ($turn['url'] === '') $turn = [];
        elseif (!preg_match('~^(turns?|stun):~', $turn['url'])) { flash('The TURN address must start with turn: or turns:', 'bad'); redirect('admin.php?t=chatfeat'); }
        set_setting('call_turn', json_encode($turn));
        audit('chat-features', 'settings', null, ['chat_features' => $old], ['chat_features' => $new, 'turn' => $turn ? $turn['url'] : 'none']);
        flash('Chat features saved. They apply straight away.'); redirect('admin.php?t=chatfeat');
    }
    if ($t === 'chat') {
        if (p('revoke')) { q('UPDATE chat_access SET archived=1, updated_at=? WHERE id=?', [now(), (int)p('revoke')]); audit('chat-access-revoke', 'chat_access', (int)p('revoke')); flash('Chat access removed.'); }
        elseif ((int)p('user_id')) {
            $cand = (int)p('candidate_id') ?: null;
            $id = ins('chat_access', ['user_id' => (int)p('user_id'), 'candidate_id' => $cand, 'note' => p('note'), 'granted_by' => me()['id'], 'created_at' => now(), 'archived' => 0]);
            audit('chat-access-grant', 'chat_access', $id, null, ['user' => user_name((int)p('user_id')), 'candidate' => $cand ? ent_title('candidates', $cand) : 'ALL chats'], p('note'));
            flash('Chat access granted to ' . e(user_name((int)p('user_id'))) . '.');
        }
        redirect('admin.php?t=chat');
    }
    if ($t === 'archive') {
        $d = entdef(p('ent'));
        if ($d) { q('UPDATE ' . $d['table'] . ' SET archived=0, updated_at=? WHERE id=?', [now(), (int)p('id')]); audit('restore', $d['table'], (int)p('id')); flash($d['one'] . ' restored.'); }
        redirect('admin.php?t=archive&ent=' . urlencode(p('ent')));
    }
}

page_start('Admin Control Centre', 'admin');
page_head('Admin Control Centre', 'settings', 'Configure lists, custom fields, archive and restore, roles, settings and backups — no developer needed.');
$tabs = ['owner' => 'Owner view', 'travel' => 'Travel invoice', 'options' => 'Custom options', 'office' => 'Office network', 'privacy' => 'Team privacy', 'fields' => 'Custom fields', 'archive' => 'Archive & restore', 'access' => 'Team access', 'chat' => 'Chat access', 'chatfeat' => 'Chat features', 'sounds' => 'Notification sounds', 'roles' => 'Roles & permissions', 'settings' => 'System settings', 'backup' => 'Backup & health'];
$tabIcons = ['access' => 'users', 'ring' => 'bell', 'chatfeat' => 'phone', 'owner' => 'star', 'travel' => 'plane', 'options' => 'list', 'office' => 'wifi', 'privacy' => 'eye', 'fields' => 'edit', 'archive' => 'archive', 'chat' => 'lock', 'sounds' => 'volume', 'roles' => 'shield', 'settings' => 'settings', 'backup' => 'download'];
echo '<nav class="tabs pro">';
foreach ($tabs as $k => $l) echo '<a class="' . ($k === $t ? 'on' : '') . '" href="' . ($k === 'roles' ? 'staff.php?t=roles' : ($k === 'settings' ? 'settings.php' : '?t=' . $k)) . '">' . icon($tabIcons[$k] ?? 'grid', 16) . '<span>' . e($l) . '</span></a>';
echo '</nav>';

if ($t === 'options') {
    $lists = array_unique(array_merge(array_keys($GLOBALS['OPT_DEFAULTS']), array_column(rows('SELECT DISTINCT list FROM options'), 'list')));
    sort($lists);
    $cur = g('list', 'positions');
    options($cur);
    echo '<div class="grid g3"><div class="card"><div class="card-h"><h3>Lists</h3></div><ul class="list-plain">';
    foreach ($lists as $l) echo '<li><a href="?t=options&list=' . e($l) . '"' . ($l === $cur ? ' style="font-weight:800"' : '') . '>' . e(ucwords(str_replace('_', ' ', $l))) . '</a><span class="count">' . (int)val('SELECT COUNT(*) FROM options WHERE list=? AND active=1', [$l]) . '</span></li>';
    echo '</ul></div><div class="card span2"><div class="card-h"><h3>' . e(ucwords(str_replace('_', ' ', $cur))) . '</h3><span class="muted small">Every dropdown also offers "Other" with a required detail field.</span></div><form method="post" action="?t=options&list=' . e($cur) . '">' . csrf_field() . '<table class="table compact"><thead><tr><th>Order</th><th>Value</th><th>Active</th></tr></thead><tbody>';
    foreach (rows('SELECT * FROM options WHERE list=? ORDER BY sort, value', [$cur]) as $o) echo '<tr><td style="width:80px"><input type="number" name="sort[' . $o['id'] . ']" value="' . (int)$o['sort'] . '"></td><td><input name="val[' . $o['id'] . ']" value="' . e($o['value']) . '"></td><td><input type="checkbox" name="on[' . $o['id'] . ']" value="1"' . ($o['active'] ? ' checked' : '') . '></td></tr>';
    echo '<tr><td></td><td><input name="add" placeholder="Add a new value…"></td><td></td></tr></tbody></table><div class="form-actions"><button class="btn">Save list</button></div></form></div></div>';
}
if ($t === 'fields') {
    echo '<div class="grid g2"><div class="card"><div class="card-h"><h3>Define a custom field</h3></div><form method="post" action="?t=fields">' . csrf_field() . '<div class="grid-form"><div class="fld"><label>Record type *</label><select name="entity" required>';
    $ents = $GLOBALS['ENT'];
    uasort($ents, function ($a, $b) { return strcmp($a['label'], $b['label']); });
    foreach ($ents as $k => $d) echo '<option value="' . e($k) . '">' . e($d['label']) . '</option>';
    echo '</select></div><div class="fld"><label>Label *</label><input name="label" required></div><div class="fld"><label>Type</label><select name="type"><option>Text</option><option>Number</option><option>Date</option><option>Dropdown</option><option>Yes / No</option></select></div><div class="fld"><label>Options (for dropdown, comma separated)</label><input name="options"></div><div class="fld fld-check"><label class="check"><input type="checkbox" name="required" value="1"> Required</label></div></div><div class="form-actions"><button class="btn">Add field</button></div></form>'
        . '<p class="muted small">Custom fields are defined and stored here. Automatic rendering of custom fields inside every form is a listed future extension (spec Section 23); the "Other" option covers unclassified values today.</p></div>';
    $cf = rows('SELECT * FROM custom_fields ORDER BY entity, label');
    echo '<div class="card"><div class="card-h"><h3>Defined fields</h3></div>' . simple_table(['Record type', 'Label', 'Type', 'Required', ''], array_map(function ($f) { return [e(entdef($f['entity'])['label'] ?? $f['entity']), '<b>' . e($f['label']) . '</b>', e($f['type']), $f['required'] ? 'Yes' : 'No', '<form method="post" action="?t=fields">' . csrf_field() . '<input type="hidden" name="toggle" value="' . $f['id'] . '"><button class="btn ghost sm">' . ($f['active'] ? 'Disable' : 'Enable') . '</button></form>']; }, $cf), 'No custom fields yet.') . '</div></div>';
}
if ($t === 'archive') {
    $ek = g('ent');
    echo '<form class="toolbar filters" method="get"><input type="hidden" name="t" value="archive"><select name="ent" data-autosubmit><option value="">— Choose a record type —</option>';
    $ents = $GLOBALS['ENT'];
    uasort($ents, function ($a, $b) { return strcmp($a['label'], $b['label']); });
    foreach ($ents as $k => $d) { $n = (int)val('SELECT COUNT(*) FROM ' . $d['table'] . ' WHERE archived=1'); echo '<option value="' . e($k) . '"' . ($k === $ek ? ' selected' : '') . '>' . e($d['label']) . ($n ? ' (' . $n . ' archived)' : '') . '</option>'; }
    echo '</select></form>';
    if ($ek && ($d = entdef($ek))) {
        $list = rows('SELECT * FROM ' . $d['table'] . ' WHERE archived=1 ORDER BY updated_at DESC LIMIT 200');
        card_open(icon('archive', 17) . ' Archived ' . e(strtolower($d['label'])));
        echo simple_table(['Record', 'Archived', 'By', ''], array_map(function ($r) use ($d, $ek) { return ['<b>' . e(ent_row_title($d, $r)) . '</b>', e(dtfmt($r['updated_at'])), e(user_name($r['updated_by'])), '<form method="post" action="?t=archive">' . csrf_field() . '<input type="hidden" name="ent" value="' . e($ek) . '"><input type="hidden" name="id" value="' . $r['id'] . '"><button class="btn ghost sm">' . icon('refresh', 14) . ' Restore</button></form>']; }, $list), 'Nothing archived.');
        card_close();
    } else {
        $sum = [];
        foreach ($GLOBALS['ENT'] as $k => $d) { $n = (int)val('SELECT COUNT(*) FROM ' . $d['table'] . ' WHERE archived=1'); if ($n) $sum[] = ['<a href="?t=archive&ent=' . e($k) . '"><b>' . e($d['label']) . '</b></a>', $n]; }
        card_open(icon('archive', 17) . ' Archived records by type');
        echo simple_table(['Record type', 'Archived'], $sum, 'Nothing is archived.');
        card_close();
    }
}
if ($t === 'sounds') {
    $cfg = notif_config();
    $icons = ['bell', 'user-plus', 'folder', 'send', 'chat', 'target', 'check-circle', 'dollar', 'alert', 'activity', 'star', 'zap', 'heart', 'plane', 'briefcase', 'mail', 'clipboard', 'award'];
    echo '<div class="alert info">' . icon('volume', 15) . ' Choose which alerts ring, which are read aloud by a voice, the sound and the icon for each type. Staff can still mute their own computer with the speaker button in the top bar.</div>';
    echo '<form method="post" action="?t=sounds" class="card flush">' . csrf_field() . '<div class="table-wrap"><table class="table compact"><thead><tr><th>Alert type</th><th>On</th><th>Voice</th><th>Sound</th><th></th><th>Icon</th></tr></thead><tbody>';
    foreach ($cfg as $k => $c) {
        echo '<tr><td><span class="notif-ico">' . icon($c['icon'], 18) . '</span> <b>' . e($c['label']) . '</b></td><td><label class="switch"><input type="checkbox" name="on[' . $k . ']" value="1"' . ($c['on'] ? ' checked' : '') . '><i></i></label></td><td><label class="switch" title="Read the alert aloud"><input type="checkbox" name="voice[' . $k . ']" value="1"' . ($c['voice'] ? ' checked' : '') . '><i></i></label></td><td><select id="snd_' . $k . '" name="sound[' . $k . ']">';
        foreach (NOTIF_SOUNDS as $sv => $sl) echo '<option value="' . $sv . '"' . ($c['sound'] === $sv ? ' selected' : '') . '>' . e($sl) . '</option>';
        echo '</select></td><td><button type="button" class="btn ghost sm" data-test-sound="snd_' . $k . '">' . icon('volume', 14) . ' Test</button></td><td><select name="icon[' . $k . ']">';
        foreach ($icons as $ic) echo '<option value="' . $ic . '"' . ($c['icon'] === $ic ? ' selected' : '') . '>' . e(ucwords(str_replace('-', ' ', $ic))) . '</option>';
        echo '</select></td></tr>';
    }
    echo '</tbody></table></div>';
    $vm = json_decode((string)setting('voice_msgs', ''), true) ?: [];
    echo '<div class="voice-check"><button type="button" class="btn" data-voice-check>' . icon('volume', 15) . ' Check this device</button><span data-voice-result class="vc-res">Press to test that the recorded voice No. 1 plays on this computer or phone.</span></div>';
    echo '<div class="card-h" style="padding:16px 18px 0"><h3>' . icon('volume', 17) . ' Voice style</h3></div><p class="muted small" style="padding:0 18px">Press <b>Listen</b> to hear each voice, choose one, then press Save. Everyone hears the chosen voice. The exact voice depends on the computer or phone; the name under each style shows the voice this device will use.</p><div class="voice-grid">';
    foreach (VOICE_STYLES as $n => $vs) echo '<label class="voice-opt' . ($n ? '' : ' rec') . '"><input type="radio" name="voice_style" value="' . $n . '"' . ($n === voice_style() ? ' checked' : '') . '><span class="vo-n">' . ($n ?: '★') . '</span><span class="vo-t"><b>' . e($vs[0]) . '</b><small>' . e($vs[1]) . '</small>' . ($n ? '<small class="vo-real" data-voice-name="' . $n . '"></small>' : '<small class="vo-real">Same sound on every computer and phone</small>') . '</span><button type="button" class="btn ghost sm" data-voice-test="' . $n . '">' . icon('volume', 14) . ' Listen</button></label>';
    echo '</div><label class="check" style="padding:0 18px 6px;display:flex"><input type="checkbox" name="voice_tail" value="1"' . (setting('voice_tail', '1') === '1' ? ' checked' : '') . '> Also read the name and position after the recording (uses the computer\'s own voice, which sounds different; off = only the professional recording)</label>';
    echo '<div class="card-h" style="padding:16px 18px 0"><h3>' . icon('clock', 17) . ' Check-in, check-out and work confirmations</h3></div><div class="check-grid" style="padding:0 18px 8px">'
        . '<label class="check"><input type="checkbox" name="att_voice" value="1"' . (setting('att_voice', '1') === '1' ? ' checked' : '') . '> Speak on check-in / check-out <small class="muted">("Good morning, name. Have a great day…")</small></label>'
        . '<label class="check"><input type="checkbox" name="att_repeat" value="1"' . (setting('att_repeat', '1') === '1' ? ' checked' : '') . '> Show "Repeat voice" on the check-in card <small class="muted">(for testing — untick later)</small></label>'
        . '<label class="check"><input type="checkbox" name="action_voice" value="1"' . (setting('action_voice', '1') === '1' ? ' checked' : '') . '> Speak a confirmation after saving <small class="muted">(candidate saved, assigned to HR / deployment, file done)</small></label></div>';
    $named = []; $missing = [];
    foreach (attendance_users() as $s) { $vn = vname($s['name']); if (isset($vn['c'])) $named[] = $s['name']; else $missing[] = $s['name']; }
    echo '<p class="small" style="padding:0 18px">' . icon('user', 13) . ' <b>Staff names recorded in voice No. 1:</b> ' . ($named ? e(implode(', ', $named)) : 'none yet') . '.' . ($missing ? ' <span class="muted">Not recorded yet (read by the computer voice): ' . e(implode(', ', $missing)) . '. These names can be recorded in voice No. 1 on request.</span>' : '') . '</p>';
    echo '<div class="card-h" style="padding:16px 18px 0"><h3>' . icon('volume', 17) . ' Spoken messages</h3></div><p class="muted small" style="padding:0 18px">The words shown in the alert and read aloud. Keep the words in curly brackets — they are replaced with the real name, position or amount. Leave a box empty to use the standard text.</p>'
        . '<div class="table-wrap"><table class="table compact"><thead><tr><th>Who hears it / when</th><th>Message</th><th></th></tr></thead><tbody>';
    foreach (VOICE_MSGS as $k => $d) {
        preg_match_all('/\{\w+\}/', $d[2], $ph);
        echo '<tr><td><b>' . e($d[0]) . '</b><br><small class="muted">Words: ' . e(implode(' ', $ph[0])) . '</small></td><td style="min-width:260px"><input id="vm_' . $k . '" name="msg[' . $k . ']" maxlength="300" value="' . e($vm[$k] ?? $d[2]) . '" placeholder="' . e($d[2]) . '"></td>'
            . '<td><button type="button" class="btn ghost sm" data-say-input="vm_' . $k . '" data-clip-src="' . (is_file(ROOT . '/assets/voice/' . $k . '.mp3') ? 'assets/voice/' . $k . '.mp3' : '') . '" data-tail-tpl="' . e(VOICE_TAILS[$k] ?? '') . '">' . icon('volume', 14) . ' Listen</button></td></tr>';
    }
    echo '</tbody></table></div><div class="form-actions" style="padding:0 18px 16px"><button class="btn">' . icon('check', 15) . ' Save alert settings</button></div></form>';
}
if ($t === 'owner') {
    $supers = rows("SELECT u.* FROM users u JOIN roles r ON r.id=u.role_id WHERE r.is_super=1 AND u.username NOT LIKE '%.deleted.%' ORDER BY u.id");
    echo '<div class="alert info">' . icon('star', 15) . ' A <b>simple view</b> is for an owner or partner who is a Super Admin but does not need the technical pages. They see the dashboard, money, progress and the sections you tick — never settings, roles, the audit trail or other technical pages. You keep the full view.</div>';
    echo '<div class="grid g2"><div class="card"><div class="card-h"><h3>' . icon('users', 17) . ' Super Admins</h3></div><div class="owner-list">';
    foreach ($supers as $s) {
        $v = $s['view_mods'] ? json_decode($s['view_mods'], true) : null;
        echo '<a class="owner-row' . ((int)g('u') === (int)$s['id'] ? ' on' : '') . '" href="?t=owner&amp;u=' . (int)$s['id'] . '"><span class="avatar">' . e(strtoupper(substr($s['name'], 0, 1))) . '</span><span class="or-t"><b>' . e($s['name']) . ((int)$s['id'] === (int)me()['id'] ? ' <small class="muted">(you)</small>' : '') . '</b><small>@' . e($s['username']) . ' · ' . ($s['active'] ? 'active' : 'inactive') . '</small></span>'
            . ($v ? '<span class="badge b-info">Simple view · ' . count($v) . ' sections</span>' : '<span class="badge b-ok">Full view</span>') . '</a>';
    }
    echo '</div></div>';
    echo '<form method="post" action="?t=owner" class="card">' . csrf_field() . '<input type="hidden" name="do" value="create"><div class="card-h"><h3>' . icon('user-plus', 17) . ' Add another Super Admin</h3></div><div class="grid-form">'
        . '<div class="fld"><label>Full name *</label><input name="name" required placeholder="For example: Madam Rehana"></div><div class="fld"><label>Username *</label><input name="username" required pattern="[A-Za-z0-9._-]{3,30}" placeholder="rehana"></div>'
        . '<div class="fld"><label>Email</label><input type="email" name="email"></div><div class="fld"><label>Password *</label><input type="password" name="password" required minlength="10" autocomplete="new-password"><small class="muted">At least 10 characters. They change it at the first sign-in.</small></div>'
        . '<div class="fld wide"><label>View</label><div class="seg"><label><input type="radio" name="view" value="simple" checked> Simple view (recommended)</label><label><input type="radio" name="view" value="full"> Full view (technical)</label></div></div></div>'
        . '<div class="form-actions"><button class="btn">' . icon('user-plus', 15) . ' Create Super Admin</button></div></form></div>';
    $sel = (int)g('u') ? row("SELECT u.* FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND r.is_super=1 AND u.username NOT LIKE '%.deleted.%'", [(int)g('u')]) : null;
    if ($sel && (int)$sel['id'] !== (int)me()['id']) {
        $sid = (int)$sel['id']; $hid = '<input type="hidden" name="uid" value="' . $sid . '">';
        echo '<div class="card"><div class="card-h"><h3>' . icon('user', 17) . ' Manage account · ' . e($sel['name']) . '</h3><span class="muted small">@' . e($sel['username']) . ' · ' . ($sel['active'] ? badge('Active') : badge('Inactive')) . ($sel['last_login'] ? ' · last sign-in ' . e(ago($sel['last_login'])) : ' · never signed in') . '</span></div><div class="grid g3 acct-grid">'
            . '<form method="post" action="?t=owner" class="acct-box">' . csrf_field() . '<input type="hidden" name="do" value="password">' . $hid . '<h4>' . icon('lock', 15) . ' Change password</h4>'
            . '<div class="fld"><label>New password *</label><input type="password" name="password" required minlength="10" autocomplete="new-password"></div><div class="fld"><label>Repeat it *</label><input type="password" name="confirm" required minlength="10" autocomplete="new-password"></div>'
            . '<label class="check"><input type="checkbox" name="force" value="1"> Ask them to choose their own password at the next sign-in</label><button class="btn sm">' . icon('check', 14) . ' Save password</button></form>'
            . '<form method="post" action="?t=owner" class="acct-box" data-confirm="' . ($sel['active'] ? 'Stop ' . e($sel['name']) . ' from signing in?' : 'Let ' . e($sel['name']) . ' sign in again?') . '">' . csrf_field() . '<input type="hidden" name="do" value="active">' . $hid . '<input type="hidden" name="on" value="' . ($sel['active'] ? '0' : '1') . '"><h4>' . icon('shield', 15) . ' ' . ($sel['active'] ? 'Pause the account' : 'Account is paused') . '</h4>'
            . '<p class="muted small">' . ($sel['active'] ? 'They are signed out at once and cannot sign in until you switch it back on. Nothing is deleted.' : 'They cannot sign in. Switch it on to give the access back.') . '</p><button class="btn ' . ($sel['active'] ? 'ghost' : '') . ' sm">' . ($sel['active'] ? 'Pause account' : 'Switch on again') . '</button></form>'
            . '<form method="post" action="?t=owner" class="acct-box danger-box" data-confirm="Delete ' . e($sel['name']) . '? This cannot be undone.">' . csrf_field() . '<input type="hidden" name="do" value="delete">' . $hid . '<h4>' . icon('trash', 15) . ' Delete the account</h4>'
            . '<p class="muted small">The person can never sign in with it again. Their history stays in the records, and the username becomes free so you can create a new account.</p><div class="fld"><label>Type <b>' . e($sel['username']) . '</b> to confirm</label><input name="confirm_name" required autocomplete="off"></div><button class="btn danger sm">' . icon('trash', 14) . ' Delete account</button></form>'
            . '</div></div>';
    }
    if ($sel) {
        $v = $sel['view_mods'] ? (json_decode($sel['view_mods'], true) ?: []) : null;
        echo '<form method="post" action="?t=owner" class="card">' . csrf_field() . '<input type="hidden" name="do" value="view"><input type="hidden" name="uid" value="' . (int)$sel['id'] . '"><div class="card-h"><h3>' . icon('eye', 17) . ' What ' . e($sel['name']) . ' sees</h3>' . ($v === null ? badge('Full view') : '<span class="badge b-info">Simple view</span>') . '</div>'
            . '<div class="action-bar" style="margin-bottom:14px"><button class="btn gold sm" name="mode" value="preset">' . icon('star', 14) . ' Use the owner set (recommended)</button><button class="btn ghost sm" name="mode" value="full" data-confirm-off>' . icon('settings', 14) . ' Give the full view</button></div>'
            . '<p class="muted small">Or tick exactly what to show, then press Save. Dashboard, search, notifications and announcements are always there. Technical pages are marked.</p><div class="owner-areas">';
        $by = []; foreach ($GLOBALS['MODS'] as $k => $m) if ($m['menu'] && !in_array($k, SIMPLE_ALWAYS, true)) $by[$m['area']][$k] = $m;
        foreach (AREAS as $area) {
            if (empty($by[$area])) continue;
            echo '<div class="oa"><h4>' . e($area) . '</h4>';
            foreach ($by[$area] as $k => $m) echo '<label class="check"><input type="checkbox" name="mods[]" value="' . e($k) . '"' . (($v === null && !in_array($k, OWNER_TECH, true)) || ($v !== null && in_array($k, $v, true)) ? ' checked' : '') . '> ' . icon($m['icon'], 14) . ' ' . e($m['label']) . (in_array($k, OWNER_TECH, true) ? ' <span class="badge b-muted">technical</span>' : '') . '</label>';
            echo '</div>';
        }
        echo '</div><div class="form-actions"><button class="btn" name="mode" value="custom">' . icon('check', 15) . ' Save — show only the ticked sections</button></div></form>';
    }
}
if ($t === 'travel') {
    $b = travel_brand(); $f = function ($k, $l, $ph = '', $type = 'text') use ($b) { return '<div class="fld"><label>' . $l . '</label><input type="' . $type . '" name="' . $k . '" value="' . e($b[$k]) . '" placeholder="' . e($ph) . '"></div>'; };
    $last = (string)val("SELECT invoice_no FROM travel_bookings WHERE invoice_no IS NOT NULL AND invoice_no<>'' ORDER BY id DESC LIMIT 1");
    echo '<div class="alert info">' . icon('plane', 15) . ' Travel invoices are printed with these details (not the main company). Example of the next number: <b class="ref">' . e($b['prefix'] . str_pad((string)$b['next'], max(1, (int)$b['digits']), '0', STR_PAD_LEFT)) . '</b>' . ($last ? ' · last invoice made: <b class="ref">' . e($last) . '</b>' : '') . '</div>';
    echo '<form method="post" action="?t=travel" class="card">' . csrf_field() . '<div class="card-h"><h3>' . icon('plane', 17) . ' RH Travel &amp; Tours — invoice details</h3></div><div class="grid-form">'
        . $f('name', 'Business name *', 'RH Travel & Tours') . $f('phone', 'Phone', '+971 …') . $f('email', 'Email', 'travel@…', 'email') . $f('website', 'Website', 'www.…') . '<div class="fld wide"><label>Address</label><input name="address" value="' . e($b['address']) . '"></div>' . $f('trn', 'TRN / VAT number (optional)')
        . '</div><h4 style="margin:18px 0 8px">' . icon('file-text', 15) . ' Invoice numbers</h4><div class="grid-form">' . $f('prefix', 'Prefix', 'RHT-INV-') . '<div class="fld"><label>Digits</label><input type="number" name="digits" min="1" max="8" value="' . (int)$b['digits'] . '"></div>'
        . '<div class="fld"><label>Next invoice number</label><input type="number" name="next" min="1" value="' . (int)$b['next'] . '"><small class="muted">If paper invoices already reached 250, enter 251. A number already used is skipped automatically.</small></div></div>'
        . '<h4 style="margin:18px 0 8px">' . icon('dollar', 15) . ' Printed at the bottom</h4><div class="grid-form"><div class="fld wide"><label>Payment details (bank, IBAN…)</label><textarea name="bank" rows="3">' . e($b['bank']) . '</textarea></div><div class="fld wide"><label>Thank-you note</label><input name="note" value="' . e($b['note']) . '"></div></div>'
        . '<div class="form-actions"><button class="btn">' . icon('check', 15) . ' Save travel invoice details</button></div></form>';
}
if ($t === 'privacy') {
    $rm = setting('reception_money', '0') === '1';
    echo '<form method="post" action="?t=privacy" class="office-hero card ' . ($rm ? 'on' : 'off') . '">' . csrf_field() . '<div class="oh-ico">' . icon('eye', 30) . '</div><div class="oh-t"><small>Reception</small><h2>' . ($rm ? 'Reception can see payment amounts' : 'Payment amounts are hidden from Reception') . '</h2><p class="muted">'
        . ($rm ? 'Reception sees agreed totals, amounts paid, remaining balances and payment dates in the queues and on candidate pages.' : 'Reception sees only that HR finished the file and assigns the deployment team. No amounts, balances or payment dates.') . '</p></div>'
        . '<input type="hidden" name="reception_money" value="' . ($rm ? '0' : '1') . '"><button class="btn big ' . ($rm ? 'ghost' : '') . '">' . icon($rm ? 'lock' : 'eye', 16) . ' ' . ($rm ? 'Hide amounts from Reception' : 'Show amounts to Reception') . '</button></form>';
    $au = array_map('intval', json_decode((string)setting('amount_users', '[]'), true) ?: []);
    echo '<form method="post" action="?t=privacy" class="card">' . csrf_field() . '<input type="hidden" name="do" value="amounts"><div class="card-h"><h3>' . icon('dollar', 17) . ' Who can see amounts in Open File Data</h3><span class="muted small">' . count($au) . ' chosen</span></div>'
        . '<p class="muted small">Open File Data (the register of all files and previous data) is visible to every team. The <b>Fee, Paid and Remaining</b> columns, totals and the download with amounts are shown only to the people ticked here and to the Super Admin. Anyone can still type the amounts when entering previous data.</p><div class="amount-users">';
    foreach (rows('SELECT u.id, u.name, u.username, r.name AS role FROM users u JOIN roles r ON r.id=u.role_id WHERE u.active=1 AND r.is_super=0 ORDER BY r.name, u.name') as $s)
        echo '<label class="check au-item"><input type="checkbox" name="amount_users[]" value="' . (int)$s['id'] . '"' . (in_array((int)$s['id'], $au, true) ? ' checked' : '') . '> <span><b>' . e($s['name']) . '</b><small class="muted">' . e($s['role']) . ' · @' . e($s['username']) . '</small></span></label>';
    echo '</div><div class="form-actions"><button class="btn">' . icon('check', 15) . ' Save who can see amounts</button></div></form>';
    card_open(icon('shield', 17) . ' What each team can see');
    echo '<ul class="list-plain priv-list">'
        . '<li><b>HR</b><span>Only the candidates assigned to them or entered by them, their own files, dues and receipts, and "My progress" (interviews, files done, agreed and collected amounts). No deployment data and nothing from other HR officers.</span></li>'
        . '<li><b>Deployment</b><span>Only the candidates given to them or their team, their chats, interview locations and closed files, and "My progress" (candidates received, selected, pending amount). Nothing from other deployment officers.</span></li>'
        . '<li><b>Reception</b><span>All candidates (they register everyone) and the queues. Payment amounts follow the switch above.</span></li>'
        . '<li><b>Open File Data</b><span>Every team sees the list of all files (name, contact, HR, deployment, job status, remarks, who entered it). Amounts only for the people ticked above.</span></li>'
        . '<li><b>Super Admin</b><span>Everything.</span></li></ul>';
    card_close();
}
if ($t === 'office') {
    $nets = office_networks(); $on = office_lock_on(); $ip = client_ip(); $here = office_network_name($ip);
    echo '<div class="office-hero card ' . ($on ? 'on' : 'off') . '"><div class="oh-ico">' . icon('wifi', 30) . '</div><div class="oh-t"><small>Check-in / check-out rule</small><h2>' . ($on ? 'Office Wi-Fi only' : 'Allowed from anywhere') . '</h2><p class="muted">'
        . ($on ? 'Staff can check in and check out only when connected to one of the office networks below. Everything else in the system works from anywhere as normal.' : 'Switch this on to allow check-in and check-out only from the office Wi-Fi. Everything else keeps working from anywhere.') . '</p></div>'
        . '<form method="post" action="?t=office" data-confirm="' . ($on ? 'Allow check-in from anywhere again?' : 'Allow check-in only on the office Wi-Fi?') . '">' . csrf_field() . '<input type="hidden" name="do" value="lock"><input type="hidden" name="on" value="' . ($on ? '0' : '1') . '"><button class="btn big ' . ($on ? 'ghost' : '') . '"' . (!$nets && !$on ? ' disabled title="Add the office network first"' : '') . '>' . icon($on ? 'x' : 'lock', 16) . ' ' . ($on ? 'Switch off' : 'Switch on') . '</button></form></div>';
    $lr = office_learning(); $learned = rows("SELECT * FROM audit WHERE action='office-network-learned' ORDER BY id DESC LIMIT 10");
    echo '<div class="card learn-box ' . ($lr ? 'on' : '') . '"><div class="lb-t"><b>' . icon('zap', 16) . ' Learn office network</b><small>' . ($lr ? 'Learning until <b>' . e(substr((string)setting('office_learn_until'), 11, 5)) . '</b>. Ask every staff member who is in the office to open the system now on their computer or phone. Each network is added automatically, then learning stops by itself.' : 'Easiest fix when staff in the office still see the lock (for example the office uses two kinds of internet address, or the address keeps changing). Press it while everyone is in the office; for 15 minutes the network of each staff member who opens the system is added.') . '</small>'
        . ($learned ? '<small class="muted">Recently learned: ' . e(implode(', ', array_map(function ($l) { $v = json_decode((string)$l['new_v'], true) ?: []; return ($v['ip'] ?? '') . ' (' . explode(' ', (string)($v['from'] ?? ''))[0] . ')'; }, $learned))) . '</small>' : '') . '</div>'
        . '<form method="post" action="?t=office">' . csrf_field() . '<input type="hidden" name="do" value="learn"><input type="hidden" name="on" value="' . ($lr ? '0' : '1') . '"><button class="btn ' . ($lr ? 'ghost' : 'gold') . '">' . icon($lr ? 'x' : 'zap', 15) . ' ' . ($lr ? 'Stop learning' : 'Learn for 15 minutes') . '</button></form></div>';
    $fw = trim(explode(',', (string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['HTTP_X_REAL_IP'] ?? ''))[0]);
    if ($fw !== '' && setting('ip_header', '') === '' && $fw !== ($_SERVER['REMOTE_ADDR'] ?? '') && filter_var($fw, FILTER_VALIDATE_IP)) echo '<div class="alert warn">' . icon('alert', 15) . ' The website seems to be behind a CDN or proxy (your real address looks like <b class="ref">' . e($fw) . '</b>, the server sees <b class="ref">' . e($_SERVER['REMOTE_ADDR'] ?? '') . '</b>). Open <b>Advanced: address detection</b> at the bottom of this page and choose the option that shows <b class="ref">' . e($fw) . '</b>, then add the office network again.</div>';
    echo '<div class="grid g2"><div class="card"><div class="card-h"><h3>' . icon('monitor', 17) . ' This computer right now</h3></div><div class="kv"><div class="hl"><span>Your internet address (IP)</span><b class="ref">' . e($ip ?: 'unknown') . '</b></div><div class="' . ($here ? 'good' : '') . '"><span>Office network?</span><b>' . ($here ? 'Yes · ' . e($here) : 'No') . '</b></div></div>';
    if (!$here && $ip) echo '<form method="post" action="?t=office" class="print-row">' . csrf_field() . '<input type="hidden" name="do" value="add"><input type="hidden" name="ip" value="' . e($ip) . '"><div class="fld" style="flex:2"><label>Name for this network</label><input name="label" maxlength="60" placeholder="For example: Main office Wi-Fi" required></div><button class="btn">' . icon('plus', 15) . ' Add this network</button></form>';
    echo '<p class="muted small" style="margin-top:12px">' . icon('help', 13) . ' Easiest way: open this page on a computer or phone that is connected to the office Wi-Fi, then press <b>Add this network</b>. The office internet address is saved automatically.</p></div>';
    echo '<div class="card"><div class="card-h"><h3>' . icon('plus', 17) . ' Add an address by hand</h3></div><form method="post" action="?t=office">' . csrf_field() . '<input type="hidden" name="do" value="add"><div class="grid-form"><div class="fld"><label>Name *</label><input name="label" maxlength="60" required placeholder="Branch office"></div><div class="fld"><label>IP address or range *</label><input name="ip" required placeholder="203.0.113.7 or 203.0.113.0/24"></div></div><div class="form-actions"><button class="btn">' . icon('plus', 15) . ' Add</button></div></form>'
        . '<p class="muted small">Use the office\'s public internet address (the one shown above when you are in the office). A range such as /24 covers a block of addresses, useful if the internet company changes the last number.</p></div></div>';
    $rows = [];
    foreach ($nets as $n) $rows[] = ['<b>' . e($n['label']) . '</b>' . (ip_match($ip, $n['ip']) ? ' ' . badge('You are here') : ''), '<span class="ref">' . e($n['ip']) . '</span>', '<small class="muted">' . e(($n['by'] ?? '') . ' · ' . dtfmt($n['at'] ?? '')) . '</small>',
        '<form method="post" action="?t=office" data-confirm="Remove ' . e($n['label']) . '? Staff on that network will no longer be able to check in (when the rule is on).">' . csrf_field() . '<input type="hidden" name="do" value="remove"><input type="hidden" name="ip" value="' . e($n['ip']) . '"><button class="btn ghost sm danger">' . icon('trash', 13) . ' Remove</button></form>'];
    card_open(icon('wifi', 17) . ' Office networks <span class="count">' . count($nets) . '</span>', '<span class="muted small">Change them any time, for example after moving office or changing the internet company.</span>');
    echo simple_table(['Name', 'Address / range', 'Added', ''], $rows, 'No office network yet. Add one above.');
    card_close();
    $today = rows('SELECT a.*, u.name FROM staff_attendance a JOIN users u ON u.id=a.user_id WHERE a.day=? ORDER BY a.check_in', [today()]);
    $net = function ($ip) { if (!$ip) return '<span class="muted">—</span>'; $n = office_network_name($ip); return ($n ? badge('Office') . ' ' . e($n) : badge('Outside')) . '<br><small class="ref">' . e($ip) . '</small>'; };
    card_open(icon('clock', 17) . ' Today\'s check-ins and networks · ' . e(dfmt(today())), '<a class="btn ghost sm" href="reception.php?t=attendance">Attendance box</a>');
    echo simple_table(['Staff', 'Check-in', 'Network (in)', 'Check-out', 'Network (out)'], array_map(function ($a) use ($net) { return ['<b>' . e($a['name']) . '</b>', e(substr($a['check_in'], 11, 5)), $net($a['in_ip']), e($a['check_out'] ? substr($a['check_out'], 11, 5) : '—'), $net($a['out_ip'])]; }, $today), 'Nobody has checked in today yet.');
    card_close();
    $any = office_anywhere_users();
    echo '<div class="grid g2"><div class="card"><div class="card-h"><h3>' . icon('users', 17) . ' Staff who may check in from anywhere</h3></div><p class="muted small">For field staff, drivers or people working outside. Everyone else follows the office Wi-Fi rule.</p><form method="post" action="?t=office">' . csrf_field() . '<input type="hidden" name="do" value="anywhere"><div class="check-grid">';
    foreach (attendance_users() as $s) echo '<label class="check"><input type="checkbox" name="uid[]" value="' . $s['id'] . '"' . (in_array((int)$s['id'], $any, true) ? ' checked' : '') . '> ' . e($s['name']) . '</label>';
    echo '</div><div class="form-actions"><button class="btn">' . icon('check', 15) . ' Save</button></div></form></div>';
    // staff who saw the lock or tried to check in from a network that is not in the list — one click allows that network
    $seen = [];
    foreach (rows("SELECT * FROM audit WHERE action IN ('attendance-blocked','attendance-locked') AND at>=? ORDER BY id DESC LIMIT 300", [date('Y-m-d H:i:s', time() - 14 * 86400)]) as $b) {
        $v = json_decode((string)$b['new_v'], true) ?: []; $addr = (string)($v['ip'] ?? $b['ip']); if ($addr === '' || office_network_name($addr)) continue;
        $net = ip_office_rule($addr);
        if (!isset($seen[$net])) $seen[$net] = ['addr' => $addr, 'net' => $net, 'last' => $b['at'], 'who' => []];
        $seen[$net]['who'][preg_replace('/\s*\(.*$/', '', $b['actor'])] = 1;
    }
    echo '<div class="card"><div class="card-h"><h3>' . icon('shield', 17) . ' Could not check in (last 14 days)</h3></div><p class="muted small">Staff who saw the lock or tried from a network that is not in your list. If it is your office, press <b>Allow this network</b>.</p>'
        . simple_table(['Last seen', 'Staff', 'Address', ''], array_map(function ($x) { return [e(dtfmt($x['last'])), e(implode(', ', array_keys($x['who']))), '<span class="ref">' . e($x['addr']) . '</span>' . ($x['net'] !== $x['addr'] ? '<br><small class="muted">network ' . e($x['net']) . '</small>' : ''),
            '<form method="post" action="?t=office" data-confirm="Allow check-in from this network (' . e($x['net']) . ')? Only do this if it is the office Wi-Fi.">' . csrf_field() . '<input type="hidden" name="do" value="add"><input type="hidden" name="ip" value="' . e($x['net']) . '"><input type="hidden" name="label" value="Office (allowed from attempt)"><button class="btn sm">' . icon('check', 13) . ' Allow this network</button></form>'
            . (strpos($x['addr'], ':') === false && preg_match('/^(\d+\.\d+\.\d+)\.\d+$/', $x['addr'], $m3) ? '<form method="post" action="?t=office" style="margin-top:6px" data-confirm="Allow the whole range ' . e($m3[1]) . '.0/24? Use this when the internet company keeps changing the last number of the office address.">' . csrf_field() . '<input type="hidden" name="do" value="add"><input type="hidden" name="ip" value="' . e($m3[1]) . '.0/24"><input type="hidden" name="label" value="Office range"><button class="btn ghost sm">Allow range ' . e($m3[1]) . '.0/24</button></form>' : '')]; }, array_values($seen)), 'Nobody was blocked.') . '</div></div>';
    $hdr = setting('ip_header', '');
    echo '<details class="card"><summary><b>' . icon('settings', 15) . ' Advanced: address detection</b> <span class="muted small">(only if the address above looks wrong)</span></summary><p class="muted small">Normally leave this on "Standard". If the website uses a protection/CDN service (for example Cloudflare), every visitor seems to come from the same address; then choose the header below that shows <i>your</i> real address.</p><form method="post" action="?t=office">' . csrf_field() . '<input type="hidden" name="do" value="header"><div class="check-grid">';
    foreach (['' => ['Standard (recommended)', $_SERVER['REMOTE_ADDR'] ?? ''], 'HTTP_CF_CONNECTING_IP' => ['Cloudflare', $_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''], 'HTTP_X_FORWARDED_FOR' => ['X-Forwarded-For', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''], 'HTTP_X_REAL_IP' => ['X-Real-IP', $_SERVER['HTTP_X_REAL_IP'] ?? '']] as $k => $v)
        echo '<label class="check"><input type="radio" name="ip_header" value="' . $k . '"' . ($hdr === $k ? ' checked' : '') . '> ' . e($v[0]) . ' — <span class="ref">' . e($v[1] ?: 'not sent') . '</span></label>';
    echo '</div><div class="form-actions"><button class="btn ghost">Save</button></div></form></details>';
}
if ($t === 'access') {
    $roles = rows('SELECT * FROM roles WHERE is_super=0 ORDER BY name');
    $shared = rows('SELECT name, phone FROM wa_numbers WHERE archived=0 AND active=1 AND shared=1');
    echo '<form method="post" action="?t=access">' . csrf_field() . '<div class="card"><div class="card-h"><h3>' . icon('users', 17) . ' Team access</h3><span class="muted small">Switch on or off for each team. Super Admins always have everything.</span></div>'
        . '<div class="table-wrap"><table class="table acc-table"><thead><tr><th>Team (role)</th><th class="c">' . icon('whatsapp', 14) . ' See candidate WhatsApp chats</th><th class="c">' . icon('send', 14) . ' Reply on WhatsApp</th><th class="c">' . icon('archive', 14) . ' Open File Data — enter files</th><th class="c">' . icon('edit', 14) . ' Open File Data — edit files</th></tr></thead><tbody>';
    foreach ($roles as $r) {
        $m = json_decode($r['modules'], true) ?: []; $a = json_decode($r['actions'], true) ?: [];
        $n = (int)val('SELECT COUNT(*) FROM users WHERE role_id=? AND active=1', [$r['id']]);
        $sw = function ($k, $on) use ($r) { return '<td class="c"><label class="switch"><input type="checkbox" name="acc[' . (int)$r['id'] . '][' . $k . ']" value="1"' . ($on ? ' checked' : '') . '><i></i></label></td>'; };
        echo '<tr><td><b>' . e($r['name']) . '</b><br><small class="muted">' . $n . ' staff</small></td>'
            . $sw('wa_see', in_array('wacand', $m, true)) . $sw('wa_reply', in_array('wacand', $m, true) && in_array('add', $a['wacand'] ?? [], true))
            . $sw('reg_add', in_array('add', $a['register'] ?? [], true)) . $sw('reg_edit', in_array('edit', $a['register'] ?? [], true)) . '</tr>';
    }
    echo '</tbody></table></div><div class="form-actions"><button class="btn">' . icon('check', 16) . ' Save team access</button></div></div></form>';
    echo '<div class="grid g2"><div class="card"><div class="card-h"><h3>' . icon('whatsapp', 17) . ' How candidate WhatsApp chats work</h3></div><ol class="acc-steps">'
        . '<li>The deployment team talks to candidates from <b>one company WhatsApp number</b> (for example "Deployment"), not from personal numbers.</li>'
        . '<li>The Super Admin connects that number once in <a href="wainbox.php?v=setup">WhatsApp Inbox → Connect numbers</a> and ticks <b>Candidate chats</b>.</li>'
        . '<li>Every message — received, typed in the system, or typed on the phone\'s WhatsApp Business app — appears in <b>WhatsApp Chats</b> for the teams switched on above, and on the candidate\'s chat page.</li>'
        . '<li>Teams with <b>Reply</b> can answer from the system; the others can only read. Every reply is saved with the staff name.</li></ol>'
        . '<p class="small muted">' . ($shared ? 'Shared now: ' . e(implode(', ', array_map(function ($x) { return $x['name'] . ($x['phone'] ? ' (' . $x['phone'] . ')' : ''); }, $shared))) . '.' : '<b>No number is marked "Candidate chats" yet.</b>') . '</p></div>'
        . '<div class="card"><div class="card-h"><h3>' . icon('archive', 17) . ' Open File Data entry</h3></div><p>Teams with <b>enter files</b> see the <b>Previous data entry</b> and <b>Import Excel sheet</b> buttons in <a href="register.php">Open File Data</a> and use the same format as Reception. <b>Edit files</b> lets them correct those entries. Amounts stay hidden unless the person is ticked in <a href="admin.php?t=privacy">Team privacy</a>.</p><p class="small muted">Finer settings for every module are in <a href="staff.php?t=roles">Roles &amp; permissions</a>.</p></div></div>';
}
if ($t === 'chatfeat') {
    $F = chat_features(); $turn = json_decode((string)setting('call_turn', ''), true) ?: [];
    echo '<form method="post" action="?t=chatfeat">' . csrf_field() . '<div class="card"><div class="card-h"><h3>' . icon('phone', 17) . ' Candidate chat features</h3><span class="muted small">Switch each feature on or off for the deployment team and for candidates</span></div>'
        . '<div class="feat-grid"><div class="fg-h"><span>Feature</span><span>Deployment team</span><span>Candidate</span></div>';
    foreach (CHAT_FEATURES as $k => $x) {
        echo '<div class="fg-r"><span class="fg-n"><i>' . icon($x[1], 18) . '</i><span><b>' . e($x[0]) . '</b><small>' . e($x[2]) . '</small></span></span>';
        foreach (['staff', 'candidate'] as $side) {
            if ($side === 'candidate' && in_array($k, CHAT_STAFF_ONLY, true)) { echo '<span class="muted small">—</span>'; continue; }
            echo '<label class="switch" title="' . e($x[0] . ' · ' . ($side === 'staff' ? 'Deployment team' : 'Candidate')) . '"><input type="checkbox" name="f[' . $k . '][' . $side . ']" value="1"' . (!empty($F[$k][$side]) ? ' checked' : '') . '><i></i></label>';
        }
        echo '</div>';
    }
    echo '</div><p class="muted small">A call type works only when it is on for <b>both</b> sides. When a call is switched off for the candidate, the candidate cannot call and cannot be called.</p></div>'
        . '<div class="card"><div class="card-h"><h3>' . icon('wifi', 17) . ' Call connection (optional)</h3></div><p class="muted small">Calls connect directly between the two devices. On most mobile data and home Wi-Fi this works without anything extra. Some office or hotel networks block it; for those you can add a TURN relay server (from any TURN provider). Leave empty if calls work.</p>'
        . '<div class="grid-form"><div class="fld"><label>TURN address</label><input name="turn_url" value="' . e($turn['url'] ?? '') . '" placeholder="turn:turn.example.com:3478"></div><div class="fld"><label>Username</label><input name="turn_user" value="' . e($turn['user'] ?? '') . '" autocomplete="off"></div>'
        . '<div class="fld"><label>Password</label><input type="password" name="turn_pass" placeholder="' . (!empty($turn['pass']) ? 'Saved — type to change' : '') . '" autocomplete="new-password"></div></div></div>'
        . '<div class="form-actions"><button class="btn big">' . icon('check', 16) . ' Save chat features</button></div></form>';
    $calls = rows('SELECT * FROM chat_calls ORDER BY id DESC LIMIT 15');
    card_open(icon('clock', 17) . ' Recent chat calls');
    echo simple_table(['When', 'Candidate', 'Staff', 'Type', 'Started by', 'Result', 'Length'], array_map(function ($c) { return [e(dtfmt($c['created_at'])), e(ent_title('candidates', $c['candidate_id'])), e(user_name($c['staff_id']) ?: '—'), e($c['kind'] === 'video' ? 'Video' : 'Voice'), e($c['started_by']), badge($c['status']), $c['duration'] ? sprintf('%d:%02d', intdiv((int)$c['duration'], 60), $c['duration'] % 60) : '—']; }, $calls), 'No calls yet.');
    card_close();
}
if ($t === 'chat') {
    echo '<div class="alert info">' . icon('lock', 15) . ' Candidate chats are private. Only the assigned deployment officer and team can read them. You (Super Admin) can read any chat, and every view by someone other than the deployment team is written to the audit log. Give another staff member access below.</div><div class="grid g2">';
    echo '<div class="card"><div class="card-h"><h3>' . icon('plus', 17) . ' Give access</h3></div><form method="post" action="?t=chat">' . csrf_field() . '<div class="fld" style="margin-bottom:12px"><label>Staff member *</label><select name="user_id" required><option value="">— Select —</option>';
    foreach (staff_list() as $s) echo '<option value="' . $s['id'] . '">' . e($s['name']) . '</option>';
    echo '</select></div><div class="fld" style="margin-bottom:12px"><label>Which chat?</label><select name="candidate_id"><option value="">ALL candidate chats</option>';
    foreach (rows('SELECT id, ref_no, full_name FROM candidates WHERE archived=0 ORDER BY id DESC LIMIT 300') as $c) echo '<option value="' . $c['id'] . '">' . e($c['ref_no'] . ' · ' . $c['full_name']) . '</option>';
    echo '</select></div><div class="fld" style="margin-bottom:12px"><label>Reason</label><input name="note" placeholder="For example: supervising complaint"></div><button class="btn">Grant access</button></form></div>';
    $gr = rows('SELECT * FROM chat_access WHERE archived=0 ORDER BY id DESC');
    echo '<div class="card"><div class="card-h"><h3>' . icon('shield', 17) . ' Who has access <span class="count">' . count($gr) . '</span></h3></div>' . simple_table(['Staff member', 'Chat', 'Reason', 'Granted', ''], array_map(function ($g) { return ['<b>' . e(user_name($g['user_id'])) . '</b>', $g['candidate_id'] ? e(ent_title('candidates', $g['candidate_id'])) : '<span class="badge b-warn">ALL chats</span>', e($g['note']), e(dfmt($g['created_at'])) . '<br><small class="muted">by ' . e(user_name($g['granted_by'])) . '</small>', '<form method="post" action="?t=chat" data-confirm="Remove this access?">' . csrf_field() . '<input type="hidden" name="revoke" value="' . $g['id'] . '"><button class="btn ghost sm danger">Remove</button></form>']; }, $gr), 'Nobody has been given access. Only the deployment teams can read their chats.') . '</div></div>';
    $views = rows("SELECT * FROM audit WHERE action IN ('chat-view','chat-file-view','chat-denied') ORDER BY id DESC LIMIT 25");
    card_open(icon('eye', 17) . ' Recent chat views by people outside the deployment team');
    echo simple_table(['When', 'Who', 'What', 'Candidate'], array_map(function ($a) { return [e(dtfmt($a['at'])), e($a['actor']), badge($a['action'] === 'chat-denied' ? 'Denied' : 'Viewed'), e(ent_title('candidates', $a['rec_id']))]; }, $views), 'No such views yet.');
    card_close();
}
if ($t === 'backup') {
    $size = is_file(ROOT . '/data/rh.sqlite') ? filesize(ROOT . '/data/rh.sqlite') : 0;
    $up = 0;
    if (is_dir(ROOT . '/uploads')) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT . '/uploads', FilesystemIterator::SKIP_DOTS)) as $f) $up += $f->getSize();
    echo '<div class="grid g2"><div class="card"><div class="card-h"><h3>' . icon('download', 17) . ' Backup</h3></div><p>A complete backup is <b>data/rh.sqlite</b> plus the <b>uploads/</b> folder. Nothing else holds business data.</p><div class="kv"><div><span>Database</span><b>' . round($size / 1024) . ' KB</b></div><div><span>Uploads</span><b>' . round($up / 1024) . ' KB</b></div></div><p style="margin-top:14px"><a class="btn" href="admin.php?a=backup">' . icon('download', 15) . ' Download database backup</a></p><p class="muted small">Download the uploads folder from the hosting File Manager. Backups are the owner\'s responsibility. Deleting rh.sqlite destroys all data and recreates a fresh demo database.</p></div>';
    $checks = ['PHP version ' . PHP_VERSION => version_compare(PHP_VERSION, '7.4', '>='), 'pdo_sqlite enabled' => extension_loaded('pdo_sqlite'), 'data/ writable' => is_writable(ROOT . '/data'), 'uploads/ writable' => is_writable(ROOT . '/uploads') || is_writable(ROOT), 'data/.htaccess present' => is_file(ROOT . '/data/.htaccess'), 'uploads/.htaccess present' => is_file(ROOT . '/uploads/.htaccess'), 'fileinfo extension' => extension_loaded('fileinfo')];
    echo '<div class="card"><div class="card-h"><h3>' . icon('activity', 17) . ' System health</h3></div><ul class="list-plain">';
    foreach ($checks as $l => $ok) echo '<li><span>' . e($l) . '</span>' . badge($ok ? 'OK' : 'Missing') . '</li>';
    echo '<li><span>Tables</span><b>' . db_table_count() . '</b></li><li><span>Seeded</span><b>' . e(dtfmt(setting('seeded'))) . '</b></li></ul></div></div>';
}
page_end();

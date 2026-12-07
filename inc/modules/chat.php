<?php
// Private chat between the Deployment team and a candidate.
// Only the assigned Deployment officer and team can read it. Anyone else needs the Super Admin's permission
// (Admin Control Centre > Chat access). Every view by a non-participant is written to the audit log.

ent('chat_messages', ['label' => 'Chat Messages', 'one' => 'Chat message', 'title' => 'body', 'icon' => 'chat', 'related' => false,
    'fields' => ['candidate_id' => ['Candidate', 'ref:candidates', 'req', 'norel' => true], 'sender_type' => ['Sender', 'enum:Candidate|Staff', 'req'], 'sender_id' => ['Sender id', 'int'],
        'body' => ['Message', 'textarea'], 'file' => ['Attachment', 'file', 'dir' => 'chat'], 'read_at' => ['Read at', 'datetime']]]);
ent('chat_access', ['label' => 'Chat Access', 'one' => 'Chat access', 'title' => 'user_id', 'icon' => 'lock', 'related' => false,
    'fields' => ['user_id' => ['Staff member', 'user', 'req'], 'candidate_id' => ['Candidate (blank = all chats)', 'ref:candidates', 'norel' => true], 'note' => ['Reason', 'text'], 'granted_by' => ['Granted by', 'user']]]);

ent('chat_calls', ['label' => 'Chat Calls', 'one' => 'Call', 'title' => 'kind', 'icon' => 'phone', 'related' => false,
    'fields' => ['candidate_id' => ['Candidate', 'ref:candidates', 'req', 'norel' => true], 'staff_id' => ['Staff', 'user'], 'started_by' => ['Started by', 'enum:Staff|Candidate'], 'kind' => ['Type', 'enum:audio|video'],
        'status' => ['Status', 'enum:Ringing|Active|Ended|Missed|Declined|Cancelled'], 'answered_at' => ['Answered', 'datetime'], 'ended_at' => ['Ended', 'datetime'], 'duration' => ['Seconds', 'int']]]);
ent('call_signals', ['label' => 'Call Signals', 'one' => 'Signal', 'title' => 'kind', 'icon' => 'phone', 'related' => false,
    'fields' => ['call_id' => ['Call', 'int', 'req'], 'to_side' => ['To', 'enum:Staff|Candidate'], 'kind' => ['Kind', 'text'], 'payload' => ['Payload', 'textarea']]]);

/** Features of the candidate chat the Super Admin can switch on or off (Admin → Chat features), per side. */
const CHAT_FEATURES = [
    'call_audio' => ['Voice calls', 'phone', 'Call inside the chat over the internet (no phone credit).'],
    'call_video' => ['Video calls', 'video', 'Face-to-face video call inside the chat.'],
    'voice' => ['Voice messages', 'mic', 'Record and send a short voice note.'],
    'camera' => ['Photos / camera', 'camera', 'Take or send a photo.'],
    'attach' => ['Documents', 'paperclip', 'Send PDF and Word files.'],
    'location' => ['Send location', 'map-pin', 'Share the current location as a map link.'],
    'whatsapp' => ['WhatsApp button', 'whatsapp', 'Open WhatsApp with the candidate (staff only).'],
    'phone' => ['Phone call button', 'phone', 'Call the candidate\'s mobile number (staff only).'],
];
const CHAT_STAFF_ONLY = ['whatsapp', 'phone'];
function chat_features()
{
    static $f = null;
    if ($f !== null) return $f;
    $saved = json_decode((string)setting('chat_features', ''), true) ?: [];
    $f = [];
    foreach (CHAT_FEATURES as $k => $x) foreach (['staff', 'candidate'] as $side) $f[$k][$side] = isset($saved[$k][$side]) ? (bool)$saved[$k][$side] : !($side === 'candidate' && in_array($k, CHAT_STAFF_ONLY, true));
    return $f;
}
/** Is a chat feature on for one side? A call type needs both sides on. */
function chat_feature($k, $side)
{
    $f = chat_features();
    if (in_array($k, CHAT_STAFF_ONLY, true)) return $side === 'staff' && !empty($f[$k]['staff']);
    if (strpos($k, 'call_') === 0) return !empty($f[$k]['staff']) && !empty($f[$k]['candidate']) && !empty($f[$k][$side]);
    return !empty($f[$k][$side]);
}
/** Refuse an upload of a kind that is switched off for this side. Returns an error or null. */
function chat_upload_blocked($side)
{
    $n = (string)($_FILES['file']['name'] ?? '');
    if ($n === '' || ($_FILES['file']['error'] ?? 4) === 4) return null;
    if (preg_match('/\.(webm|ogg|m4a|mp3)$/i', $n)) return chat_feature('voice', $side) ? null : 'Voice messages are switched off.';
    if (preg_match('/\.(jpe?g|png)$/i', $n)) return chat_feature('camera', $side) || chat_feature('attach', $side) ? null : 'Sending photos is switched off.';
    return chat_feature('attach', $side) ? null : 'Sending documents is switched off.';
}
/** STUN / TURN servers for calls (Admin → Chat features). */
function call_ice_servers()
{
    $l = [['urls' => ['stun:stun.l.google.com:19302', 'stun:stun1.l.google.com:19302']]];
    $t = json_decode((string)setting('call_turn', ''), true) ?: [];
    if (!empty($t['url'])) $l[] = ['urls' => array_values(array_filter(array_map('trim', explode(',', $t['url'])))), 'username' => (string)($t['user'] ?? ''), 'credential' => (string)($t['pass'] ?? '')];
    return $l;
}
/** Close a call and write one line in the chat ("Voice call · 2:31", "Missed video call"). */
function call_finish($call, $status)
{
    if (!in_array($call['status'], ['Ringing', 'Active'], true)) return;
    $dur = $call['answered_at'] && $status === 'Ended' ? max(0, time() - strtotime($call['answered_at'])) : 0;
    if ($status === 'Ended' && !$call['answered_at']) $status = 'Missed';
    $n = q("UPDATE chat_calls SET status=?, ended_at=?, duration=?, updated_at=? WHERE id=? AND status IN ('Ringing','Active')", [$status, now(), $dur, now(), $call['id']])->rowCount();
    if (!$n) return;
    $who = $call['started_by'] === 'Staff' ? (int)$call['staff_id'] : (int)$call['candidate_id'];
    chat_add($call['candidate_id'], $call['started_by'], $who, '[[call:' . $call['kind'] . ':' . strtolower($status) . ':' . $dur . ']]');
    audit('call-' . strtolower($status), 'candidates', $call['candidate_id'], null, ['kind' => $call['kind'], 'by' => $call['started_by'], 'seconds' => $dur]);
    if (in_array($status, ['Missed', 'Cancelled'], true) && $call['started_by'] === 'Candidate')
        foreach (chat_participants($call['candidate_id']) as $pid) notify($pid, 'Missed ' . ($call['kind'] === 'video' ? 'video' : 'voice') . ' call from ' . ent_title('candidates', $call['candidate_id']), 'chat.php?c=' . $call['candidate_id'], 'chat');
}
/** Calls left ringing too long become missed; calls whose screens went quiet are ended. */
function call_sweep($cid = null)
{
    $w = $cid ? ' AND candidate_id=' . (int)$cid : '';
    foreach (rows("SELECT * FROM chat_calls WHERE status='Ringing' AND created_at<?" . $w, [date('Y-m-d H:i:s', time() - 45)]) as $c) call_finish($c, 'Missed');
    foreach (rows("SELECT * FROM chat_calls WHERE status='Active' AND updated_at<?" . $w, [date('Y-m-d H:i:s', time() - 40)]) as $c) call_finish($c, 'Ended');
}
function call_pill($kind, $status, $dur, $mine)
{
    $k = $kind === 'video' ? 'video' : 'voice';
    $txt = ['ended' => ucfirst($k) . ' call', 'missed' => 'Missed ' . $k . ' call', 'declined' => ucfirst($k) . ' call declined', 'cancelled' => 'Missed ' . $k . ' call'][$status] ?? ucfirst($k) . ' call';
    $bad = $status !== 'ended';
    return '<div class="call-pill' . ($bad ? ' missed' : '') . '"><span class="cp-ico">' . icon($kind === 'video' ? 'video' : 'phone', 16) . '</span><span><b>' . e($txt) . '</b>' . ($status === 'ended' && $dur ? '<small>' . sprintf('%d:%02d', intdiv($dur, 60), $dur % 60) . '</small>' : '<small>' . ($mine ? 'No answer' : 'Tap the call button to call back') . '</small>') . '</span></div>';
}
/** Short text of a message for lists and alerts ("Missed voice call" instead of the call code). */
function chat_preview($body)
{
    if (preg_match('/^\[\[call:(audio|video):(\w+):(\d+)\]\]$/', (string)$body, $m)) {
        $k = $m[1] === 'video' ? 'video' : 'voice';
        return $m[2] === 'ended' ? '📞 ' . ucfirst($k) . ' call · ' . sprintf('%d:%02d', intdiv((int)$m[3], 60), $m[3] % 60) : '📞 ' . ($m[2] === 'declined' ? ucfirst($k) . ' call declined' : 'Missed ' . $k . ' call');
    }
    return (string)$body;
}
/** Call buttons for the chat header. */
function call_buttons($cid, $side)
{
    $h = '';
    if (chat_feature('call_audio', $side)) $h .= '<button type="button" class="btn ghost sm call-btn" data-call="audio" data-cid="' . (int)$cid . '" title="Voice call">' . icon('phone', 16) . ' <span>Call</span></button>';
    if (chat_feature('call_video', $side)) $h .= '<button type="button" class="btn ghost sm call-btn" data-call="video" data-cid="' . (int)$cid . '" title="Video call">' . icon('video', 16) . ' <span>Video</span></button>';
    return $h;
}

mod('chat', ['label' => 'Candidate Chat', 'icon' => 'chat', 'area' => 'Inside Hiring', 'page' => 'chat.php', 'order' => 3, 'desc' => 'Private chat between the Deployment team and candidates.']);

/** Staff who are part of the chat: the deployment officer and the team (leader and members). */
function chat_participants($cid)
{
    $c = row('SELECT deploy_officer, team_id FROM candidates WHERE id=?', [$cid]);
    $ids = [];
    if ($c && $c['deploy_officer']) $ids[] = (int)$c['deploy_officer'];
    if ($c && $c['team_id']) {
        $t = row('SELECT leader, members FROM deployment_teams WHERE id=?', [$c['team_id']]);
        if ($t) { $ids[] = (int)$t['leader']; foreach (explode(',', (string)$t['members']) as $m) if ((int)$m) $ids[] = (int)$m; }
    }
    return array_values(array_unique(array_filter($ids)));
}
/**
 * SQL condition (on candidates c) for the chats the current user may open.
 * $participantsOnly = only chats where the user is part of the deployment team (used for unread counters).
 */
function chat_scope($participantsOnly = false)
{
    $u = me();
    if (!$participantsOnly) {
        if (is_super()) return ['1=1', []];
        if (val('SELECT id FROM chat_access WHERE user_id=? AND archived=0 AND candidate_id IS NULL', [$u['id']])) return ['1=1', []];
    }
    $teams = array_column(rows("SELECT id FROM deployment_teams WHERE archived=0 AND (leader=? OR (','||COALESCE(members,'')||',') LIKE ?)", [$u['id'], '%,' . $u['id'] . ',%']), 'id');
    $w = ['c.deploy_officer=?'];
    $p = [$u['id']];
    if ($teams) $w[] = 'c.team_id IN (' . implode(',', array_map('intval', $teams)) . ')';
    if (!$participantsOnly) {
        $ids = array_column(rows('SELECT candidate_id FROM chat_access WHERE user_id=? AND archived=0 AND candidate_id IS NOT NULL', [$u['id']]), 'candidate_id');
        if ($ids) $w[] = 'c.id IN (' . implode(',', array_map('intval', $ids)) . ')';
    }
    return ['(' . implode(' OR ', $w) . ')', $p];
}
function chat_can($cid)
{
    if (!me()) return false;
    list($w, $p) = chat_scope();
    return (bool)val("SELECT c.id FROM candidates c WHERE c.id=? AND $w", array_merge([(int)$cid], $p));
}
function chat_is_participant($cid) { return me() && in_array((int)me()['id'], chat_participants($cid), true); }
/** Should this staff screen listen for incoming chat calls? (members of a deployment team with a chat, calls switched on) */
function call_listen_staff()
{
    static $v = null;
    if ($v !== null) return $v;
    if (!me() || !(chat_feature('call_audio', 'staff') || chat_feature('call_video', 'staff'))) return $v = false;
    list($w, $p) = chat_scope(true);
    return $v = (bool)val("SELECT c.id FROM candidates c WHERE c.archived=0 AND $w LIMIT 1", $p);
}
function chat_menu_visible()
{
    static $v = null;
    if ($v === null) { list($w, $p) = chat_scope(); $v = (bool)val("SELECT c.id FROM candidates c WHERE c.archived=0 AND $w LIMIT 1", $p); }
    return $v;
}
/** Unread candidate messages in the chats of the current user's own deployment team. */
function chat_unread_total()
{
    if (!me()) return 0;
    list($w, $p) = chat_scope(true);
    return (int)val("SELECT COUNT(*) FROM chat_messages m JOIN candidates c ON c.id=m.candidate_id WHERE m.sender_type='Candidate' AND m.read_at IS NULL AND m.archived=0 AND $w", $p);
}
function chat_add($cid, $type, $senderId, $body, $file = null)
{
    $id = ins('chat_messages', ['candidate_id' => $cid, 'sender_type' => $type, 'sender_id' => $senderId, 'body' => $body, 'file' => $file, 'created_at' => now(), 'archived' => 0]);
    return $id;
}
function chat_mark_read_staff($cid) { if (chat_is_participant($cid)) q("UPDATE chat_messages SET read_at=? WHERE candidate_id=? AND sender_type='Candidate' AND read_at IS NULL", [now(), $cid]); }

/** Escape a chat message and make web links clickable. */
function chat_linkify($text)
{
    return preg_replace('~(https?://[^\s<]+[^\s<.,;:!?)\]])~i', '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>', nl2br(e((string)$text)));
}
/** HTML of the conversation. $viewer: 'staff' or 'candidate'. */
function chat_messages_html($cid, $viewer)
{
    $ms = rows('SELECT * FROM chat_messages WHERE candidate_id=? AND archived=0 ORDER BY id', [$cid]);
    if (!$ms) return $viewer === 'staff' ? '<div class="chat-start">' . icon('chat', 30) . '<b>Start the conversation with ' . e(ent_title('candidates', $cid)) . '</b><span>Say hello and explain the next step. Interview locations you send also appear here.</span></div>'
        : '<div class="chat-start">' . icon('chat', 30) . '<b>Your deployment team will write to you here</b><span>You can also send a message, a photo or your location.</span></div>';
    $meId = $viewer === 'staff' ? (int)me()['id'] : 0;
    $h = '';
    foreach ($ms as $m) {
        $mine = $viewer === 'candidate' ? $m['sender_type'] === 'Candidate' : ($m['sender_type'] === 'Staff' && (int)$m['sender_id'] === $meId);
        if ($m['sender_type'] === 'Candidate') $name = $viewer === 'candidate' ? 'You' : ent_title('candidates', $cid);
        else $name = ($viewer === 'staff' && $mine ? 'You' : user_name($m['sender_id'])) . ' · Deployment team';
        $seen = $mine ? ($m['read_at'] ? ' · Seen' : ' · Sent') : '';
        $img = $m['file'] && preg_match('/\.(jpe?g|png)$/i', $m['file']);
        $aud = $m['file'] && preg_match('/\.(webm|ogg|m4a|mp3)$/i', $m['file']);
        $att = $m['file'] ? ($aud ? '<div class="msg-voice">' . icon('mic', 16) . '<audio controls preload="metadata" src="file.php?f=' . e(rawurlencode($m['file'])) . '"></audio></div>' : ($img ? '<a class="msg-img" href="file.php?f=' . e(rawurlencode($m['file'])) . '" target="_blank" rel="noopener"><img src="file.php?f=' . e(rawurlencode($m['file'])) . '" alt="Photo" loading="lazy"></a>' : '<div>' . file_link($m['file'], 'Attachment') . '</div>')) : '';
        if (preg_match('/^\[\[call:(audio|video):(\w+):(\d+)\]\]$/', (string)$m['body'], $cm)) { $h .= '<div class="msg msg-call' . ($mine ? ' me' : '') . '">' . call_pill($cm[1], $cm[2], (int)$cm[3], $mine) . '<small>' . e(dtfmt($m['created_at'])) . '</small></div>'; continue; }
        $h .= '<div class="msg' . ($mine ? ' me' : '') . '"><small class="who">' . e($name) . '</small>' . $att . chat_linkify($m['body']) . '<small>' . e(dtfmt($m['created_at'])) . $seen . '</small></div>';
    }
    return $h;
}

/** Message box like a phone messenger: attach, camera, location, text, send. */
function chat_composer($action, $placeholder = 'Type a message…', $side = 'staff')
{
    $att = chat_feature('attach', $side) ? '<label class="comp-btn" title="Attach a document">' . icon('paperclip', 19) . '<input type="file" name="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" data-comp-file hidden></label>' : '<input type="file" name="file" data-comp-file hidden>';
    return '<form method="post" enctype="multipart/form-data" class="composer" action="' . e($action) . '" data-composer>' . csrf_field()
        . '<div class="comp-file" hidden><span data-comp-name></span><button type="button" class="link" data-comp-clear>Remove</button></div>'
        . '<div class="comp-row">' . $att
        . (chat_feature('camera', $side) ? '<label class="comp-btn" title="Take a photo">' . icon('camera', 19) . '<input type="file" accept="image/*" capture="environment" data-comp-cam hidden></label>' : '')
        . (chat_feature('location', $side) ? '<button type="button" class="comp-btn" title="Send my location" data-comp-loc>' . icon('map-pin', 19) . '</button>' : '')
        . '<textarea name="body" rows="1" placeholder="' . e($placeholder) . '" maxlength="4000" data-comp-text></textarea>'
        . (chat_feature('voice', $side) ? '<button type="button" class="comp-mic" title="Record a voice message" aria-label="Record a voice message" data-comp-mic>' . icon('mic', 19) . '</button>' : '')
        . '<button class="comp-send" aria-label="Send">' . icon('send', 18) . '</button></div>'
        . '<div class="comp-rec" hidden><span class="rec-dot"></span><b data-rec-time>0:00</b><span class="rec-wave"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span><button type="button" class="btn ghost sm" data-rec-cancel>' . icon('trash', 14) . ' Cancel</button><button type="button" class="btn sm" data-rec-send>' . icon('send', 14) . ' Send voice</button></div></form>';
}
/** WhatsApp link for a phone number (UAE local numbers 05x become 9715x). */
function wa_link($num, $text = '')
{
    $d = preg_replace('/\D/', '', (string)$num);
    if ($d === '') return '';
    if (strpos($d, '00') === 0) $d = substr($d, 2);
    elseif ($d[0] === '0') $d = '971' . substr($d, 1);
    return 'https://wa.me/' . $d . ($text !== '' ? '?text=' . rawurlencode($text) : '');
}
/** Candidate portal state: ['active' => bool, 'link' => valid registration link or null, 'expires' => …]. */
function portal_state($cid)
{
    $l = row('SELECT * FROM candidate_logins WHERE candidate_id=?', [$cid]);
    if ($l && $l['password_hash']) return ['active' => true, 'link' => null, 'expires' => null, 'last' => $l['last_login']];
    $ok = $l && $l['token'] && $l['token_expires'] >= now();
    return ['active' => false, 'link' => $ok ? portal_base_url() . 'portal.php?register=' . $l['token'] : null, 'expires' => $ok ? $l['token_expires'] : null, 'last' => null];
}

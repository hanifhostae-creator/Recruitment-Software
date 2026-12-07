<?php
// Voice and video calls inside the candidate chat (browser to browser). This file only passes messages between the two screens
// (ringing, answer, connection details); the sound and picture go directly between the two devices.
require __DIR__ . '/inc/boot.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');

function call_out(array $a) { echo json_encode($a); exit; }
function call_fail($msg, $code = 400) { http_response_code($code); call_out(['ok' => false, 'error' => $msg]); }

// who is calling: a signed-in staff member or the signed-in candidate (portal)
$side = null; $uid = 0; $myCid = 0;
if (me()) { $side = 'staff'; $uid = (int)me()['id']; }
elseif (!empty($_SESSION['portal']) && $_SESSION['portal']['type'] === 'candidate') { $side = 'candidate'; $myCid = (int)$_SESSION['portal']['id']; }
if (!$side) call_fail('Please sign in again.', 401);
session_write_close();
$S = $side === 'staff' ? 'Staff' : 'Candidate';
$other = $side === 'staff' ? 'Candidate' : 'Staff';
$do = (string)g('do');

/** The call, if the signed-in person is part of it. */
function my_call($id)
{
    global $side, $uid, $myCid;
    $c = row('SELECT * FROM chat_calls WHERE id=?', [(int)$id]);
    if (!$c) return null;
    if ($side === 'candidate') return (int)$c['candidate_id'] === $myCid ? $c : null;
    if ($c['staff_id'] && (int)$c['staff_id'] === $uid) return $c;
    if (!$c['staff_id'] || $c['status'] === 'Ringing') return chat_can($c['candidate_id']) && (in_array($uid, chat_participants($c['candidate_id']), true) || is_super()) ? $c : null;
    return null;
}
function call_info($c)
{
    global $side;
    $cand = row('SELECT full_name, applied_position FROM candidates WHERE id=?', [$c['candidate_id']]);
    $name = $side === 'staff' ? (string)$cand['full_name'] : ($c['staff_id'] ? user_name($c['staff_id']) : 'Your deployment team');
    $sub = $side === 'staff' ? (string)$cand['applied_position'] : 'Deployment team · RH Management';
    return ['id' => (int)$c['id'], 'cid' => (int)$c['candidate_id'], 'kind' => $c['kind'], 'status' => $c['status'], 'name' => $name, 'sub' => $sub,
        'outgoing' => strtolower($c['started_by']) === $side, 'answered' => $c['answered_at'] ? max(0, time() - strtotime($c['answered_at'])) : null];
}

if ($do === 'poll') {
    // 1) a call currently in progress for this screen: status + new connection messages
    if ((int)g('call')) {
        $c = my_call(g('call'));
        if (!$c) call_out(['ok' => true, 'status' => 'Ended']);
        call_sweep($c['candidate_id']);
        $c = row('SELECT * FROM chat_calls WHERE id=?', [$c['id']]);
        if ($c['status'] === 'Active') q('UPDATE chat_calls SET updated_at=? WHERE id=?', [now(), $c['id']]);
        $sig = rows('SELECT id, kind, payload FROM call_signals WHERE call_id=? AND to_side=? AND id>? ORDER BY id LIMIT 60', [$c['id'], $S, (int)g('after')]);
        call_out(['ok' => true, 'status' => $c['status'], 'call' => call_info($c), 'signals' => array_map(function ($x) { return ['id' => (int)$x['id'], 'kind' => $x['kind'], 'data' => json_decode((string)$x['payload'], true)]; }, $sig)]);
    }
    // 2) is someone calling me?
    $since = date('Y-m-d H:i:s', time() - 45);
    if ($side === 'candidate') {
        $c = row("SELECT * FROM chat_calls WHERE candidate_id=? AND started_by='Staff' AND status='Ringing' AND created_at>=? ORDER BY id DESC LIMIT 1", [$myCid, $since]);
    } else {
        list($w, $p) = chat_scope(true);
        $c = row("SELECT k.* FROM chat_calls k JOIN candidates c ON c.id=k.candidate_id WHERE k.started_by='Candidate' AND k.status='Ringing' AND k.created_at>=? AND $w ORDER BY k.id DESC LIMIT 1", array_merge([$since], $p));
    }
    call_out(['ok' => true, 'incoming' => $c ? call_info($c) : null]);
}

if (!is_post()) call_fail('Wrong request.', 405);

if ($do === 'start') {
    $kind = p('kind') === 'video' ? 'video' : 'audio';
    if (!chat_feature('call_' . $kind, $side)) call_fail(($kind === 'video' ? 'Video' : 'Voice') . ' calls are switched off.');
    $cid = $side === 'candidate' ? $myCid : (int)p('cid');
    if ($side === 'staff' && (!$cid || !chat_can($cid))) call_fail('You cannot call this candidate.', 403);
    if (!chat_participants($cid)) call_fail('The chat opens when the file is given to the deployment team.');
    if ($side === 'staff' && !portal_state($cid)['active']) call_fail('The candidate has not activated the portal yet. Use WhatsApp or the phone until then.');
    call_sweep($cid);
    if (val("SELECT id FROM chat_calls WHERE candidate_id=? AND status IN ('Ringing','Active')", [$cid])) call_fail('There is already a call going on in this chat.');
    $id = ins('chat_calls', ['candidate_id' => $cid, 'staff_id' => $side === 'staff' ? $uid : null, 'started_by' => $S, 'kind' => $kind, 'status' => 'Ringing', 'created_by' => $side === 'staff' ? $uid : null, 'created_at' => now(), 'updated_at' => now(), 'archived' => 0]);
    audit('call-start', 'candidates', $cid, null, ['kind' => $kind, 'by' => $S]);
    call_out(['ok' => true, 'call' => call_info(row('SELECT * FROM chat_calls WHERE id=?', [$id])), 'ice' => call_ice_servers()]);
}

$c = my_call(p('call'));
if (!$c) call_fail('This call has ended.', 404);

if ($do === 'accept') {
    if ($c['status'] !== 'Ringing' || strtolower($c['started_by']) === $side) call_fail('This call has ended.');
    $set = $side === 'staff' ? ', staff_id=' . $uid : '';
    $n = q("UPDATE chat_calls SET status='Active', answered_at=?, updated_at=?$set WHERE id=? AND status='Ringing'", [now(), now(), $c['id']])->rowCount();
    if (!$n) call_fail('Someone else from the team has already answered.');
    audit('call-answer', 'candidates', $c['candidate_id'], null, ['kind' => $c['kind'], 'by' => $S]);
    call_out(['ok' => true, 'call' => call_info(row('SELECT * FROM chat_calls WHERE id=?', [$c['id']])), 'ice' => call_ice_servers()]);
}
if ($do === 'signal') {
    if (!in_array($c['status'], ['Ringing', 'Active'], true)) call_fail('This call has ended.');
    $kind = (string)p('kind');
    if (!in_array($kind, ['offer', 'answer', 'ice'], true)) call_fail('Wrong signal.');
    $payload = (string)p('data');
    if (strlen($payload) > 30000 || json_decode($payload) === null) call_fail('Wrong signal.');
    ins('call_signals', ['call_id' => $c['id'], 'to_side' => $other, 'kind' => $kind, 'payload' => $payload, 'created_at' => now(), 'archived' => 0]);
    q('UPDATE chat_calls SET updated_at=? WHERE id=?', [now(), $c['id']]);
    call_out(['ok' => true]);
}
if ($do === 'end') {
    $mine = strtolower($c['started_by']) === $side;
    $status = $c['status'] === 'Active' ? 'Ended' : ($mine ? 'Cancelled' : 'Declined');
    call_finish($c, $status);
    q("DELETE FROM call_signals WHERE call_id=?", [$c['id']]);
    call_out(['ok' => true, 'status' => $status]);
}
call_fail('Wrong request.');

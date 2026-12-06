<?php
// File register ("Open File Data"): every candidate file in one sheet-style list, plus the previous (paper / Excel) records
// that Reception enters. Amount columns are shown only to the people the Super Admin chooses (Admin → Team privacy).

const PREV_MOVABLE = ['File open', 'With HR', 'Interview', 'In deployment', 'Selected', 'Placed'];
const PREV_STATUSES = ['File open', 'With HR', 'In deployment', 'Interview', 'Selected', 'Placed', 'Not placed', 'Refund', 'Closed'];

ent('previous_files', ['label' => 'Previous Data', 'one' => 'Previous record', 'prefix' => 'OLD', 'title' => 'full_name', 'icon' => 'archive', 'financial' => true,
    'dupe' => ['phone'], 'order' => 'entry_date DESC, id DESC',
    'fields' => [
        'sheet_no' => ['Form / sheet no.', 'text', 'help' => 'The number from your old sheet or paper form (column "f").'],
        'entry_date' => ['Date', 'date', 'req'],
        'full_name' => ['Candidate name', 'text', 'req'],
        'reference' => ['Reference', 'text', 'default' => 'self', 'help' => '"self" or the name of the person who sent the candidate.'],
        'phone' => ['Contact', 'phone'],
        'nationality' => ['Nationality', 'opt:nationalities'],
        'gender' => ['Gender', 'enum:Male|Female'],
        'applied_position' => ['Apply for', 'text'],
        'visa_status' => ['Visa status', 'text'],
        'fee' => ['Fee (agreed total)', 'money', 'new_only', 'money_view' => true],
        'paid_before' => ['Paid so far (before this system)', 'money', 'new_only', 'money_view' => true, 'help' => 'Later payments are added with "Receive payment".'],
        'hr_name' => ['HR officer', 'text'],
        'deploy_name' => ['Deployment officer / team', 'text'],
        'job_status' => ['Job status', 'enum:' . implode('|', PREV_STATUSES), 'default' => 'File open'],
        'company' => ['Placed at (company)', 'text'],
        'remarks' => ['Remarks', 'textarea'],
        'final_remarks' => ['Final remarks', 'text'],
        'moved_to' => ['Moved into the system as', 'ref:candidates', 'hide'],
    ],
    'list' => ['ref_no', 'sheet_no', 'entry_date', 'full_name', 'phone', 'applied_position', 'job_status'],
    'filters' => ['job_status', 'gender'],
    'list_top' => function () {
        echo '<div class="alert info">' . icon('archive', 15) . ' Records from before the system (old Excel sheets and paper forms). Add them one by one with <b>Add New</b>, or upload the whole sheet with <a href="register.php?t=import"><b>Import Excel sheet</b></a>. They appear in <a href="register.php">Open File Data</a> together with the new files.</div>';
    },
    'can_edit' => function ($r) { return empty($r['moved_to']); },
    'view' => function ($r) {
        if (!empty($r['moved_to']) && ($c = row('SELECT id, ref_no, full_name FROM candidates WHERE id=?', [$r['moved_to']]))) echo '<div class="alert ok">' . icon('check-circle', 16) . ' Moved into the system as candidate <a href="' . e(ent_url('candidates', $c['id'])) . '"><b>' . e($c['ref_no']) . ' · ' . e($c['full_name']) . '</b></a>. Work on that record now (deployment, chat, payments). This old record is kept for history.</div>';
        elseif (in_array($r['job_status'], PREV_MOVABLE, true) && can('register', 'add') && can('candidates', 'add') && g('act') !== 'move') echo '<div class="alert info">' . icon('send', 16) . ' Is this candidate still in process? <a class="btn sm" href="' . e(u('register.php?t=previous', ['a' => 'view', 'id' => $r['id'], 'act' => 'move'])) . '">' . icon('send', 14) . ' Move into the system</a> — then assign deployment, chat and take payments like a new file.</div>';
        if (!amounts_ok()) return;
        $m = prev_money($r);
        echo '<div class="stats">' . stat_tile('Fee', money($m['fee']), 'tag', 'brand') . stat_tile('Paid', money($m['paid']), 'check-circle', 'ok') . stat_tile('Remaining', money(max(0, $m['balance'])), 'clock', $m['balance'] > 0 ? 'warn' : 'ok') . '</div>';
    },
    'view_after' => function ($r, $mod, $base) { if (amounts_ok()) payments_panel('previous_files', $r['id'], $mod, $base); },
    'actions' => [
        'move' => ['label' => 'Move into the system', 'icon' => 'send', 'perm' => 'add', 'show' => function ($r) { return empty($r['moved_to']) && in_array($r['job_status'], PREV_MOVABLE, true) && can('candidates', 'add'); },
            'form' => function ($r) { prev_move_form($r); }, 'do' => function ($r) { return prev_move($r); }],
        'pay' => pay_action('previous_files', 'Receive payment', 'finance', function ($r) { return empty($r['moved_to']) && amounts_ok() && prev_money($r)['balance'] > 0; }),
    ],
]);

/** Fee, paid (old amount + receipts in the system) and remaining for a previous record. */
function prev_money($r)
{
    $paid = (float)$r['paid_before'] + paid_total('previous_files', $r['id']);
    return ['fee' => (float)$r['fee'], 'paid' => $paid, 'balance' => round((float)$r['fee'] - $paid, 2)];
}
/** Staff member whose name matches the text from the old sheet (for pre-selecting HR / deployment). */
function staff_by_name($name, $prefix = null)
{
    $name = trim((string)$name); if ($name === '') return null;
    foreach (staff_list($prefix) as $s) if (strcasecmp($s['name'], $name) === 0 || stripos($s['name'], $name) === 0 || strcasecmp($s['username'], $name) === 0) return (int)$s['id'];
    return null;
}
/** Where an old record starts in the system: [candidate stage, needs a file] */
function prev_target_stage($r)
{
    $fee = (float)$r['fee'] > 0;
    switch ($r['job_status']) {
        case 'With HR': return ['HR Assigned', false];
        case 'Interview': case 'In deployment': return [$fee ? 'File Opened' : 'HR Assigned', $fee];
        case 'Selected': return [$fee ? 'Selected' : 'HR Assigned', $fee];
        case 'Placed': return [$fee ? 'Placed' : 'HR Assigned', $fee];
        default: return [$fee ? 'File Opened' : 'New', $fee];
    }
}
function prev_move_form($r)
{
    list($stage, $file) = prev_target_stage($r);
    $hr = staff_by_name($r['hr_name'], 'HR'); $dp = staff_by_name($r['deploy_name']);
    $team = $r['deploy_name'] ? (int)val('SELECT id FROM deployment_teams WHERE archived=0 AND lower(name)=lower(?)', [trim($r['deploy_name'])]) : 0;
    $dupe = $r['phone'] ? row('SELECT id, ref_no, full_name FROM candidates WHERE archived=0 AND phone=?', [$r['phone']]) : null;
    if ($dupe) echo '<div class="alert warn">A candidate with this phone is already in the system: <a href="' . e(ent_url('candidates', $dupe['id'])) . '" target="_blank">' . e($dupe['ref_no'] . ' · ' . $dupe['full_name']) . '</a>. Tick the box below only if this is a different person.</div>';
    echo '<p>The candidate is created in the system' . ($file ? ' with an inside file: <b>fee</b> and <b>paid so far</b> come across' . (amounts_ok() ? ' (' . e(money(prev_money($r)['fee'])) . ' / paid ' . e(money(prev_money($r)['paid'])) . ')' : '') . ', so the remaining amount is correct' : '') . '. Starts at: ' . badge($stage) . '</p>';
    echo '<div class="grid-form"><div class="fld"><label>HR officer</label><select name="hr_officer"><option value="">— Choose —</option>';
    foreach (staff_list('HR') as $s) echo '<option value="' . $s['id'] . '"' . ($hr === (int)$s['id'] ? ' selected' : '') . '>' . e($s['name']) . '</option>';
    echo '</select>' . ($r['hr_name'] ? '<small class="muted">Old sheet: ' . e($r['hr_name']) . '</small>' : '') . '</div>';
    if ($file && in_array($stage, ['File Opened'], true)) {
        echo '<div class="fld"><label>Deployment team</label><select name="team_id"><option value="">— None —</option>';
        foreach (rows('SELECT * FROM deployment_teams WHERE archived=0 ORDER BY name') as $t) echo '<option value="' . $t['id'] . '"' . ($team === (int)$t['id'] ? ' selected' : '') . '>' . e($t['name']) . '</option>';
        echo '</select></div><div class="fld"><label>Deployment officer</label>' . deploy_select('deploy_officer', $dp) . ($r['deploy_name'] ? '<small class="muted">Old sheet: ' . e($r['deploy_name']) . '</small>' : '') . '</div>';
        echo '<div class="fld wide"><small class="muted">Choose a team or officer to send the candidate to Deployment straight away (chat opens, portal link is made and the team is notified). Leave empty to keep it in Reception\'s "Ready for deployment" queue.</small></div>';
    }
    if ($file && (float)$r['fee'] > prev_money($r)['paid']) echo '<div class="fld"><label>Remaining payment date</label><input type="date" name="next_pay_date"></div>';
    echo '</div>' . ($dupe ? '<label class="check"><input type="checkbox" name="_dupe_ok" value="1"> This is a different person — create anyway</label>' : '')
        . '<div class="form-actions"><button class="btn">' . icon('send', 15) . ' Move into the system</button></div>';
}
function prev_move($r)
{
    if (!empty($r['moved_to'])) return 'This record has already been moved.';
    if (!can('candidates', 'add')) return 'Your role cannot add candidates.';
    if ($r['phone'] && !p('_dupe_ok') && val('SELECT id FROM candidates WHERE archived=0 AND phone=?', [$r['phone']])) return 'A candidate with this phone is already in the system. Tick the box if this is a different person.';
    list($stage, $file) = prev_target_stage($r);
    $hr = (int)p('hr_officer') ?: null;
    if ($hr && !in_array($hr, array_map('intval', array_column(staff_list(), 'id')), true)) $hr = null;
    $visa = null; foreach (['Visit', 'Cancel', 'Employment', 'Family', 'Sponsor'] as $v) if (stripos((string)$r['visa_status'], $v) === 0) $visa = $v;
    $pos = trim((string)$r['applied_position']) ?: 'Other';
    $m = prev_money($r);
    $cid = ins('candidates', ['ref_no' => next_number('CAN'), 'full_name' => $r['full_name'], 'phone' => $r['phone'] ?: '-', 'nationality' => $r['nationality'] ?: 'Other', 'gender' => $r['gender'] ?: null, 'applied_position' => $pos,
        'visa_type' => $visa, 'through_whom' => $r['reference'] ?: 'self', 'source' => 'Previous data', 'hr_officer' => $hr, 'stage' => $stage, 'file_decision' => $file ? 'Yes' : null,
        'interview_status' => $file ? 'Selected' : null, 'final_outcome' => in_array($stage, ['Selected', 'Placed'], true) ? 'Selected' : null, 'final_reason' => $r['final_remarks'] ?: ($r['company'] ? 'Placed at ' . $r['company'] : null),
        'notes' => trim('From previous data ' . $r['ref_no'] . ($r['sheet_no'] ? ' (form ' . $r['sheet_no'] . ')' : '') . '. ' . (string)$r['remarks']), 'created_by' => me()['id'], 'created_at' => now(), 'archived' => 0]);
    ins('stage_history', ['entity' => 'candidates', 'entity_id' => $cid, 'from_stage' => null, 'to_stage' => $stage, 'reason' => 'Moved in from previous data ' . $r['ref_no'], 'by_user' => me()['id'], 'by_name' => me()['name'], 'at' => now()]);
    if ($file) {
        $fid = ins('inside_files', ['ref_no' => next_number('IN-FILE'), 'candidate_id' => $cid, 'agreed_total' => $m['fee'], 'currency' => 'AED', 'advance_amount' => 0, 'opening_paid' => $m['paid'], 'pay_method' => 'Cash',
            'next_pay_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)p('next_pay_date')) ? p('next_pay_date') : null, 'hr_owner' => $hr, 'status' => 'Open', 'skills' => null, 'created_by' => me()['id'], 'created_at' => now(), 'archived' => 0]);
        audit('create', 'inside_files', $fid, null, ['candidate_id' => $cid, 'agreed_total' => $m['fee'], 'opening_paid' => $m['paid'], 'from' => $r['ref_no']]);
    }
    upd('previous_files', $r['id'], ['moved_to' => $cid, 'updated_at' => now(), 'updated_by' => me()['id']]);
    audit('moved-to-system', 'previous_files', $r['id'], null, ['candidate' => val('SELECT ref_no FROM candidates WHERE id=?', [$cid]), 'stage' => $stage]);
    if ($hr && $stage === 'HR Assigned') notify_msg($hr, 'hr_new', ['name' => $r['full_name'], 'position' => $pos], ent_url('candidates', $cid));
    $msg = 'Moved into the system as ' . e(val('SELECT ref_no FROM candidates WHERE id=?', [$cid])) . '.';
    if ($file && $stage === 'File Opened' && ((int)p('team_id') || (int)p('deploy_officer')) && can('candidates', 'assign')) {
        $res = entdef('candidates')['actions']['deploy']['do'](row('SELECT * FROM candidates WHERE id=?', [$cid]));
        if (is_string($res)) $msg .= ' Deployment was not assigned: ' . e($res);
        else $msg .= ' ' . $res['msg'];
    } elseif ($file && $stage === 'File Opened') $msg .= ' It is waiting in Reception → Ready for deployment.';
    return ['msg' => $msg, 'go' => ent_url('candidates', $cid)];
}
/** Who made the candidate entry: a staff member, or the candidate through the online link. */
function entered_by($c)
{
    if (!empty($c['created_by'])) return user_name($c['created_by']);
    return ($c['source'] ?? '') === 'Website' ? 'Candidate (online link)' : '—';
}
function cand_job_status($c)
{
    $map = ['New' => 'Registered', 'HR Assigned' => 'With HR', 'Interviewed' => 'Interviewed', 'File Opened' => 'File done', 'In Deployment' => 'In deployment', 'Selected' => 'Selected', 'Placed' => 'Placed'];
    if ($c['stage'] === 'Closed') return $c['final_outcome'] ?: 'Closed';
    return $map[$c['stage']] ?? $c['stage'];
}
function reg_tone($status)
{
    $s = strtolower((string)$status);
    if (in_array($s, ['placed', 'selected'], true)) return 'ok';
    if (in_array($s, ['not placed', 'refund', 'closed', 'rejected', 'withdrawn'], true)) return 'bad';
    if (in_array($s, ['in deployment', 'interview', 'interviewed'], true)) return 'info';
    if (in_array($s, ['file done', 'file open'], true)) return 'warn';
    return '';
}

/** All rows of the register (system candidates + previous records), filtered. */
function register_rows(array $f)
{
    $out = [];
    if ($f['kind'] !== 'previous') {
        $sql = "SELECT c.*, fl.id AS fid, fl.ref_no AS fref, fl.agreed_total, fl.created_at AS fdate, fl.deploy_owner AS fdeploy,
                (SELECT COALESCE(SUM(p.amount),0) FROM payments p WHERE p.entity='inside_files' AND p.entity_id=fl.id AND p.direction='in') + COALESCE(fl.opening_paid,0) AS paid
            FROM candidates c LEFT JOIN inside_files fl ON fl.id=(SELECT MAX(x.id) FROM inside_files x WHERE x.candidate_id=c.id AND x.archived=0)
            WHERE c.archived=0";
        $p = [];
        if ($f['kind'] === 'online') $sql .= " AND c.source='Website'";
        if ($f['kind'] === 'files') $sql .= ' AND fl.id IS NOT NULL';
        if ($f['from']) { $sql .= ' AND date(c.created_at)>=?'; $p[] = $f['from']; }
        if ($f['to']) { $sql .= ' AND date(c.created_at)<=?'; $p[] = $f['to']; }
        if ($f['q'] !== '') { $sql .= ' AND (c.full_name LIKE ? OR c.phone LIKE ? OR c.ref_no LIKE ? OR fl.ref_no LIKE ? OR c.passport_no LIKE ?)'; array_push($p, ...array_fill(0, 5, '%' . $f['q'] . '%')); }
        $teams = []; foreach (rows('SELECT id, name FROM deployment_teams') as $t) $teams[$t['id']] = $t['name'];
        foreach (rows($sql . ' ORDER BY c.id DESC', $p) as $c) {
            $st = cand_job_status($c);
            $dep = trim(user_name($c['deploy_officer'] ?: $c['fdeploy']) . (($c['team_id'] && isset($teams[$c['team_id']])) ? ' · ' . $teams[$c['team_id']] : ''), ' ·');
            $out[] = ['kind' => $c['source'] === 'Website' ? 'online' : 'system', 'no' => $c['fref'] ?: $c['ref_no'], 'sub' => $c['fref'] ? $c['ref_no'] : '', 'date' => substr($c['created_at'], 0, 10),
                'name' => $c['full_name'], 'ref' => $c['through_whom'] ?: ($c['source'] ?: 'self'), 'phone' => $c['phone'], 'nat' => $c['nationality'], 'gender' => $c['gender'] ?? '', 'pos' => $c['applied_position'],
                'visa' => $c['visa_type'], 'fee' => $c['fid'] ? (float)$c['agreed_total'] : null, 'paid' => $c['fid'] ? (float)$c['paid'] : null, 'hr' => user_name($c['hr_officer']), 'filedone' => $c['fdate'] ? substr($c['fdate'], 0, 10) : '',
                'deploy' => $dep, 'status' => $st, 'remarks' => $c['notes'], 'final' => trim(($c['final_outcome'] ? $c['final_outcome'] . ($c['final_reason'] ? ': ' : '') : '') . (string)$c['final_reason']), 'by' => entered_by($c), 'link' => ent_url('candidates', $c['id'])];
        }
    }
    if ($f['kind'] === 'all' || $f['kind'] === 'previous') {
        $sql = 'SELECT * FROM previous_files WHERE archived=0 AND moved_to IS NULL'; $p = [];
        if ($f['from']) { $sql .= ' AND entry_date>=?'; $p[] = $f['from']; }
        if ($f['to']) { $sql .= ' AND entry_date<=?'; $p[] = $f['to']; }
        if ($f['q'] !== '') { $sql .= ' AND (full_name LIKE ? OR phone LIKE ? OR ref_no LIKE ? OR sheet_no LIKE ?)'; array_push($p, ...array_fill(0, 4, '%' . $f['q'] . '%')); }
        foreach (rows($sql, $p) as $r) {
            $m = prev_money($r);
            $out[] = ['kind' => 'previous', 'no' => $r['sheet_no'] ?: $r['ref_no'], 'sub' => $r['sheet_no'] ? $r['ref_no'] : '', 'date' => (string)$r['entry_date'], 'name' => $r['full_name'], 'ref' => $r['reference'], 'phone' => $r['phone'],
                'nat' => $r['nationality'], 'gender' => $r['gender'], 'pos' => $r['applied_position'], 'visa' => $r['visa_status'], 'fee' => $m['fee'], 'paid' => $m['paid'], 'hr' => $r['hr_name'], 'filedone' => '',
                'deploy' => $r['deploy_name'], 'status' => $r['job_status'] ?: 'File open', 'remarks' => trim($r['remarks'] . ($r['company'] ? ($r['remarks'] ? ' · ' : '') . $r['company'] : '')), 'final' => $r['final_remarks'],
                'by' => 'Previous data · ' . (user_name($r['created_by']) ?: '—'), 'link' => ent_url('previous_files', $r['id'])];
        }
    }
    if ($f['status'] !== '') $out = array_values(array_filter($out, function ($r) use ($f) { return strcasecmp($r['status'], $f['status']) === 0; }));
    if ($f['due'] && amounts_ok()) $out = array_values(array_filter($out, function ($r) { return $r['fee'] !== null && $r['fee'] - $r['paid'] > 0.004; }));
    usort($out, function ($a, $b) { return strcmp($b['date'], $a['date']); });
    return $out;
}
function register_filters()
{
    $d = function ($k) { $v = (string)g($k); return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : ''; };
    $kind = (string)g('kind', 'all');
    return ['q' => trim(mb_substr((string)g('q'), 0, 60)), 'kind' => in_array($kind, ['all', 'system', 'online', 'previous', 'files'], true) ? $kind : 'all', 'status' => mb_substr((string)g('status'), 0, 40), 'from' => $d('from'), 'to' => $d('to'), 'due' => g('due') === '1'];
}
const REG_HEAD = ['No.', 'Date', 'Candidate name', 'Reference', 'Contact', 'Nationality', 'Gender', 'Apply for', 'Visa status', 'Fee', 'Paid', 'Remaining', 'HR', 'File done', 'Deployment', 'Job status', 'Remarks', 'Final remarks', 'Entered by'];

function register_screen($base)
{
    $f = register_filters();
    $all = register_rows($f);
    $money = amounts_ok();
    $cnt = ['files' => 0, 'deploy' => 0, 'placed' => 0, 'online' => 0, 'prev' => 0]; $tot = ['fee' => 0, 'paid' => 0];
    foreach ($all as $r) {
        if ($r['fee'] !== null) { $cnt['files']++; $tot['fee'] += $r['fee']; $tot['paid'] += $r['paid']; }
        if (in_array($r['status'], ['In deployment', 'Interview', 'Interviewed'], true)) $cnt['deploy']++;
        if (in_array($r['status'], ['Placed', 'Selected'], true)) $cnt['placed']++;
        if ($r['kind'] === 'online') $cnt['online']++;
        if ($r['kind'] === 'previous') $cnt['prev']++;
    }
    $q = function (array $x) use ($f) { return 'register.php?' . http_build_query(array_filter($x + ['t' => 'all', 'q' => $f['q'], 'kind' => $f['kind'], 'status' => $f['status'], 'from' => $f['from'], 'to' => $f['to'], 'due' => $f['due'] ? '1' : ''], 'strlen')); };
    echo '<div class="ph-r" style="margin-bottom:14px">' . (can('candidates', 'add') ? '<a class="btn" href="candidates.php?a=new">' . icon('user-plus', 16) . ' New candidate</a> ' : '')
        . (can('register', 'add') ? '<a class="btn gold" href="register.php?t=previous&a=new">' . icon('archive', 16) . ' Previous data entry</a> <a class="btn ghost" href="register.php?t=import">' . icon('upload', 16) . ' Import Excel sheet</a> ' : '')
        . (can('register', 'export') || is_super() ? '<a class="btn ghost" href="' . e($q(['a' => 'export'])) . '">' . icon('download', 16) . ' Download (Excel / CSV)</a>' : '') . '</div>';
    echo '<div class="stats">' . stat_tile('Records', number_format(count($all)), 'list', 'brand') . stat_tile('Files done', number_format($cnt['files']), 'folder', 'gold') . stat_tile('In deployment / interview', number_format($cnt['deploy']), 'send', 'info')
        . stat_tile('Placed / selected', number_format($cnt['placed']), 'award', 'ok') . stat_tile('Online entries', number_format($cnt['online']), 'link', 'info', $q(['kind' => 'online']));
    if ($money) echo stat_tile('Fees', money($tot['fee']), 'tag', 'brand') . stat_tile('Paid', money($tot['paid']), 'check-circle', 'ok') . stat_tile('Remaining', money(max(0, $tot['fee'] - $tot['paid'])), 'clock', 'warn', $q(['due' => '1']));
    echo '</div>';
    // filters
    $statuses = array_values(array_unique(array_merge(['Registered', 'With HR', 'Interviewed', 'File done', 'In deployment', 'Selected', 'Placed'], PREV_STATUSES, ['Rejected', 'Withdrawn'])));
    echo '<form method="get" class="card reg-filter"><input type="hidden" name="t" value="all"><div class="search-in">' . icon('search', 16) . '<input name="q" value="' . e($f['q']) . '" placeholder="Name, phone, file or form no."></div>'
        . '<select name="kind" data-autosubmit aria-label="Which records">';
    foreach (['all' => 'All records', 'files' => 'Files done (new system)', 'system' => 'Entered by staff', 'online' => 'Online (filled by candidate)', 'previous' => 'Previous data'] as $k => $l) echo '<option value="' . $k . '"' . ($f['kind'] === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    echo '</select><select name="status" data-autosubmit aria-label="Job status"><option value="">Job status: all</option>';
    foreach ($statuses as $s) echo '<option' . ($f['status'] === $s ? ' selected' : '') . '>' . e($s) . '</option>';
    echo '</select><label class="small">From <input type="date" name="from" value="' . e($f['from']) . '"></label><label class="small">To <input type="date" name="to" value="' . e($f['to']) . '"></label>'
        . ($money ? '<label class="check small"><input type="checkbox" name="due" value="1"' . ($f['due'] ? ' checked' : '') . ' data-autosubmit> Remaining only</label>' : '')
        . '<button class="btn sm">' . icon('search', 14) . ' Show</button>' . (array_filter([$f['q'], $f['status'], $f['from'], $f['to']]) || $f['kind'] !== 'all' || $f['due'] ? ' <a class="btn ghost sm" href="register.php">Clear</a>' : '') . '</form>';
    // table (paged)
    $per = 50; $pages = max(1, (int)ceil(count($all) / $per)); $page = min($pages, max(1, (int)g('page', 1)));
    $head = REG_HEAD; if (!$money) array_splice($head, 9, 3);
    echo '<div class="card reg-card"><div class="table-wrap reg-scroll"><table class="table compact reg-table"><thead><tr>';
    foreach ($head as $h) echo '<th>' . e($h) . '</th>';
    echo '</tr></thead><tbody>';
    foreach (array_slice($all, ($page - 1) * $per, $per) as $r) {
        $tone = reg_tone($r['status']);
        $kindB = $r['kind'] === 'online' ? ' <span class="badge b-info">Online</span>' : ($r['kind'] === 'previous' ? ' <span class="badge b-muted">Previous</span>' : '');
        $cells = ['<b class="ref">' . e($r['no']) . '</b>' . ($r['sub'] ? '<br><small class="muted">' . e($r['sub']) . '</small>' : ''), e($r['date'] ? dfmt($r['date']) : '—'), '<b>' . e($r['name']) . '</b>' . $kindB, e($r['ref'] ?: '—'), e($r['phone'] ?: '—'),
            e($r['nat'] ?: '—'), e($r['gender'] ?: '—'), e($r['pos'] ?: '—'), e($r['visa'] ?: '—')];
        if ($money) {
            $bal = $r['fee'] === null ? null : round($r['fee'] - $r['paid'], 2);
            array_push($cells, $r['fee'] === null ? '<span class="muted">—</span>' : '<span class="num">' . money($r['fee']) . '</span>', $r['fee'] === null ? '<span class="muted">—</span>' : '<span class="num">' . money($r['paid']) . '</span>',
                $bal === null ? '<span class="muted">—</span>' : ($bal > 0 ? '<b class="num" style="color:var(--bad)">' . money($bal) . '</b>' : badge('Paid')));
        }
        array_push($cells, e($r['hr'] ?: '—'), e($r['filedone'] ? dfmt($r['filedone']) : '—'), e($r['deploy'] ?: '—'), badge($r['status']), '<small>' . e(mb_strimwidth((string)$r['remarks'], 0, 90, '…')) . '</small>', '<small>' . e($r['final'] ?: '') . '</small>',
            '<small' . ($r['kind'] === 'online' ? ' class="by-online"' : '') . '>' . e($r['by']) . '</small>');
        echo '<tr class="reg-' . $r['kind'] . ($tone ? ' rt-' . $tone : '') . '"' . ($r['link'] ? ' data-href="' . e($r['link']) . '"' : '') . '>';
        foreach ($cells as $j => $c) echo '<td data-label="' . e($head[$j]) . '">' . $c . '</td>';
        echo '</tr>';
    }
    if (!$all) echo '<tr><td colspan="' . count($head) . '"><div class="empty">' . icon('inbox', 28) . '<p>No records found.</p></div></td></tr>';
    echo '</tbody></table></div>';
    if ($pages > 1) {
        echo '<div class="pager">';
        for ($i = 1; $i <= $pages; $i++) if ($i === 1 || $i === $pages || abs($i - $page) <= 2) echo $i === $page ? '<span class="cur">' . $i . '</span>' : '<a href="' . e($q(['page' => $i])) . '">' . $i . '</a>'; elseif (abs($i - $page) === 3) echo '<span>…</span>';
        echo '</div>';
    }
    echo '</div><p class="muted small">' . icon('eye', 13) . ' ' . ($money ? 'You can see the amounts. The Super Admin chooses who sees them (Admin → Team privacy).' : 'Fee, paid and remaining amounts are visible only to the people the Super Admin chooses.') . ' Click a row to open the record.</p>';
}
function register_export()
{
    if (!can('register', 'export') && !is_super()) { flash('Your role cannot download the register.', 'bad'); redirect('register.php'); }
    $f = register_filters(); $money = amounts_ok(); $head = REG_HEAD; if (!$money) array_splice($head, 9, 3);
    $data = [];
    foreach (register_rows($f) as $r) {
        $line = [$r['no'], $r['date'], $r['name'], $r['ref'], $r['phone'], $r['nat'], $r['gender'], $r['pos'], $r['visa']];
        if ($money) array_push($line, $r['fee'], $r['paid'], $r['fee'] === null ? '' : round($r['fee'] - $r['paid'], 2));
        array_push($line, $r['hr'], $r['filedone'], $r['deploy'], $r['status'], $r['remarks'], $r['final'], $r['by']);
        $data[] = $line;
    }
    csv_out('open-file-data-' . date('Ymd-His') . '.csv', $head, $data, 'previous_files');
}

/** Candidates who filled the online registration link themselves (for Reception). */
function online_entries_table($limit = 50, $onlyNew = false)
{
    $list = rows("SELECT * FROM candidates WHERE archived=0 AND source='Website'" . ($onlyNew ? " AND stage='New'" : '') . ' ORDER BY id DESC LIMIT ' . (int)$limit);
    $data = []; $links = [];
    foreach ($list as $c) {
        $data[] = ['<b class="ref">' . e($c['ref_no']) . '</b>', '<b>' . e($c['full_name']) . '</b> <span class="badge b-info">Online</span><br><small class="muted">' . e($c['phone']) . ' · ' . e($c['nationality']) . '</small>', e($c['applied_position']),
            e(dtfmt($c['created_at'])), '<small class="by-online">' . icon('link', 12) . ' Filled by the candidate</small>', $c['cv_file'] ? badge('CV attached') : '<span class="muted small">No CV</span>', badge(cand_job_status($c)), e(user_name($c['hr_officer']) ?: '—')];
        $links[] = ent_url('candidates', $c['id']);
    }
    return simple_table(['No.', 'Candidate', 'Apply for', 'Registered', 'Entered by', 'CV', 'Status', 'HR'], $data, 'No online registrations yet. Share the registration link with candidates.', $links);
}

// ---------------------------------------------------------------- Excel / CSV import of previous data

/** Read the first sheet of an .xlsx file, or a .csv file, into rows of cells. */
function sheet_read($tmp, $name)
{
    if (preg_match('/\.csv$/i', $name)) {
        $out = []; $fh = fopen($tmp, 'r');
        while (($l = fgetcsv($fh)) !== false) $out[] = $l;
        fclose($fh);
        if ($out) $out[0][0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$out[0][0]);
        return $out;
    }
    if (!preg_match('/\.xlsx$/i', $name)) return 'Upload an Excel file (.xlsx) or a CSV file. Old .xls files: open them in Excel and "Save as" .xlsx first.';
    if (!class_exists('ZipArchive')) return 'This server cannot open Excel files (the PHP "zip" extension is off). Save the sheet as CSV and upload that.';
    $z = new ZipArchive();
    if ($z->open($tmp) !== true) return 'The file could not be opened. Is it a real Excel file?';
    $x = function ($s) { return $s === false ? null : @simplexml_load_string($s, 'SimpleXMLElement', LIBXML_NONET | LIBXML_COMPACT); };
    $strings = [];
    if ($ss = $x($z->getFromName('xl/sharedStrings.xml'))) foreach ($ss->si as $si) { $t = ''; if (isset($si->t)) $t = (string)$si->t; else foreach ($si->r as $run) $t .= (string)$run->t; $strings[] = $t; }
    $sheetPath = 'xl/worksheets/sheet1.xml';
    $wb = $x($z->getFromName('xl/workbook.xml')); $rels = $x($z->getFromName('xl/_rels/workbook.xml.rels'));
    if ($wb && $rels && isset($wb->sheets->sheet[0])) {
        $rid = (string)$wb->sheets->sheet[0]->attributes('r', true)->id;
        foreach ($rels->Relationship as $rel) if ((string)$rel['Id'] === $rid) { $t = ltrim((string)$rel['Target'], '/'); $sheetPath = strpos($t, 'xl/') === 0 ? $t : 'xl/' . $t; }
    }
    $sh = $x($z->getFromName($sheetPath));
    $z->close();
    if (!$sh) return 'The first sheet of the file could not be read.';
    $out = [];
    foreach ($sh->sheetData->row as $row) {
        $line = [];
        foreach ($row->c as $c) {
            $ref = (string)$c['r']; $col = 0;
            if (preg_match('/^([A-Z]+)/', $ref, $m)) { foreach (str_split($m[1]) as $ch) $col = $col * 26 + (ord($ch) - 64); $col--; } else $col = count($line);
            $t = (string)$c['t'];
            if ($t === 's') $v = $strings[(int)$c->v] ?? '';
            elseif ($t === 'inlineStr') $v = (string)$c->is->t;
            else $v = (string)$c->v;
            $line[$col] = $v;
        }
        if ($line) { $max = max(array_keys($line)); $full = array_fill(0, $max + 1, ''); foreach ($line as $k => $v) $full[$k] = $v; $out[] = $full; } else $out[] = [];
        if (count($out) > 20000) break;
    }
    return $out;
}
/** Column names people use in their sheets → previous_files fields. */
function prev_aliases()
{
    return ['sheet_no' => ['f', 'no', 'sr', 'srno', 'sno', 'formno', 'fileno', 'receiptno', 'serial', 'serialno', 'slno'], 'entry_date' => ['date', 'entrydate', 'regdate'],
        'full_name' => ['candidatename', 'name', 'fullname', 'candidate'], 'reference' => ['refrence', 'reference', 'ref', 'referance', 'throughwhom', 'through', 'referredby', 'source'],
        'phone' => ['contact', 'phone', 'mobile', 'contactno', 'phoneno', 'mobileno', 'number', 'whatsapp'], 'nationality' => ['nationality', 'country'], 'gender' => ['gender', 'sex'],
        'applied_position' => ['applyfor', 'appliedfor', 'position', 'job', 'applyingfor', 'post', 'appliedposition'], 'visa_status' => ['visastaus', 'visastatus', 'visa', 'visatype'],
        'fee' => ['fee', 'fees', 'amount', 'agreed', 'total', 'agreedtotal', 'filefee', 'totalfee'], 'paid_before' => ['paid', 'received', 'paidamount', 'advance', 'amountpaid'], '_remaining' => ['remaining', 'balance', 'due', 'remainingamount'],
        'hr_name' => ['hr', 'hrname', 'hrofficer'], 'deploy_name' => ['deployment', 'deploy', 'deploymentofficer', 'team', 'deploymentteam'], 'job_status' => ['status', 'jobstatus', 'placement'],
        'company' => ['company', 'placedat', 'placedcompany', 'client', 'companyname'], 'remarks' => ['remarks', 'remark', 'notes', 'note', 'comment', 'comments'], 'final_remarks' => ['finalremarks', 'finalremark', 'final', 'finalstatus']];
}
function sheet_date($v)
{
    $v = trim((string)$v);
    if ($v === '') return null;
    if (is_numeric($v) && $v > 20000 && $v < 80000) return gmdate('Y-m-d', (int)round(($v - 25569) * 86400));
    if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})/', $v, $m)) return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : false;
    if (preg_match('/^(\d{1,2})[-\/. ]+(\d{1,2}|[A-Za-z]{3,9})[-\/. ,]+(\d{2,4})$/', $v, $m)) {
        $mo = ctype_digit($m[2]) ? (int)$m[2] : (int)date('n', strtotime('1 ' . substr($m[2], 0, 3) . ' 2000'));
        $y = (int)$m[3]; if ($y < 100) $y += 2000;
        return checkdate($mo, (int)$m[1], $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $m[1]) : false;
    }
    $t = strtotime($v);
    return $t ? date('Y-m-d', $t) : false;
}
function sheet_status($v)
{
    $s = strtolower(trim((string)$v));
    if ($s === '') return 'File open';
    foreach (PREV_STATUSES as $st) if ($s === strtolower($st)) return $st;
    if (strpos($s, 'not') !== false && strpos($s, 'place') !== false) return 'Not placed';
    if (strpos($s, 'place') !== false || strpos($s, 'join') !== false) return 'Placed';
    if (strpos($s, 'select') !== false) return 'Selected';
    if (strpos($s, 'refund') !== false) return 'Refund';
    if (strpos($s, 'deploy') !== false) return 'In deployment';
    if (strpos($s, 'interview') !== false) return 'Interview';
    if (strpos($s, 'close') !== false || strpos($s, 'cancel') !== false) return 'Closed';
    return 'File open';
}
/** Turn sheet rows into previous_files records. [items, errors, mapped columns, ignored columns] */
function prev_parse(array $rows)
{
    $al = prev_aliases(); $norm = function ($h) { return preg_replace('/[^a-z0-9]/', '', strtolower(trim((string)$h))); };
    $hi = null; $map = [];
    foreach (array_slice($rows, 0, 15, true) as $i => $r) {
        $m = [];
        foreach ($r as $ci => $h) { $n = $norm($h); if ($n === '') continue; foreach ($al as $k => $names) if (in_array($n, $names, true) && !in_array($k, $m, true)) { $m[$ci] = $k; break; } }
        if (in_array('full_name', $m, true) && count($m) >= 2) { $hi = $i; $map = $m; break; }
    }
    if ($hi === null) return ['No heading row found. The first row should have column names such as Date, Candidate Name, Contact, Fee.', [], [], []];
    $ignored = [];
    foreach ($rows[$hi] as $ci => $h) if (trim((string)$h) !== '' && !isset($map[$ci])) $ignored[] = trim((string)$h);
    $items = []; $errors = [];
    foreach (array_slice($rows, $hi + 1, null, true) as $i => $r) {
        $rec = [];
        foreach ($map as $ci => $k) { $v = trim((string)($r[$ci] ?? '')); if ($v === '-' || $v === '–' || $v === '—') $v = ''; $rec[$k] = $v; }
        if (($rec['full_name'] ?? '') === '') continue;
        $line = $i + 1; $err = [];
        $d = sheet_date($rec['entry_date'] ?? '');
        if ($d === false) { $err[] = 'date "' . $rec['entry_date'] . '" not understood'; $d = null; }
        $rec['entry_date'] = $d;
        foreach (['fee', 'paid_before', '_remaining'] as $k) if (isset($rec[$k]) && $rec[$k] !== '') { $n = str_replace([',', 'AED', 'aed', 'Dhs', ' '], '', $rec[$k]); if (!is_numeric($n)) { $err[] = $k === 'fee' ? 'fee "' . $rec[$k] . '" is not a number' : ($k === '_remaining' ? 'remaining' : 'paid') . ' "' . $rec[$k] . '" is not a number'; $rec[$k] = ''; } else $rec[$k] = (float)$n; }
        if (($rec['paid_before'] ?? '') === '' && ($rec['_remaining'] ?? '') !== '' && ($rec['fee'] ?? '') !== '') $rec['paid_before'] = max(0, $rec['fee'] - $rec['_remaining']);
        unset($rec['_remaining']);
        if (isset($rec['gender'])) { $g = strtolower($rec['gender']); $rec['gender'] = in_array($g, ['male', 'm'], true) ? 'Male' : (in_array($g, ['female', 'f'], true) ? 'Female' : ''); }
        $rec['job_status'] = sheet_status($rec['job_status'] ?? '');
        if (($rec['reference'] ?? '') === '') $rec['reference'] = 'self';
        foreach ($rec as $k => $v) if (is_string($v)) $rec[$k] = mb_substr($v, 0, $k === 'remarks' ? 2000 : 150);
        if ($err) $errors[$line] = $err;
        $items[$line] = $rec;
    }
    return [null, $items, $errors, ['map' => array_values($map), 'ignored' => $ignored]];
}
function prev_import_screen()
{
    $imp = $_SESSION['prev_import'] ?? null;
    echo '<div class="card form-card"><div class="card-h"><h3>' . icon('upload', 17) . ' Import previous data from your Excel sheet</h3><a class="btn ghost sm" href="register.php?t=previous">Back to previous data</a></div>'
        . '<p>Upload the sheet exactly as you keep it (.xlsx or .csv). The system reads the column names on its own: <b>f / No.</b>, <b>Date</b>, <b>Candidate Name</b>, <b>Reference</b>, <b>Contact</b>, <b>Nationality</b>, <b>Gender</b>, <b>Apply For</b>, <b>Visa Status</b>, <b>Fee</b>, <b>Paid</b>, <b>Remaining</b>, <b>HR</b>, <b>Deployment</b>, <b>Status</b> (placed / not placed / in deployment…), <b>Company</b>, <b>Remarks</b>, <b>Final Remarks</b>. Missing columns are fine.</p>'
        . '<p class="muted small">You see a check of every row first. Nothing is saved until you press Import. Rows whose phone number is already in the previous data are skipped, so the same sheet can be uploaded again safely.</p>'
        . '<form method="post" enctype="multipart/form-data" action="register.php?t=import">' . csrf_field() . '<input type="hidden" name="do" value="check"><input type="file" name="sheet" accept=".xlsx,.csv" required> <button class="btn">' . icon('search', 15) . ' Check the sheet</button></form></div>';
    if (!$imp) return;
    $n = count($imp['items']); $dup = count($imp['dupes']);
    echo '<div class="card"><div class="card-h"><h3>Check: ' . e($imp['file']) . ' · ' . $n . ' rows</h3></div>';
    echo '<p>' . icon('check', 14) . ' Columns found: <b>' . e(implode(', ', array_map(function ($k) { return $k === '_remaining' ? 'Remaining' : entdef('previous_files')['fields'][$k]['label']; }, $imp['cols']['map']))) . '</b></p>';
    if ($imp['cols']['ignored']) echo '<div class="alert warn">Ignored columns (not recognised): ' . e(implode(', ', $imp['cols']['ignored'])) . '</div>';
    if ($dup) echo '<div class="alert info">' . $dup . ' row(s) are already in the previous data (same phone) and will be skipped.</div>';
    if ($imp['errors']) {
        echo '<div class="alert bad"><b>Fix these rows in the sheet and upload it again.</b> Nothing has been saved.</div><div class="table-wrap"><table class="table compact"><thead><tr><th>Sheet row</th><th>Problem</th></tr></thead><tbody>';
        foreach (array_slice($imp['errors'], 0, 100, true) as $l => $er) echo '<tr><td>' . (int)$l . '</td><td>' . e(implode('; ', $er)) . '</td></tr>';
        echo '</tbody></table></div>';
    }
    $money = amounts_ok(); $data = [];
    foreach (array_slice($imp['items'], 0, 15, true) as $l => $r) {
        $line = [(int)$l, e($r['sheet_no'] ?? ''), e($r['entry_date'] ? dfmt($r['entry_date']) : '—'), '<b>' . e($r['full_name']) . '</b>', e($r['phone'] ?? ''), e($r['nationality'] ?? ''), e($r['applied_position'] ?? ''), badge($r['job_status'])];
        if ($money) array_push($line, isset($r['fee']) && $r['fee'] !== '' ? money($r['fee']) : '—', isset($r['paid_before']) && $r['paid_before'] !== '' ? money($r['paid_before']) : '—');
        $data[] = $line;
    }
    $head = ['Row', 'No.', 'Date', 'Candidate name', 'Contact', 'Nationality', 'Apply for', 'Job status']; if ($money) array_push($head, 'Fee', 'Paid');
    echo '<h4>First rows</h4>' . simple_table($head, $data);
    if (!$imp['errors'] && $n - $dup > 0) echo '<form method="post" action="register.php?t=import" class="form-actions">' . csrf_field() . '<input type="hidden" name="do" value="commit"><button class="btn big">' . icon('check', 16) . ' Import ' . ($n - $dup) . ' records</button></form>';
    elseif (!$imp['errors']) echo '<div class="alert ok">Everything in this sheet is already in the previous data.</div>';
    echo '</div>';
}
function prev_import_post()
{
    if (!is_post()) return;
    require_action('register', 'add');
    if (p('do') === 'check') {
        if (empty($_FILES['sheet']['tmp_name']) || !is_uploaded_file($_FILES['sheet']['tmp_name'])) { flash('Choose the Excel sheet.', 'bad'); redirect('register.php?t=import'); }
        if ($_FILES['sheet']['size'] > 15 * 1024 * 1024) { flash('The file is larger than 15 MB.', 'bad'); redirect('register.php?t=import'); }
        $rows = sheet_read($_FILES['sheet']['tmp_name'], (string)$_FILES['sheet']['name']);
        if (is_string($rows)) { flash($rows, 'bad'); redirect('register.php?t=import'); }
        list($err, $items, $errors, $cols) = prev_parse($rows);
        if ($err) { flash($err, 'bad'); redirect('register.php?t=import'); }
        if (!$items) { flash('No candidate rows found under the heading row.', 'bad'); redirect('register.php?t=import'); }
        $dupes = []; $seen = [];
        foreach ($items as $l => $r) {
            $ph = preg_replace('/\D/', '', (string)($r['phone'] ?? ''));
            if ($ph === '') continue;
            if (isset($seen[$ph]) || val('SELECT id FROM previous_files WHERE archived=0 AND phone=?', [$r['phone']])) $dupes[$l] = true;
            $seen[$ph] = true;
        }
        $_SESSION['prev_import'] = ['file' => mb_substr((string)$_FILES['sheet']['name'], 0, 80), 'items' => $items, 'errors' => $errors, 'cols' => $cols, 'dupes' => $dupes];
        redirect('register.php?t=import');
    }
    if (p('do') === 'commit') {
        $imp = $_SESSION['prev_import'] ?? null;
        if (!$imp || $imp['errors']) { flash('Check the sheet again before importing.', 'bad'); redirect('register.php?t=import'); }
        $fields = entdef('previous_files')['fields']; $n = 0;
        db()->beginTransaction();
        foreach ($imp['items'] as $l => $rec) {
            if (isset($imp['dupes'][$l])) continue;
            $data = [];
            foreach ($rec as $k => $v) if (isset($fields[$k])) $data[$k] = $v === '' ? null : $v;
            $data['entry_date'] = $data['entry_date'] ?? today();
            $data += ['ref_no' => next_number('OLD'), 'created_by' => me()['id'], 'created_at' => now(), 'archived' => 0];
            $id = ins('previous_files', $data);
            audit('import', 'previous_files', $id, null, ['file' => $imp['file'], 'row' => $l] + $data);
            $n++;
        }
        db()->commit();
        unset($_SESSION['prev_import']);
        flash($n . ' previous records imported. They are now in Open File Data.');
        redirect('register.php?t=previous');
    }
}

mod('register', ['label' => 'Open File Data', 'icon' => 'list', 'area' => 'Inside Hiring', 'order' => 2,
    'desc' => 'Every candidate file in one sheet: who entered it, HR, file done, deployment, job status and remarks — plus previous data from the old sheets. Amounts only for people chosen by the Super Admin.',
    'tabs' => [
        'all' => ['label' => 'Open File Data', 'icon' => 'list', 'post' => function ($base, $mod) { if (g('a') === 'export') register_export(); }, 'fn' => function ($base, $mod) { register_screen($base); }],
        'previous' => ['ent' => 'previous_files', 'label' => 'Previous data entry', 'icon' => 'archive', 'noimport' => true],
        'import' => ['label' => 'Import Excel sheet', 'icon' => 'upload', 'perm' => 'add', 'post' => function ($base, $mod) { prev_import_post(); }, 'fn' => function ($base, $mod) { prev_import_screen(); }],
        'online' => ['label' => 'Online entries', 'icon' => 'link', 'fn' => function ($base, $mod) {
            echo reglink_card();
            card_open(icon('link', 17) . ' Filled by candidates through the online link', '<span class="muted small">Newest first. Open a row to check the details and assign HR.</span>');
            echo online_entries_table(200);
            card_close();
        }],
    ]]);

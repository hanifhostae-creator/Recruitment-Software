<?php
// Module 3 — Business operations: HRM, CRM, POS, ERP, Projects, IT & Digital, Travel & Tour, Marriage Paybook.

$S = function ($choices, $def = null) { return ['Status', 'enum:' . $choices, 'default' => $def ?: explode('|', $choices)[0]]; };

// ================================================================ HRM
ent('employees', ['label' => 'Employees', 'prefix' => 'EMP', 'title' => 'name', 'icon' => 'id', 'log_view' => true, 'dupe' => ['emirates_id', 'passport_no'],
    'fields' => ['name' => ['Full name', 'text', 'req'], 'user_id' => ['Linked staff login (self-service)', 'user'], 'designation' => ['Designation', 'opt:designations', 'req'], 'department' => ['Department', 'opt:departments', 'req'],
        'phone' => ['Phone', 'phone'], 'email' => ['Email', 'email'], 'nationality' => ['Nationality', 'opt:nationalities'], 'joining_date' => ['Joining date', 'date'], 'basic_salary' => ['Basic salary', 'money'], 'allowances' => ['Allowances', 'money'],
        'emirates_id' => ['Emirates ID', 'text'], 'passport_no' => ['Passport number', 'text'], 'visa_expiry' => ['Visa expiry', 'date'], 'shift_id' => ['Shift', 'ref:shifts'], 'status' => $S('Active|On Leave|Resigned|Terminated'), 'notes' => ['Notes', 'textarea']],
    'list' => ['ref_no', 'name', 'designation', 'department', 'joining_date', 'status'], 'filters' => ['department', 'status', 'designation'],
    'cols' => ['Leave left' => function ($r) { return leave_balance($r['id']) . ' d'; }]]);
ent('attendance', ['label' => 'Attendance History', 'one' => 'Attendance record', 'title' => 'att_date', 'icon' => 'clock', 'order' => 'att_date DESC',
    'fields' => ['employee_id' => ['Employee', 'ref:employees', 'req'], 'att_date' => ['Date', 'date', 'req', 'default' => date('Y-m-d')], 'status' => $S('Present|Absent|Late|Half Day|On Leave|Holiday'), 'in_time' => ['In', 'time'], 'out_time' => ['Out', 'time'], 'note' => ['Note', 'text']],
    'list' => ['employee_id', 'att_date', 'status', 'in_time', 'out_time'], 'filters' => ['status', 'employee_id']]);
ent('shifts', ['label' => 'Shifts', 'title' => 'name', 'icon' => 'clock', 'fields' => ['name' => ['Shift name', 'text', 'req'], 'start_time' => ['Start', 'time', 'req'], 'end_time' => ['End', 'time', 'req'], 'days' => ['Working days', 'text', 'default' => 'Mon–Sat']], 'list' => ['name', 'start_time', 'end_time', 'days']]);
ent('overtime', ['label' => 'Overtime', 'one' => 'Overtime entry', 'title' => 'ot_date', 'icon' => 'clock',
    'fields' => ['employee_id' => ['Employee', 'ref:employees', 'req'], 'ot_date' => ['Date', 'date', 'req', 'default' => date('Y-m-d')], 'hours' => ['Hours', 'number', 'req'], 'rate' => ['Rate per hour', 'money', 'default' => 25], 'status' => $S('Pending|Approved|Rejected'), 'reason' => ['Reason', 'text']],
    'list' => ['employee_id', 'ot_date', 'hours', 'rate', 'status'], 'filters' => ['status']]);
ent('holidays', ['label' => 'Holidays', 'title' => 'name', 'icon' => 'calendar', 'order' => 'holiday_date', 'fields' => ['name' => ['Holiday', 'text', 'req'], 'holiday_date' => ['Date', 'date', 'req'], 'days' => ['Days', 'int', 'default' => 1], 'kind' => ['Type', 'enum:Public|Company', 'default' => 'Public']], 'list' => ['name', 'holiday_date', 'days', 'kind']]);
ent('leave_requests', ['label' => 'Leave Requests', 'one' => 'Leave request', 'prefix' => 'LV', 'title' => 'leave_type', 'title_ref' => true, 'icon' => 'calendar',
    'fields' => ['employee_id' => ['Employee', 'ref:employees', 'req'], 'leave_type' => ['Leave type', 'opt:leave_types', 'req'], 'date_from' => ['From', 'date', 'req'], 'date_to' => ['To', 'date', 'req'], 'days' => ['Days', 'number', 'hide'], 'reason' => ['Reason', 'text'], 'status' => ['Status', 'enum:Pending|Approved|Declined', 'hide'], 'decided_by' => ['Decided by', 'user', 'hide'], 'decision_note' => ['Decision note', 'text', 'hide']],
    'list' => ['ref_no', 'employee_id', 'leave_type', 'date_from', 'date_to', 'days', 'status'], 'filters' => ['status', 'leave_type', 'employee_id'],
    'before_save' => function (&$d, $old) { if ($d['date_to'] < $d['date_from']) return 'The end date is before the start date.'; $d['days'] = (strtotime($d['date_to']) - strtotime($d['date_from'])) / 86400 + 1; if (!$old) $d['status'] = 'Pending'; return null; },
    'can_edit' => function ($r) { return $r['status'] === 'Pending'; },
    'view' => function ($r) { echo '<div class="kv" style="margin:0 0 16px"><div class="hl"><span>Leave balance (' . date('Y') . ')</span><b>' . leave_balance($r['employee_id']) . ' days</b></div><div><span>This request</span><b>' . num($r['days']) . ' days</b></div></div>'; },
    'actions' => ['decide' => ['label' => 'Approve / decline', 'icon' => 'check-circle', 'perm' => 'approve', 'show' => function ($r) { return $r['status'] === 'Pending'; },
        'form' => function ($r) { echo '<div class="grid-form"><div class="fld"><label>Decision *</label><select name="status"><option>Approved</option><option>Declined</option></select></div><div class="fld"><label>Note</label><input name="note"></div></div><div class="form-actions"><button class="btn">Save decision</button></div>'; },
        'do' => function ($r) { $st = p('status') === 'Approved' ? 'Approved' : 'Declined'; if ($st === 'Approved' && $r['days'] > leave_balance($r['employee_id']) && $r['leave_type'] === 'Annual Leave') return 'Not enough annual leave balance.'; upd('leave_requests', $r['id'], ['status' => $st, 'decided_by' => me()['id'], 'decision_note' => p('note'), 'updated_at' => now()]); audit('decide', 'leave_requests', $r['id'], ['status' => 'Pending'], ['status' => $st], p('note')); $uid = val('SELECT user_id FROM employees WHERE id=?', [$r['employee_id']]); if ($uid) notify($uid, 'Your leave request ' . $r['ref_no'] . ' was ' . strtolower($st) . '.', 'hrm.php?t=self'); return ['msg' => 'Leave ' . strtolower($st) . '.']; }]]]);
ent('payroll', ['label' => 'Payroll', 'one' => 'Payslip', 'prefix' => 'PAY', 'title' => 'period', 'title_ref' => true, 'icon' => 'dollar', 'financial' => true,
    'fields' => ['employee_id' => ['Employee', 'ref:employees', 'req'], 'period' => ['Period (YYYY-MM)', 'text', 'req', 'default' => date('Y-m')], 'basic' => ['Basic', 'money', 'hide'], 'allowances' => ['Allowances', 'money', 'hide'],
        'overtime_amount' => ['Overtime', 'money', 'hide'], 'unpaid_days' => ['Unpaid leave / absent days', 'number', 'hide'], 'deductions' => ['Other deductions', 'money', 'default' => 0], 'net' => ['Net pay', 'money', 'hide'], 'status' => ['Status', 'enum:Draft|Approved|Paid', 'hide'], 'notes' => ['Notes', 'text']],
    'list' => ['ref_no', 'employee_id', 'period', 'net', 'status'], 'filters' => ['status', 'period'],
    'before_save' => function (&$d, $old) { $c = payroll_calc($d['employee_id'], $d['period']); $d += []; $d = array_merge($d, $c); $d['net'] = round($c['basic'] + $c['allowances'] + $c['overtime_amount'] - $c['absence_deduction'] - (float)($d['deductions'] ?? 0), 2); unset($d['absence_deduction']); if (!$old) $d['status'] = 'Draft'; if (!$old && val('SELECT id FROM payroll WHERE employee_id=? AND period=? AND archived=0', [$d['employee_id'], $d['period']])) return 'A payslip already exists for this employee and period.'; return null; },
    'can_edit' => function ($r) { return $r['status'] === 'Draft'; },
    'view' => function ($r) { payslip($r); },
    'view_after' => function ($r, $mod, $base) { payments_panel('payroll', $r['id'], $mod, $base); },
    'actions' => ['approve' => ['label' => 'Approve', 'icon' => 'check', 'perm' => 'approve', 'show' => function ($r) { return $r['status'] === 'Draft'; }, 'form' => function ($r) { echo '<p>Approve this payslip (net ' . money($r['net']) . ')?</p><button class="btn">Approve</button>'; }, 'do' => function ($r) { upd('payroll', $r['id'], ['status' => 'Approved']); audit('approve', 'payroll', $r['id']); return null; }],
        'pay' => pay_action('payroll', 'Pay salary', 'finance', function ($r) { return $r['status'] === 'Approved'; }, 'out')]]);
ent('performance_indicators', ['label' => 'Performance Indicators', 'one' => 'Indicator', 'title' => 'name', 'icon' => 'target', 'fields' => ['name' => ['Indicator', 'text', 'req'], 'department' => ['Department', 'opt:departments'], 'target' => ['Target', 'text'], 'weight' => ['Weight %', 'number']], 'list' => ['name', 'department', 'target', 'weight']]);
ent('review_cycles', ['label' => 'Performance Reviews', 'one' => 'Review', 'title' => 'cycle', 'icon' => 'star', 'fields' => ['employee_id' => ['Employee', 'ref:employees', 'req'], 'cycle' => ['Review cycle', 'text', 'req', 'default' => date('Y') . ' H2'], 'reviewer' => ['Reviewer', 'user'], 'rating' => ['Rating (1–5)', 'int'], 'strengths' => ['Strengths', 'textarea'], 'improvements' => ['Areas to improve', 'textarea'], 'status' => $S('Planned|In Progress|Completed')], 'list' => ['employee_id', 'cycle', 'reviewer', 'rating', 'status'], 'filters' => ['status']]);
ent('trainers', ['label' => 'Trainers', 'title' => 'name', 'icon' => 'user', 'fields' => ['name' => ['Name', 'text', 'req'], 'expertise' => ['Expertise', 'text'], 'phone' => ['Phone', 'phone'], 'email' => ['Email', 'email']], 'list' => ['name', 'expertise', 'phone']]);
ent('training_types', ['label' => 'Training Types', 'title' => 'name', 'icon' => 'book', 'fields' => ['name' => ['Training type', 'text', 'req'], 'description' => ['Description', 'text']], 'list' => ['name', 'description']]);
ent('trainings', ['label' => 'Trainings', 'title' => 'training_type_id', 'icon' => 'book', 'fields' => ['training_type_id' => ['Training type', 'ref:training_types', 'req'], 'trainer_id' => ['Trainer', 'ref:trainers'], 'employee_id' => ['Employee', 'ref:employees'], 'training_date' => ['Date', 'date'], 'cost' => ['Cost', 'money'], 'status' => $S('Planned|Completed|Cancelled')], 'list' => ['training_type_id', 'trainer_id', 'employee_id', 'training_date', 'status']]);
foreach ([
    ['hr_announcements', 'Announcements', 'Announcement', ['title' => ['Title', 'text', 'req'], 'body' => ['Message', 'textarea', 'req'], 'publish_date' => ['Date', 'date', 'default' => date('Y-m-d')], 'audience' => ['Audience', 'enum:All staff|Department|Management', 'default' => 'All staff']], ['title', 'publish_date', 'audience'], 'bell'],
    ['hr_awards', 'Awards', 'Award', ['employee_id' => ['Employee', 'ref:employees', 'req'], 'award' => ['Award', 'text', 'req'], 'award_date' => ['Date', 'date', 'default' => date('Y-m-d')], 'gift' => ['Gift / cash', 'text']], ['employee_id', 'award', 'award_date'], 'award'],
    ['hr_promotions', 'Promotions', 'Promotion', ['employee_id' => ['Employee', 'ref:employees', 'req'], 'from_designation' => ['From', 'text'], 'to_designation' => ['To', 'opt:designations', 'req'], 'effective' => ['Effective date', 'date', 'req'], 'note' => ['Note', 'text']], ['employee_id', 'to_designation', 'effective'], 'arrow-right'],
    ['hr_transfers', 'Transfers', 'Transfer', ['employee_id' => ['Employee', 'ref:employees', 'req'], 'from_dept' => ['From department / branch', 'text'], 'to_dept' => ['To department / branch', 'text', 'req'], 'effective' => ['Effective date', 'date', 'req']], ['employee_id', 'to_dept', 'effective'], 'arrow-right'],
    ['hr_resignations', 'Resignations', 'Resignation', ['employee_id' => ['Employee', 'ref:employees', 'req'], 'notice_date' => ['Notice date', 'date', 'req'], 'last_day' => ['Last working day', 'date', 'req'], 'reason' => ['Reason', 'text'], 'status' => ['Status', 'enum:Submitted|Accepted|Withdrawn', 'default' => 'Submitted']], ['employee_id', 'notice_date', 'last_day', 'status'], 'logout'],
    ['hr_terminations', 'Terminations', 'Termination', ['employee_id' => ['Employee', 'ref:employees', 'req'], 'term_date' => ['Date', 'date', 'req'], 'kind' => ['Type', 'enum:End of contract|Misconduct|Redundancy|Other', 'req'], 'reason' => ['Reason', 'textarea', 'req']], ['employee_id', 'term_date', 'kind'], 'x'],
    ['hr_disciplinary', 'Disciplinary Cases', 'Disciplinary case', ['employee_id' => ['Employee', 'ref:employees', 'req'], 'case_date' => ['Date', 'date', 'default' => date('Y-m-d')], 'issue' => ['Issue', 'text', 'req'], 'action' => ['Action taken', 'enum:Verbal warning|Written warning|Final warning|Suspension|Other', 'req'], 'status' => ['Status', 'enum:Open|Closed', 'default' => 'Open'], 'details' => ['Details', 'textarea']], ['employee_id', 'case_date', 'issue', 'action', 'status'], 'alert'],
    ['hr_requests', 'Employee Requests', 'Request', ['employee_id' => ['Employee', 'ref:employees', 'req'], 'kind' => ['Request type', 'enum:Salary certificate|Experience letter|NOC|Advance salary|Equipment|Other', 'req'], 'details' => ['Details', 'textarea'], 'status' => ['Status', 'enum:Open|In Progress|Done|Rejected', 'default' => 'Open']], ['employee_id', 'kind', 'status', 'created_at'], 'inbox'],
    ['hr_policies', 'Policies', 'Policy', ['title' => ['Policy', 'text', 'req'], 'body' => ['Policy text', 'textarea', 'req'], 'effective' => ['Effective date', 'date']], ['title', 'effective'], 'book'],
    ['hr_events', 'HR Events', 'Event', ['title' => ['Event', 'text', 'req'], 'event_date' => ['Date', 'date', 'req'], 'details' => ['Details', 'textarea']], ['title', 'event_date'], 'calendar'],
    ['timesheets', 'Timesheets', 'Timesheet entry', ['employee_id' => ['Employee', 'ref:employees', 'req'], 'work_date' => ['Date', 'date', 'req', 'default' => date('Y-m-d')], 'hours' => ['Hours', 'number', 'req'], 'project_id' => ['Project', 'ref:biz_projects'], 'task' => ['Task', 'text']], ['employee_id', 'work_date', 'hours', 'project_id', 'task'], 'clock'],
] as $x) ent($x[0], ['label' => $x[1], 'one' => $x[2], 'fields' => $x[3], 'list' => $x[4], 'icon' => $x[5]]);

function leave_balance($empId)
{
    $ent = (float)setting('leave_entitlement', 30);
    $used = (float)val("SELECT COALESCE(SUM(days),0) FROM leave_requests WHERE employee_id=? AND status='Approved' AND leave_type='Annual Leave' AND date_from>=? AND archived=0", [$empId, date('Y-01-01')]);
    return $ent - $used;
}
/** Payroll inputs come from HRM: salary, approved overtime, unpaid leave and absences. */
function payroll_calc($empId, $period)
{
    $e = row('SELECT * FROM employees WHERE id=?', [$empId]);
    $start = $period . '-01';
    $end = date('Y-m-t', strtotime($start));
    $ot = (float)val("SELECT COALESCE(SUM(hours*rate),0) FROM overtime WHERE employee_id=? AND status='Approved' AND ot_date BETWEEN ? AND ? AND archived=0", [$empId, $start, $end]);
    $unpaid = (float)val("SELECT COALESCE(SUM(days),0) FROM leave_requests WHERE employee_id=? AND status='Approved' AND leave_type='Unpaid Leave' AND date_from BETWEEN ? AND ? AND archived=0", [$empId, $start, $end]);
    $absent = (int)val("SELECT COUNT(*) FROM attendance WHERE employee_id=? AND status='Absent' AND att_date BETWEEN ? AND ? AND archived=0", [$empId, $start, $end]);
    $daily = ((float)$e['basic_salary']) / 30;
    return ['basic' => (float)$e['basic_salary'], 'allowances' => (float)$e['allowances'], 'overtime_amount' => round($ot, 2), 'unpaid_days' => $unpaid + $absent, 'absence_deduction' => round($daily * ($unpaid + $absent), 2)];
}
function payslip($r)
{
    $e = row('SELECT * FROM employees WHERE id=?', [$r['employee_id']]);
    $abs = round(((float)$r['basic'] / 30) * (float)$r['unpaid_days'], 2);
    card_open(icon('file-text', 17) . ' Payslip · ' . e($r['period']), '<button class="btn ghost sm no-print" data-print>' . icon('printer', 14) . ' Print</button>', 'payslip');
    echo '<p><b>' . e(setting('company_name')) . '</b><br><span class="muted small">' . e($e['name'] ?? '') . ' · ' . e($e['designation'] ?? '') . ' · ' . e($e['department'] ?? '') . '</span></p><table class="table compact"><tbody>'
        . '<tr><td>Basic salary</td><td class="num">' . money($r['basic']) . '</td></tr><tr><td>Allowances</td><td class="num">' . money($r['allowances']) . '</td></tr><tr><td>Overtime (approved)</td><td class="num">' . money($r['overtime_amount']) . '</td></tr>'
        . '<tr><td>Unpaid leave / absence (' . num($r['unpaid_days']) . ' days)</td><td class="num">− ' . money($abs) . '</td></tr><tr><td>Other deductions</td><td class="num">− ' . money($r['deductions']) . '</td></tr></tbody><tfoot><tr><td>Net pay</td><td class="num">' . money($r['net']) . '</td></tr></tfoot></table>';
    card_close();
}

mod('hrm', ['label' => 'HRM', 'icon' => 'id', 'area' => 'People', 'order' => 1, 'desc' => 'Employees, attendance, shifts, overtime, leave, payroll, performance, training and employee lifecycle.',
    'tabs' => [
        'overview' => ['label' => 'Overview', 'fn' => function ($base, $mod) { render_widgets(['hrm']); attendance_box(); $d = []; foreach (rows("SELECT department k, COUNT(*) n FROM employees WHERE archived=0 AND status='Active' GROUP BY k") as $r) $d[$r['k']] = (int)$r['n']; echo '<div class="grid g2"><div class="card"><div class="card-h"><h3>Employees by department</h3></div>' . chart_donut($d) . '</div><div class="card"><div class="card-h"><h3>Upcoming holidays &amp; events</h3></div>'; $h = rows('SELECT name t, holiday_date d FROM holidays WHERE holiday_date>=? AND archived=0 UNION ALL SELECT title, event_date FROM hr_events WHERE event_date>=? AND archived=0 ORDER BY d LIMIT 6', [today(), today()]); echo '<ul class="list-plain">'; foreach ($h as $x) echo '<li><span>' . e($x['t']) . '</span><b>' . e(dfmt($x['d'])) . '</b></li>'; echo $h ? '' : '<li class="muted">Nothing upcoming.</li>'; echo '</ul></div></div>'; }],
        'employees' => 'employees',
        'register' => ['label' => 'Staff Attendance Register', 'fn' => function ($base, $mod) {
            $from = g('from', date('Y-m-d', strtotime('-6 days'))); $to = g('to', today());
            echo '<form class="toolbar filters" method="get"><input type="hidden" name="t" value="register"><label class="small">From <input type="date" name="from" value="' . e($from) . '"></label><label class="small">To <input type="date" name="to" value="' . e($to) . '"></label><button class="btn ghost sm">Apply</button></form>';
            $data = [];
            foreach (rows('SELECT a.*, u.name FROM staff_attendance a JOIN users u ON u.id=a.user_id WHERE a.day BETWEEN ? AND ? ORDER BY a.day DESC, u.name', [$from, $to]) as $a) {
                $hrs = $a['check_out'] ? round((strtotime($a['check_out']) - strtotime($a['check_in'])) / 3600, 1) : null;
                $data[] = [e(dfmt($a['day'])), '<b>' . e($a['name']) . '</b>', e(substr($a['check_in'], 11, 5)), e($a['check_out'] ? substr($a['check_out'], 11, 5) : '—'), $hrs !== null ? $hrs . ' h' : badge('Open'), $a['marked_by'] != $a['user_id'] ? '<small class="muted">Manual · ' . e(user_name($a['marked_by'])) . '</small>' : '<small class="muted">Self</small>'];
            }
            card_open(icon('clock', 17) . ' Staff Attendance Register — all staff, all days');
            echo simple_table(['Date', 'Staff', 'Check-in', 'Check-out', 'Hours', 'Marked'], $data, 'No attendance in this period.');
            card_close();
        }],
        'attendance' => 'attendance', 'shifts' => 'shifts', 'overtime' => 'overtime', 'holidays' => 'holidays', 'leave' => 'leave_requests', 'payroll' => 'payroll',
        'kpi' => 'performance_indicators', 'reviews' => 'review_cycles', 'trainers' => 'trainers', 'trainingtypes' => 'training_types', 'trainings' => 'trainings',
        'announcements' => 'hr_announcements', 'awards' => 'hr_awards', 'promotions' => 'hr_promotions', 'transfers' => 'hr_transfers', 'resignations' => 'hr_resignations', 'terminations' => 'hr_terminations',
        'disciplinary' => 'hr_disciplinary', 'requests' => 'hr_requests', 'policies' => 'hr_policies', 'events' => 'hr_events', 'timesheets' => 'timesheets',
    ]]);
// Employee self-service: every staff member sees only their own linked record.
mod('selfservice', ['label' => 'My HR', 'icon' => 'user', 'area' => 'Home', 'order' => 5, 'page' => 'myhr.php', 'desc' => 'Your own employee record, leave and payslips.']);

// ================================================================ CRM
ent('leads', ['notify_new' => ['Marketing', 'lead'], 'label' => 'Leads', 'prefix' => 'LEAD', 'title' => 'name', 'icon' => 'user-plus', 'bl' => 'General', 'dupe' => ['phone', 'email'],
    'fields' => ['name' => ['Contact name', 'text', 'req'], 'company' => ['Company', 'text'], 'phone' => ['Phone', 'phone'], 'email' => ['Email', 'email'], 'source' => ['Source', 'opt:sources', 'req'], 'owner' => ['Owner', 'user', 'req'],
        'interest' => ['Interested in', 'opt:enquiry_categories'], 'status' => $S('New|Contacted|Qualified|Proposal|Won|Lost'), 'next_follow_up' => ['Next follow-up', 'date'], 'converted_company_id' => ['Converted to client', 'ref:companies', 'hide', 'norel' => true], 'notes' => ['Notes', 'textarea']],
    'list' => ['ref_no', 'name', 'company', 'source', 'owner', 'status', 'next_follow_up'], 'filters' => ['status', 'source', 'owner'],
    'cols' => ['Flag' => function ($r) { return !in_array($r['status'], ['Won', 'Lost'], true) && $r['next_follow_up'] && $r['next_follow_up'] < today() ? badge('Overdue') : ''; }],
    'actions' => ['convert' => ['label' => 'Convert to client', 'icon' => 'building', 'perm' => 'add', 'show' => function ($r) { return !$r['converted_company_id']; },
        'form' => function ($r) { echo '<p>Create a client company from this lead and mark the lead Won. The conversion is kept in the history.</p><div class="fld"><label>Company legal name *</label><input name="legal" required value="' . e($r['company'] ?: $r['name']) . '"></div><div class="form-actions"><button class="btn">Convert</button></div>'; },
        'do' => function ($r) { if (!p('legal')) return 'Company name required.'; $cid = ins('companies', ['ref_no' => next_number('CO'), 'legal_name' => p('legal'), 'display_name' => p('legal'), 'contact_person' => $r['name'], 'phone' => $r['phone'], 'email' => $r['email'], 'status' => 'Active', 'account_manager' => $r['owner'], 'created_by' => me()['id'], 'created_at' => now(), 'archived' => 0]); upd('leads', $r['id'], ['converted_company_id' => $cid, 'status' => 'Won', 'updated_at' => now()]); audit('convert', 'leads', $r['id'], null, ['company' => $cid]); return ['msg' => 'Lead converted to client.', 'go' => ent_url('companies', $cid)]; }]]]);
ent('crm_deals', ['label' => 'Deals', 'one' => 'Deal', 'prefix' => 'DEAL', 'title' => 'title', 'title_ref' => true, 'icon' => 'briefcase', 'bl' => 'General',
    'fields' => ['title' => ['Deal', 'text', 'req'], 'lead_id' => ['Lead', 'ref:leads'], 'company_id' => ['Client company', 'ref:companies'], 'stage' => ['Stage', 'enum:Prospecting|Qualification|Proposal|Negotiation|Won|Lost', 'req', 'default' => 'Prospecting'], 'value' => ['Value', 'money'], 'expected_close' => ['Expected close', 'date'], 'owner' => ['Owner', 'user'], 'notes' => ['Notes', 'textarea']],
    'list' => ['ref_no', 'title', 'company_id', 'stage', 'value', 'expected_close', 'owner'], 'filters' => ['stage', 'owner'],
    'after_save' => function ($id, $d, $old) { if (($d['stage'] ?? '') === 'Won' && ($old['stage'] ?? '') !== 'Won') notify_super(voice_text('admin_deal', $dv = ['name' => $d['title'] ?? ($old['title'] ?? ''), 'amount' => money($d['value'] ?? ($old['value'] ?? 0))]), ent_url('crm_deals', $id), 'payment', 'admin_deal', $dv); }]);
ent('crm_contacts', ['label' => 'Contacts', 'title' => 'name', 'icon' => 'user', 'fields' => ['name' => ['Name', 'text', 'req'], 'company_id' => ['Company', 'ref:companies'], 'role' => ['Role', 'text'], 'phone' => ['Phone', 'phone'], 'email' => ['Email', 'email']], 'list' => ['name', 'company_id', 'role', 'phone', 'email']]);
ent('proposals', ['label' => 'Proposals & Quotations', 'one' => 'Proposal', 'prefix' => 'PROP', 'title' => 'title', 'title_ref' => true, 'icon' => 'file-text',
    'fields' => ['title' => ['Title', 'text', 'req'], 'lead_id' => ['Lead', 'ref:leads'], 'company_id' => ['Company', 'ref:companies'], 'deal_id' => ['Deal', 'ref:crm_deals'], 'amount' => ['Amount', 'money'], 'valid_until' => ['Valid until', 'date'], 'status' => $S('Draft|Sent|Accepted|Rejected'), 'details' => ['Details', 'textarea'], 'file' => ['Document', 'file', 'dir' => 'crm']],
    'list' => ['ref_no', 'title', 'company_id', 'amount', 'valid_until', 'status'], 'filters' => ['status']]);
ent('crm_comms', ['label' => 'Communication Log', 'one' => 'Communication', 'title' => 'summary', 'icon' => 'message',
    'fields' => ['lead_id' => ['Lead', 'ref:leads'], 'deal_id' => ['Deal', 'ref:crm_deals'], 'company_id' => ['Company', 'ref:companies'], 'channel' => ['Channel', 'enum:Call|WhatsApp|Email|Meeting|Visit', 'req'], 'summary' => ['Summary', 'textarea', 'req'], 'comm_date' => ['Date', 'date', 'default' => date('Y-m-d')]],
    'list' => ['comm_date', 'channel', 'lead_id', 'company_id', 'summary']]);
ent('followups', ['label' => 'Follow-ups', 'one' => 'Follow-up', 'title' => 'note', 'icon' => 'clock', 'order' => "CASE status WHEN 'Done' THEN 1 ELSE 0 END, due_date",
    'fields' => ['lead_id' => ['Lead', 'ref:leads'], 'deal_id' => ['Deal', 'ref:crm_deals'], 'due_date' => ['Due date', 'date', 'req'], 'owner' => ['Owner', 'user', 'req'], 'note' => ['What to do', 'text', 'req'], 'status' => $S('Open|Done')],
    'list' => ['due_date', 'note', 'lead_id', 'owner', 'status'], 'filters' => ['status', 'owner'],
    'cols' => ['Flag' => function ($r) { return $r['status'] === 'Open' && $r['due_date'] < today() ? badge('Overdue') : ''; }]]);

mod('crm', ['label' => 'CRM', 'icon' => 'briefcase', 'area' => 'Sales & Marketing', 'order' => 2, 'desc' => 'Leads, pipeline and deals, contacts, proposals, communication logs, follow-ups and conversion.',
    'tabs' => ['pipeline' => ['label' => 'Pipeline', 'fn' => function ($base, $mod) {
        render_widgets(['crm']);
        echo '<div class="kanban">';
        foreach (['Prospecting', 'Qualification', 'Proposal', 'Negotiation', 'Won', 'Lost'] as $st) {
            $ds = rows('SELECT * FROM crm_deals WHERE stage=? AND archived=0 ORDER BY id DESC', [$st]);
            echo '<div class="kcol"><h4>' . e($st) . ' <span class="count">' . count($ds) . '</span></h4>';
            foreach ($ds as $d) echo '<a class="kcard" href="' . e(ent_url('crm_deals', $d['id'])) . '"><b>' . e($d['title']) . '</b><small>' . e(ent_title('companies', $d['company_id']) ?: ent_title('leads', $d['lead_id'])) . '</small><br><span class="chip">' . money($d['value']) . '</span> <small class="muted">' . e($d['business_line']) . '</small></a>';
            echo '</div>';
        }
        echo '</div>';
    }], 'leads' => 'leads', 'deals' => 'crm_deals', 'contacts' => 'crm_contacts', 'proposals' => 'proposals', 'comms' => 'crm_comms', 'followups' => 'followups']]);

// ================================================================ POS
ent('pos_products', ['label' => 'Products', 'one' => 'Product', 'title' => 'name', 'icon' => 'box', 'bl' => 'General', 'dupe' => ['barcode'],
    'fields' => ['name' => ['Product / service', 'text', 'req'], 'barcode' => ['Barcode / SKU', 'text', 'req'], 'price' => ['Price', 'money', 'req'], 'stock' => ['Stock', 'number', 'default' => 0], 'active' => ['Active', 'bool', 'default' => 1]],
    'list' => ['name', 'barcode', 'price', 'stock', 'business_line', 'active']]);
ent('pos_sales', ['label' => 'Sales', 'one' => 'Sale', 'prefix' => 'SALE', 'icon' => 'cart', 'bl' => 'General', 'financial' => true,
    'fields' => ['sale_date' => ['Date', 'date', 'req', 'default' => date('Y-m-d')], 'customer' => ['Customer', 'text'], 'pay_method' => ['Payment method', 'opt:payment_methods', 'req'], 'total' => ['Total', 'money', 'hide'], 'note' => ['Note', 'text']],
    'list' => ['ref_no', 'sale_date', 'customer', 'business_line', 'total'], 'filters' => [],
    'view_after' => function ($r, $mod, $base) { payments_panel('pos_sales', $r['id'], $mod, $base); },
    'actions' => ['pay' => pay_action('pos_sales', 'Take payment', 'add', function ($r) { return paid_total('pos_sales', $r['id']) < $r['total'] - 0.005; })]]);
ent('pos_sale_items', ['label' => 'Sale Items', 'one' => 'Sale item', 'title' => 'product_id', 'icon' => 'tag',
    'fields' => ['sale_id' => ['Sale', 'ref:pos_sales', 'req'], 'product_id' => ['Product', 'ref:pos_products', 'req'], 'qty' => ['Quantity', 'number', 'req', 'default' => 1], 'price' => ['Unit price (blank = list price)', 'money'], 'line_total' => ['Line total', 'money', 'hide']],
    'list' => ['sale_id', 'product_id', 'qty', 'price', 'line_total'],
    'before_save' => function (&$d, $old) { if (!$d['price']) $d['price'] = (float)val('SELECT price FROM pos_products WHERE id=?', [$d['product_id']]); $d['line_total'] = round($d['qty'] * $d['price'], 2); return null; },
    'after_save' => function ($id, $d, $old) { q('UPDATE pos_sales SET total=(SELECT COALESCE(SUM(line_total),0) FROM pos_sale_items WHERE sale_id=? AND archived=0) WHERE id=?', [$d['sale_id'], $d['sale_id']]); if (!$old) q('UPDATE pos_products SET stock=COALESCE(stock,0)-? WHERE id=?', [$d['qty'], $d['product_id']]); }]);
mod('pos', ['label' => 'POS', 'icon' => 'cart', 'area' => 'Sales & Marketing', 'order' => 3, 'desc' => 'Sales per business line, sale items, barcode labels and top-selling items.',
    'tabs' => ['sales' => 'pos_sales', 'items' => 'pos_sale_items', 'products' => 'pos_products',
        'labels' => ['label' => 'Barcode labels', 'fn' => function ($base, $mod) { echo '<p class="no-print"><button class="btn ghost" data-print>' . icon('printer', 15) . ' Print labels</button></p><div class="label-grid">'; foreach (rows('SELECT * FROM pos_products WHERE archived=0 AND active=1') as $p) echo '<div class="lbl"><b>' . e($p['name']) . '</b>' . barcode39($p['barcode']) . '<div>' . e($p['barcode']) . ' · ' . money($p['price']) . '</div></div>'; echo '</div>'; }],
        'top' => ['label' => 'Top selling', 'fn' => function ($base, $mod) { $t = []; foreach (rows('SELECT p.name, SUM(i.qty) q, SUM(i.line_total) v FROM pos_sale_items i JOIN pos_products p ON p.id=i.product_id WHERE i.archived=0 GROUP BY p.id ORDER BY v DESC LIMIT 10') as $r) $t[$r['name']] = (float)$r['v']; $bl = []; foreach (rows('SELECT business_line k, SUM(total) v FROM pos_sales WHERE archived=0 GROUP BY k') as $r) $bl[$r['k']] = (float)$r['v']; echo '<div class="grid g2"><div class="card"><div class="card-h"><h3>Top-selling items (value)</h3></div>' . chart_bars($t, 'money') . '</div><div class="card"><div class="card-h"><h3>Sales by business line</h3></div>' . chart_donut($bl) . '</div></div>'; }]]]);

// ================================================================ ERP & Operations
ent('contract_types', ['label' => 'Contract Types', 'one' => 'Contract type', 'title' => 'name', 'icon' => 'tag', 'fields' => ['name' => ['Type', 'text', 'req'], 'description' => ['Description', 'text']], 'list' => ['name', 'description']]);
ent('contracts', ['label' => 'Contracts', 'prefix' => 'CTR', 'title' => 'title', 'title_ref' => true, 'icon' => 'file-text', 'bl' => 'General',
    'fields' => ['title' => ['Title', 'text', 'req'], 'contract_type_id' => ['Contract type', 'ref:contract_types', 'req'], 'party' => ['Other party', 'text', 'req'], 'company_id' => ['Client company', 'ref:companies'], 'supplier_id' => ['Supplier', 'ref:suppliers'], 'start_date' => ['Start', 'date'], 'end_date' => ['End', 'date'], 'value' => ['Value', 'money'], 'status' => $S('Draft|Active|Expired|Terminated', 'Active'), 'file' => ['Signed file', 'file', 'dir' => 'contracts']],
    'list' => ['ref_no', 'title', 'contract_type_id', 'party', 'end_date', 'value', 'status'], 'filters' => ['status', 'contract_type_id'],
    'cols' => ['Expiry' => function ($r) { return $r['end_date'] && $r['end_date'] < date('Y-m-d', strtotime('+30 days')) && $r['status'] === 'Active' ? badge('Renew soon') : ''; }]]);
ent('suppliers', ['label' => 'Suppliers', 'title' => 'name', 'icon' => 'truck', 'fields' => ['name' => ['Supplier', 'text', 'req'], 'category' => ['Category', 'text'], 'contact' => ['Contact', 'text'], 'phone' => ['Phone', 'phone'], 'email' => ['Email', 'email'], 'trn' => ['TRN / VAT number', 'text'], 'status' => $S('Active|Inactive')], 'list' => ['name', 'category', 'contact', 'phone', 'status']]);
ent('vendor_bills', ['label' => 'Vendor Bills', 'one' => 'Vendor bill', 'prefix' => 'BILL', 'icon' => 'file', 'financial' => true,
    'fields' => ['supplier_id' => ['Supplier', 'ref:suppliers', 'req'], 'bill_no' => ['Supplier bill number', 'text', 'req'], 'bill_date' => ['Bill date', 'date', 'req', 'default' => date('Y-m-d')], 'due_date' => ['Due date', 'date'], 'amount' => ['Amount', 'money', 'req'], 'po_id' => ['Purchase order', 'ref:purchase_orders'], 'file' => ['Bill file', 'file', 'dir' => 'bills'], 'notes' => ['Notes', 'text']],
    'list' => ['ref_no', 'supplier_id', 'bill_no', 'bill_date', 'due_date', 'amount'], 'filters' => ['supplier_id'],
    'cols' => ['Status' => function ($r) { $pd = paid_total('vendor_bills', $r['id'], 'out'); return badge($pd >= $r['amount'] - 0.005 ? 'Paid' : ($pd > 0 ? 'Partially paid' : ($r['due_date'] && $r['due_date'] < today() ? 'Overdue' : 'Pending'))); }],
    'view_after' => function ($r, $mod, $base) { payments_panel('vendor_bills', $r['id'], $mod, $base); },
    'actions' => ['pay' => pay_action('vendor_bills', 'Pay bill', 'finance', function ($r) { return paid_total('vendor_bills', $r['id'], 'out') < $r['amount'] - 0.005; }, 'out')]]);
ent('purchase_requests', ['label' => 'Purchase Requests', 'one' => 'Purchase request', 'prefix' => 'PR', 'title' => 'item', 'title_ref' => true, 'icon' => 'clipboard',
    'fields' => ['item' => ['Item / service', 'text', 'req'], 'qty' => ['Quantity', 'number', 'req', 'default' => 1], 'est_cost' => ['Estimated cost', 'money'], 'requested_by' => ['Requested by', 'user', 'req'], 'reason' => ['Reason', 'text', 'req'], 'status' => ['Status', 'enum:Pending|Approved|Rejected', 'hide'], 'decided_by' => ['Approved / rejected by', 'user', 'hide']],
    'list' => ['ref_no', 'item', 'qty', 'est_cost', 'requested_by', 'status'], 'filters' => ['status'],
    'before_save' => function (&$d, $old) { if (!$old) $d['status'] = 'Pending'; return null; },
    'actions' => ['decide' => ['label' => 'Approve / reject', 'icon' => 'check-circle', 'perm' => 'approve', 'show' => function ($r) { return $r['status'] === 'Pending'; }, 'form' => function ($r) { echo '<div class="grid-form"><div class="fld"><label>Decision</label><select name="status"><option>Approved</option><option>Rejected</option></select></div><div class="fld"><label>Note</label><input name="note"></div></div><div class="form-actions"><button class="btn">Save</button></div>'; },
        'do' => function ($r) { $st = p('status') === 'Approved' ? 'Approved' : 'Rejected'; upd('purchase_requests', $r['id'], ['status' => $st, 'decided_by' => me()['id'], 'updated_at' => now()]); audit('decide', 'purchase_requests', $r['id'], ['status' => 'Pending'], ['status' => $st], p('note')); return null; }]]]);
ent('purchase_orders', ['label' => 'Purchase Orders', 'one' => 'Purchase order', 'prefix' => 'PO', 'icon' => 'cart',
    'fields' => ['supplier_id' => ['Supplier', 'ref:suppliers', 'req'], 'pr_id' => ['Purchase request', 'ref:purchase_requests'], 'item' => ['Item', 'text', 'req'], 'qty' => ['Quantity', 'number', 'req'], 'unit_cost' => ['Unit cost', 'money', 'req'], 'total' => ['Total', 'money', 'hide'], 'expected' => ['Expected delivery', 'date'], 'status' => $S('Ordered|Received|Cancelled')],
    'list' => ['ref_no', 'supplier_id', 'item', 'qty', 'total', 'expected', 'status'], 'filters' => ['status', 'supplier_id'],
    'before_save' => function (&$d, $old) { if (!empty($d['pr_id']) && val('SELECT status FROM purchase_requests WHERE id=?', [$d['pr_id']]) !== 'Approved') return 'The purchase request must be approved first.'; $d['total'] = round($d['qty'] * $d['unit_cost'], 2); return null; }]);
ent('purchase_returns', ['label' => 'Purchase Returns', 'one' => 'Purchase return', 'prefix' => 'PRET', 'icon' => 'refresh', 'immutable' => true,
    'fields' => ['po_id' => ['Purchase order', 'ref:purchase_orders', 'req'], 'return_date' => ['Date', 'date', 'req', 'default' => date('Y-m-d')], 'qty' => ['Quantity returned', 'number', 'req'], 'reason' => ['Reason', 'text', 'req']], 'list' => ['ref_no', 'po_id', 'return_date', 'qty', 'reason']]);
ent('warehouses', ['label' => 'Warehouses', 'title' => 'name', 'icon' => 'building', 'fields' => ['name' => ['Warehouse', 'text', 'req'], 'location' => ['Location', 'text'], 'manager' => ['Manager', 'user']], 'list' => ['name', 'location', 'manager']]);
ent('inventory_items', ['label' => 'Inventory', 'one' => 'Inventory item', 'title' => 'item', 'icon' => 'box',
    'fields' => ['item' => ['Item', 'text', 'req'], 'sku' => ['SKU', 'text', 'req'], 'warehouse_id' => ['Warehouse', 'ref:warehouses', 'req'], 'qty' => ['Quantity on hand', 'number', 'default' => 0], 'unit' => ['Unit', 'text', 'default' => 'pcs'], 'reorder_level' => ['Reorder level', 'number', 'default' => 0]],
    'list' => ['item', 'sku', 'warehouse_id', 'qty', 'unit'], 'filters' => ['warehouse_id'],
    'cols' => ['Alert' => function ($r) { return $r['qty'] <= $r['reorder_level'] ? badge('Reorder') : ''; }]]);
ent('stock_movements', ['label' => 'Stock Movements', 'one' => 'Stock movement', 'title' => 'kind', 'icon' => 'activity', 'immutable' => true,
    'fields' => ['item_id' => ['Item', 'ref:inventory_items', 'req'], 'kind' => ['Movement', 'enum:In|Out|Adjustment', 'req'], 'qty' => ['Quantity', 'number', 'req'], 'move_date' => ['Date', 'date', 'default' => date('Y-m-d')], 'note' => ['Note', 'text']],
    'list' => ['item_id', 'kind', 'qty', 'move_date', 'note'],
    'before_save' => function (&$d, $old) { $q = (float)val('SELECT qty FROM inventory_items WHERE id=?', [$d['item_id']]); if ($d['kind'] === 'Out' && $d['qty'] > $q) return 'Not enough stock (' . num($q) . ' on hand).'; return null; },
    'after_save' => function ($id, $d, $old) { $delta = $d['kind'] === 'Out' ? -$d['qty'] : $d['qty']; if ($d['kind'] === 'Adjustment') q('UPDATE inventory_items SET qty=? WHERE id=?', [$d['qty'], $d['item_id']]); else q('UPDATE inventory_items SET qty=qty+? WHERE id=?', [$delta, $d['item_id']]); }]);
ent('stock_transfers', ['label' => 'Stock Transfers', 'one' => 'Stock transfer', 'prefix' => 'TRF', 'icon' => 'truck', 'immutable' => true,
    'fields' => ['item_id' => ['Item (source)', 'ref:inventory_items', 'req'], 'to_warehouse_id' => ['To warehouse', 'ref:warehouses', 'req', 'norel' => true], 'qty' => ['Quantity', 'number', 'req'], 'transfer_date' => ['Date', 'date', 'default' => date('Y-m-d')], 'note' => ['Note', 'text']],
    'list' => ['ref_no', 'item_id', 'to_warehouse_id', 'qty', 'transfer_date'],
    'before_save' => function (&$d, $old) { $it = row('SELECT * FROM inventory_items WHERE id=?', [$d['item_id']]); if (!$it) return 'Item not found.'; if ((int)$it['warehouse_id'] === (int)$d['to_warehouse_id']) return 'Choose a different warehouse.'; if ($d['qty'] > $it['qty']) return 'Not enough stock to transfer.'; return null; },
    'after_save' => function ($id, $d, $old) { $it = row('SELECT * FROM inventory_items WHERE id=?', [$d['item_id']]); q('UPDATE inventory_items SET qty=qty-? WHERE id=?', [$d['qty'], $it['id']]); $t = val('SELECT id FROM inventory_items WHERE sku=? AND warehouse_id=? AND archived=0', [$it['sku'], $d['to_warehouse_id']]); if ($t) q('UPDATE inventory_items SET qty=qty+? WHERE id=?', [$d['qty'], $t]); else ins('inventory_items', ['item' => $it['item'], 'sku' => $it['sku'], 'warehouse_id' => $d['to_warehouse_id'], 'qty' => $d['qty'], 'unit' => $it['unit'], 'reorder_level' => $it['reorder_level'], 'created_at' => now(), 'archived' => 0]); }]);
ent('assets', ['label' => 'Assets', 'prefix' => 'AST', 'title' => 'name', 'icon' => 'monitor', 'fields' => ['name' => ['Asset', 'text', 'req'], 'category' => ['Category', 'enum:Laptop|Phone|Vehicle|Furniture|Equipment|Other', 'req'], 'serial' => ['Serial number', 'text'], 'assigned_to' => ['Assigned to', 'user'], 'purchase_date' => ['Purchase date', 'date'], 'value' => ['Value', 'money'], 'status' => $S('In Use|In Store|Under Repair|Disposed')], 'list' => ['ref_no', 'name', 'category', 'assigned_to', 'status'], 'filters' => ['category', 'status', 'assigned_to']]);
ent('work_orders', ['label' => 'Work Orders', 'one' => 'Work order', 'prefix' => 'WO', 'title' => 'title', 'title_ref' => true, 'icon' => 'settings',
    'fields' => ['title' => ['Work', 'text', 'req'], 'asset_id' => ['Asset', 'ref:assets'], 'assigned_to' => ['Assigned to', 'user'], 'due_date' => ['Due', 'date'], 'delivered_on' => ['Delivered on', 'date'], 'cost' => ['Cost', 'money'], 'status' => $S('Open|In Progress|Delivered|Cancelled'), 'details' => ['Details', 'textarea']],
    'list' => ['ref_no', 'title', 'asset_id', 'assigned_to', 'due_date', 'cost', 'status'], 'filters' => ['status']]);
mod('erp', ['label' => 'ERP & Operations', 'icon' => 'layers', 'area' => 'Operations', 'order' => 1, 'desc' => 'Contracts, suppliers and bills, purchasing, warehouses and inventory, assets and work orders.',
    'tabs' => ['contracts' => 'contracts', 'ctypes' => 'contract_types', 'suppliers' => 'suppliers', 'bills' => 'vendor_bills', 'prs' => 'purchase_requests', 'pos' => 'purchase_orders', 'preturns' => 'purchase_returns', 'warehouses' => 'warehouses', 'inventory' => 'inventory_items', 'moves' => 'stock_movements', 'transfers' => 'stock_transfers', 'assets' => 'assets', 'workorders' => 'work_orders']]);

// ================================================================ Projects
ent('biz_projects', ['label' => 'Projects', 'one' => 'Project', 'prefix' => 'PRJ', 'title' => 'name', 'title_ref' => true, 'icon' => 'folder', 'bl' => 'General',
    'fields' => ['name' => ['Project', 'text', 'req'], 'company_id' => ['Client', 'ref:companies'], 'manager' => ['Manager', 'user', 'req'], 'start_date' => ['Start', 'date'], 'end_date' => ['End', 'date'], 'budget' => ['Budget', 'money'], 'status' => $S('Planned|Active|On Hold|Completed|Cancelled', 'Active'), 'description' => ['Description', 'textarea']],
    'list' => ['ref_no', 'name', 'company_id', 'manager', 'end_date', 'status'], 'filters' => ['status', 'manager'],
    'cols' => ['Completion' => function ($r) { return progress(project_completion('project_id', $r['id'])); }],
    'view' => function ($r) { $t = row("SELECT COALESCE(SUM(hours),0) h, COALESCE(SUM(cost),0) c, COUNT(*) n, SUM(status='Done') d FROM biz_tasks WHERE project_id=? AND archived=0", [$r['id']]); echo '<div class="kv" style="margin:0 0 16px"><div class="hl"><span>Completion (from tasks)</span><b>' . project_completion('project_id', $r['id']) . '%</b></div><div><span>Tasks done</span><b>' . (int)$t['d'] . ' / ' . (int)$t['n'] . '</b></div><div><span>Hours</span><b>' . num($t['h']) . '</b></div><div><span>Cost</span><b>' . money($t['c']) . '</b></div><div><span>Budget left</span><b>' . money($r['budget'] - $t['c']) . '</b></div></div>'; }]);
ent('biz_milestones', ['label' => 'Milestones', 'one' => 'Milestone', 'title' => 'name', 'icon' => 'target',
    'fields' => ['project_id' => ['Project', 'ref:biz_projects', 'req'], 'name' => ['Milestone', 'text', 'req'], 'due_date' => ['Due', 'date'], 'is_goal' => ['Goal milestone', 'bool']],
    'list' => ['project_id', 'name', 'due_date', 'is_goal'], 'cols' => ['Completion (tasks only)' => function ($r) { return progress(project_completion('milestone_id', $r['id'])); }]]);
ent('biz_tasks', ['label' => 'Tasks', 'one' => 'Project task', 'title' => 'title', 'icon' => 'check',
    'fields' => ['project_id' => ['Project', 'ref:biz_projects', 'req'], 'milestone_id' => ['Milestone', 'ref:biz_milestones'], 'title' => ['Task', 'text', 'req'], 'assignee' => ['Assignee', 'user'], 'status' => $S('To Do|In Progress|Done'), 'due_date' => ['Due', 'date'], 'hours' => ['Hours spent', 'number'], 'cost' => ['Cost', 'money']],
    'list' => ['title', 'project_id', 'milestone_id', 'assignee', 'status', 'due_date', 'hours'], 'filters' => ['status', 'project_id', 'assignee']]);
ent('biz_bugs', ['label' => 'Bug Register', 'one' => 'Bug', 'prefix' => 'BUG', 'title' => 'title', 'title_ref' => true, 'icon' => 'alert',
    'fields' => ['project_id' => ['Project', 'ref:biz_projects'], 'it_project_id' => ['IT project', 'ref:it_projects'], 'title' => ['Bug', 'text', 'req'], 'severity' => ['Severity', 'enum:Low|Medium|High|Critical', 'default' => 'Medium'], 'assigned_to' => ['Assigned to', 'user'], 'status' => $S('Open|In Progress|Fixed|Closed'), 'steps' => ['Steps to reproduce', 'textarea']],
    'list' => ['ref_no', 'title', 'project_id', 'it_project_id', 'severity', 'assigned_to', 'status'], 'filters' => ['status', 'severity']]);
function project_completion($col, $id) { $t = row("SELECT COUNT(*) n, SUM(status='Done') d FROM biz_tasks WHERE $col=? AND archived=0", [$id]); return $t['n'] ? (int)round($t['d'] / $t['n'] * 100) : 0; }
mod('projects', ['label' => 'Projects', 'icon' => 'folder', 'area' => 'Operations', 'order' => 2, 'desc' => 'Business-line tagged projects with milestones (completion from tasks), time and cost tracking and a bug register.',
    'tabs' => ['projects' => 'biz_projects', 'milestones' => 'biz_milestones', 'tasks' => 'biz_tasks', 'bugs' => 'biz_bugs']]);

// ================================================================ IT & Digital
const IT_STAGES = ['Lead', 'Discovery', 'Quotation', 'Approval & Contract', 'Milestones', 'Testing & UAT', 'Deployment', 'Support & Renewal'];
ent('it_services', ['label' => 'Service Catalogue', 'one' => 'Service', 'title' => 'name', 'icon' => 'layers', 'fields' => ['name' => ['Service', 'text', 'req'], 'category' => ['Category', 'enum:Website|E-commerce|SEO|Social Media|Branding|Hosting|Software|Other', 'req'], 'price_from' => ['Price from', 'money'], 'description' => ['Description', 'textarea'], 'active' => ['Active', 'bool', 'default' => 1]], 'list' => ['name', 'category', 'price_from', 'active']]);
ent('it_projects', ['label' => 'IT Projects', 'one' => 'IT project', 'prefix' => 'ITP', 'title' => 'name', 'title_ref' => true, 'icon' => 'code', 'bl' => 'General',
    'fields' => ['name' => ['Project', 'text', 'req'], 'company_id' => ['Client', 'ref:companies'], 'client_name' => ['Client name (if not a company)', 'text'], 'service_id' => ['Service', 'ref:it_services'], 'stage' => ['Lifecycle stage', 'enum:' . implode('|', IT_STAGES), 'hide'],
        'value' => ['Contract value', 'money'], 'manager' => ['Manager', 'user'], 'start_date' => ['Start', 'date'], 'renewal_date' => ['Renewal date', 'date'], 'description' => ['Scope', 'textarea']],
    'list' => ['ref_no', 'name', 'company_id', 'service_id', 'stage', 'value', 'manager'], 'filters' => ['stage', 'manager'],
    'cols' => ['Completion' => function ($r) { $t = row("SELECT COUNT(*) n, SUM(status='Done') d FROM it_tasks WHERE it_project_id=? AND archived=0", [$r['id']]); return progress($t['n'] ? $t['d'] / $t['n'] * 100 : 0); }],
    'before_save' => function (&$d, $old) { if (!$old) $d['stage'] = 'Lead'; return null; },
    'view' => function ($r) { $i = array_search($r['stage'], IT_STAGES, true); card_open(icon('activity', 17) . ' Lifecycle'); echo '<div class="journey">'; foreach (IT_STAGES as $k => $s) echo '<div class="jstep' . ($k <= $i ? ' done' : '') . ($k === $i ? ' cur' : '') . '"><i>' . ($k <= $i ? '✓' : $k + 1) . '</i>' . e($s) . '</div>'; echo '</div>'; $ms = []; foreach (rows("SELECT milestone, COUNT(*) n, SUM(status='Done') d FROM it_tasks WHERE it_project_id=? AND archived=0 GROUP BY milestone", [$r['id']]) as $m) $ms[] = [e($m['milestone'] ?: 'General'), (int)$m['d'] . ' / ' . (int)$m['n'], progress($m['n'] ? $m['d'] / $m['n'] * 100 : 0)]; echo '<h4 style="margin-top:14px">Milestones (completion from tasks only)</h4>' . simple_table(['Milestone', 'Tasks done', 'Completion'], $ms, 'No tasks yet.'); card_close(); },
    'actions' => ['advance' => ['label' => 'Advance stage', 'icon' => 'arrow-right', 'perm' => 'edit', 'show' => function ($r) { return $r['stage'] !== end($GLOBALS['_it']); },
        'form' => function ($r) { $i = array_search($r['stage'], IT_STAGES, true); echo '<div class="grid-form"><div class="fld"><label>Next stage</label><select name="stage">'; foreach (IT_STAGES as $k => $s) if ($k > $i) echo '<option>' . e($s) . '</option>'; echo '</select></div><div class="fld"><label>Note</label><input name="note"></div></div><div class="form-actions"><button class="btn">Advance</button></div>'; },
        'do' => function ($r) { if (p('stage') === 'Deployment' && val("SELECT COUNT(*) FROM client_approvals WHERE it_project_id=? AND status='Approved'", [$r['id']]) == 0) return 'Record a client approval (UAT sign-off) before deployment.'; return stage_advance('it_projects', $r['id'], p('stage'), p('note')); }]]]);
$GLOBALS['_it'] = IT_STAGES;
ent('it_tasks', ['label' => 'IT Tasks', 'one' => 'IT task', 'title' => 'title', 'icon' => 'check',
    'fields' => ['it_project_id' => ['IT project', 'ref:it_projects', 'req'], 'milestone' => ['Milestone', 'text'], 'title' => ['Task', 'text', 'req'], 'assignee' => ['Assignee', 'user'], 'status' => $S('To Do|In Progress|Done'), 'hours' => ['Hours', 'number'], 'cost' => ['Cost', 'money'], 'due_date' => ['Due', 'date']],
    'list' => ['title', 'it_project_id', 'milestone', 'assignee', 'status', 'hours', 'cost'], 'filters' => ['status', 'it_project_id']]);
ent('change_requests', ['label' => 'Change Requests', 'one' => 'Change request', 'prefix' => 'CR', 'title' => 'title', 'title_ref' => true, 'icon' => 'edit',
    'fields' => ['it_project_id' => ['IT project', 'ref:it_projects', 'req'], 'title' => ['Change', 'text', 'req'], 'impact' => ['Impact', 'textarea'], 'extra_cost' => ['Extra cost', 'money'], 'extra_days' => ['Extra days', 'int'], 'status' => $S('Requested|Approved|Rejected|Done')],
    'list' => ['ref_no', 'title', 'it_project_id', 'extra_cost', 'status'], 'filters' => ['status']]);
ent('client_approvals', ['label' => 'Client Approvals', 'one' => 'Client approval', 'title' => 'item', 'icon' => 'check-circle',
    'fields' => ['it_project_id' => ['IT project', 'ref:it_projects', 'req'], 'item' => ['Item for approval', 'text', 'req'], 'approved_by' => ['Approved by (client)', 'text'], 'approval_date' => ['Date', 'date'], 'status' => $S('Pending|Approved|Changes Requested'), 'notes' => ['Notes', 'text']],
    'list' => ['it_project_id', 'item', 'approved_by', 'approval_date', 'status']]);
ent('support_tickets', ['notify_new' => ['IT', 'task'], 'label' => 'Support Tickets', 'one' => 'Ticket', 'prefix' => 'TKT', 'title' => 'subject', 'title_ref' => true, 'icon' => 'headphones',
    'fields' => ['subject' => ['Subject', 'text', 'req'], 'company_id' => ['Client', 'ref:companies'], 'it_project_id' => ['IT project', 'ref:it_projects'], 'requester' => ['Requester', 'text'], 'priority' => ['Priority', 'enum:Low|Normal|High|Urgent', 'default' => 'Normal'], 'assigned_to' => ['Assigned to', 'user'], 'status' => $S('Open|In Progress|Waiting|Resolved|Closed'), 'details' => ['Details', 'textarea', 'req'], 'resolution' => ['Resolution', 'textarea']],
    'list' => ['ref_no', 'subject', 'company_id', 'priority', 'assigned_to', 'status'], 'filters' => ['status', 'priority', 'assigned_to']]);
ent('content_calendar', ['label' => 'Campaign & Content Calendar', 'one' => 'Content item', 'title' => 'title', 'icon' => 'calendar', 'bl' => 'Marketing', 'order' => 'publish_date',
    'fields' => ['title' => ['Content', 'text', 'req'], 'platform' => ['Platform', 'opt:platforms', 'req'], 'publish_date' => ['Publish date', 'date', 'req'], 'campaign_id' => ['Campaign', 'ref:campaigns'], 'company_id' => ['For client', 'ref:companies'], 'owner' => ['Owner', 'user'], 'status' => $S('Idea|In Production|Scheduled|Published')],
    'list' => ['publish_date', 'title', 'platform', 'company_id', 'owner', 'status'], 'filters' => ['status', 'platform']]);
mod('it', ['label' => 'IT & Digital', 'icon' => 'code', 'area' => 'Operations', 'order' => 3, 'desc' => 'Service catalogue, project lifecycle, milestones and tasks, change requests, client approvals, support tickets and content calendar.',
    'tabs' => ['dash' => ['label' => 'Dashboard', 'fn' => function ($base, $mod) { render_widgets(['it']); $s = []; foreach (IT_STAGES as $st) $s[$st] = (int)val('SELECT COUNT(*) FROM it_projects WHERE stage=? AND archived=0', [$st]); echo '<div class="grid g2"><div class="card"><div class="card-h"><h3>Projects by lifecycle stage</h3></div>' . chart_bars($s) . '</div><div class="card"><div class="card-h"><h3>Tickets by status</h3></div>'; $t = []; foreach (rows('SELECT status k, COUNT(*) n FROM support_tickets WHERE archived=0 GROUP BY k') as $r) $t[$r['k']] = (int)$r['n']; echo chart_donut($t) . '</div></div>'; }],
        'services' => 'it_services', 'projects' => 'it_projects', 'tasks' => 'it_tasks', 'changes' => 'change_requests', 'approvals' => 'client_approvals', 'tickets' => 'support_tickets', 'content' => 'content_calendar', 'bugs' => ['label' => 'Bugs', 'ent' => 'biz_bugs', 'nohome' => true]]]);

// ================================================================ Travel & Tour
opt_defaults('travel_services', ['Air ticket', 'Umrah package', 'Hajj package', 'UAE visit visa', 'Visa change / extension', 'Inside Dubai tour', 'Desert safari', 'City tour', 'Holiday package', 'Hotel booking', 'Airport transfer', 'Travel insurance']);
opt_defaults('travel_item_types', ['Air ticket', 'Hotel', 'Holiday / tour package', 'Umrah package', 'Visa', 'Car / transport', 'Airport transfer', 'Tour / activity', 'Travel insurance', 'Service fee', 'Other']);
opt_defaults('travel_lost_reasons', ['Price too high', 'Booked elsewhere', 'No reply', 'Travel postponed', 'Visa refused', 'Not interested']);
const TRAVEL_LEAD_STAGES = 'New|Contacted|Under Discussion|Quoted|Booked|Lost';
ent('travel_packages', ['label' => 'Packages', 'one' => 'Package', 'prefix' => 'PKG', 'title' => 'name', 'icon' => 'globe',
    'fields' => ['name' => ['Package', 'text', 'req'], 'service' => ['Service', 'opt:travel_services', 'req'], 'destination' => ['Destination', 'text', 'req'], 'days' => ['Days', 'int'],
        'price' => ['Selling price (per person)', 'money', 'req'], 'cost' => ['Our cost (per person)', 'money'], 'valid_until' => ['Valid until', 'date'], 'inclusions' => ['Inclusions', 'textarea'], 'status' => $S('Active|Inactive')],
    'list' => ['ref_no', 'name', 'service', 'destination', 'days', 'price', 'status'], 'filters' => ['service', 'status'],
    'cols' => ['Margin' => function ($r) { return $r['price'] ? money($r['price'] - $r['cost']) . ' · ' . round(($r['price'] - $r['cost']) / $r['price'] * 100) . '%' : ''; }]]);
ent('travel_enquiries', ['notify_new' => ['Travel Team', 'lead'], 'label' => 'Leads', 'one' => 'Lead', 'prefix' => 'TEQ', 'title' => 'name', 'icon' => 'phone', 'dupe' => ['phone'],
    'fields' => ['name' => ['Customer name', 'text', 'req'], 'phone' => ['Phone', 'phone', 'req'], 'whatsapp' => ['WhatsApp', 'phone'], 'email' => ['Email', 'email', 'more'],
        'nationality' => ['Nationality', 'opt:nationalities'], 'service' => ['Service wanted', 'opt:travel_services', 'req'], 'package_id' => ['Package', 'ref:travel_packages'],
        'purpose' => ['Purpose of travel', 'text'], 'destination' => ['Destination / route', 'text'], 'travel_date' => ['Travel date', 'date'], 'return_date' => ['Return date', 'date', 'more'],
        'pax' => ['Travellers', 'int', 'default' => 1], 'budget' => ['Customer budget', 'money', 'more'], 'source' => ['Source', 'opt:sources'],
        'status' => ['Stage', 'enum:' . TRAVEL_LEAD_STAGES, 'default' => 'New'], 'follow_up' => ['Next follow-up', 'date'], 'assigned_to' => ['Handled by', 'user'],
        'lost_reason' => ['Lost reason', 'opt:travel_lost_reasons', 'more'], 'notes' => ['Notes', 'textarea', 'more']],
    'list' => ['ref_no', 'name', 'phone', 'service', 'destination', 'status', 'follow_up', 'assigned_to'], 'filters' => ['status', 'service', 'assigned_to', 'nationality'],
    'before_save' => function (&$d, $old) { if (!$old && empty($d['assigned_to']) && me()) $d['assigned_to'] = me()['id']; if (($d['status'] ?? '') === 'Lost' && empty($d['lost_reason'])) return 'Choose the lost reason.'; return null; },
    'cols' => ['Follow-up' => function ($r) { return !in_array($r['status'], ['Booked', 'Lost'], true) && $r['follow_up'] && $r['follow_up'] <= today() ? badge($r['follow_up'] < today() ? 'Overdue' : 'Today') : ''; }],
    'view' => function ($r) { travel_lead_card($r); },
    'actions' => [
        'stage' => ['label' => 'Update stage', 'icon' => 'refresh', 'perm' => 'edit', 'show' => function ($r) { return !in_array($r['status'], ['Booked', 'Lost'], true); },
            'form' => function ($r) {
                echo '<div class="grid-form"><div class="fld"><label>Stage *</label><select name="status" required>';
                foreach (['New', 'Contacted', 'Under Discussion', 'Quoted'] as $st) echo '<option' . ($r['status'] === $st ? ' selected' : '') . '>' . $st . '</option>';
                echo '</select></div><div class="fld"><label>Next follow-up</label><input type="date" name="follow_up" value="' . e($r['follow_up']) . '"></div><div class="fld wide"><label>What happened</label><input name="note" placeholder="For example: sent the Umrah price on WhatsApp"></div></div><div class="form-actions"><button class="btn">Save</button></div>';
            },
            'do' => function ($r) {
                $st = p('status'); if (!in_array($st, ['New', 'Contacted', 'Under Discussion', 'Quoted'], true)) return 'Choose a stage.';
                $notes = trim(($r['notes'] ? $r['notes'] . "\n" : '') . (p('note') ? date('d M H:i') . ' — ' . p('note') : ''));
                upd('travel_enquiries', $r['id'], ['status' => $st, 'follow_up' => p('follow_up') ?: null, 'notes' => $notes ?: null, 'updated_at' => now(), 'updated_by' => me()['id']]);
                audit('stage', 'travel_enquiries', $r['id'], ['status' => $r['status']], ['status' => $st], p('note') ?: null);
                return ['msg' => 'Lead updated: ' . $st . '.'];
            }],
        'book' => ['label' => 'Deal done — create booking', 'icon' => 'check-circle', 'perm' => 'add', 'show' => function ($r) { return !in_array($r['status'], ['Booked', 'Lost'], true); },
            'form' => function ($r) {
                $pk = $r['package_id'] ? row('SELECT * FROM travel_packages WHERE id=?', [$r['package_id']]) : null; $pax = max(1, (int)$r['pax']);
                echo '<p class="muted">The customer agreed. Enter the final price and our cost — the margin is worked out for you. Payments are recorded on the booking.</p><div class="grid-form">'
                    . '<div class="fld"><label>Total selling price (customer pays) *</label><input type="number" step="0.01" min="0" name="sale_price" required data-pay-total value="' . e($pk ? $pk['price'] * $pax : '') . '"></div>'
                    . '<div class="fld"><label>Supplier / airline / hotel cost *</label><input type="number" step="0.01" min="0" name="supplier_cost" required data-pay-paid value="' . e($pk ? $pk['cost'] * $pax : '') . '"></div>'
                    . '<div class="fld"><label>Margin (before other costs)</label><div class="ro big" data-pay-left>—</div></div>'
                    . '<div class="fld"><label>Supplier</label><input name="supplier" placeholder="Airline, hotel, agency…"></div>'
                    . '<div class="fld"><label>Travel date *</label><input type="date" name="travel_date" required value="' . e($r['travel_date']) . '"></div><div class="fld"><label>Booking / PNR reference</label><input name="booking_ref"></div>'
                    . '<div class="fld"><label>Amount received now</label><input type="number" step="0.01" min="0" name="paid_now"></div><div class="fld"><label>Payment method</label><select name="method">' . implode('', array_map(function ($m) { return '<option>' . e($m) . '</option>'; }, options('payment_methods'))) . '</select></div></div>'
                    . '<div class="form-actions"><button class="btn big">' . icon('check', 16) . ' Create booking</button></div>';
            },
            'do' => function ($r) {
                $sale = (float)p('sale_price'); $cost = (float)p('supplier_cost'); $paid = (float)p('paid_now');
                if ($sale <= 0) return 'Enter the selling price.'; if (!p('travel_date')) return 'Choose the travel date.'; if ($paid > $sale) return 'The amount received is more than the selling price.';
                $id = ins('travel_bookings', ['ref_no' => next_number('TB'), 'customer' => $r['name'], 'phone' => $r['phone'], 'whatsapp' => $r['whatsapp'], 'nationality' => $r['nationality'], 'service' => $r['service'], 'package_id' => $r['package_id'], 'enquiry_id' => $r['id'],
                    'purpose' => $r['purpose'], 'destination' => $r['destination'], 'travel_date' => p('travel_date'), 'return_date' => $r['return_date'], 'pax' => max(1, (int)$r['pax']), 'booking_ref' => p('booking_ref') ?: null,
                    'sale_price' => $sale, 'supplier' => p('supplier') ?: null, 'supplier_cost' => $cost, 'other_costs' => 0, 'status' => 'Confirmed', 'handled_by' => $r['assigned_to'] ?: me()['id'], 'created_by' => me()['id'], 'created_at' => now(), 'archived' => 0]);
                upd('travel_enquiries', $r['id'], ['status' => 'Booked', 'updated_at' => now()]);
                audit('create', 'travel_bookings', $id, null, ['from_lead' => $r['ref_no'], 'sale' => $sale, 'cost' => $cost]);
                if ($paid > 0) record_payment('travel_bookings', $id, $paid, ['method' => p('method') ?: 'Cash', 'pay_type' => 'Client Payment', 'party' => $r['name']]);
                notify_super(voice_text('admin_deal', $dv = ['name' => $r['name'] . ' (' . $r['service'] . ')', 'amount' => money($sale)]), ent_url('travel_bookings', $id), 'payment', 'admin_deal', $dv);
                return ['msg' => 'Deal done. Booking created; margin ' . money($sale - $cost) . '.', 'go' => ent_url('travel_bookings', $id)];
            }],
        'lost' => ['label' => 'Mark lost', 'icon' => 'x', 'perm' => 'edit', 'show' => function ($r) { return !in_array($r['status'], ['Booked', 'Lost'], true); },
            'form' => function ($r) { echo '<div class="grid-form"><div class="fld"><label>Reason *</label><select name="lost_reason" required><option value="">— Select —</option>' . implode('', array_map(function ($o) { return '<option>' . e($o) . '</option>'; }, options('travel_lost_reasons'))) . '</select></div><div class="fld"><label>Note</label><input name="note"></div></div><div class="form-actions"><button class="btn danger">Mark lost</button></div>'; },
            'do' => function ($r) { if (!p('lost_reason')) return 'Choose the reason.'; upd('travel_enquiries', $r['id'], ['status' => 'Lost', 'lost_reason' => p('lost_reason'), 'updated_at' => now()]); audit('stage', 'travel_enquiries', $r['id'], ['status' => $r['status']], ['status' => 'Lost'], p('lost_reason') . (p('note') ? ' — ' . p('note') : '')); return ['msg' => 'Lead marked lost.']; }],
    ]]);
ent('travel_quotations', ['label' => 'Quotations', 'one' => 'Quotation', 'prefix' => 'TQ', 'icon' => 'file-text',
    'fields' => ['enquiry_id' => ['Lead', 'ref:travel_enquiries', 'req'], 'package_id' => ['Package', 'ref:travel_packages'], 'amount' => ['Quoted amount', 'money', 'req'], 'valid_until' => ['Valid until', 'date'], 'status' => $S('Sent|Accepted|Rejected|Expired'), 'details' => ['Details', 'textarea']],
    'list' => ['ref_no', 'enquiry_id', 'package_id', 'amount', 'valid_until', 'status'],
    'after_save' => function ($id, $d, $old) { if (!$old && !empty($d['enquiry_id'])) { $st = val('SELECT status FROM travel_enquiries WHERE id=?', [$d['enquiry_id']]); if (in_array($st, ['New', 'Contacted', 'Under Discussion'], true)) q("UPDATE travel_enquiries SET status='Quoted', updated_at=? WHERE id=?", [now(), $d['enquiry_id']]); } }]);
ent('travel_bookings', ['notify_new' => [null], 'label' => 'Bookings', 'one' => 'Booking', 'prefix' => 'TB', 'title' => 'customer', 'title_ref' => true, 'icon' => 'plane', 'financial' => true,
    'fields' => ['customer' => ['Customer', 'text', 'req'], 'phone' => ['Phone', 'phone'], 'whatsapp' => ['WhatsApp', 'phone', 'more'], 'nationality' => ['Nationality', 'opt:nationalities'],
        'service' => ['Service', 'opt:travel_services', 'req'], 'package_id' => ['Package', 'ref:travel_packages'], 'enquiry_id' => ['Lead', 'ref:travel_enquiries', 'norel' => true],
        'purpose' => ['Purpose of travel', 'text', 'more'], 'destination' => ['Destination / route', 'text'], 'travel_date' => ['Travel date', 'date', 'req'], 'return_date' => ['Return date', 'date', 'more'], 'pax' => ['Travellers', 'int', 'default' => 1],
        'email' => ['Client email', 'email', 'more'], 'invoice_no' => ['Invoice number', 'text', 'hide'], 'invoice_date' => ['Invoice date', 'date', 'hide'],
        'booking_ref' => ['Booking / PNR reference', 'text'], 'details' => ['Flight / hotel details', 'textarea', 'more'],
        'sale_price' => ['Total selling price', 'money', 'req', 'help' => 'When the costing sheet has lines, this is filled in automatically.'], 'supplier' => ['Supplier', 'text'], 'supplier_cost' => ['Supplier cost', 'money', 'help' => 'Filled in automatically from the costing sheet.'], 'other_costs' => ['Other costs (visa fees, transport…)', 'money'],
        'card_fee' => ['Card / bank transaction charges (optional)', 'money'], 'vat_amount' => ['VAT included in the price', 'money', 'hide'],
        'handled_by' => ['Handled by', 'user'], 'status' => $S('Confirmed|In Progress|Completed|Travelled|Cancelled')],
    'list' => ['ref_no', 'customer', 'service', 'destination', 'travel_date', 'sale_price', 'status'], 'filters' => ['status', 'service', 'handled_by'],
    'before_save' => function (&$d, $old) { if (!$old && empty($d['handled_by']) && me()) $d['handled_by'] = me()['id']; return null; },
    'cols' => ['Invoice' => function ($r) { return $r['invoice_no'] ? '<span class="ref">' . e($r['invoice_no']) . '</span>' : '<span class="muted">—</span>'; }, 'Margin' => function ($r) { $m = travel_money($r)['margin']; return '<b style="color:' . ($m >= 0 ? 'var(--ok)' : 'var(--bad)') . '">' . money($m) . '</b>'; }, 'Customer owes' => function ($r) { $o = $r['sale_price'] - paid_total('travel_bookings', $r['id']); return $o > 0.004 ? '<span style="color:var(--bad)">' . money($o) . '</span>' : badge('Paid'); }],
    'view' => function ($r) { travel_booking_card($r); },
    'view_after' => function ($r, $mod, $base) { payments_panel('travel_bookings', $r['id'], $mod, $base); },
    'after_save' => function ($id, $d, $old) { travel_sync_totals($id); },
    'actions' => ['pay' => pay_action('travel_bookings', 'Customer payment', 'add'), 'supplier' => pay_action('travel_bookings', 'Pay supplier / expense', 'finance', null, 'out'),
        'additem' => ['label' => 'Add line', 'icon' => 'plus', 'perm' => 'edit', 'hidden' => true, 'form' => function ($r) {}, 'do' => function ($r) {
            $type = p('item_type'); $desc = mb_substr(trim(p('description')), 0, 200); $qty = max(0.01, (float)(p('qty') ?: 1)); $sale = (float)p('sale_price'); $cost = (float)p('cost_price'); $vat = max(0, min(100, (float)p('vat_pct')));
            if (!in_array($type, options('travel_item_types'), true)) return 'Choose what the line is for.';
            if ($desc === '') return 'Write a short description (for example: DXB–JED return, 2 adults).';
            if ($sale < 0 || $cost < 0) return 'Amounts cannot be negative.';
            $id = ins('travel_items', ['booking_id' => $r['id'], 'item_type' => $type, 'description' => $desc, 'qty' => $qty, 'sale_price' => $sale, 'cost_price' => $cost, 'vat_pct' => $vat ?: null, 'supplier' => mb_substr(trim(p('supplier')), 0, 120) ?: null, 'created_by' => me()['id'], 'created_at' => now(), 'archived' => 0]);
            audit('create', 'travel_items', $id, null, ['booking' => $r['ref_no'], 'line' => $type . ' — ' . $desc, 'sale' => $sale, 'cost' => $cost, 'qty' => $qty, 'vat' => $vat]);
            travel_sync_totals($r['id']);
            return ['msg' => 'Line added. Totals and profit are updated.', 'go' => ent_url('travel_bookings', $r['id']) . '#sheet'];
        }],
        'invoice' => ['label' => 'Invoice', 'icon' => 'file-text', 'perm' => 'add', 'hidden' => true, 'form' => function ($r) {}, 'do' => function ($r) {
            if (!$r['invoice_no']) {
                if (!(float)$r['sale_price']) return 'Add the lines (or the selling price) before making the invoice.';
                $no = travel_invoice_number();
                upd('travel_bookings', $r['id'], ['invoice_no' => $no, 'invoice_date' => today(), 'updated_at' => now()]);
                audit('invoice', 'travel_bookings', $r['id'], null, ['invoice_no' => $no]);
            }
            return ['msg' => 'Invoice ready.', 'go' => 'travel_print.php?id=' . (int)$r['id'] . '&kind=invoice'];
        }],
        'buyitem' => ['label' => 'Purchase', 'icon' => 'check', 'perm' => 'edit', 'hidden' => true, 'form' => function ($r) {}, 'do' => function ($r) {
            $it = row('SELECT * FROM travel_items WHERE id=? AND booking_id=? AND archived=0', [(int)p('item'), $r['id']]);
            if (!$it) return 'Line not found.';
            $to = $it['bought'] === 'Bought' ? 'To buy' : 'Bought';
            upd('travel_items', $it['id'], ['bought' => $to, 'bought_at' => $to === 'Bought' ? now() : null, 'updated_at' => now()]);
            audit('purchase', 'travel_items', $it['id'], ['bought' => $it['bought']], ['bought' => $to]);
            return ['msg' => $to === 'Bought' ? 'Marked as bought.' : 'Marked as still to buy.', 'go' => ent_url('travel_bookings', $r['id']) . '#sheet'];
        }],
        'delitem' => ['label' => 'Remove line', 'icon' => 'trash', 'perm' => 'edit', 'hidden' => true, 'form' => function ($r) {}, 'do' => function ($r) {
            $it = row('SELECT * FROM travel_items WHERE id=? AND booking_id=? AND archived=0', [(int)p('item'), $r['id']]);
            if (!$it) return 'Line not found.';
            q('UPDATE travel_items SET archived=1, updated_at=? WHERE id=?', [now(), $it['id']]);
            audit('archive', 'travel_items', $it['id'], $it, null, 'Removed from the costing sheet');
            travel_sync_totals($r['id']);
            return ['msg' => 'Line removed.', 'go' => ent_url('travel_bookings', $r['id']) . '#sheet'];
        }]]]);
ent('travel_items', ['label' => 'Costing lines', 'one' => 'Costing line', 'title' => 'description', 'icon' => 'list', 'related' => false,
    'fields' => ['booking_id' => ['Booking', 'ref:travel_bookings', 'req'], 'item_type' => ['Item', 'opt:travel_item_types', 'req'], 'description' => ['Description', 'text', 'req'], 'qty' => ['Quantity', 'money', 'default' => 1],
        'sale_price' => ['Client price (each)', 'money'], 'cost_price' => ['Our cost (each)', 'money'], 'vat_pct' => ['VAT %', 'money'], 'supplier' => ['Supplier', 'text'],
        'bought' => ['Purchase', 'enum:To buy|Bought', 'default' => 'To buy'], 'bought_at' => ['Bought on', 'datetime']],
    'list' => ['booking_id', 'item_type', 'description', 'qty', 'sale_price', 'cost_price']]);
/** RH Travel & Tours details printed on invoices (Admin Control Centre → Travel invoice). */
function travel_brand()
{
    $b = json_decode((string)setting('travel_brand', ''), true) ?: [];
    return $b + ['name' => 'RH Travel & Tours', 'address' => (string)setting('company_address', 'Dubai, United Arab Emirates'), 'phone' => '', 'email' => '', 'website' => '', 'trn' => '', 'prefix' => 'RHT-INV-', 'digits' => 5, 'next' => 1, 'note' => 'Thank you for travelling with RH Travel & Tours.', 'bank' => ''];
}
/** Next invoice number, saved straight away so two invoices never share a number. */
function travel_invoice_number()
{
    db()->beginTransaction();
    try {
        $b = travel_brand(); $n = max(1, (int)$b['next']);
        while (val('SELECT id FROM travel_bookings WHERE invoice_no=?', [$b['prefix'] . str_pad((string)$n, max(1, (int)$b['digits']), '0', STR_PAD_LEFT)])) $n++;
        $no = $b['prefix'] . str_pad((string)$n, max(1, (int)$b['digits']), '0', STR_PAD_LEFT);
        $b['next'] = $n + 1; set_setting('travel_brand', json_encode($b));
        db()->commit();
    } catch (Exception $e) { db()->rollBack(); throw $e; }
    return $no;
}
/** One costing line: client amount (before VAT), VAT, our cost, profit. */
function travel_line($it)
{
    $q = (float)$it['qty'] ?: 1; $net = round($q * (float)$it['sale_price'], 2); $vat = round($net * (float)$it['vat_pct'] / 100, 2); $cost = round($q * (float)$it['cost_price'], 2);
    return ['net' => $net, 'vat' => $vat, 'total' => $net + $vat, 'cost' => $cost, 'profit' => $net - $cost];
}
/** When a booking has costing lines, its selling price, supplier cost and VAT come from them. */
function travel_sync_totals($bid)
{
    $items = rows('SELECT * FROM travel_items WHERE booking_id=? AND archived=0', [$bid]);
    if (!$items) { q('UPDATE travel_bookings SET vat_amount=0 WHERE id=? AND vat_amount IS NULL', [$bid]); return; }
    $t = ['total' => 0, 'vat' => 0, 'cost' => 0];
    foreach ($items as $it) { $l = travel_line($it); $t['total'] += $l['total']; $t['vat'] += $l['vat']; $t['cost'] += $l['cost']; }
    q('UPDATE travel_bookings SET sale_price=?, supplier_cost=?, vat_amount=?, updated_at=? WHERE id=?', [round($t['total'], 2), round($t['cost'], 2), round($t['vat'], 2), now(), $bid]);
}
ent('travel_support', ['label' => 'Support Cases', 'one' => 'Support case', 'title' => 'issue', 'icon' => 'headphones', 'fields' => ['booking_id' => ['Booking', 'ref:travel_bookings', 'req'], 'issue' => ['Issue', 'text', 'req'], 'status' => $S('Open|Resolved'), 'details' => ['Details', 'textarea']], 'list' => ['booking_id', 'issue', 'status', 'created_at']]);

/** Money of one booking: agreed, received, paid out, margin. */
function travel_money($b)
{
    $in = paid_total('travel_bookings', $b['id']); $out = paid_total('travel_bookings', $b['id'], 'out');
    $cost = (float)$b['supplier_cost'] + (float)$b['other_costs'] + (float)($b['card_fee'] ?? 0); $vat = (float)($b['vat_amount'] ?? 0);
    return ['sale' => (float)$b['sale_price'], 'vat' => $vat, 'cost' => $cost, 'margin' => (float)$b['sale_price'] - $vat - $cost, 'in' => $in, 'out' => $out, 'owes' => (float)$b['sale_price'] - $in, 'payable' => $cost - $out, 'cash' => $in - $out];
}
function travel_booking_card($r)
{
    $m = travel_money($r); $net = $m['sale'] - $m['vat']; $pct = $net > 0 ? round($m['margin'] / $net * 100) : 0;
    $items = rows('SELECT * FROM travel_items WHERE booking_id=? AND archived=0 ORDER BY id', [$r['id']]);
    $act = function ($a) use ($r) { return e('travel.php?t=bookings&a=act&id=' . (int)$r['id'] . '&act=' . $a); };
    echo '<div class="stats">' . stat_tile('Client pays (total)', money($m['sale']), 'tag', 'brand') . stat_tile('Our total cost', money($m['cost']), 'card', 'warn') . ($m['vat'] ? stat_tile('VAT (not ours)', money($m['vat']), 'percent', 'info') : '') . stat_tile('Profit · ' . $pct . '%', money($m['margin']), 'award', $m['margin'] >= 0 ? 'ok' : 'bad') . '</div>';
    // costing sheet
    echo '<div class="card" id="sheet"><div class="card-h"><h3>' . icon('list', 17) . ' Costing sheet · ' . e($r['customer']) . '</h3><div class="action-bar">' . ($r['invoice_no'] ? '<a class="btn sm" target="_blank" rel="noopener" href="travel_print.php?id=' . (int)$r['id'] . '&amp;kind=invoice">' . icon('file-text', 14) . ' Invoice ' . e($r['invoice_no']) . '</a>' : (can('travel', 'add') ? '<form method="post" action="' . $act('invoice') . '" style="display:inline">' . csrf_field() . '<button class="btn sm">' . icon('file-text', 14) . ' Create invoice</button></form>' : '')) . '<a class="btn ghost sm" target="_blank" rel="noopener" href="travel_print.php?id=' . (int)$r['id'] . '&amp;kind=client">' . icon('printer', 14) . ' Client statement</a><a class="btn ghost sm" target="_blank" rel="noopener" href="travel_print.php?id=' . (int)$r['id'] . '&amp;kind=internal">' . icon('printer', 14) . ' Internal sheet (with profit)</a></div></div>';
    $rows = []; $tot = ['net' => 0, 'vat' => 0, 'total' => 0, 'cost' => 0, 'profit' => 0];
    foreach ($items as $it) {
        $l = travel_line($it); foreach ($tot as $k => $v) $tot[$k] += $l[$k];
        $rows[] = ['<b>' . e($it['item_type']) . '</b><br><small class="muted">' . e($it['description']) . ($it['supplier'] ? ' · ' . e($it['supplier']) : '') . '</small>', '<span class="num">' . rtrim(rtrim(number_format((float)$it['qty'], 2), '0'), '.') . '</span>', money($it['sale_price']), $l['vat'] ? money($l['vat']) . ' <small class="muted">(' . (float)$it['vat_pct'] . '%)</small>' : '—', '<b>' . money($l['total']) . '</b>', money($l['cost']), '<b style="color:' . ($l['profit'] >= 0 ? 'var(--ok)' : 'var(--bad)') . '">' . money($l['profit']) . '</b>',
            ($it['bought'] === 'Bought' ? '<span class="badge b-ok">Bought</span>' : '<span class="badge b-warn">To buy</span>') . (can('travel', 'edit') ? '<form method="post" action="' . $act('buyitem') . '" style="display:inline">' . csrf_field() . '<input type="hidden" name="item" value="' . (int)$it['id'] . '"><button class="btn ghost sm" style="margin-left:4px">' . ($it['bought'] === 'Bought' ? 'Undo' : icon('check', 13) . ' Bought') . '</button></form>' : ''),
            can('travel', 'edit') ? '<form method="post" action="' . $act('delitem') . '" data-confirm="Remove this line?">' . csrf_field() . '<input type="hidden" name="item" value="' . (int)$it['id'] . '"><button class="btn ghost sm danger" title="Remove">' . icon('trash', 13) . '</button></form>' : ''];
    }
    if ($items) $rows[] = ['<b>Total</b>', '', '', $tot['vat'] ? '<b>' . money($tot['vat']) . '</b>' : '—', '<b>' . money($tot['total']) . '</b>', '<b>' . money($tot['cost']) . '</b>', '<b style="color:var(--ok)">' . money($tot['profit']) . '</b>', '', ''];
    echo simple_table(['Item', 'Qty', 'Client price (each)', 'VAT', 'Client total', 'Our cost', 'Profit', 'Purchase', ''], $rows, 'No lines yet. Add each part of the deal below — ticket, hotel, visa, car… The totals and profit are worked out for you.');
    if (can('travel', 'edit') && $r['status'] !== 'Cancelled') {
        echo '<form method="post" action="' . $act('additem') . '" class="sheet-add">' . csrf_field() . '<h4>' . icon('plus', 15) . ' Add a line</h4><div class="grid-form">'
            . '<div class="fld"><label>Item *</label><select name="item_type" required><option value="">— Select —</option>' . implode('', array_map(function ($o) { return '<option>' . e($o) . '</option>'; }, options('travel_item_types'))) . '</select></div>'
            . '<div class="fld" style="grid-column:span 2"><label>Description *</label><input name="description" required maxlength="200" placeholder="For example: DXB–JED return, 2 adults · Hilton Makkah 4 nights"></div>'
            . '<div class="fld"><label>Quantity</label><input type="number" name="qty" min="0.01" step="0.01" value="1"></div>'
            . '<div class="fld"><label>Client price (each) *</label><input type="number" name="sale_price" min="0" step="0.01" required data-ln-sale></div>'
            . '<div class="fld"><label>Our cost (each) *</label><input type="number" name="cost_price" min="0" step="0.01" required data-ln-cost></div>'
            . '<div class="fld"><label>VAT % (optional)</label><input type="number" name="vat_pct" min="0" max="100" step="0.01" placeholder="0 or 5"></div>'
            . '<div class="fld"><label>Supplier (optional)</label><input name="supplier" maxlength="120" placeholder="Airline, hotel, agency"></div>'
            . '<div class="fld"><label>Profit on this line</label><div class="ro big" data-ln-profit>—</div></div></div>'
            . '<div class="form-actions"><button class="btn">' . icon('plus', 15) . ' Add line</button></div></form>';
    }
    echo '</div>';
    // money position + chart
    echo '<div class="grid g2"><div class="card"><div class="card-h"><h3>' . icon('dollar', 17) . ' Money</h3></div><div class="kv kv-list">'
        . '<div><span>Client total</span><b>' . money($m['sale']) . '</b></div>' . ($m['vat'] ? '<div><span>VAT inside the price</span><b>' . money($m['vat']) . '</b></div>' : '')
        . '<div><span>Supplier cost</span><b>' . money($r['supplier_cost']) . '</b></div>' . ((float)$r['other_costs'] ? '<div><span>Other costs</span><b>' . money($r['other_costs']) . '</b></div>' : '') . ((float)($r['card_fee'] ?? 0) ? '<div><span>Card / bank charges</span><b>' . money($r['card_fee']) . '</b></div>' : '')
        . '<div class="hl"><span>Profit</span><b>' . money($m['margin']) . ' · ' . $pct . '%</b></div>'
        . '<div class="good"><span>Received from client</span><b>' . money($m['in']) . '</b></div><div class="' . ($m['owes'] > 0.004 ? 'bad' : 'good') . '"><span>Client still owes</span><b>' . money(max(0, $m['owes'])) . '</b></div>'
        . '<div><span>Paid to suppliers / expenses</span><b>' . money($m['out']) . '</b></div><div class="' . ($m['payable'] > 0.004 ? 'warn' : '') . '"><span>Still to pay suppliers</span><b>' . money(max(0, $m['payable'])) . '</b></div>'
        . '<div><span>Cash profit so far</span><b>' . money($m['cash']) . '</b></div></div></div>';
    $split = array_filter(['Our cost' => round($m['cost'], 2), 'VAT' => round($m['vat'], 2), 'Profit' => round(max(0, $m['margin']), 2)]);
    echo '<div class="card"><div class="card-h"><h3>' . icon('pie', 17) . ' Where the client\'s money goes</h3></div>' . ($split ? chart_donut($split) : '<p class="muted">Add lines to see the chart.</p>');
    $bySvc = []; foreach ($items as $it) { $l = travel_line($it); $bySvc[$it['item_type']] = ($bySvc[$it['item_type']] ?? 0) + $l['profit']; }
    if ($bySvc) echo '<h4 style="margin:14px 0 6px">Profit by item</h4>' . chart_bars(array_map(function ($v) { return round($v, 2); }, $bySvc));
    echo '</div></div>';
}
function travel_lead_card($r)
{
    $steps = ['New', 'Contacted', 'Under Discussion', 'Quoted', 'Booked']; $ci = array_search($r['status'], $steps, true);
    echo '<div class="card"><div class="journey">';
    foreach ($steps as $i => $st) echo '<div class="jstep' . ($ci !== false && $i <= $ci ? ' done' : '') . ($i === $ci ? ' cur' : '') . '"><i>' . ($ci !== false && $i <= $ci ? '✓' : $i + 1) . '</i>' . e($st) . '</div>';
    echo '</div>' . ($r['status'] === 'Lost' ? '<div class="alert bad">Lost · ' . e($r['lost_reason']) . '</div>' : '');
    $wa = function_exists('wa_link') ? wa_link($r['whatsapp'] ?: $r['phone']) : '';
    echo '<div class="action-bar" style="margin-top:12px">' . ($wa ? '<a class="btn wa sm" target="_blank" rel="noopener" href="' . e($wa) . '">' . icon('whatsapp', 14) . ' WhatsApp</a>' : '') . '<a class="btn ghost sm" href="tel:' . e(preg_replace('/[^\d+]/', '', $r['phone'])) . '">' . icon('phone', 14) . ' Call</a>'
        . ($r['follow_up'] ? '<span class="muted small">Next follow-up: <b>' . e(dfmt($r['follow_up'])) . '</b></span>' : '') . '</div></div>';
    $bk = rows('SELECT * FROM travel_bookings WHERE enquiry_id=? AND archived=0', [$r['id']]);
    foreach ($bk as $b) { $m = travel_money($b); echo '<div class="alert ok">' . icon('check-circle', 15) . ' Booked: <a href="' . e(ent_url('travel_bookings', $b['id'])) . '"><b>' . e($b['ref_no']) . '</b></a> · ' . money($m['sale']) . ' · margin ' . money($m['margin']) . '</div>'; }
}
function travel_period()
{
    $from = (string)g('from', date('Y-m-01')); $to = (string)g('to', today());
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) $from = date('Y-m-01'); if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) $to = today();
    return [$from, $to];
}
/** Figures for leads and bookings in a period (by lead date and booking date). */
function travel_figures($from, $to)
{
    $leads = rows('SELECT * FROM travel_enquiries WHERE archived=0 AND date(created_at) BETWEEN ? AND ?', [$from, $to]);
    $books = rows("SELECT * FROM travel_bookings WHERE archived=0 AND status<>'Cancelled' AND date(created_at) BETWEEN ? AND ?", [$from, $to]);
    $f = ['leads' => count($leads), 'booked' => count($books), 'lost' => 0, 'open' => 0, 'sale' => 0, 'cost' => 0, 'margin' => 0, 'in' => 0, 'out' => 0, 'service' => [], 'nat' => [], 'stage' => [], 'days' => []];
    foreach ($leads as $l) {
        $f['stage'][$l['status']] = ($f['stage'][$l['status']] ?? 0) + 1;
        if ($l['status'] === 'Lost') $f['lost']++; elseif ($l['status'] !== 'Booked') $f['open']++;
        $sv = $l['service'] ?: 'Other'; $f['service'][$sv]['leads'] = ($f['service'][$sv]['leads'] ?? 0) + 1;
        if ($l['nationality']) $f['nat'][$l['nationality']] = ($f['nat'][$l['nationality']] ?? 0) + 1;
        $d = substr($l['created_at'], 0, 10); $f['days'][$d]['leads'] = ($f['days'][$d]['leads'] ?? 0) + 1;
    }
    foreach ($books as $b) {
        $m = travel_money($b); $sv = $b['service'] ?: 'Other'; $d = substr($b['created_at'], 0, 10);
        foreach (['sale', 'cost', 'margin', 'in', 'out'] as $k) $f[$k] += $m[$k];
        foreach (['sale', 'cost', 'margin'] as $k) { $f['service'][$sv][$k] = ($f['service'][$sv][$k] ?? 0) + $m[$k]; $f['days'][$d][$k] = ($f['days'][$d][$k] ?? 0) + $m[$k]; }
        $f['service'][$sv]['booked'] = ($f['service'][$sv]['booked'] ?? 0) + 1; $f['days'][$d]['booked'] = ($f['days'][$d]['booked'] ?? 0) + 1;
    }
    ksort($f['days']); arsort($f['nat']);
    $f['conv'] = $f['leads'] ? round($f['booked'] / $f['leads'] * 100) : 0;
    return $f;
}
function travel_dashboard($base)
{
    list($from, $to) = travel_period(); $f = travel_figures($from, $to); $t = travel_figures(today(), today());
    $owes = 0; $payable = 0;
    foreach (rows("SELECT * FROM travel_bookings WHERE archived=0 AND status<>'Cancelled'") as $b) { $m = travel_money($b); $owes += max(0, $m['owes']); $payable += max(0, $m['payable']); }
    $due = rows("SELECT * FROM travel_enquiries WHERE archived=0 AND status NOT IN ('Booked','Lost') AND follow_up IS NOT NULL AND follow_up<=? ORDER BY follow_up LIMIT 8", [today()]);
    echo '<div class="work-head"><h3>' . icon('zap', 17) . ' Today</h3><span class="muted small">' . e(dfmt(today())) . '</span></div><div class="work-tiles">'
        . '<a class="wtile act" href="travel.php?t=enquiries&amp;a=new"><span class="wt-ico">' . icon('user-plus', 24) . '</span><span class="wt-b"><span class="wt-l">Add new lead</span><small>Customer called, visited or sent a message</small></span><span class="wt-go">' . icon('arrow-right', 18) . '</span></a>'
        . '<a class="wtile act" href="travel.php?t=bookings&amp;a=new" style="background:linear-gradient(135deg,#1faa59,#128c7e) padding-box,linear-gradient(135deg,#1faa59,#128c7e) border-box"><span class="wt-ico">' . icon('file-text', 24) . '</span><span class="wt-b"><span class="wt-l">New client / invoice</span><small>Client, package, what we buy, payment and invoice</small></span><span class="wt-go">' . icon('arrow-right', 18) . '</span></a>'
        . '<a class="wtile t-blue' . ($t['leads'] ? ' has' : '') . '" href="travel.php?t=enquiries"><span class="wt-ico">' . icon('phone', 24) . '</span><span class="wt-b"><b class="wt-n">' . $t['leads'] . '</b><span class="wt-l">Leads today</span><small>New enquiries received today</small></span><span class="wt-go">' . icon('arrow-right', 18) . '</span></a>'
        . '<a class="wtile t-green' . ($t['booked'] ? ' has' : '') . '" href="travel.php?t=bookings"><span class="wt-ico">' . icon('check-circle', 24) . '</span><span class="wt-b"><b class="wt-n">' . $t['booked'] . '</b><span class="wt-l">Deals done today</span><small>' . money($t['sale']) . ' sold · margin ' . money($t['margin']) . '</small></span><span class="wt-go">' . icon('arrow-right', 18) . '</span></a>'
        . '<a class="wtile t-amber' . ($due ? ' has' : '') . '" href="travel.php?t=enquiries&amp;status=Under+Discussion"><span class="wt-ico">' . icon('clock', 24) . '</span><span class="wt-b"><b class="wt-n">' . count($due) . '</b><span class="wt-l">Follow-ups due</span><small>Call these customers today</small></span><span class="wt-go">' . icon('arrow-right', 18) . '</span></a></div>';
    echo '<form class="toolbar filters att-filter" method="get"><input type="hidden" name="t" value="dash"><label class="small">From <input type="date" name="from" value="' . e($from) . '"></label><label class="small">To <input type="date" name="to" value="' . e($to) . '"></label><button class="btn ghost sm">Show</button>'
        . '<a class="btn ghost sm" href="' . e($base . '&a=export&from=' . $from . '&to=' . $to) . '">' . icon('download', 14) . ' Download Excel</a></form>';
    echo '<div class="stats">' . stat_tile('Leads', $f['leads'], 'phone', 'brand') . stat_tile('Under discussion / open', $f['open'], 'chat', 'info') . stat_tile('Deals done', $f['booked'] . ' · ' . $f['conv'] . '%', 'check-circle', 'ok') . stat_tile('Lost', $f['lost'], 'x', 'bad')
        . stat_tile('Sales', money($f['sale']), 'tag', 'brand') . stat_tile('Our cost', money($f['cost']), 'card', 'warn') . stat_tile('Margin', money($f['margin']) . ($f['sale'] ? ' · ' . round($f['margin'] / $f['sale'] * 100) . '%' : ''), 'award', 'ok') . stat_tile('Received', money($f['in']), 'dollar', 'gold') . '</div>';
    echo '<div class="kv" style="margin:0 0 16px"><div class="bad"><span>Customers still owe (all open bookings)</span><b>' . money($owes) . '</b></div><div class="warn"><span>Still to pay suppliers</span><b>' . money($payable) . '</b></div><div><span>Paid to suppliers in period</span><b>' . money($f['out']) . '</b></div><div class="hl"><span>Cash margin in period</span><b>' . money($f['in'] - $f['out']) . '</b></div></div>';
    $sv = []; foreach ($f['service'] as $k => $x) $sv[] = ['<b>' . e($k) . '</b>', (int)($x['leads'] ?? 0), (int)($x['booked'] ?? 0), money($x['sale'] ?? 0), money($x['cost'] ?? 0), '<b style="color:var(--ok)">' . money($x['margin'] ?? 0) . '</b>', ($x['sale'] ?? 0) ? round(($x['margin'] ?? 0) / $x['sale'] * 100) . '%' : '—'];
    card_open(icon('layers', 17) . ' By service · ' . e(dfmt($from)) . ' – ' . e(dfmt($to)));
    echo simple_table(['Service', 'Leads', 'Deals', 'Sales', 'Our cost', 'Margin', 'Margin %'], $sv, 'No leads or bookings in this period.');
    card_close();
    $dy = []; foreach (array_reverse($f['days'], true) as $d => $x) $dy[] = ['<b>' . e(dfmt($d)) . '</b>', (int)($x['leads'] ?? 0), (int)($x['booked'] ?? 0), money($x['sale'] ?? 0), money($x['cost'] ?? 0), '<b>' . money($x['margin'] ?? 0) . '</b>'];
    echo '<div class="grid g2"><div class="card"><div class="card-h"><h3>' . icon('calendar', 17) . ' Day by day</h3></div>' . simple_table(['Date', 'Leads', 'Deals', 'Sales', 'Cost', 'Margin'], $dy, 'Nothing in this period.') . '</div>';
    echo '<div class="card"><div class="card-h"><h3>' . icon('target', 17) . ' Lead stages</h3></div>' . chart_donut($f['stage']) . '<h4 style="margin:16px 0 6px">Top nationalities</h4>' . chart_bars(array_slice($f['nat'], 0, 6, true)) . '</div></div>';
    $buy = rows("SELECT i.*, b.customer, b.ref_no AS bref, b.travel_date FROM travel_items i JOIN travel_bookings b ON b.id=i.booking_id WHERE i.archived=0 AND b.archived=0 AND b.status<>'Cancelled' AND (i.bought IS NULL OR i.bought='To buy') ORDER BY b.travel_date LIMIT 30");
    card_open(icon('cart', 17) . ' To buy (tickets, visas, hotels…) <span class="count">' . count($buy) . '</span>', '<span class="muted small">Mark them "Bought" on the booking once purchased</span>');
    echo simple_table(['Client', 'Item', 'Our cost', 'Supplier', 'Travel date'], array_map(function ($i) { $l = travel_line($i); return ['<b>' . e($i['customer']) . '</b> <small class="ref">' . e($i['bref']) . '</small>', e($i['item_type']) . '<br><small class="muted">' . e($i['description']) . '</small>', money($l['cost']), e($i['supplier'] ?: '—'), e(dfmt($i['travel_date']))]; }, $buy), 'Nothing left to buy.', array_map(function ($i) { return ent_url('travel_bookings', $i['booking_id']) . '#sheet'; }, $buy));
    card_close();
    card_open(icon('clock', 17) . ' Follow-ups due <span class="count">' . count($due) . '</span>');
    echo simple_table(['Lead', 'Service', 'Stage', 'Follow-up', 'Phone'], array_map(function ($l) { return ['<b>' . e($l['name']) . '</b> <small class="ref">' . e($l['ref_no']) . '</small>', e($l['service']), badge($l['status']), '<span style="color:' . ($l['follow_up'] < today() ? 'var(--bad)' : 'var(--warn)') . ';font-weight:700">' . e(dfmt($l['follow_up'])) . '</span>', e($l['phone'])]; }, $due), 'No follow-ups due. Well done.', array_map(function ($l) { return ent_url('travel_enquiries', $l['id']); }, $due));
    card_close();
}
mod('travel', ['label' => 'Travel & Tour', 'icon' => 'plane', 'area' => 'Travel & Services', 'order' => 1, 'desc' => 'Leads, packages, deals and bookings for air tickets, Umrah, visit visas, Dubai tours and holidays — with sales, costs, margin and daily reports.',
    'tabs' => ['dash' => ['label' => 'Dashboard', 'icon' => 'bar-chart', 'post' => function ($base, $mod) {
        if (g('a') !== 'export') return;
        require_action($mod, 'export');
        list($from, $to) = travel_period(); $data = [];
        foreach (rows("SELECT * FROM travel_bookings WHERE archived=0 AND date(created_at) BETWEEN ? AND ? ORDER BY id", [$from, $to]) as $b) { $m = travel_money($b); $data[] = [$b['ref_no'], substr($b['created_at'], 0, 10), $b['customer'], $b['phone'], $b['nationality'], $b['service'], $b['destination'], $b['travel_date'], $b['pax'], $b['status'], $m['sale'], $m['cost'], $m['margin'], $m['in'], $m['out'], max(0, $m['owes']), user_name($b['handled_by'])]; }
        $data[] = []; $data[] = ['LEADS'];
        foreach (rows('SELECT * FROM travel_enquiries WHERE archived=0 AND date(created_at) BETWEEN ? AND ? ORDER BY id', [$from, $to]) as $l) $data[] = [$l['ref_no'], substr($l['created_at'], 0, 10), $l['name'], $l['phone'], $l['nationality'], $l['service'], $l['destination'], $l['travel_date'], $l['pax'], $l['status'], '', '', '', '', '', '', user_name($l['assigned_to'])];
        csv_out('travel-' . $from . '-to-' . $to . '.csv', ['Number', 'Date', 'Customer', 'Phone', 'Nationality', 'Service', 'Destination', 'Travel date', 'Travellers', 'Status / stage', 'Sales', 'Our cost', 'Margin', 'Received', 'Paid out', 'Customer owes', 'Handled by'], $data, 'travel_bookings');
    }, 'fn' => function ($base, $mod) { travel_dashboard($base); }],
        'enquiries' => 'travel_enquiries', 'bookings' => ['ent' => 'travel_bookings', 'label' => 'Clients & invoices', 'icon' => 'file-text'], 'packages' => 'travel_packages', 'quotations' => 'travel_quotations', 'support' => 'travel_support']]);

// ================================================================ Marriage Paybook
ent('paybook_files', ['notify_new' => [null], 'label' => 'Paybook Files', 'one' => 'Paybook file', 'prefix' => 'PB', 'title' => 'client_name', 'title_ref' => true, 'icon' => 'heart', 'financial' => true,
    'fields' => ['client_name' => ['Client name', 'text', 'req'], 'phone' => ['Phone', 'phone', 'req'], 'email' => ['Email', 'email'], 'service' => ['Service', 'text', 'req'], 'agreed_value' => ['Agreed value', 'money', 'req'], 'source' => ['Marketing source', 'opt:sources', 'req'], 'owner' => ['Owner', 'user'], 'status' => $S('Open|In Progress|Completed|Cancelled'), 'notes' => ['Notes', 'textarea']],
    'list' => ['ref_no', 'client_name', 'service', 'agreed_value', 'source', 'owner', 'status'], 'filters' => ['status', 'source', 'owner'],
    'cols' => ['Balance' => function ($r) { return money($r['agreed_value'] - paid_total('paybook_files', $r['id']) + paid_total('paybook_files', $r['id'], 'out')); }],
    'view' => function ($r) { $pd = paid_total('paybook_files', $r['id']); $rf = paid_total('paybook_files', $r['id'], 'out'); echo '<div class="kv" style="margin:0 0 16px"><div><span>Agreed value</span><b>' . money($r['agreed_value']) . '</b></div><div class="good"><span>Paid</span><b>' . money($pd) . '</b></div><div><span>Refunded</span><b>' . money($rf) . '</b></div><div class="' . ($r['agreed_value'] - $pd + $rf > 0 ? 'bad' : 'good') . '"><span>Balance</span><b>' . money($r['agreed_value'] - $pd + $rf) . '</b></div></div>'; },
    'view_after' => function ($r, $mod, $base) { payments_panel('paybook_files', $r['id'], $mod, $base); },
    'actions' => ['pay' => pay_action('paybook_files', 'Receive payment', 'add')]]);
ent('paybook_tasks', ['label' => 'Work Tasks', 'one' => 'Work task', 'title' => 'task', 'icon' => 'check', 'fields' => ['file_id' => ['Paybook file', 'ref:paybook_files', 'req'], 'task' => ['Task', 'text', 'req'], 'assignee' => ['Assignee', 'user'], 'due_date' => ['Due', 'date'], 'status' => $S('To Do|In Progress|Done')], 'list' => ['file_id', 'task', 'assignee', 'due_date', 'status'], 'filters' => ['status']]);
ent('paybook_comms', ['label' => 'Communication History', 'one' => 'Communication', 'title' => 'summary', 'icon' => 'message', 'fields' => ['file_id' => ['Paybook file', 'ref:paybook_files', 'req'], 'channel' => ['Channel', 'enum:Call|WhatsApp|Email|Visit', 'req'], 'summary' => ['Summary', 'textarea', 'req'], 'comm_date' => ['Date', 'date', 'default' => date('Y-m-d')]], 'list' => ['file_id', 'comm_date', 'channel', 'summary']]);
ent('paybook_consultations', ['label' => 'Consultations & Meetings', 'one' => 'Consultation', 'title' => 'kind', 'icon' => 'users', 'fields' => ['file_id' => ['Paybook file', 'ref:paybook_files', 'req'], 'kind' => ['Type', 'enum:Consultation|Meeting|Follow-up', 'req'], 'meet_date' => ['Date', 'datetime', 'req'], 'by_user' => ['Consultant', 'user'], 'notes' => ['Notes', 'textarea']], 'list' => ['file_id', 'kind', 'meet_date', 'by_user']]);
ent('paybook_refunds', ['label' => 'Refund Requests', 'one' => 'Refund request', 'prefix' => 'PBR', 'icon' => 'refresh', 'financial' => true,
    'fields' => ['file_id' => ['Paybook file', 'ref:paybook_files', 'req'], 'amount' => ['Amount', 'money', 'req'], 'reason' => ['Reason', 'text', 'req'], 'status' => ['Status', 'enum:Requested|Confirmed by Finance|Rejected', 'hide'], 'confirmed_by' => ['Confirmed by', 'user', 'hide']],
    'list' => ['ref_no', 'file_id', 'amount', 'reason', 'status'], 'filters' => ['status'],
    'before_save' => function (&$d, $old) { if (!$old) { $d['status'] = 'Requested'; if ($d['amount'] > paid_total('paybook_files', $d['file_id'])) return 'The refund is more than the amount paid.'; } return null; },
    'can_edit' => function ($r) { return $r['status'] === 'Requested'; },
    'actions' => ['confirm' => ['label' => 'Finance confirmation', 'icon' => 'shield', 'perm' => 'finance', 'show' => function ($r) { return $r['status'] === 'Requested'; },
        'form' => function ($r) { echo '<div class="grid-form"><div class="fld"><label>Decision</label><select name="decision"><option>Confirm and pay refund</option><option>Reject</option></select></div><div class="fld"><label>Method</label><select name="method">' . implode('', array_map(function ($m) { return '<option>' . e($m) . '</option>'; }, options('payment_methods'))) . '</select></div></div><div class="form-actions"><button class="btn">Save</button></div>'; },
        'do' => function ($r) { if (p('decision') === 'Reject') { upd('paybook_refunds', $r['id'], ['status' => 'Rejected', 'confirmed_by' => me()['id']]); audit('reject', 'paybook_refunds', $r['id']); return ['msg' => 'Refund rejected.']; } record_payment('paybook_files', $r['file_id'], $r['amount'], ['direction' => 'out', 'method' => p('method'), 'pay_type' => 'Refund', 'note' => 'Refund ' . $r['ref_no'] . ': ' . $r['reason']]); upd('paybook_refunds', $r['id'], ['status' => 'Confirmed by Finance', 'confirmed_by' => me()['id']]); audit('confirm', 'paybook_refunds', $r['id']); return ['msg' => 'Refund confirmed by Finance and paid.']; }]]]);
mod('paybook', ['label' => 'Marriage Bureau', 'icon' => 'heart', 'area' => 'Travel & Services', 'order' => 2, 'desc' => 'Files with agreed value, payments and balances, work tasks, communications, consultations, refunds (Finance confirmation) and marketing conversion.',
    'tabs' => ['files' => 'paybook_files', 'tasks' => 'paybook_tasks', 'comms' => 'paybook_comms', 'consult' => 'paybook_consultations', 'refunds' => 'paybook_refunds',
        'conversion' => ['label' => 'Marketing conversion', 'fn' => function ($base, $mod) { $s = []; foreach (rows('SELECT source k, COUNT(*) n FROM paybook_files WHERE archived=0 GROUP BY k ORDER BY n DESC') as $r) $s[$r['k'] ?: 'Unknown'] = (int)$r['n']; echo '<div class="grid g2"><div class="card"><div class="card-h"><h3>Paybook files by marketing source</h3></div>' . chart_bars($s) . '</div><div class="card"><div class="card-h"><h3>Share</h3></div>' . chart_donut($s) . '</div></div>'; }]]]);

// ---------------------------------------------------------------- widgets & search
widget('hrm', 'Active employees', function () { return (int)val("SELECT COUNT(*) FROM employees WHERE status='Active' AND archived=0"); }, 'hrm.php?t=employees', 'id', 'blue');
widget('hrm', 'Leave pending', function () { return (int)val("SELECT COUNT(*) FROM leave_requests WHERE status='Pending' AND archived=0"); }, 'hrm.php?t=leave', 'calendar', 'amber');
widget('hrm', 'Checked in today', function () { return attendance_present_count(today()) . ' / ' . attendance_staff_count(); }, 'hrm.php?t=register', 'clock', 'green');
widget('crm', 'Open deals value', function () { return money(val("SELECT COALESCE(SUM(value),0) FROM crm_deals WHERE stage NOT IN ('Won','Lost') AND archived=0")); }, 'crm.php', 'briefcase', 'gold');
widget('crm', 'Overdue follow-ups', function () { return (int)val("SELECT COUNT(*) FROM followups WHERE status='Open' AND due_date<? AND archived=0", [today()]); }, 'crm.php?t=followups', 'clock', 'red');
widget('erp', 'Purchase requests pending', function () { return (int)val("SELECT COUNT(*) FROM purchase_requests WHERE status='Pending' AND archived=0"); }, 'erp.php?t=prs', 'clipboard', 'amber');
widget('projects', 'Active projects', function () { return (int)val("SELECT COUNT(*) FROM biz_projects WHERE status='Active' AND archived=0"); }, 'projects.php', 'folder', 'blue');
widget('it', 'IT projects running', function () { return (int)val("SELECT COUNT(*) FROM it_projects WHERE stage NOT IN ('Support & Renewal') AND archived=0"); }, 'it.php?t=projects', 'code', 'violet');
widget('it', 'Open tickets', function () { return (int)val("SELECT COUNT(*) FROM support_tickets WHERE status IN ('Open','In Progress','Waiting') AND archived=0"); }, 'it.php?t=tickets', 'headphones', 'amber');
widget('travel', 'Upcoming trips', function () { return (int)val("SELECT COUNT(*) FROM travel_bookings WHERE travel_date>=? AND status='Confirmed' AND archived=0", [today()]); }, 'travel.php?t=bookings', 'plane', 'blue');
widget('travel', 'New travel enquiries', function () { return (int)val("SELECT COUNT(*) FROM travel_enquiries WHERE status='New' AND archived=0"); }, 'travel.php?t=enquiries', 'phone', 'gold');
widget('paybook', 'Open paybook files', function () { return (int)val("SELECT COUNT(*) FROM paybook_files WHERE status IN ('Open','In Progress') AND archived=0"); }, 'paybook.php', 'heart', 'violet');
search_provider('crm', function ($s) { $o = []; foreach (rows('SELECT * FROM leads WHERE archived=0 AND (name LIKE ? OR company LIKE ? OR phone LIKE ? OR ref_no LIKE ?) LIMIT 6', array_fill(0, 4, "%$s%")) as $r) $o[] = ['Lead', $r['ref_no'] . ' · ' . $r['name'], $r['status'], ent_url('leads', $r['id'])]; return $o; });
search_provider('hrm', function ($s) { $o = []; foreach (rows('SELECT * FROM employees WHERE archived=0 AND (name LIKE ? OR ref_no LIKE ?) LIMIT 6', ["%$s%", "%$s%"]) as $r) $o[] = ['Employee', $r['ref_no'] . ' · ' . $r['name'], $r['designation'], ent_url('employees', $r['id'])]; return $o; });
search_provider('travel', function ($s) { $o = []; foreach (rows('SELECT * FROM travel_bookings WHERE archived=0 AND (customer LIKE ? OR ref_no LIKE ?) LIMIT 6', ["%$s%", "%$s%"]) as $r) $o[] = ['Travel booking', $r['ref_no'] . ' · ' . $r['customer'], $r['status'], ent_url('travel_bookings', $r['id'])]; return $o; });
search_provider('paybook', function ($s) { $o = []; foreach (rows('SELECT * FROM paybook_files WHERE archived=0 AND (client_name LIKE ? OR ref_no LIKE ? OR phone LIKE ?) LIMIT 6', ["%$s%", "%$s%", "%$s%"]) as $r) $o[] = ['Paybook file', $r['ref_no'] . ' · ' . $r['client_name'], $r['status'], ent_url('paybook_files', $r['id'])]; return $o; });

// ---------------------------------------------------------------- demo data
seeder(function () {
    $u = function ($n) { return (int)val('SELECT id FROM users WHERE username=?', [$n]); };
    $b = ['created_at' => now(), 'archived' => 0];
    $sh = ins('shifts', $b + ['name' => 'Office day shift', 'start_time' => '09:00', 'end_time' => '18:00', 'days' => 'Mon–Sat']);
    $emp = [];
    foreach ([['Ateeq Rehman', 'admin', 'Managing Director', 'Management', 15000, 3000], ['Sana Malik', 'hr', 'HR Officer', 'HR', 6500, 1500], ['Imran Qureshi', 'deploy', 'Deployment Officer', 'Deployment', 6000, 1500], ['Farah Ahmed', 'finance', 'Accountant', 'Finance', 7000, 1500],
        ['Ayesha Noor', 'reception', 'Receptionist', 'Reception', 4000, 1000], ['Bilal Hassan', 'marketing', 'Marketing Executive', 'Marketing', 5500, 1000], ['Omar Siddiqui', 'ops', 'Operations Coordinator', 'Operations', 6500, 1500], ['Mariam Yusuf', 'travel', 'Travel Consultant', 'Travel', 5000, 1000], ['Zain Ali', 'it', 'Web Developer', 'IT & Digital', 7500, 1000]] as $e)
        $emp[$e[1]] = ins('employees', $b + ['ref_no' => next_number('EMP'), 'name' => $e[0], 'user_id' => $u($e[1]), 'designation' => $e[2], 'department' => $e[3], 'basic_salary' => $e[4], 'allowances' => $e[5], 'joining_date' => date('Y-m-d', strtotime('-' . rand(200, 900) . ' days')), 'nationality' => 'Pakistan', 'shift_id' => $sh, 'status' => 'Active', 'visa_expiry' => date('Y-m-d', strtotime('+' . rand(40, 600) . ' days'))]);
    ins('leave_requests', $b + ['ref_no' => next_number('LV'), 'employee_id' => $emp['marketing'], 'leave_type' => 'Annual Leave', 'date_from' => date('Y-m-d', strtotime('+10 days')), 'date_to' => date('Y-m-d', strtotime('+14 days')), 'days' => 5, 'reason' => 'Family visit', 'status' => 'Pending']);
    ins('leave_requests', $b + ['ref_no' => next_number('LV'), 'employee_id' => $emp['hr'], 'leave_type' => 'Sick Leave', 'date_from' => date('Y-m-d', strtotime('-20 days')), 'date_to' => date('Y-m-d', strtotime('-19 days')), 'days' => 2, 'status' => 'Approved', 'decided_by' => $u('admin')]);
    ins('overtime', $b + ['employee_id' => $emp['deploy'], 'ot_date' => date('Y-m-d', strtotime('-3 days')), 'hours' => 4, 'rate' => 30, 'status' => 'Approved', 'reason' => 'Late interviews']);
    ins('holidays', $b + ['name' => 'Commemoration Day', 'holiday_date' => date('Y') . '-12-01', 'days' => 1, 'kind' => 'Public']);
    ins('holidays', $b + ['name' => 'UAE National Day', 'holiday_date' => date('Y') . '-12-02', 'days' => 2, 'kind' => 'Public']);
    ins('hr_announcements', $b + ['title' => 'New management system is live', 'body' => 'All staff now check in and out from the system.', 'publish_date' => today(), 'audience' => 'All staff']);
    ins('performance_indicators', $b + ['name' => 'Files opened per month', 'department' => 'HR', 'target' => '25', 'weight' => 40]);
    ins('hr_policies', $b + ['title' => 'Attendance policy', 'body' => 'Office hours are 9:00–18:00, Monday to Saturday. Check in and check out every day.', 'effective' => date('Y-01-01')]);
    $tt = ins('training_types', $b + ['name' => 'Customer service']);
    $tr = ins('trainers', $b + ['name' => 'Dr. Nadia Karim', 'expertise' => 'Customer experience']);
    ins('trainings', $b + ['training_type_id' => $tt, 'trainer_id' => $tr, 'employee_id' => $emp['reception'], 'training_date' => date('Y-m-d', strtotime('+7 days')), 'status' => 'Planned']);
    foreach (['admin', 'hr', 'reception', 'finance'] as $i => $n) { db_insert_ignore('staff_attendance', ['user_id' => $u($n), 'day' => date('Y-m-d', strtotime('-1 day')), 'check_in' => date('Y-m-d', strtotime('-1 day')) . ' 0' . (8 + $i % 2) . ':5' . $i . ':00', 'check_out' => date('Y-m-d', strtotime('-1 day')) . ' 18:0' . $i . ':00', 'marked_by' => $u($n)]); }

    $l1 = ins('leads', $b + ['ref_no' => next_number('LEAD'), 'name' => 'Ahmed Al Hashimi', 'company' => 'Desert Rose Hotels', 'phone' => '0509990001', 'email' => 'ahmed@desertrose.example', 'source' => 'Referral', 'owner' => $u('marketing'), 'interest' => 'Hire Staff', 'status' => 'Qualified', 'next_follow_up' => date('Y-m-d', strtotime('-1 day')), 'business_line' => 'Outside Hiring']);
    ins('leads', $b + ['ref_no' => next_number('LEAD'), 'name' => 'Sara Thomas', 'company' => 'Bright Smile Dental', 'phone' => '0509990002', 'source' => 'Website', 'owner' => $u('marketing'), 'interest' => 'Web Development', 'status' => 'New', 'next_follow_up' => date('Y-m-d', strtotime('+2 days')), 'business_line' => 'General']);
    ins('crm_deals', $b + ['ref_no' => next_number('DEAL'), 'title' => '40 housekeeping staff', 'lead_id' => $l1, 'stage' => 'Proposal', 'value' => 36000, 'expected_close' => date('Y-m-d', strtotime('+15 days')), 'owner' => $u('marketing'), 'business_line' => 'Outside Hiring']);
    ins('crm_deals', $b + ['ref_no' => next_number('DEAL'), 'title' => 'Clinic website + SEO', 'stage' => 'Qualification', 'value' => 9500, 'owner' => $u('it'), 'business_line' => 'General']);
    ins('crm_deals', $b + ['ref_no' => next_number('DEAL'), 'title' => 'Chairman office VIP support', 'stage' => 'Prospecting', 'value' => 15000, 'owner' => $u('admin'), 'business_line' => 'Chairman Services']);
    ins('followups', $b + ['lead_id' => $l1, 'due_date' => date('Y-m-d', strtotime('-1 day')), 'owner' => $u('marketing'), 'note' => 'Send revised proposal', 'status' => 'Open']);

    $p1 = ins('pos_products', $b + ['name' => 'Attestation service', 'barcode' => 'RH-ATT-01', 'price' => 350, 'stock' => 999, 'active' => 1, 'business_line' => 'General']);
    $p2 = ins('pos_products', $b + ['name' => 'Passport photo set', 'barcode' => 'RH-PHO-02', 'price' => 30, 'stock' => 200, 'active' => 1, 'business_line' => 'Inside Hiring']);
    $s1 = ins('pos_sales', $b + ['ref_no' => next_number('SALE'), 'sale_date' => today(), 'customer' => 'Walk-in', 'pay_method' => 'Cash', 'total' => 410, 'business_line' => 'General']);
    ins('pos_sale_items', $b + ['sale_id' => $s1, 'product_id' => $p1, 'qty' => 1, 'price' => 350, 'line_total' => 350]);
    ins('pos_sale_items', $b + ['sale_id' => $s1, 'product_id' => $p2, 'qty' => 2, 'price' => 30, 'line_total' => 60]);
    record_payment('pos_sales', $s1, 410, ['method' => 'Cash', 'pay_type' => 'Client Payment']);

    $ct = ins('contract_types', $b + ['name' => 'Manpower supply agreement']);
    $sup = ins('suppliers', $b + ['name' => 'Al Noor Stationery', 'category' => 'Office supplies', 'phone' => '04 333 2211', 'status' => 'Active']);
    ins('contracts', $b + ['ref_no' => next_number('CTR'), 'title' => 'Gulf Construction supply agreement', 'contract_type_id' => $ct, 'party' => 'Gulf Construction LLC', 'company_id' => (int)val("SELECT id FROM companies WHERE display_name='Gulf Construction LLC'"), 'start_date' => date('Y-01-01'), 'end_date' => date('Y-12-20'), 'value' => 120000, 'status' => 'Active', 'business_line' => 'Outside Hiring']);
    $pr = ins('purchase_requests', $b + ['ref_no' => next_number('PR'), 'item' => 'A4 paper (boxes)', 'qty' => 10, 'est_cost' => 450, 'requested_by' => $u('reception'), 'reason' => 'Monthly stock', 'status' => 'Approved', 'decided_by' => $u('admin')]);
    ins('purchase_requests', $b + ['ref_no' => next_number('PR'), 'item' => 'New laptop for HR', 'qty' => 1, 'est_cost' => 3200, 'requested_by' => $u('hr'), 'reason' => 'Old laptop failing', 'status' => 'Pending']);
    $po = ins('purchase_orders', $b + ['ref_no' => next_number('PO'), 'supplier_id' => $sup, 'pr_id' => $pr, 'item' => 'A4 paper (boxes)', 'qty' => 10, 'unit_cost' => 42, 'total' => 420, 'expected' => date('Y-m-d', strtotime('+2 days')), 'status' => 'Ordered']);
    ins('vendor_bills', $b + ['ref_no' => next_number('BILL'), 'supplier_id' => $sup, 'bill_no' => 'ANS-5521', 'bill_date' => today(), 'due_date' => date('Y-m-d', strtotime('+15 days')), 'amount' => 420, 'po_id' => $po]);
    $wh = ins('warehouses', $b + ['name' => 'Head office store', 'location' => 'Business Bay', 'manager' => $u('reception')]);
    ins('warehouses', $b + ['name' => 'Al Quoz store', 'location' => 'Al Quoz', 'manager' => $u('ops')]);
    ins('inventory_items', $b + ['item' => 'Worker uniform (L)', 'sku' => 'UNI-L', 'warehouse_id' => $wh, 'qty' => 35, 'unit' => 'pcs', 'reorder_level' => 20]);
    ins('inventory_items', $b + ['item' => 'Safety helmet', 'sku' => 'HLM-01', 'warehouse_id' => $wh, 'qty' => 8, 'unit' => 'pcs', 'reorder_level' => 10]);
    ins('assets', $b + ['ref_no' => next_number('AST'), 'name' => 'Dell Latitude 5440', 'category' => 'Laptop', 'serial' => 'DL5440-8821', 'assigned_to' => $u('finance'), 'purchase_date' => date('Y-m-d', strtotime('-300 days')), 'value' => 4200, 'status' => 'In Use']);

    $pj = ins('biz_projects', $b + ['ref_no' => next_number('PRJ'), 'name' => 'Office relocation to Business Bay', 'manager' => $u('admin'), 'start_date' => date('Y-m-01'), 'end_date' => date('Y-m-d', strtotime('+40 days')), 'budget' => 30000, 'status' => 'Active', 'business_line' => 'General']);
    $m1 = ins('biz_milestones', $b + ['project_id' => $pj, 'name' => 'Fit-out complete', 'due_date' => date('Y-m-d', strtotime('+20 days')), 'is_goal' => 1]);
    foreach ([['Sign lease', 'Done', 4, 0], ['Order furniture', 'Done', 6, 8000], ['IT cabling', 'In Progress', 10, 4500], ['Move files and archives', 'To Do', 0, 0]] as $t) ins('biz_tasks', $b + ['project_id' => $pj, 'milestone_id' => $m1, 'title' => $t[0], 'assignee' => $u('admin'), 'status' => $t[1], 'hours' => $t[2], 'cost' => $t[3]]);

    $sv = ins('it_services', $b + ['name' => 'Business website', 'category' => 'Website', 'price_from' => 4500, 'description' => 'Responsive website with CMS and SEO basics.', 'active' => 1]);
    ins('it_services', $b + ['name' => 'Social media management', 'category' => 'Social Media', 'price_from' => 1500, 'active' => 1]);
    $itp = ins('it_projects', $b + ['ref_no' => next_number('ITP'), 'name' => 'Desert Rose Hotels website', 'client_name' => 'Desert Rose Hotels', 'service_id' => $sv, 'stage' => 'Milestones', 'value' => 12000, 'manager' => $u('it'), 'start_date' => date('Y-m-d', strtotime('-20 days')), 'business_line' => 'General']);
    foreach ([['Design', 'Home page design', 'Done'], ['Design', 'Inner pages', 'Done'], ['Build', 'Booking form', 'In Progress'], ['Build', 'CMS setup', 'To Do']] as $t) ins('it_tasks', $b + ['it_project_id' => $itp, 'milestone' => $t[0], 'title' => $t[1], 'assignee' => $u('it'), 'status' => $t[2], 'hours' => 6, 'cost' => 300]);
    ins('change_requests', $b + ['ref_no' => next_number('CR'), 'it_project_id' => $itp, 'title' => 'Add Arabic language toggle', 'extra_cost' => 1800, 'extra_days' => 5, 'status' => 'Requested']);
    ins('client_approvals', $b + ['it_project_id' => $itp, 'item' => 'Home page design', 'approved_by' => 'Ahmed Al Hashimi', 'approval_date' => today(), 'status' => 'Approved']);
    ins('support_tickets', $b + ['ref_no' => next_number('TKT'), 'subject' => 'Contact form not sending', 'it_project_id' => $itp, 'requester' => 'Ahmed', 'priority' => 'High', 'assigned_to' => $u('it'), 'status' => 'Open', 'details' => 'Form submits but no email arrives.']);
    ins('content_calendar', $b + ['title' => 'Hiring drive reel', 'platform' => 'Instagram', 'publish_date' => date('Y-m-d', strtotime('+2 days')), 'owner' => $u('marketing'), 'status' => 'Scheduled', 'business_line' => 'Marketing']);

    $pk = ins('travel_packages', $b + ['ref_no' => next_number('PKG'), 'name' => 'Baku 4 nights', 'service' => 'Holiday package', 'destination' => 'Baku, Azerbaijan', 'days' => 5, 'price' => 2450, 'cost' => 1900, 'inclusions' => 'Flights, 4* hotel, city tour, visa', 'status' => 'Active']);
    ins('travel_packages', $b + ['ref_no' => next_number('PKG'), 'name' => 'Umrah economy', 'service' => 'Umrah package', 'destination' => 'Makkah & Madinah', 'days' => 7, 'price' => 3200, 'cost' => 2700, 'status' => 'Active']);
    $te = ins('travel_enquiries', $b + ['ref_no' => next_number('TEQ'), 'name' => 'Faisal Khan', 'phone' => '0567770001', 'service' => 'Holiday package', 'nationality' => 'Pakistan', 'package_id' => $pk, 'destination' => 'Baku', 'travel_date' => date('Y-m-d', strtotime('+30 days')), 'pax' => 2, 'source' => 'Instagram', 'status' => 'Booked', 'assigned_to' => $u('travel')]);
    ins('travel_enquiries', $b + ['ref_no' => next_number('TEQ'), 'name' => 'Noura Saleh', 'phone' => '0567770002', 'service' => 'Holiday package', 'status' => 'Under Discussion', 'follow_up' => today(), 'destination' => 'Georgia', 'travel_date' => date('Y-m-d', strtotime('+45 days')), 'pax' => 4, 'source' => 'WhatsApp', 'assigned_to' => $u('travel')]);
    $tb = ins('travel_bookings', $b + ['ref_no' => next_number('TB'), 'customer' => 'Faisal Khan', 'phone' => '0567770001', 'service' => 'Holiday package', 'nationality' => 'Pakistan', 'package_id' => $pk, 'enquiry_id' => $te, 'travel_date' => date('Y-m-d', strtotime('+30 days')), 'pax' => 2, 'sale_price' => 4900, 'supplier' => 'Caspian DMC', 'supplier_cost' => 3800, 'status' => 'Confirmed']);
    record_payment('travel_bookings', $tb, 2500, ['method' => 'Card', 'pay_type' => 'Client Payment']);
    record_payment('travel_bookings', $tb, 1900, ['direction' => 'out', 'method' => 'Bank Transfer', 'pay_type' => 'Supplier Payment']);

    $pb = ins('paybook_files', $b + ['ref_no' => next_number('PB'), 'client_name' => 'Usman & Hira', 'phone' => '0581230001', 'service' => 'Nikah ceremony arrangement', 'agreed_value' => 8000, 'source' => 'Facebook', 'owner' => $u('admin'), 'status' => 'In Progress']);
    ins('paybook_files', $b + ['ref_no' => next_number('PB'), 'client_name' => 'Rizwan Family', 'phone' => '0581230002', 'service' => 'Marriage documentation', 'agreed_value' => 2500, 'source' => 'Referral', 'owner' => $u('admin'), 'status' => 'Open']);
    record_payment('paybook_files', $pb, 3000, ['method' => 'Cash', 'pay_type' => 'Client Payment']);
    ins('paybook_tasks', $b + ['file_id' => $pb, 'task' => 'Book venue', 'assignee' => $u('admin'), 'due_date' => date('Y-m-d', strtotime('+5 days')), 'status' => 'In Progress']);
    ins('paybook_consultations', $b + ['file_id' => $pb, 'kind' => 'Consultation', 'meet_date' => date('Y-m-d 17:00:00', strtotime('-4 days')), 'by_user' => $u('admin'), 'notes' => 'Discussed guest list and budget.']);
}, 35, true);

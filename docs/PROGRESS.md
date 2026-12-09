# Progress log & handover

Read this first in every new session. Update it at the end of every piece of work.

## Current version: 1.21.0 (9 Dec 2026)

### First message to paste in a new session
> Read CLAUDE.md and docs/PROGRESS.md fully, then continue the work. Talk to me in Roman Urdu.

### Live deployment status (owner, Hostinger)
- Hostinger hPanel → "Deploy from GitHub" for `crm.rhmanagements.com`, folder `public_html`, branch **`main`** (not the claude/* branch).
- After deploy the owner must create `public_html/inc/config.php` from `inc/config.sample.php` (MySQL name/user/password,
  `DB_HOST=localhost`, long random `APP_KEY`, `DEMO_DATA=false`) **before** the first visit; then `setup.php` creates the Super Admin.
- Not yet confirmed: whether Hostinger's GitHub deploy keeps untracked files (`inc/config.php`, `uploads/`) on each redeploy — check after the first auto-deploy.
- The owner wants the GitHub repo **private**. Early commits (before 12 Nov) contain tool attribution lines; rewriting history needs the owner's explicit OK (force-push to `main`).

### What the owner asked for in the chat (keep these decisions)
- Same business & spec, professional redesign; English-only system; mobile-friendly everywhere, especially the portals.
- Workflow: Reception enters candidate → "Assign to HR" (HR names only) → HR gets beep → HR interview Selected → file
  confirm (advance now, rest later) → Reception notified ("Ready for deployment" tab) → Reception or HR assigns the
  Deployment team/officer → candidate gets the portal email at the same moment → private chat candidate ↔ deployment team.
- Chat is private: only the deployment team (and Super Admin); admin grants others; views are audited.
- Password reset by email for every login (staff, candidate, client, agent) + admin can send reset links.
- MySQL on Hostinger; strong security; nothing may reveal the technology or who built it.
- Super Admin dashboard per section (Inside, Outside, Travel & Tour, Marketing, Marriage Bureau, IT & Business Dev,
  Accounts, Staff & Attendance); income/expense/profit per section; accountant enters income/expense per section.
- Staff teams per section; per-staff performance & attendance for the admin. HR must NOT see staff attendance.
- Marketing report: candidates by "through whom" and by source, per day.
- Configurable notification sounds and icons; beeps on new entries.
- The Super Admin (owner) does **not** check in/out; attendance is for staff only.
- Dashboard heading for the Super Admin is simply "Welcome to Super Admin Panel".
- Very professional, animated, attractive UI (elevated shadows, hover/click effects, smooth sidebar).
- Keep the daily flow SIMPLE: reception enters basics (CV optional, camera for paper CVs); HR sees simple data + CV preview;
  HR file = agreed total + paid now + remaining date (no fee plans); spoken alerts; deployment works from one screen
  (chat + details + CV + actions); locations also go into the chat; chat links clickable.

Everything below is built, on `main`, and tested on **SQLite and MySQL (MariaDB 10.11)**.

### Built
- **Whole specification v1.0**: Reception → HR → Inside file & fees → Deployment → Candidate portal; Outside hiring
  (companies, demands, agents, batches, workers, ops, closure) + Client and Agent portals; Finance, double-entry
  accounting, invoices; HRM, CRM, POS, ERP, Projects, IT & Digital, Travel & Tour, Marriage Bureau (paybook);
  WhatsApp webhook & inbox; messenger, calendar, meetings, CMS, KB, support, goals; reports; CSV import/export; audit.
- **v1.1**: password reset by email for staff + all portals (single-use 60-min links, hashed tokens, rate limited);
  admin can send reset links; SMTP mailer (Hostinger), branded HTML emails, email log; beep + pop-up live
  notifications; Reception "Ready for deployment" tab with inline assign; HR dropdown; HR interview → file confirm;
  candidate gets the portal activation email when Deployment is assigned; **private candidate chat**
  (deployment team + Super Admin only, admin grants others; views audited; attachments protected).
- **v1.2**:
  - **MySQL / MariaDB support** (same code for SQLite). `inc/config.php` (from `inc/config.sample.php`) picks the driver.
  - **Live mode**: with a config file the system starts empty; `setup.php` creates the first Super Admin (then locks).
  - **Security**: CSP with nonces, no `X-Powered-By`, frame/nosniff/referrer/permissions headers, HSTS on HTTPS,
    generic session cookie, idle sign-out (`SESSION_IDLE_MINUTES`), IP-based login throttling (staff + portals),
    10-character passwords, upload content check (real file type), SMTP password & WhatsApp token **encrypted**
    with `APP_KEY`, SQL-injection fix (`datecol`), open-redirect fix, `.git` / `inc` / `data` / `docs` blocked.
  - **Sectioned Super Admin dashboard** (`index.php?s=`): Overview, Inside Hiring, Outside Hiring, Travel & Tour,
    Marketing, Marriage Bureau, IT & Business Dev, Accounts, Staff & Attendance — live tiles (refresh every 30 s and
    on every new alert), animated charts, income / expense / profit per section, team performance and attendance.
  - **Section accounts**: every payment carries its section (`payments.section`); Finance → *Section accounts*
    shows each section's income, expenses and profit and has "Add income / Add expense" for that section.
  - **Staff teams** (`users.team`, Staff & Roles) — used by section dashboards and attendance.
  - **HR no longer sees staff attendance** (HR role: candidates, inside, fees, recruitment only); HR sees
    "My progress this month" on My Dashboard (entries, interviews, files, sent to deployment).
  - **Marketing → Candidate sources** report (through whom / by source / per day) — also in Reports.
  - **Notification sounds**: Admin → *Notification sounds*: per alert type on/off, sound (8 choices, Test button),
    icon. New-entry alerts for the Super Admin and for the team concerned (leads, demands, travel enquiries, tickets…).

### How to test (both databases)
- SQLite: `php -S localhost:8000 router.php` (no config file → demo data). Logins in README.
- MySQL: create a database + user, then either write `inc/config.php` or start PHP with env vars:
  `RH_DB_DRIVER=mysql RH_DB_HOST=127.0.0.1 RH_DB_NAME=rh_test RH_DB_USER=rh RH_DB_PASS=... RH_DEMO_DATA=1 php -S localhost:8000 router.php`
- Last results (15 Nov, both DBs): crawl of ~1,565 pages with 0 errors; acceptance suite 36/36; reset + workflow + chat
  privacy + v1.4 + v1.5 checks 83/85 (A1 counted twice) (the 1 is a test-script quirk, behaviour verified by hand); live-mode + security checks all pass.

- **v1.3** (15 Nov): Super Admin hero "Welcome to Super Admin Panel"; no check-in/out for the Super Admin (excluded from
  attendance counts, manual box and staff tables); elevated tiles with coloured shadows, 3D tilt + light glare, click
  ripple, money counters animate, cards slide in when scrolled into view (charts start then), sidebar sliding highlight,
  glowing active item and staggered entry; section tabs no longer clip.

- **v1.4** (15 Nov, simplified daily flow):
  - Reception form: main fields first, the rest under "More details (optional)"; **CV optional**; **"Take photo of paper CV"**
    (phone/tablet/webcam camera, several pages joined into one image; needs HTTPS on the live site).
  - HR gets a **spoken announcement** ("New candidate entered: …") plus the pop-up; voice per alert type can be switched
    in Admin → Notification sounds (Voice column). Reception hears "Candidate selected: … Please assign the deployment
    team." (no money mentioned); the deployment team hears "New file ready for deployment: …".
  - HR and Deployment do **not** see "through whom" / source fields (`hide_roles` field option in the engine).
  - **CV preview** on the candidate page (PDF / photo shown inline; Word files download).
  - **File done** form without fee plans: agreed total payment, paid now (today's date saved automatically), remaining
    amount shown live, remaining payment date. Fee plans are no longer required anywhere.
  - **Deployment workspace** = Candidate Chat with a side panel: basic details, CV, interview locations and the actions
    (send location, final outcome, payment received, full record, close file). "My Candidates" and alerts open it.
  - A sent interview location is also **posted in the chat** with a clickable map link; **links in chat are clickable**.
  - Empty related lists are hidden on detail pages (simpler screens).

- **v1.5** (15 Nov, simpler again + voice + app-like portal):
  - **HR simple screen** (`candidate_simple()` / `candidate_simple_screen()` in inside.php, engine option `simple` + action flag
    `simple_hide`): basic details + CV preview + ONE box "Interview result & payment" → result (Selected / Not selected /
    On hold), agreed total, Paid now? Yes/No, amount, pays later (live), later date → **File done** (hidden action `hrdone`).
    Then the same screen shows **Assign to deployment team** (HR or Reception). "Show all details" (`&full=1`) opens the full record.
  - **Spoken messages editable by the Super Admin**: Admin → Notification sounds → "Spoken messages" (`VOICE_MSGS`,
    `voice_text()`, `notify_msg()` in functions.php, setting `voice_msgs`). Placeholders like {name} {position} {amount}.
  - New alerts: Reception "File done: … assign the deployment team" (no money), Super Admin "New file opened … Payment
    received" (the separate payment alert is skipped for that receipt), Super Admin "New enquiry/lead received", "Payment
    received: amount from party", "Deal done" (CRM deal → Won); deployment: "activated the portal", new message, interview reply.
  - **Repeat voice**: pop-up has ↻ repeat; opening an alert shows a bar with "Repeat voice"; notifications list has Repeat.
  - **Deployment chat**: header with WhatsApp (wa.me, UAE 05x → 9715x) and call buttons; "Start the conversation" empty
    state; until the candidate registers: "Portal not active" strip with Send link by WhatsApp / Copy / Email (same 7-day
    link, not regenerated); message box opens after registration; "Portal link" button hidden once registered.
  - Candidates without email: portal username = phone digits; candidates can sign in with email or phone.
  - **Message box** (`chat_composer()`): attach, camera photo, send my location (Google Maps link), auto-grow; photos show inline.
  - **Candidate portal = phone app**: bottom tab bar (Chat, Interviews, Payments, Profile), home = status card + pending
    interview cards (Open map, quick result) + chat. Permissions-Policy now allows geolocation=(self).

- **v1.5.1** (16 Nov): **10 voice styles** for spoken alerts (Admin → Notification sounds → Voice style, each with Listen;
  `VOICE_STYLES` / `voice_style()` in functions.php, setting `voice_style`, `<body data-voice>`; JS `STYLES` + `pickVoice()` choose the
  closest real voice on each device by accent and gender). Owner is listening to them and will say which one to keep as default.

- **v1.6** (16 Nov):
  - **Recorded voice (owner chose sample No. 1, warm American woman)** is the default for all spoken alerts: `assets/voice/<key>.mp3`
    (one per `VOICE_MSGS` key + `candidate_chat` + `general`). The recording says the fixed words; the name/position
    (`VOICE_TAILS`, stored per notification in `notifications.say_tail`, key in `msg_key`) follows in the device voice
    (Admin toggle "also read the name"). If the Super Admin changes a message's words, that alert falls back to the device
    voice for the whole text (the recording would no longer match). Voice style 0 = recorded; 1–10 = device voices.
    Recordings cannot be made on the hosting; to change a recording, replace the MP3 with the same file name.
  - **Printable Forms** (`forms.php`, `inc/modules/forms.php`, area Control; Super Admin, or roles given the module):
    upload a blank PDF form, set serial prefix/digits/next number, position (mm from left/top), text size, first or every page,
    optional white box. "Print N copies" reserves the next N numbers in one transaction, records a Print history row
    (who, when, from–to, note) and the browser builds one PDF with N copies, each stamped with its serial
    (`assets/forms.js` + `assets/vendor/pdf-lib.min.js`, MIT licence file beside it). "Test the number position" uses no numbers.
    Reprint keeps the same numbers and is recorded with a reason. The next number can never be set below printed numbers.

- **v1.7** (22 Nov, premium look + voice messages):
  - **Premium layout** (CSS block "v1.7" at the end of `assets/app.css`): soft gradient page background, 3D layered card
    shadows with a light top edge, card headers with icon chips, page heads with a gradient icon tile (`.ph-ico`, used by
    `module_page()` and `page_head()`), module tabs as a segmented pill bar with icons (`.tabs.pro`, icon from the tab's entity),
    sidebar with gold active marker and icon chips, glass top bar, gradient buttons, focus rings, table row accent.
  - **Bell menu**: the bell opens a live panel (latest 12, unread marked, Repeat voice per item, Mark all read, View all) from
    `notifications.php?pop=1`; refreshes and rings when a new alert arrives.
  - **Voice messages in chat** (staff and candidate portal): mic button → record (timer + wave) → Send voice / Cancel; max 5 min.
    Saved as webm / ogg / m4a (`CHAT_TYPES`, content checked), played with an audio player in the chat. Permissions-Policy
    now allows microphone=(self). Attach (PDF/photo), camera and location were already there.

- **v1.8** (22 Nov): **Check-in / check-out only on the office Wi-Fi** — Admin → Office network (`admin.php?t=office`).
  Switch on/off (cannot switch on with an empty list; removing the last network switches it off), office networks as single IPs
  or CIDR ranges, IPv4 and IPv6 (`ip_match()`, `ip_rule_valid()`), "Add this network" saves the address of the computer the admin
  is using, staff who may check in from anywhere, blocked attempts list (audit action `attendance-blocked` with the address),
  advanced proxy-header choice (`setting ip_header`) for sites behind a CDN. Only self check-in/out and the Reception manual box are
  limited (the person pressing must be on the office network); all other work is unchanged. Addresses saved on each attendance
  row (`staff_attendance.in_ip` / `out_ip`); audit rows now use `client_ip()`.

- **v1.8.1** (22 Nov): **Voice No. 1 fix** — browsers block sound that starts by itself until the person taps the page; the old code
  then fell back to the computer voice ("same old voice"). Now one reusable audio player is unlocked by the first tap; a blocked alert
  waits and plays on the next tap (small hint toast), and the computer voice is never used when a recording exists (only if the
  file is missing). Reading the name after the recording (computer voice) is now OFF by default (upgrade_v19).
  Admin → Notification sounds → **Check this device** tests playback (ok / blocked / file missing). Office network page shows
  today's check-ins with network (office/outside + address); Reception attendance box has a Network column.

- **v1.9** (22 Nov):
  - **Check-in / check-out sound**: the button posts in the background (`X-RH-Ajax`), `attendance_handle()` answers JSON; a
    confirmation card shows (on time / late by …, hours worked) and a chime + recorded voice plays (`assets/voice/check_in.mp3`,
    `check_out.mp3`). Works without JavaScript too (normal post).
  - **Staff Attendance** module (`attendance.php`, `inc/modules/attendance.php`, area People; Super Admin or roles given it):
    Monthly overview (present/working days, absent, late days + total, left early, hours, overtime, attendance % bar, Excel/CSV),
    Staff report (choose a name + month: every day with status Present/Late/Absent/Day off/Holiday/Not joined, in/out, hours,
    late by, left early, overtime, network, Excel), Office hours (start/end, grace minutes, working days, public holidays;
    setting `att_cfg`, default 09:00–18:00 Mon–Sat). Days off worked are shown separately, not as extra present days.
  - **Collect data from the CV** (candidate form + public registration): CV field is first; upload a PDF/photo or scan with the
    camera → the browser reads it (`assets/cvread.js`: PDF text via pdf.js, photos/scans via text recognition, all files served
    from `assets/vendor/ocr/`, nothing sent elsewhere) and fills empty fields (highlighted green). Camera pages are saved as one PDF
    (pdf-lib). CSP now allows 'wasm-unsafe-eval' for the reader. Word files are not read automatically.
  - **Online registration link** (`candidate_register.php`, `?pos=Position` preselects): 4 short steps, CV optional with the reader,
    duplicate check (phone/email/passport), rate limit per address; Reception gets a recorded-voice alert (`reception_new`) and the
    candidate shows in the HR-assign queue with an "Online" badge. Reception page has a link card (copy / send by WhatsApp / open).
  - **Staff home** ("Your work today" tiles): Reception, HR and Deployment see only their next steps with live counts; the
    attendance box is on the home page.

- **v1.10** (22 Nov):
  - **Spoken sequences**: `vclip($key)` (recording), `vname($name)` (recorded staff name from `assets/voice/names/<full-name>.mp3` or
    `<first-name>.mp3`, else the device voice), `say_now($seq, $text)` = confirmation played when the next page opens (`data-say-now`,
    with a Repeat toast). JS `playSeq()` plays recordings and spoken words one after another.
  - **Check-in**: "Good morning / afternoon / evening, <name>. Have a great day at work. You are checked in." Check-out: same text as before.
    Card has "Repeat voice" + Done while Admin → Notification sounds → "Show Repeat voice" is ticked (default on for testing).
    Switches: `att_voice`, `att_repeat`, `action_voice`. Staff names recorded so far: demo staff + "Hayat" (record more on request,
    same voice, file name = name in lower case with dashes).
  - **Work confirmations** (to the person who did it): candidate saved (+ assigned to HR), assigned to HR, file done, assigned to
    deployment. Alerts: HR "You have a new candidate assigned" + name, ready for position (`hr_new` text changed); reading the
    name after recordings is ON again (upgrade_v20). Candidate portal: interview location → "You have a new interview invitation…",
    first sign-in → "Welcome to your candidate portal".
  - **Super Admin home**: "Today at a glance" tiles (add candidate, waiting for HR, with HR, ready for deployment, staff present,
    received today, registered online, in deployment); all stat boxes restyled like the staff work tiles.

- **v1.10.1** (22 Nov): Staff Attendance → **Testing** tab: testing mode switch (`att_test`; staff see "Check in again" after
  checking out, the new check-in replaces today's times), "Reset today" per person and "Reset everyone today" (work even when
  testing mode is off), reset history. Every reset is audited (`attendance-reset`, old times kept). Switch testing mode off when done.

- **v1.11** (24 Nov): **Travel & Tour portal** (business.php, travel section):
  - Services list (Admin options `travel_services`): air ticket, Umrah, Hajj, UAE visit visa, visa change, inside Dubai tour, desert safari,
    city tour, holiday package, hotel, airport transfer, insurance. Lost reasons list `travel_lost_reasons`.
  - **Leads** (`travel_enquiries`): customer, phone, WhatsApp, nationality, service, package, purpose, destination, dates, travellers,
    budget, source, stage New → Contacted → Under Discussion → Quoted → Booked / Lost, next follow-up, handled by. Actions: Update stage
    (with note), **Deal done — create booking** (price, supplier cost, live margin, payment received now), Mark lost (reason).
    Quotation saved → lead becomes Quoted.
  - **Bookings**: service, nationality, PNR/reference, flight/hotel details, sale price, supplier cost, **other costs**; margin =
    sale − supplier − other; customer payments (in) and supplier/expense payments (out) through `record_payment` (section Travel & Tour).
  - **Dashboard**: Today tiles (add lead, leads today, deals today with sales/margin, follow-ups due), period filter, leads / open /
    deals + conversion / lost, sales, cost, margin, received, customers owe, supplier payable, cash margin, **by service** table,
    **day by day**, lead stages, top nationalities, follow-ups list, **Excel export** (bookings + leads).
  - Travel Team home has its own "Your work today" tiles. Long money values in stat boxes use a smaller font.

- **v1.12** (25 Nov): **Daily Reports** (`dailyreport.php`, `inc/modules/dailyreport.php`, area Home):
  - Team comes from the staff member's team (Travel & Tour / Marketing / Outside Hiring), else the role name (`dr_team()`).
  - **My daily report** (today or up to 7 days back, one per person per day, can be updated): team fields — Travel: customers
    contacted, follow-ups, met in office; Marketing: posts, comments replied, messages replied, leads, platforms, tasks done;
    Outside Hiring: candidates dealt with, visas received, agents in discussion, documents in process, interviews — plus
    what I did, plan for tomorrow, problems. **Counted automatically** (`dr_auto()`): Travel new leads, deals, conversion, sales,
    to pay vendors, profit, open leads; Marketing posts recorded, enquiries/leads entered, candidates from their posts; Outside
    candidates submitted, moved to visa/ready, joined, agent conversations, documents added, workers in documentation/visa.
    Month progress for the person under the form. Saving speaks "Your daily report has been saved".
  - **Team reports** (perm approve / Super Admin): filters (dates, team, staff), "not submitted today" list, Excel export.
  - **Progress**: per team, per person for a month: reports, typed totals and automatic totals.
  - Roles Travel Team, Marketing, Outside Operations get the module (upgrade_v21). Home tile "Submit today's report".

- **v1.13** (25 Nov): **Call & Announce** (`office.php`, `news.php`, `inc/modules/announce.php`; console is Super Admin only):
  - **Call to office**: staff cards (role, in office / not checked in) → one click calls; optional message. The staff screen shows a
    full-screen alert (ringing bell) and the recorded voice says "<name>, please come to the office. The management is calling you."
    (staff name from `assets/voice/names/`), repeated every 20 s up to 4 times until "I'm coming". The Super Admin then hears
    "<name> is on the way to your office". Recent calls with status (Waiting / Coming / Closed). Table `office_calls`.
  - **Announcements**: type (Announcement, News, Task, Holiday, Urgent), title, message, to all staff / a team / chosen staff,
    optional "show until Got it". Staff get a full-screen announcement with voice; Announcements page for everyone (menu, Home);
    the Super Admin sees "x / y read" and who read it. Tables `announcements`, `announcement_reads`.
  - Pending calls/announcements also pop up when the person opens any page (`big_alerts()`); alerts show one after another,
    calls first. New alert types `call`, `announce` in Notification sounds.
  - **Check-in lock**: outside the office network staff see only a locked (disabled) Check in / Check out button — no text about
    the office Wi-Fi; a forced attempt answers "Check-in and check-out are locked at the moment."

- **v1.13.1** (25 Nov): office Wi-Fi fix — with IPv6 every device has its own address, so a saved single IPv6 address now
  stands for its /64 network (`ip_office_rule()`; "Add this network" saves the /64). Staff who see the lock are logged once per
  address (`attendance-locked`); Admin → Office network → "Could not check in" lists them with **Allow this network**.
  Warning on that page when the site seems to be behind a CDN/proxy.

- **v1.14** (30 Nov): **Team privacy** — `team_kind()` (hr / deploy / reception from the role name), `cand_scope()`, `file_scope()`
  in inside.php; entity option `scope` now also guards opening/changing a single record (`crud_allowed()` in the engine).
  - HR: only candidates assigned to / entered by them, own files, dues, receipts, search, recruitment counts; home shows
    **My progress** (interviews done, files done, agreed and collected this month, remaining on my files) and nothing company-wide.
  - Deployment: only candidates given to them or their team (lists, pipeline, closed files, interview locations, search); home and
    My Candidates show **My progress** (received, in deployment, selected, pending amount, collected by me).
  - Reception: payment amounts hidden in queues and candidate pages unless Admin → **Team privacy** → "Show amounts to
    Reception" (setting `reception_money`, default off). Reception sees "HR finished the file — assign the deployment team".
  - Assigning to deployment is done by Reception or HR (Deployment no longer sees unassigned files).

- **v1.14.1** (30 Nov): **Learn office network** (Admin → Office network): 15 minutes during which the network of every staff member
  (not the Super Admin) who opens any page is added to the office list (`office_learning()`, `office_learn_now()` inside
  `att_allowed()`, setting `office_learn_until`, audit `office-network-learned`). Solves offices that use both IPv4 and IPv6 or whose
  address changes. "Could not check in" also offers "Allow range x.x.x.0/24" for IPv4.

- **v1.15** (30 Nov): **Owner view** — a Super Admin user can have a *simple view* (`users.view_mods`, JSON list of module keys;
  `simple_view()` in auth.php; `can()` for a Super Admin with a simple view allows only those modules + `SIMPLE_ALWAYS`).
  Admin Control Centre → **Owner view**: list of Super Admins (full / simple), **Add another Super Admin** (name, username, email,
  password — changed at first sign-in, simple or full), per user **Use the owner set** (`OWNER_PRESET`: reports, attendance, daily
  reports, call & announce, finance, invoices, inside hiring, outside hiring, travel, marriage, marketing, CRM, HRM, goals, calendar,
  meetings), **Give the full view**, or tick sections (technical ones marked, `OWNER_TECH`). The last full-view Super Admin cannot be
  limited. Simple-view home: "Welcome, <name>", no technical warnings; tiles and dashboard boxes link only to allowed pages.

- **v1.15.1** (30 Nov): Owner view → **Manage account** for another Super Admin (not yourself): change password (optionally ask
  them to choose their own at next sign-in), pause / switch on (signed out at once), delete (type the username to confirm; the
  account is deactivated and renamed `<username>.deleted.<id>` so history stays and the username is free again). The last
  full-view Super Admin cannot be paused or deleted. Sessions now carry a password key (`pw_key()`, `$_SESSION['pwk']`): when a
  password is changed elsewhere, sessions opened with the old password are signed out.

- **v1.16** (3 Dec): **Travel costing sheet** on every booking (`travel_items`: item type from options `travel_item_types` — air
  ticket, hotel, package, Umrah, visa, car/transport, transfer, tour, insurance, service fee, other — description, quantity, client
  price each, our cost each, optional VAT %, supplier). Adding/removing a line (hidden booking actions `additem`, `delitem`) re-calculates
  the booking (`travel_sync_totals()`: selling price incl. VAT, supplier cost, `vat_amount`). New optional booking field
  `card_fee` (card / bank charges). Profit = selling price − VAT − supplier cost − other costs − card charges (`travel_money()`).
  Booking page: totals tiles, sheet with line profits and live profit while typing, money position, donut "where the client's money
  goes", profit by item. **Prints** (`travel_print.php?id=&kind=client|internal`): client statement (no costs) and internal costing
  sheet with profit; travel module permission required.

- **v1.17** (3 Dec): **RH Travel & Tours invoices** — Admin Control Centre → **Travel invoice** (setting `travel_brand`: name, address,
  phone, email, website, TRN, invoice prefix/digits/next number, payment details, thank-you note; `travel_brand()`,
  `travel_invoice_number()` skips numbers already used). Booking → **Create invoice** (hidden action `invoice`; number given once,
  `invoice_no`, `invoice_date`) → `travel_print.php?kind=invoice` ("Tax invoice" when VAT is present). Client statement and internal
  sheet also use the travel details. Bookings tab renamed **Clients & invoices** (Invoice column); booking field client email.
  Costing lines have **To buy / Bought** (`travel_items.bought`, action `buyitem`); dashboard list "To buy (tickets, visas, hotels…)".
  Travel dashboard and Travel team home: "New client / invoice" tile.

- **v1.18** (6 Dec): **Open File Data** (`register.php`, `inc/modules/register.php`, module `register`, area Inside Hiring) —
  one sheet-style register in the owner's column order: No. (file / form no.), Date, Candidate name, Reference, Contact,
  Nationality, Gender, Apply for, Visa status, Fee, Paid, Remaining, HR, File done, Deployment, Job status, Remarks, Final remarks,
  Entered by. Rows = system candidates (live from candidates + latest inside file + receipts) **plus previous data**. Filters
  (search, all / files / staff / online / previous, job status, dates, remaining only), coloured status bars, paging, CSV download
  (perm `export` or Super Admin). **Amounts per person**: setting `amount_users` (JSON user ids), Admin → Team privacy → "Who can see
  amounts in Open File Data"; `amounts_ok()` in auth.php; field flag `money_view` (engine `field_allowed($f, $ctx)`: amount may be typed
  on a new record, hidden afterwards for others). **Previous data entry** (entity `previous_files`, prefix OLD-): fee and
  "paid so far" (new_only), later payments via "Receive payment" (finance perm, receipts on `previous_files`), job status
  (File open … Placed / Not placed / Refund), company, remarks. **Import Excel sheet** (`t=import`): .xlsx (own reader, first sheet,
  shared strings, Excel dates) or .csv; header names matched by aliases (f, Date, Candidate Name, Refrence, Contact, Visa Staus, Fee,
  Paid, Remaining, Status, Remarks, Final Remarks…), check page first, rows with a phone already in previous data skipped.
  **Online entries**: tab + Reception card "New online registrations" (filled by the candidate), "Entered by" on queues and the
  candidate page (`entered_by()`). Candidates got a **Gender** field (also on the online form and read from CVs).
  Upgrade `upgrade_v22`: every non-super role gets `register` (Reception add/edit, Finance finance/export); Finance users preset
  in `amount_users`. Owner preset includes `register`. Tests: register script 34/34 + crawl (~1,000 pages) on SQLite and MariaDB.

- **v1.18.1** (6 Dec): Previous data → **Move into the system** (action `move` on `previous_files`, Reception = register add +
  candidates add). Creates the candidate (source "Previous data", notes keep the OLD- number and remarks) at a stage from the old
  job status (`prev_target_stage()`): with a fee an inside file is made with `inside_files.opening_paid` = paid so far (old amount +
  receipts on the old record). `paid_total('inside_files')` adds `opening_paid`, so remaining is right everywhere, but it is not
  a receipt and not in the books / collections. HR and deployment pre-selected from the old sheet names; choosing deployment runs
  the normal Deploy action (chat, portal link, notification), otherwise the file waits in Reception → Ready for deployment.
  Old record gets `moved_to`, is locked, and leaves Open File Data (the system row replaces it). Tests 34/34 + 14/14 both DBs.

- **v1.19** (7 Dec): **Voice and video calls in the candidate chat** — WebRTC browser to browser (`assets/call.js`), signaling by
  polling `call.php` (`do=start|poll|accept|signal|end`; staff session or candidate portal session; entities `chat_calls`
  (Ringing/Active/Ended/Missed/Declined/Cancelled, duration) and `call_signals`). Staff ring for candidate calls only if they are
  in the candidate's deployment team (`call_listen_staff()`, body `data-callpoll`); first to answer wins. Full-screen call screen
  (incoming ring made with WebAudio + vibrate, accept/decline, mute, camera off, flip camera, timer, make small). Each call
  leaves one line in the chat (`[[call:kind:status:seconds]]`, shown with `call_pill()`, `chat_preview()` for lists/alerts);
  missed candidate calls notify the team; candidate gets "Missed call" alert. STUN = Google; optional TURN relay in admin
  (setting `call_turn`). **Chat features on/off** (Admin → Chat features, setting `chat_features`, `chat_feature($k,$side)`):
  voice calls, video calls, voice messages, photos, documents, location (staff / candidate), WhatsApp and phone buttons
  (staff); calls need both sides on; uploads blocked server-side (`chat_upload_blocked()`). Chat box larger (full-height
  layout, wider messages, header buttons wrap). **Ring staff** for Super Admins (main and owner view): gold "Ring staff"
  button in the top bar (popover) — since v1.19.1 only there, by the owner's request (no dashboard box, no admin tab)
  (`ring_staff_panel()`: dropdown grouped by in office / checked out / not checked in, optional message → `office_call()`,
  `_back` returns to the page). Tests: calls API 33/33, real two-browser video call (Playwright fake devices) connected,
  register 34/34, move 14/14, crawls — SQLite and MariaDB.
- **WhatsApp Inbox (v1.20.0, Super Admins only — main admin and owner view)** `wainbox.php`, `inc/modules/wainbox.php`,
  `assets/wainbox.js`. All business WhatsApp numbers (Marketing, Travel & Tour, …) in one WhatsApp-Web-style screen; green
  "WhatsApp" button with unread badge in the top bar (`poll.php` → `wa`) + sidebar Control → WhatsApp Inbox. Official
  WhatsApp Business Platform (Cloud API) chosen by the owner — no QR session; each number connected once with a permanent
  System User token (`secret_put('wa_tok_<id>')`, falls back to shared `wa_token`). Entities `wa_numbers`, `wa_contacts`
  (chat list + unread), `wa_chat` (messages, status sent/delivered/read/failed, sender). Number chips with unread counts,
  search, 4-second live refresh, Enter to send, photo/document/audio upload (`/{pnid}/media`), received media downloaded
  once into `uploads/wa/` (served only via `wainbox.php?media=`; `file.php` blocks `wa/` for others), 24-hour window rule
  (free text only within 24 h of the customer's last message, else template), "Send template" + "New chat" (template),
  contact name/note, link to the candidate with the same phone, every reply audited with the sender's name.
  Setup screen (`wainbox.php?v=setup`): add/edit/remove numbers, Test (checks the number with Meta and subscribes the app to
  the WABA), one webhook URL + verify token for all numbers, optional App secret (`wa_app_secret`, X-Hub-Signature-256
  check in `webhook.php`), last webhook calls, step-by-step Meta guide (coexistence, System User token, webhook).
  `webhook.php` routes by `metadata.phone_number_id` (`wa_webhook_value()`), still feeds the old staff enquiry inbox when
  `wa_enabled`. Graph base URL setting `wa_graph_base` (default v21.0) lets tests use a local mock. Module key `wainbox` is
  in `SUPER_ONLY` and `SIMPLE_ALWAYS`. Tests: 49/49 (mock Graph server) + old suites + crawls — SQLite and MariaDB.
- **Candidate WhatsApp chats for teams (v1.21.0).** A WhatsApp number can be marked **Candidate chats** (`wa_numbers.shared`,
  e.g. the company Deployment number). Module `wacand` ("WhatsApp Chats", Inside Hiring; Open = read, Add = reply) shows only
  those numbers in the same inbox (`wa_full()` = Super Admin all numbers + setup; `wa_allowed()`, `wa_can_reply()`,
  `wa_num_ids()/wa_scope()/wa_sees_number()` scope list, thread, live refresh, send, media, `file.php`, poll badge).
  Defaults (upgrade_v23): Deployment read + reply, Reception read. **Admin → Team access** tab: per role switches for
  see WhatsApp chats / reply / Open File Data enter files (`register` add) / edit files (`register` edit); audited
  (`team-access`). Webhook also stores `message_echoes` (replies typed on the phone's WhatsApp Business app with
  coexistence → `via='phone'`, shown "Sent from the phone") and `history` (older chats on connect, no unread).
  Candidate chat page (`chat.php`) shows a "WhatsApp chat" button with unread count when the candidate's phone has a
  WhatsApp conversation (`wa_contact_for_candidate()`); the WhatsApp thread links back to "Portal chat" and the
  candidate. Cost: receiving + replies within 24 h are free (Meta); only business-started templates are paid.
  Tests: t_wa2 32/32 + t_wa 49/49 + old suites — SQLite and MariaDB.

### Not done yet / ideas for next sessions
- Calls on very strict networks need a TURN server (Admin → Chat features); without it a few networks cannot connect.
- Per-user permission overrides (today: roles; duplicate a role per person if needed).
- Two-factor login (spec says not included; can be added later).
- Automatic MySQL backup download inside the app (use hPanel → Backups / phpMyAdmin export).
- Chairman Services service list (waiting for the owner).
- WhatsApp: the staff enquiry inbox (`whatsapp.php`) still stores replies as notes; real sending is in the Super Admin WhatsApp Inbox.
- WhatsApp Inbox: voice-note recording and template picker from Meta (today the template name is typed).
- Demo-data cleanup tool (live installs start empty, so only needed for old demo databases).

## Change log
- 2026-12-09 · v1.21.0 · Candidate WhatsApp chats for Deployment/Reception (admin chooses teams in Admin → Team access), phone-app replies and history synced, Open File Data entry switch per team.
- 2026-12-08 · v1.20.0 · WhatsApp Inbox for the Super Admins: all business numbers in one WhatsApp-Web-style screen (official Cloud API, permanent connection), top-bar button, setup guide.
- 2026-12-07 · v1.19.1 · Ring staff only in the top bar (owner's request): removed from the dashboard and the Admin Control Centre tab.
- 2026-12-07 · v1.19.0 · Voice/video calls inside the candidate chat, chat features on/off by admin, larger chat, Ring staff for both Super Admins.
- 2026-12-06 · v1.18.1 · Previous data: Move into the system (candidate + file with paid so far, optional deployment assign).
- 2026-12-06 · v1.18.0 · Open File Data register in the owner's sheet format, previous data entry + Excel import, amounts per person, online entries for Reception.
- 2026-12-03 · v1.17.0 · RH Travel & Tours invoices with own details and numbers, purchase status per line, New client / invoice shortcuts.
- 2026-12-03 · v1.16.0 · Travel costing sheet per booking with VAT and card charges, automatic profit, charts and printable statements.
- 2026-11-30 · v1.15.1 · Manage another Super Admin: change password, pause, delete; old sessions end after a password change.
- 2026-11-30 · v1.15.0 · Owner view: extra Super Admin with a simple, business-only view chosen by the main Super Admin.
- 2026-11-30 · v1.14.1 · Learn office network for 15 minutes; allow IPv4 range from blocked list.
- 2026-11-30 · v1.14.0 · Team privacy: HR and Deployment see only their own data and progress; Reception amounts hidden by default with an admin switch.
- 2026-11-25 · v1.13.1 · Office network: IPv6 devices on the same Wi-Fi allowed, one-click allow from 'Could not check in', CDN warning.
- 2026-11-25 · v1.13.0 · Call to office with spoken name, announcements to staff with read receipts, plain lock for check-in outside the office.
- 2026-11-25 · v1.12.0 · Daily reports for Travel, Marketing and Outside Hiring with automatic numbers, team view, progress and Excel.
- 2026-11-24 · v1.11.0 · Travel & Tour: leads pipeline, deal-to-booking, costs and margin, daily/service reports, Excel.
- 2026-11-22 · v1.10.1 · Attendance testing mode and admin reset of today's check-in.
- 2026-11-22 · v1.10.0 · Check-in greeting with name + repeat, spoken work confirmations, Super Admin glance tiles, smooth stat boxes.
- 2026-11-22 · v1.9.0 · Check-in/out sounds, Staff Attendance reports + Excel, fill the form from the CV (upload/camera, PDF scans), online registration link, staff work tiles.
- 2026-11-22 · v1.8.1 · Recorded voice plays reliably (no fallback to the computer voice), device check button, attendance network columns.
- 2026-11-22 · v1.8.0 · Office Wi-Fi rule for check-in/check-out with admin settings, exceptions and blocked-attempt log.
- 2026-11-22 · v1.7.0 · Premium layout (3D cards, pill tabs, sidebar, top bar), live bell menu, voice messages in chat.
- 2026-11-16 · v1.6.1 · Recorded voice switched on for existing installs (an earlier saved device-voice choice was overriding it); alerts without their own recording start with the recorded "You have a new notification"; Print history "Printed by" column fixed.
- 2026-11-16 · v1.6.0 · Recorded professional voice for all alerts (owner's choice No. 1); Printable Forms with running serial numbers and print history.
- 2026-11-16 · v1.5.1 · Ten selectable voice styles for spoken alerts with Listen buttons.
- 2026-11-15 · v1.5.0 · HR one-box File done, assign from the same screen, admin-editable spoken messages, repeat voice, admin alerts (file/payment/lead/deal), deployment chat with portal link + WhatsApp + camera/location, phone-app candidate portal.
- 2026-11-15 · v1.4.0 · Simplified reception/HR/deployment flow: CV optional + camera, voice alerts, CV preview, plan-free file form, deployment workspace, locations in chat.
- 2026-11-15 · v1.3.0 · Welcome banner, no owner check-in, premium dashboard / sidebar animations.
- 2026-11-12 · v1.2.0 · MySQL support, live mode + setup, security hardening, sectioned dashboard, section accounts,
  staff teams, HR restrictions, candidate source report, notification sounds.
- 2026-11-11 · v1.1.0 · Password reset & SMTP, live alerts, workflow changes, private chat.
- 2026-11-05 · v1.0.0 · Full first build from the specification.

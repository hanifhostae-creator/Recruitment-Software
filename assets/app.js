/* RH Management — small vanilla JS helpers (no framework). */
(function () {
  'use strict';
  var root = document.documentElement;

  // theme
  document.querySelectorAll('[data-theme-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var t = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-theme', t);
      try { localStorage.setItem('rh-theme', t); } catch (e) {}
    });
  });

  // mobile sidebar
  document.querySelectorAll('[data-open-side]').forEach(function (b) { b.addEventListener('click', function () { document.body.classList.add('side-open'); }); });
  document.querySelectorAll('[data-close-side]').forEach(function (b) { b.addEventListener('click', function () { document.body.classList.remove('side-open'); }); });

  // clickable rows
  document.addEventListener('click', function (ev) {
    var tr = ev.target.closest('tr[data-href]');
    if (!tr || ev.target.closest('a,button,input,select,label,form')) return;
    window.location = tr.getAttribute('data-href');
  });

  // "Other" option reveals a required detail field
  function syncOther(sel) {
    var box = document.getElementById(sel.getAttribute('data-other'));
    if (!box) return;
    var on = sel.value === 'Other';
    box.classList.toggle('show', on);
    box.required = on;
  }
  document.querySelectorAll('select[data-other]').forEach(function (s) { syncOther(s); s.addEventListener('change', function () { syncOther(s); }); });

  // fields shown only for some choices: data-switch="res" on a select, data-when="res=Selected paid=Yes" on a box
  function syncWhen(form) {
    form.querySelectorAll('[data-when]').forEach(function (box) {
      var ok = box.getAttribute('data-when').split(' ').every(function (c) {
        var kv = c.split('='), sel = form.querySelector('[data-switch="' + kv[0] + '"]');
        return !sel || sel.value === kv[1];
      });
      box.hidden = !ok;
    });
  }
  document.querySelectorAll('form').forEach(function (f) { if (f.querySelector('[data-switch]')) { syncWhen(f); f.addEventListener('change', function () { syncWhen(f); }); } });

  // auto-submit filters
  document.querySelectorAll('[data-autosubmit]').forEach(function (el) { el.addEventListener('change', function () { el.form.submit(); }); });

  // confirmation dialog for destructive actions
  var modal = document.getElementById('confirm'), pending = null;
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    var msg = f.getAttribute('data-confirm');
    if (!msg || f.dataset.ok) return;
    ev.preventDefault();
    if (!modal) { if (window.confirm(msg)) { f.dataset.ok = 1; f.submit(); } return; }
    pending = f;
    modal.querySelector('[data-msg]').textContent = msg;
    modal.hidden = false;
    modal.querySelector('[data-yes]').focus();
  }, true);
  if (modal) {
    modal.querySelector('[data-no]').addEventListener('click', function () { modal.hidden = true; pending = null; });
    modal.querySelector('[data-yes]').addEventListener('click', function () { modal.hidden = true; if (pending) { pending.dataset.ok = 1; pending.submit(); } });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') modal.hidden = true; });
  }

  // count-up on stat tiles
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (!reduce) document.querySelectorAll('[data-count]').forEach(function (el) {
    var target = parseFloat(el.getAttribute('data-count'));
    if (isNaN(target) || target <= 0 || target > 1e9) return;
    var txt = el.textContent, pre = el.getAttribute('data-prefix') || '', fd = el.hasAttribute('data-dec') ? 2 : 0, start = null;
    function step(ts) {
      if (!start) start = ts;
      var p = Math.min(1, (ts - start) / 900), v = target * (1 - Math.pow(1 - p, 3));
      el.textContent = p < 1 ? pre + v.toLocaleString(undefined, { minimumFractionDigits: fd, maximumFractionDigits: fd }) : txt;
      if (p < 1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
  });

  // click ripple on buttons, tiles, menu items and section tabs
  document.addEventListener('pointerdown', function (ev) {
    var el = ev.target.closest('.btn, .stat, .nav a, .sec-tabs a, .tabs a, .kcard, .vac');
    if (!el || reduce) return;
    var r = el.getBoundingClientRect(), d = Math.max(r.width, r.height), s = document.createElement('span');
    s.className = 'rip'; s.style.width = s.style.height = d + 'px';
    s.style.left = (ev.clientX - r.left - d / 2) + 'px'; s.style.top = (ev.clientY - r.top - d / 2) + 'px';
    el.appendChild(s); setTimeout(function () { if (s.parentNode) s.parentNode.removeChild(s); }, 650);
  });

  // 3D tilt + light glare on stat tiles (mouse only)
  var fine = window.matchMedia && window.matchMedia('(pointer: fine)').matches;
  if (fine && !reduce) document.querySelectorAll('.stat').forEach(function (t) {
    var g = document.createElement('i'); g.className = 'glare'; t.appendChild(g);
    t.addEventListener('mousemove', function (ev) {
      var r = t.getBoundingClientRect(), x = (ev.clientX - r.left) / r.width, y = (ev.clientY - r.top) / r.height;
      t.style.setProperty('--ry', ((x - .5) * 10).toFixed(2) + 'deg'); t.style.setProperty('--rx', ((.5 - y) * 10).toFixed(2) + 'deg');
      t.style.setProperty('--mx', (x * 100).toFixed(1) + '%'); t.style.setProperty('--my', (y * 100).toFixed(1) + '%');
    });
    t.addEventListener('mouseleave', function () { t.style.removeProperty('--rx'); t.style.removeProperty('--ry'); });
  });

  // sidebar: sliding highlight that follows the mouse and rests on the open page
  var nav = document.querySelector('.nav');
  if (nav) {
    var glide = document.createElement('span'); glide.className = 'nav-glide'; nav.appendChild(glide); nav.classList.add('has-glide');
    var on = nav.querySelector('a.on');
    var moveTo = function (a) { if (!a) { glide.style.opacity = 0; return; } glide.style.opacity = 1; glide.style.top = a.offsetTop + 'px'; glide.style.height = a.offsetHeight + 'px'; };
    nav.querySelectorAll('a').forEach(function (a, i) { a.style.setProperty('--i', i); a.addEventListener('mouseenter', function () { moveTo(a); }); });
    nav.addEventListener('mouseleave', function () { moveTo(on); });
    moveTo(on);
    if (on && on.scrollIntoView) { var nr = nav.getBoundingClientRect(), orr = on.getBoundingClientRect(); if (orr.bottom > nr.bottom) nav.scrollTop = on.offsetTop - nav.clientHeight / 2; }
  }

  // cards slide in as they scroll into view (charts start when visible)
  if ('IntersectionObserver' in window && !reduce) {
    var io = new IntersectionObserver(function (es) { es.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('in'); io.unobserve(en.target); } }); }, { threshold: .08 });
    document.querySelectorAll('.content .card, .content .grid > .card').forEach(function (c) {
      var r = c.getBoundingClientRect();
      if (r.top > window.innerHeight) { c.classList.add('reveal'); io.observe(c); }
    });
  }

  // travel costing line: profit shown while typing
  document.querySelectorAll('[data-ln-profit]').forEach(function (out) {
    var f = out.closest('form'), sl = f.querySelector('[data-ln-sale]'), cs = f.querySelector('[data-ln-cost]'), qt = f.querySelector('[name=qty]');
    function calc() { var q = parseFloat(qt.value) || 1, p = ((parseFloat(sl.value) || 0) - (parseFloat(cs.value) || 0)) * q; out.textContent = (sl.value || cs.value) ? p.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '—'; out.style.color = p < 0 ? 'var(--bad)' : 'var(--ok)'; }
    [sl, cs, qt].forEach(function (x) { x.addEventListener('input', calc); });
  });
  // remaining amount on the "File done" form
  document.querySelectorAll('[data-pay-total]').forEach(function (t) {
    var f = t.form, p = f.querySelector('[data-pay-paid]'), out = f.querySelector('[data-pay-left]');
    var yes = f.querySelector('[name="paid_yes"]');
    function calc() { var a = parseFloat(t.value) || 0, b = yes && yes.value === 'No' ? 0 : (p ? parseFloat(p.value) || 0 : 0); out.textContent = a ? (a - b).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '—'; out.style.color = a - b < 0 ? 'var(--bad)' : ''; }
    t.addEventListener('input', calc); if (p) p.addEventListener('input', calc); if (yes) yes.addEventListener('change', calc); calc();
  });

  // chat message box: attach, camera photo, location, auto-growing text
  document.querySelectorAll('[data-composer]').forEach(function (f) {
    var file = f.querySelector('[data-comp-file]'), cam = f.querySelector('[data-comp-cam]'), txt = f.querySelector('[data-comp-text]'),
      bar = f.querySelector('.comp-file'), nameEl = f.querySelector('[data-comp-name]');
    function show() { var fl = file.files && file.files[0]; bar.hidden = !fl; if (fl) nameEl.textContent = (/^image\//.test(fl.type) ? '📷 ' : '📎 ') + fl.name; }
    file.addEventListener('change', show);
    if (cam) cam.addEventListener('change', function () {
      if (!cam.files || !cam.files[0]) return;
      try { var dt = new DataTransfer(); dt.items.add(new File([cam.files[0]], 'photo-' + Date.now() + '.jpg', { type: cam.files[0].type || 'image/jpeg' })); file.files = dt.files; }
      catch (e) { cam.name = 'file'; file.name = ''; nameEl.textContent = '📷 Photo'; bar.hidden = false; return; }
      show();
    });
    f.querySelector('[data-comp-clear]').addEventListener('click', function () { file.value = ''; if (cam) { cam.value = ''; cam.name = ''; file.name = 'file'; } show(); });
    var loc = f.querySelector('[data-comp-loc]');
    if (loc) loc.addEventListener('click', function () {
      if (!navigator.geolocation) { alert('Location is not available on this device.'); return; }
      loc.classList.add('busy');
      navigator.geolocation.getCurrentPosition(function (p) {
        loc.classList.remove('busy');
        var link = 'https://maps.google.com/?q=' + p.coords.latitude.toFixed(6) + ',' + p.coords.longitude.toFixed(6);
        txt.value = (txt.value ? txt.value + '\n' : '') + 'My location: ' + link; f.submit();
      }, function () { loc.classList.remove('busy'); alert('Please allow location access in your browser, then try again.'); }, { enableHighAccuracy: true, timeout: 15000 });
    });
    // voice message (like a phone messenger): record, then send or cancel
    var mic = f.querySelector('[data-comp-mic]'), recBar = f.querySelector('.comp-rec'), row = f.querySelector('.comp-row');
    if (mic && recBar) {
      if (!window.MediaRecorder || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) mic.hidden = true;
      var rec = null, chunks = [], stream = null, t0 = 0, timer = null, sendIt = false;
      var tEl = recBar.querySelector('[data-rec-time]');
      function stopAll() { if (timer) clearInterval(timer); timer = null; if (stream) stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; recBar.hidden = true; row.hidden = false; }
      mic.addEventListener('click', function () {
        navigator.mediaDevices.getUserMedia({ audio: true }).then(function (st) {
          stream = st; chunks = []; sendIt = false;
          var types = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus', 'audio/ogg'], mt = '';
          for (var i = 0; i < types.length; i++) if (MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(types[i])) { mt = types[i]; break; }
          rec = mt ? new MediaRecorder(st, { mimeType: mt }) : new MediaRecorder(st);
          rec.ondataavailable = function (e) { if (e.data && e.data.size) chunks.push(e.data); };
          rec.onstop = function () {
            var type = (rec.mimeType || mt || 'audio/webm').split(';')[0], ext = /mp4|m4a|aac/.test(type) ? 'm4a' : (/ogg/.test(type) ? 'ogg' : 'webm');
            stopAll();
            if (!sendIt || !chunks.length) return;
            try { var dt = new DataTransfer(); dt.items.add(new File(chunks, 'voice-' + Date.now() + '.' + ext, { type: type })); file.files = dt.files; } catch (e) { alert('Voice messages are not supported in this browser.'); return; }
            f.submit();
          };
          rec.start(250); t0 = Date.now(); recBar.hidden = false; row.hidden = true; tEl.textContent = '0:00';
          timer = setInterval(function () { var s = Math.floor((Date.now() - t0) / 1000); tEl.textContent = Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); if (s >= 300) { sendIt = true; rec.stop(); } }, 250);
        }).catch(function () { alert('Please allow the microphone in your browser, then try again.'); });
      });
      recBar.querySelector('[data-rec-send]').addEventListener('click', function () { sendIt = true; if (rec && rec.state !== 'inactive') rec.stop(); });
      recBar.querySelector('[data-rec-cancel]').addEventListener('click', function () { sendIt = false; if (rec && rec.state !== 'inactive') rec.stop(); else stopAll(); });
    }
    function grow() { txt.style.height = 'auto'; txt.style.height = Math.min(txt.scrollHeight, 140) + 'px'; }
    txt.addEventListener('input', grow);
    txt.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && window.matchMedia('(min-width: 821px)').matches) { e.preventDefault(); if (txt.value.trim() || (file.files && file.files.length)) f.submit(); } });
    f.addEventListener('submit', function (e) { if (!txt.value.trim() && !(file.files && file.files.length) && !(cam && cam.name)) e.preventDefault(); });
  });

  // load a helper script only when it is needed
  var scripts = {};
  function loadScript(src) {
    if (!scripts[src]) scripts[src] = new Promise(function (ok, fail) { var sc = document.createElement('script'); sc.src = src; sc.onload = ok; sc.onerror = fail; document.head.appendChild(sc); });
    return scripts[src];
  }
  // CV camera: photograph a paper CV; the pages become one PDF. With data-cvread the form is filled from the CV.
  document.querySelectorAll('[data-cam]').forEach(function (box) {
    var input = document.getElementById(box.getAttribute('data-cam')), cam = box.querySelector('.cam-box'), video = cam.querySelector('video'),
      strip = cam.querySelector('.cam-pages'), info = box.querySelector('[data-cam-info]'), nativeIn = box.querySelector('[data-cam-native]'), stream = null, pages = [],
      read = box.hasAttribute('data-cvread'), status = box.querySelector('[data-cv-status]'), form = box.closest('form');
    function say(msg, pct, cls) {
      if (!status) return; status.hidden = false; status.className = 'cv-status ' + (cls || '');
      status.innerHTML = '<span></span>' + (pct !== undefined && pct !== null ? '<i><b style="width:' + pct + '%"></b></i>' : ''); status.querySelector('span').textContent = msg;
    }
    function done(text) {
      var data = window.RHCV.parse(text || '', form), n = window.RHCV.fill(form, data);
      say(n ? 'Filled ' + n + ' field' + (n > 1 ? 's' : '') + ' from the CV (highlighted). Please check them and complete the rest.' : 'The CV was read, but no new details were found. Please type them.', null, n ? 'ok' : 'warn');
      var first = form.querySelector('.autofilled'); if (first && first.scrollIntoView) first.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }
    function fail(e) { say((e && e.message) || 'The CV could not be read. Please type the details.', null, 'bad'); }
    function readFrom(job) {
      if (!read || !form) return;
      say('Reading the CV…', 5);
      loadScript('assets/cvread.js?v=' + (document.body.getAttribute('data-v') || '1')).then(job).then(done).catch(fail);
    }
    function stop() { if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; } cam.hidden = true; }
    function show(file, n) {
      info.innerHTML = ''; info.appendChild(document.createTextNode((/pdf/.test(file.type) ? '📄 PDF ready' : '📷 Photo attached') + (n > 1 ? ' (' + n + ' pages)' : '') + ' · ' + Math.round(file.size / 1024) + ' KB'));
    }
    function attachFile(file, n) {
      try { var dt = new DataTransfer(); dt.items.add(file); input.files = dt.files; show(file, n); return true; }
      catch (e) { info.textContent = 'This browser cannot attach the scan here. Please use the file button.'; return false; }
    }
    function toPdf(canvases) {
      return loadScript('assets/vendor/pdf-lib.min.js?v=1.17.1').then(function () {
        return PDFLib.PDFDocument.create().then(function (doc) {
          var chain = Promise.resolve();
          canvases.forEach(function (c) {
            chain = chain.then(function () {
              var jpg = c.toDataURL('image/jpeg', 0.82);
              return doc.embedJpg(jpg).then(function (img) { var W = 595, H = Math.round(595 * c.height / c.width); doc.addPage([W, H]).drawImage(img, { x: 0, y: 0, width: W, height: H }); });
            });
          });
          return chain.then(function () { return doc.save(); });
        });
      }).then(function (bytes) { return new File([bytes], 'cv-scan-' + Date.now() + '.pdf', { type: 'application/pdf' }); });
    }
    function useCanvases(canvases) {
      var n = canvases.length; info.textContent = 'Making the PDF…';
      toPdf(canvases).then(function (f) { attachFile(f, n); }).catch(function () {
        info.textContent = 'Could not make a PDF; attaching a photo instead.';
        canvases[0].toBlob(function (b) { attachFile(new File([b], 'cv-photo-' + Date.now() + '.jpg', { type: 'image/jpeg' }), 1); }, 'image/jpeg', 0.82);
      });
      readFrom(function () { return window.RHCV.ocr(canvases, say); });
    }
    function shot() {
      if (!video.videoWidth) return;
      var c = document.createElement('canvas'); c.width = video.videoWidth; c.height = video.videoHeight; c.getContext('2d').drawImage(video, 0, 0);
      pages.push(c); var t = document.createElement('canvas'); t.width = 90; t.height = Math.round(90 * c.height / c.width); t.getContext('2d').drawImage(c, 0, 0, t.width, t.height); strip.appendChild(t);
    }
    box.querySelector('[data-cam-open]').addEventListener('click', function () {
      if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
        navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 } }, audio: false }).then(function (st) {
          stream = st; video.srcObject = st; video.play(); pages = []; strip.innerHTML = ''; cam.hidden = false;
        }).catch(function () { nativeIn.click(); });
      } else nativeIn.click();
    });
    box.querySelector('[data-cam-shot]').addEventListener('click', function () { if (pages.length < 6) shot(); });
    box.querySelector('[data-cam-done]').addEventListener('click', function () { if (!pages.length) shot(); if (!pages.length) return; var list = pages.slice(); stop(); useCanvases(list); });
    box.querySelector('[data-cam-cancel]').addEventListener('click', stop);
    nativeIn.addEventListener('change', function () {
      var f = nativeIn.files[0]; if (!f) return;
      var img = new Image(); img.onload = function () { var c = document.createElement('canvas'), k = Math.min(1, 2000 / img.width); c.width = img.width * k; c.height = img.height * k; c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); useCanvases([c]); };
      img.src = URL.createObjectURL(f);
    });
    input.addEventListener('change', function () {
      var f = input.files[0]; if (!f) return; info.textContent = f.name;
      if (!/^cv-scan-/.test(f.name)) readFrom(function () { return window.RHCV.readFile(f, say); });
    });
    var again = box.querySelector('[data-cv-read]');
    if (again) again.addEventListener('click', function () { var f = input.files[0]; if (f) readFrom(function () { return window.RHCV.readFile(f, say); }); else info.textContent = 'Choose the CV file or take photos first.'; });
  });

  // print buttons (no inline handlers, allowed by the security policy)
  document.querySelectorAll('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

  // copy buttons
  document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
      var inp = document.getElementById(b.getAttribute('data-copy'));
      if (!inp) return;
      inp.select();
      try { navigator.clipboard.writeText(inp.value); } catch (e) { document.execCommand('copy'); }
      var t = b.textContent; b.textContent = 'Copied'; setTimeout(function () { b.textContent = t; }, 1400);
    });
  });

  // journal / invoice line rows
  document.querySelectorAll('[data-add-line]').forEach(function (b) {
    b.addEventListener('click', function () {
      var tb = document.querySelector(b.getAttribute('data-add-line'));
      var tr = tb.querySelector('tr').cloneNode(true);
      tr.querySelectorAll('input').forEach(function (i) { i.value = ''; });
      tb.appendChild(tr);
      sumLines();
    });
  });
  function sumLines() {
    var d = 0, c = 0;
    document.querySelectorAll('[name="debit[]"]').forEach(function (i) { d += parseFloat(i.value) || 0; });
    document.querySelectorAll('[name="credit[]"]').forEach(function (i) { c += parseFloat(i.value) || 0; });
    var out = document.getElementById('jtotal');
    if (out) { out.textContent = 'Debit ' + d.toFixed(2) + ' · Credit ' + c.toFixed(2) + (Math.abs(d - c) < 0.005 && d > 0 ? ' · Balanced ✓' : ' · Not balanced'); out.className = Math.abs(d - c) < 0.005 && d > 0 ? 'badge b-ok' : 'badge b-bad'; }
  }
  document.addEventListener('input', function (e) { if (e.target.name === 'debit[]' || e.target.name === 'credit[]') sumLines(); });
  sumLines();

  // live notifications: beep + pop-up, checked every 12 seconds (staff notifications, candidate chat)
  var pollUrl = document.body.getAttribute('data-poll');
  var since = parseInt(document.body.getAttribute('data-since') || '0', 10);
  var actx = null;
  function soundOn() { try { return localStorage.getItem('rh-sound') !== 'off'; } catch (e) { return true; } }
  function syncSound() { if (soundOn()) document.body.removeAttribute('data-muted'); else document.body.setAttribute('data-muted', '1'); }
  function audio() { if (!actx) { var C = window.AudioContext || window.webkitAudioContext; if (C) { try { actx = new C(); } catch (e) {} } } return actx; }
  function unlock() { var c = audio(); if (c && c.state === 'suspended') c.resume(); }
  ['click', 'keydown', 'touchstart'].forEach(function (ev) { document.addEventListener(ev, unlock, { passive: true }); });
  var SOUNDS = {
    chime: [[880, 0, .16, 'sine'], [1175, .17, .16, 'sine'], [880, .34, .16, 'sine'], [1175, .51, .2, 'sine']],
    bell: [[1318, 0, .9, 'triangle'], [1976, 0, .5, 'sine'], [1318, .45, .7, 'triangle']],
    ding: [[1046, 0, .25, 'sine'], [1568, .13, .45, 'sine']],
    pop: [[620, 0, .07, 'square'], [930, .08, .09, 'sine']],
    soft: [[523, 0, .2, 'sine'], [659, .16, .2, 'sine'], [784, .32, .3, 'sine']],
    alert: [[740, 0, .14, 'square'], [740, .2, .14, 'square'], [988, .4, .22, 'square']],
    cash: [[1568, 0, .08, 'square'], [2093, .09, .08, 'square'], [2637, .18, .35, 'triangle']]
  };
  function beep(force, name) {
    if ((!force && !soundOn()) || name === 'none') return;
    var c = audio(); if (!c) return;
    try {
      if (c.state === 'suspended') c.resume();
      var t = c.currentTime;
      (SOUNDS[name] || SOUNDS.chime).forEach(function (n) {
        var o = c.createOscillator(), g = c.createGain(), vol = n[3] === 'square' ? 0.08 : 0.25;
        o.type = n[3]; o.frequency.value = n[0];
        g.gain.setValueAtTime(0.0001, t + n[1]);
        g.gain.exponentialRampToValueAtTime(vol, t + n[1] + 0.015);
        g.gain.exponentialRampToValueAtTime(0.0001, t + n[1] + n[2]);
        o.connect(g); g.connect(c.destination); o.start(t + n[1]); o.stop(t + n[1] + n[2] + 0.02);
      });
    } catch (e) {}
  }
  document.querySelectorAll('[data-test-sound]').forEach(function (b) {
    b.addEventListener('click', function () { var sel = document.getElementById(b.getAttribute('data-test-sound')); unlock(); beep(true, sel ? sel.value : 'chime'); });
  });
  // spoken announcement (browser voice, English) — 10 styles chosen by the Super Admin
  var FEM = /female|woman|zira|susan|hazel|heera|kate|serena|libby|sonia|samantha|karen|moira|tessa|veena|catherine|aria|jenny|natasha|neerja|kalpana|swara|emma|amy|olivia|ava|allison|victoria|fiona|google us english|google uk english female/i,
    MAL = /male|man\b|david|mark|george|ravi|daniel|alex|fred|ryan|guy|rishi|james|william|thomas|prabhat|hemant|arthur|oliver|aaron|google uk english male/i;
  var STYLES = { 0: ['en-US', 'f', .95, 1.05], 1: ['en-GB', 'f', .92, 1], 2: ['en-GB', 'm', .92, 1], 3: ['en-US', 'f', .95, 1.05], 4: ['en-US', 'm', .95, 1], 5: ['en-IN', 'f', .88, 1],
    6: ['en-IN', 'm', .88, 1], 7: ['en-GB', 'f', .78, 1, ''], 8: ['en-GB', 'm', .84, .88, 'Attention please. '], 9: ['en-AU', 'f', .92, 1.05], 10: ['en-US', 'f', .9, 1.18] };
  function pickVoice(st) {
    var vs = window.speechSynthesis ? window.speechSynthesis.getVoices() : [], lang = st[0].toLowerCase(), g = st[1], i, best = null, score = -1;
    for (i = 0; i < vs.length; i++) {
      var v = vs[i], l = (v.lang || '').toLowerCase().replace('_', '-'), sc = 0;
      if (l.indexOf('en') !== 0) continue;
      if (l === lang) sc += 10; else if (l.slice(0, 2) === 'en') sc += 2;
      var isF = FEM.test(v.name) && !/\bmale\b/i.test(v.name.replace(/female/i, '')), isM = MAL.test(v.name) && !isF;
      if ((g === 'f' && isF) || (g === 'm' && isM)) sc += 6;
      if (/natural|neural|online|google/i.test(v.name)) sc += 1;
      if (sc > score) { score = sc; best = v; }
    }
    return best;
  }
  function styleNo(n) { if (n === undefined || n === null || isNaN(n)) n = parseInt(document.body.getAttribute('data-voice') || '0', 10); return STYLES[n] ? n : 0; }
  // recorded voice: play the recording, then read the name with the device voice; falls back to the device voice
  // one reusable player, unlocked by the first tap/click (browsers block sound that starts on its own)
  var player = null, pending = null, hinted = false;
  function getPlayer() { if (!player) { player = new Audio(); player.preload = 'auto'; } return player; }
  function playClip(clip, tail, full, report) {
    var p = getPlayer();
    p.onended = function () { if (tail) speak(tail, true, 0); if (report) report('ok'); };
    p.onerror = function () { if (report) report('missing'); else speak(full || tail, true); };
    try { p.src = clip; p.currentTime = 0; } catch (e) {}
    var pr = p.play();
    if (pr && pr.catch) pr.catch(function (err) {
      if (err && err.name === 'NotAllowedError') {
        pending = [clip, tail, full];
        if (report) report('blocked');
        else if (!hinted) { hinted = true; toast('Tap anywhere on the page to hear voice alerts.', null, 'Voice alerts', null); }
      } else if (report) report('missing');
    });
  }
  function unlockVoice() {
    var p = getPlayer();
    if (pending) { var x = pending; pending = null; playClip(x[0], x[1], x[2]); return; }
    if (pendingSeq) { var y = pendingSeq; pendingSeq = null; playSeq(y[0], y[1], y[2]); return; }
    if (p.getAttribute('data-ok')) return;
    p.src = 'assets/voice/silence.mp3'; var pr = p.play();
    if (pr && pr.then) pr.then(function () { p.setAttribute('data-ok', '1'); }).catch(function () {});
  }
  ['click', 'keydown', 'touchend'].forEach(function (ev) { document.addEventListener(ev, unlockVoice, { passive: true }); });
  // recorded voice first; the device voice is used only when there is no recording for that alert
  function announce(clip, tail, full, force) {
    if (!force && !soundOn()) return;
    if (!clip) { speak(full || tail, force); return; }
    if (window.speechSynthesis) window.speechSynthesis.cancel();
    playClip(clip, tail, full);
  }
  // check-in / check-out: sent in the background so the confirmation sound plays straight away
  function attPop(d) {
    var el = document.createElement('div'); el.className = 'att-pop ' + (d.type || 'ok');
    el.innerHTML = '<div class="ap-card"><div class="ap-ico">' + (d.ok ? '&#10003;' : '!') + '</div><b></b><span></span>' + (d.repeat ? '<div class="ap-btns"><button type="button" class="btn ghost" data-ap-rep>&#8635; Repeat voice</button><button type="button" class="btn" data-ap-ok>Done</button></div>' : '') + '</div>';
    el.querySelector('b').textContent = d.ok ? (/checked out/i.test(d.msg) ? 'Checked out' : 'Checked in') : 'Not done';
    el.querySelector('span').textContent = d.msg; document.body.appendChild(el);
    var rep = el.querySelector('[data-ap-rep]');
    if (rep) rep.addEventListener('click', function (e) { e.stopPropagation(); playSeq(d.seq, d.text); });
    el.addEventListener('click', function (e) { if (!e.target.closest('[data-ap-rep]')) location.reload(); });
  }
  document.addEventListener('submit', function (ev) {
    var f = ev.target, b = ev.submitter;
    if (!b || b.name !== '_att' || !window.fetch || !window.FormData || f.getAttribute('data-confirm')) return;
    ev.preventDefault();
    var p = getPlayer(); try { p.src = 'assets/voice/silence.mp3'; var pr = p.play(); if (pr && pr.catch) pr.catch(function () {}); } catch (e) {}
    var fd = new FormData(f); fd.append('_att', b.value); b.disabled = true;
    fetch(f.action || location.href, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-RH-Ajax': '1' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        attPop(d);
        var go = function () { location.reload(); };
        if (d.seq) { beep(true, 'chime'); setTimeout(function () { playSeq(d.seq, d.text, function () { if (!d.repeat) setTimeout(go, 700); }); }, 650); if (!d.repeat) setTimeout(go, 12000); }
        else if (!d.repeat) setTimeout(go, d.ok ? 1800 : 3200);
      }).catch(function () { f.submit(); });
  });
  // big alert: called to the office / announcement to confirm — stays until answered
  var bigShown = {};
  function bigAck(b, done) {
    var fd = new FormData(); fd.append('_csrf', b.csrf); fd.append('ack', '1'); fd.append('type', b.type); fd.append('id', b.id);
    fetch('news.php?t=list', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function () { if (done) done(); }).catch(function () { if (done) done(); });
  }
  var bigQueue = [], bigOpen = false;
  function bigAlert(b) {
    var key = b.type + b.id; if (bigShown[key]) return; bigShown[key] = 1;
    if (b.type === 'call') bigQueue.unshift(b); else bigQueue.push(b);
    if (!bigOpen) bigNext();
  }
  function bigNext() {
    var b = bigQueue.shift(); if (!b) { bigOpen = false; return; } bigOpen = true;
    var el = document.createElement('div'); el.className = 'big-alert ' + (b.type === 'call' ? 'is-call' : 'is-ann');
    el.innerHTML = '<div class="ba-card" role="alertdialog" aria-live="assertive"><div class="ba-ring"><span>' + (b.type === 'call' ? '&#128276;' : '&#128227;') + '</span></div><small class="ba-k"></small><h2></h2><p class="ba-text"></p>'
      + '<div class="ba-btns"><button type="button" class="btn ghost" data-ba-rep>&#8635; Repeat</button><button type="button" class="btn big" data-ba-ok></button></div></div>';
    el.querySelector('.ba-k').textContent = b.type === 'call' ? 'Called to the office' : (b.kind || 'Announcement') + (b.from ? ' · ' + b.from : '') + (b.at ? ' · ' + b.at : '');
    el.querySelector('h2').textContent = b.title; el.querySelector('.ba-text').textContent = b.text || '';
    el.querySelector('[data-ba-ok]').textContent = b.type === 'call' ? "I'm coming" : 'Got it';
    document.body.appendChild(el);
    var timer = null;
    function ring() { beep(true, b.type === 'call' ? 'alert' : 'chime'); setTimeout(function () { playSeq(b.seq, b.say); }, 800); }
    ring();
    if (b.type === 'call') { var n = 0; timer = setInterval(function () { if (++n > 4 || !el.parentNode) { clearInterval(timer); return; } ring(); }, 20000); }
    el.querySelector('[data-ba-rep]').addEventListener('click', ring);
    el.querySelector('[data-ba-ok]').addEventListener('click', function () { if (timer) clearInterval(timer); if (window.speechSynthesis) window.speechSynthesis.cancel(); var p = getPlayer(); try { p.pause(); } catch (e) {} el.classList.add('out'); bigAck(b, function () { setTimeout(function () { el.remove(); bigNext(); }, 250); }); });
  }
  var bigOnLoad = document.querySelector('[data-big-alerts]');
  if (bigOnLoad) { try { JSON.parse(bigOnLoad.getAttribute('data-big-alerts')).forEach(function (b, i) { setTimeout(function () { bigAlert(b); }, 400 + i * 300); }); } catch (e) {} }
  document.querySelectorAll('[data-ack-ann]').forEach(function (btn) {
    btn.addEventListener('click', function () { bigAck({ type: 'ann', id: btn.getAttribute('data-ack-ann'), csrf: btn.getAttribute('data-csrf') }, function () { btn.outerHTML = '<span class="badge b-ok">Read</span>'; }); });
  });
  document.querySelectorAll('.seg-aud input[name=aud]').forEach(function (r) {
    function sync() { var v = (document.querySelector('.seg-aud input[name=aud]:checked') || {}).value; document.querySelectorAll('[data-aud]').forEach(function (x) { x.hidden = x.getAttribute('data-aud') !== v; }); }
    r.addEventListener('change', sync); sync();
  });
  // a confirmation spoken when a page opens after saving (for example "The candidate record has been saved")
  var sayNow = document.querySelector('[data-say-now]');
  if (sayNow) {
    try {
      var sn = JSON.parse(sayNow.getAttribute('data-say-now'));
      setTimeout(function () { playSeq(sn.seq, sn.text); }, 350);
      var box = document.getElementById('toasts');
      if (box && sn.text) { var w = document.createElement('div'); w.className = 'toast'; w.innerHTML = '<div class="toast-main"><i class="toast-i">&#128266;</i><div><b>Voice</b><span></span></div></div><button type="button" class="toast-rep" title="Repeat">&#8635;</button><button type="button" class="toast-x" aria-label="Close">&times;</button>';
        w.querySelector('span').textContent = sn.text; w.querySelector('.toast-rep').addEventListener('click', function () { playSeq(sn.seq, sn.text); }); w.querySelector('.toast-x').addEventListener('click', function () { w.remove(); });
        box.appendChild(w); setTimeout(function () { if (w.parentNode) w.remove(); }, 15000); }
    } catch (e) {}
  }
  // Admin → Notification sounds: "Check this device"
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-voice-check]'); if (!b) return;
    var out = document.querySelector('[data-voice-result]'); if (!out) return;
    out.className = 'vc-res'; out.textContent = 'Checking…';
    playClip('assets/voice/hr_new.mp3?check=' + Date.now(), '', '', function (r) {
      var m = { ok: ['ok', 'The recorded voice No. 1 works on this computer.'], blocked: ['warn', 'The browser blocked the sound. Click once anywhere on the page, then press the button again.'],
        missing: ['bad', 'The recording file was not found on the server. Deploy the latest version from GitHub in hPanel.'] }[r];
      out.className = 'vc-res ' + m[0]; out.textContent = m[1];
    });
  });
  function speak(text, force, style, onEnd) {
    if (!text || (!force && !soundOn()) || !window.speechSynthesis || !window.SpeechSynthesisUtterance) { if (onEnd) onEnd(); return; }
    try {
      var st = STYLES[styleNo(style)], v = pickVoice(st), say = (st[4] || '') + text;
      var u = new SpeechSynthesisUtterance(say);
      if (v) u.voice = v; u.lang = v ? v.lang : st[0]; u.rate = st[2]; u.pitch = st[3]; u.volume = 1;
      if (onEnd) { var fired = false, fin = function () { if (!fired) { fired = true; onEnd(); } }; u.onend = fin; u.onerror = fin; setTimeout(fin, 1500 + say.length * 120); }
      window.speechSynthesis.cancel();
      if (st.length > 4) setTimeout(function () { window.speechSynthesis.speak(u); }, 450); else window.speechSynthesis.speak(u);
    } catch (e) { if (onEnd) onEnd(); }
  }
  // play a list of recordings ({c: file}) and spoken words ({s: text}) one after another
  var pendingSeq = null;
  function playSeq(seq, text, done) {
    if (!seq || !seq.length || styleNo() !== 0) { speak(text, true, null, done); return; }
    var i = 0;
    (function next() {
      if (i >= seq.length) { if (done) done(); return; }
      var it = seq[i++];
      if (it.s) { speak(it.s, true, 0, next); return; }
      var p = getPlayer(); p.onended = next; p.onerror = next;
      try { p.src = it.c; p.currentTime = 0; } catch (e) {}
      var pr = p.play();
      if (pr && pr.catch) pr.catch(function (err) {
        if (err && err.name === 'NotAllowedError') { pendingSeq = [seq.slice(i - 1), text, done]; if (!hinted) { hinted = true; toast('Tap anywhere on the page to hear the voice.', null, 'Voice', null); } }
        else next();
      });
    })();
  }
  function showVoiceNames() {
    document.querySelectorAll('[data-voice-name]').forEach(function (el) { var v = pickVoice(STYLES[el.getAttribute('data-voice-name')]); el.textContent = v ? 'This device: ' + v.name : 'This device: default voice'; });
  }
  if (window.speechSynthesis) { window.speechSynthesis.onvoiceschanged = showVoiceNames; setTimeout(showVoiceNames, 300); }
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-voice-test]'); if (!b) return;
    ev.preventDefault(); unlock(); var n = parseInt(b.getAttribute('data-voice-test'), 10);
    var r = b.closest('label') && b.closest('label').querySelector('input[type=radio]'); if (r) r.checked = true;
    if (n === 0) { var tc = document.querySelector('input[name=voice_tail]'); announce('assets/voice/hr_new.mp3', !tc || tc.checked ? 'Ahmed Khan, applying for Driver.' : '', 'New candidate entered: Ahmed Khan, applying for Driver.', true); return; }
    speak('New candidate entered: Ahmed Khan, applying for Driver.', true, n);
  });
  if (window.speechSynthesis) window.speechSynthesis.getVoices();
  function toast(text, link, label, iconHtml, it) {
    var box = document.getElementById('toasts'); if (!box) return;
    var w = document.createElement('div'); w.className = 'toast';
    var a = document.createElement(link ? 'a' : 'div'); a.className = 'toast-main'; if (link) a.href = link;
    a.innerHTML = '<i class="toast-i"></i><div><b></b><span></span></div>';
    a.querySelector('b').textContent = label || 'New';
    a.querySelector('span').textContent = text;
    if (iconHtml) a.querySelector('.toast-i').innerHTML = iconHtml; else a.querySelector('.toast-i').remove();
    w.appendChild(a);
    if (it) { var r = document.createElement('button'); r.type = 'button'; r.className = 'toast-rep'; r.title = 'Repeat the voice message'; r.setAttribute('aria-label', 'Repeat'); r.setAttribute('data-say', it.full || text); if (it.clip) { r.setAttribute('data-clip', it.clip); r.setAttribute('data-tail', it.say || ''); } r.innerHTML = '&#8635;'; w.appendChild(r); }
    var x = document.createElement('button'); x.type = 'button'; x.className = 'toast-x'; x.setAttribute('aria-label', 'Close'); x.innerHTML = '&times;'; x.addEventListener('click', function () { w.remove(); }); w.appendChild(x);
    box.appendChild(w); setTimeout(function () { if (w.parentNode) w.parentNode.removeChild(w); }, 20000);
  }
  // "Repeat" buttons: read a notification again
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest('[data-say]');
    if (b) { ev.preventDefault(); ev.stopPropagation(); unlock(); announce(b.getAttribute('data-clip'), b.getAttribute('data-tail'), b.getAttribute('data-say'), true); b.classList.remove('spin'); void b.offsetWidth; b.classList.add('spin'); return; }
    var t = ev.target.closest('[data-say-input]');
    if (t) {
      var inp = document.getElementById(t.getAttribute('data-say-input')); if (!inp) return;
      var sample = { name: 'Ahmed Khan', position: 'Driver', amount: 'AED 1,500.00', party: 'Ahmed Khan', type: 'enquiry', seq: '1st', response: 'Selected', ref: 'RCT-0001' };
      var chosen = document.querySelector('input[name=voice_style]:checked'), fill = function (x) { return (x || '').replace(/\{(\w+)\}/g, function (m, k) { return sample[k] || ''; }); };
      var tailOn = document.querySelector('input[name=voice_tail]'); tailOn = !tailOn || tailOn.checked;
      if (chosen && chosen.value === '0' && t.getAttribute('data-clip-src') && inp.value.trim() === inp.placeholder) { announce(t.getAttribute('data-clip-src'), tailOn ? fill(t.getAttribute('data-tail-tpl')) : '', fill(inp.placeholder), true); return; }
      speak((inp.value || inp.placeholder).replace(/\{(\w+)\}/g, function (m, k) { return sample[k] || ''; }), true, chosen ? parseInt(chosen.value, 10) : 0);
    }
  }, true);
  var sayBar = document.querySelector('.say-bar[data-autosay]');
  if (sayBar) setTimeout(function () { speak(sayBar.getAttribute('data-autosay')); }, 300);
  syncSound();
  document.querySelectorAll('[data-sound-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      try { localStorage.setItem('rh-sound', soundOn() ? 'off' : 'on'); } catch (e) {}
      syncSound(); if (soundOn()) beep(true, 'chime');
    });
  });
  // bell menu: latest notifications, refreshed live
  var nBtn = document.querySelector('[data-notif-btn]'), nPop = document.querySelector('[data-notif-pop]');
  function loadPop() { if (!nPop || nPop.hidden) return; fetch('notifications.php?pop=1', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok ? r.text() : null; }).then(function (h) { if (h !== null) nPop.querySelector('[data-np-list]').innerHTML = h; }).catch(function () {}); }
  if (nBtn && nPop) {
    nBtn.addEventListener('click', function (e) { e.stopPropagation(); nPop.hidden = !nPop.hidden; nBtn.setAttribute('aria-expanded', String(!nPop.hidden)); loadPop(); });
    document.addEventListener('click', function (e) { if (!nPop.hidden && !e.target.closest('.notif-wrap')) { nPop.hidden = true; nBtn.setAttribute('aria-expanded', 'false'); } });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !nPop.hidden) { nPop.hidden = true; nBtn.focus(); } });
  }
  var baseTitle = document.title;
  function poll() {
    if (!pollUrl || document.hidden) return;
    fetch(pollUrl + '?since=' + since, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
      if (!d) return;
      var dot = document.querySelector('[data-bell-dot]');
      if (dot) { dot.textContent = d.count > 99 ? '99+' : d.count; if (d.count > 0) dot.removeAttribute('hidden'); else dot.setAttribute('hidden', ''); }
      if (d.wa !== undefined) document.querySelectorAll('[data-wa-top]').forEach(function (b) { b.textContent = d.wa > 99 ? '99+' : d.wa; if (d.wa > 0) b.removeAttribute('hidden'); else b.setAttribute('hidden', ''); });
      document.querySelectorAll('[data-chat-badge]').forEach(function (b) { var n = d.chat !== undefined ? d.chat : d.count; b.textContent = n; if (n > 0) b.removeAttribute('hidden'); else b.setAttribute('hidden', ''); });
      document.title = (d.count + (d.chat || 0) > 0 ? '(' + (d.count + (d.chat || 0)) + ') ' : '') + baseTitle;
      if (d.items && d.items.length) {
        d.items.forEach(function (it) { if (it.big) bigAlert(it.big); });
        var loud = d.items.filter(function (it) { return !it.quiet && !it.big; });
        if (loud.length) { beep(false, loud[0].sound); if (loud[0].seq) setTimeout(function () { playSeq(loud[0].seq, loud[0].full); }, 900); else if (loud[0].say || loud[0].clip) setTimeout(function () { announce(loud[0].clip, loud[0].say, loud[0].full); }, 900); }
        d.items.forEach(function (it) { if (!it.quiet && !it.big) toast(it.text, it.link, it.label, it.icon, it); if (it.id > since) since = it.id; });
        if (window.rhLiveRefresh) window.rhLiveRefresh();
        loadPop(); if (nBtn) { nBtn.classList.remove('ring'); void nBtn.offsetWidth; nBtn.classList.add('ring'); }
      }
    }).catch(function () {});
  }
  if (pollUrl) { setInterval(poll, 12000); document.addEventListener('visibilitychange', function () { if (!document.hidden) poll(); }); }

  // live dashboard tiles
  var live = document.querySelector('[data-live-src]');
  function animateTo(el, from, to, text) {
    var start = null;
    function st(ts) { if (!start) start = ts; var p = Math.min(1, (ts - start) / 600), v = from + (to - from) * (1 - Math.pow(1 - p, 3)); el.textContent = p < 1 ? Math.round(v).toLocaleString() : text; if (p < 1) requestAnimationFrame(st); }
    if (reduce || isNaN(from) || isNaN(to)) el.textContent = text; else requestAnimationFrame(st);
  }
  window.rhLiveRefresh = function () {
    if (!live || document.hidden) return;
    fetch(live.getAttribute('data-live-src'), { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
      if (!d) return;
      Object.keys(d.tiles).forEach(function (k) {
        var tile = live.querySelector('[data-k="' + k + '"]'); if (!tile) return;
        var v = tile.querySelector('.stat-v'); if (v.textContent === d.tiles[k].v) return;
        var old = parseFloat((v.textContent || '').replace(/[^0-9.\-]/g, ''));
        if (d.tiles[k].n !== null && /^[0-9,]+$/.test(d.tiles[k].v)) animateTo(v, old, d.tiles[k].n, d.tiles[k].v); else v.textContent = d.tiles[k].v;
        tile.classList.remove('bump'); void tile.offsetWidth; tile.classList.add('bump');
      });
      var at = document.querySelector('[data-live-at]'); if (at) at.textContent = d.at;
    }).catch(function () {});
  };
  if (live) setInterval(window.rhLiveRefresh, 30000);

  // auto-hide success alerts
  setTimeout(function () { document.querySelectorAll('.alert.ok[role=status]').forEach(function (a) { a.style.transition = 'opacity .5s'; a.style.opacity = '0'; setTimeout(function () { a.remove(); }, 500); }); }, 5000);
})();

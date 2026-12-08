/* WhatsApp Inbox: live refresh, quick send, mobile list/thread switch. */
(function () {
  'use strict';
  var app = document.querySelector('[data-wa]');
  if (!app || !window.fetch) return;
  var cid = app.getAttribute('data-c') || '0', nf = app.getAttribute('data-n') || '0';
  var list = app.querySelector('[data-wa-list]'), thread = app.querySelector('[data-wa-thread]');
  var qInput = app.querySelector('[data-wa-q]'), last = '', busy = false, timer = null;

  function atBottom() { return !thread || thread.scrollHeight - thread.scrollTop - thread.clientHeight < 80; }
  var pinned = true;
  function toBottom() { if (thread) { thread.scrollTop = thread.scrollHeight; pinned = true; } }
  if (thread) {
    thread.addEventListener('scroll', function () { pinned = atBottom(); });
    // photos load after the text: keep the newest message in view
    thread.addEventListener('load', function () { if (pinned) thread.scrollTop = thread.scrollHeight; }, true);
  }
  toBottom();

  function refresh() {
    if (busy || document.hidden) return;
    busy = true;
    var url = 'wainbox.php?frag=1&c=' + cid + '&n=' + nf + '&q=' + encodeURIComponent(qInput ? qInput.value : '') + '&last=' + encodeURIComponent(last);
    fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
      busy = false;
      if (!d) return;
      var y = list.scrollTop; list.innerHTML = d.list; list.scrollTop = y;
      if (d.thread !== undefined && thread) { var stick = pinned || !last; thread.innerHTML = d.thread; if (stick) toBottom(); last = d.last; }
      var closed = app.querySelector('[data-wa-closed]'); if (closed && d.window !== undefined) closed.hidden = !!d.window;
      app.querySelectorAll('[data-wa-n]').forEach(function (b) {
        var k = b.getAttribute('data-wa-n'), n = 0;
        if (k === '0') { for (var x in d.nums) n += d.nums[x]; } else n = d.nums[k] || 0;
        b.textContent = n; b.hidden = !n;
      });
      document.querySelectorAll('[data-wa-top]').forEach(function (b) { b.textContent = d.unread; b.hidden = !d.unread; });
    }).catch(function () { busy = false; });
  }
  timer = setInterval(refresh, 4000);
  document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });

  // search as you type
  if (qInput) { var st; qInput.addEventListener('input', function () { clearTimeout(st); st = setTimeout(refresh, 300); }); qInput.form.addEventListener('submit', function (e) { e.preventDefault(); refresh(); }); }

  // composer: Enter sends, Shift+Enter new line, textarea grows
  var form = app.querySelector('[data-wa-form]');
  if (form) {
    var body = form.querySelector('[data-wa-body]'), file = form.querySelector('[data-wa-file]'), fname = form.querySelector('[data-wa-fname]');
    var grow = function () { body.style.height = 'auto'; body.style.height = Math.min(body.scrollHeight, 140) + 'px'; };
    body.addEventListener('input', grow);
    body.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); form.requestSubmit ? form.requestSubmit() : form.dispatchEvent(new Event('submit', { cancelable: true })); } });
    file.addEventListener('change', function () { if (file.files[0]) { fname.textContent = file.files[0].name + '  ✕'; fname.hidden = false; } else fname.hidden = true; });
    fname.addEventListener('click', function () { file.value = ''; fname.hidden = true; });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (!body.value.trim() && !(file.files && file.files[0])) { body.focus(); return; }
      var fd = new FormData(form); fd.append('ajax', '1');
      var btn = form.querySelector('.wa-send'); btn.disabled = true; form.classList.add('sending');
      fetch('wainbox.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
        btn.disabled = false; form.classList.remove('sending');
        if (d.ok) { body.value = ''; grow(); file.value = ''; fname.hidden = true; last = 'x'; refresh(); body.focus(); }
        else if (window.rhToast) window.rhToast(d.error, 'bad'); else alert(d.error);
      }).catch(function () { btn.disabled = false; form.classList.remove('sending'); alert('Could not send. Check the internet connection.'); });
    });
    body.focus();
  }

  // new chat dialog
  var modal = document.querySelector('[data-wa-modal]');
  var nb = app.querySelector('[data-wa-new]');
  if (modal && nb) {
    nb.addEventListener('click', function () { modal.hidden = false; var i = modal.querySelector('input[name=to]'); if (i) i.focus(); });
    modal.querySelector('[data-wa-close]').addEventListener('click', function () { modal.hidden = true; });
    modal.addEventListener('click', function (e) { if (e.target === modal) modal.hidden = true; });
  }
})();

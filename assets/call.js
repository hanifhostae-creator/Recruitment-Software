/* Voice and video calls inside the candidate chat. The server (call.php) only passes the ringing and connection details;
   sound and picture go directly between the two browsers. */
(function () {
  'use strict';
  var body = document.body, csrf = body.getAttribute('data-csrf') || '';
  var hasButtons = !!document.querySelector('[data-call]');
  if (!body.hasAttribute('data-callpoll') && !hasButtons) return;
  if (!window.RTCPeerConnection || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    document.querySelectorAll('[data-call]').forEach(function (b) { b.title = 'Calls need a newer browser'; b.disabled = true; });
    return;
  }

  var cur = null; // the call on this screen
  var ui = null, ringCtx = null, ringTimer = null, pollTimer = null, clockTimer = null;

  function post(data) {
    var fd = new FormData(); fd.append('_csrf', csrf);
    Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
    return fetch('call.php?do=' + encodeURIComponent(data.do), { method: 'POST', body: fd, credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'The server did not answer.' }; }); });
  }
  function get(q) { return fetch('call.php?' + q, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok ? r.json() : null; }).catch(function () { return null; }); }
  function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
  function ico(name) {
    var p = {
      phone: '<path d="M5 3h4l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v4a2 2 0 0 1-2 2A17 17 0 0 1 3 5a2 2 0 0 1 2-2z"/>',
      off: '<path d="M10.7 13.3a11 11 0 0 0 4.8 2.2L16 13l5 2v4a2 2 0 0 1-2 2A17 17 0 0 1 6.5 15.4M4.3 12.5A17 17 0 0 1 3 5a2 2 0 0 1 2-2h4l2 5-2.5 1.5"/><path d="m2 2 20 20"/>',
      mic: '<rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10v2a7 7 0 0 0 14 0v-2M12 19v3"/>',
      micoff: '<path d="m2 2 20 20"/><path d="M9 9v3a3 3 0 0 0 5.1 2.1M15 9.3V5a3 3 0 0 0-5.9-.6"/><path d="M19 10v2a7 7 0 0 1-.6 2.9M5 10v2a7 7 0 0 0 12 5M12 19v3"/>',
      video: '<rect x="2" y="6" width="14" height="12" rx="2"/><path d="m16 10 6-3v10l-6-3z"/>',
      videooff: '<path d="M16 16v1a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h2m5 0h3a2 2 0 0 1 2 2v3l6-3v10"/><path d="m2 2 20 20"/>',
      flip: '<path d="M3 12a9 9 0 0 1 15-6.7L21 8M21 3v5h-5M21 12a9 9 0 0 1-15 6.7L3 16M3 21v-5h5"/>',
      min: '<path d="M8 3v3a2 2 0 0 1-2 2H3M21 8h-3a2 2 0 0 1-2-2V3M3 16h3a2 2 0 0 1 2 2v3M16 21v-3a2 2 0 0 1 2-2h3"/>'
    }[name];
    return '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + p + '</svg>';
  }

  // ---- ringing sounds (made in the browser, no files)
  function tone(pattern) {
    stopTone();
    try { ringCtx = ringCtx || new (window.AudioContext || window.webkitAudioContext)(); if (ringCtx.state === 'suspended') ringCtx.resume(); } catch (e) { return; }
    function play() {
      var t = ringCtx.currentTime;
      pattern.forEach(function (s) {
        var o = ringCtx.createOscillator(), g = ringCtx.createGain();
        o.type = 'sine'; o.frequency.value = s[0]; g.gain.setValueAtTime(0, t + s[1]); g.gain.linearRampToValueAtTime(s[3] || 0.18, t + s[1] + 0.03);
        g.gain.setValueAtTime(s[3] || 0.18, t + s[1] + s[2] - 0.04); g.gain.linearRampToValueAtTime(0, t + s[1] + s[2]);
        o.connect(g); g.connect(ringCtx.destination); o.start(t + s[1]); o.stop(t + s[1] + s[2] + 0.05);
      });
      if (navigator.vibrate && pattern === RING) navigator.vibrate([400, 200, 400]);
    }
    play(); ringTimer = setInterval(play, pattern === RING ? 2600 : 4000);
  }
  var RING = [[880, 0, 0.35, 0.22], [660, 0.4, 0.35, 0.22], [880, 1.0, 0.35, 0.22], [660, 1.4, 0.35, 0.22]];
  var BACK = [[440, 0, 1.2, 0.08], [480, 0, 1.2, 0.06]];
  function stopTone() { if (ringTimer) clearInterval(ringTimer); ringTimer = null; if (navigator.vibrate) navigator.vibrate(0); }

  // ---- the call screen
  function screen(info, state) {
    if (!ui) {
      ui = document.createElement('div'); ui.className = 'callx'; ui.setAttribute('role', 'dialog'); ui.setAttribute('aria-modal', 'true');
      ui.innerHTML = '<div class="cx-bg"></div><video class="cx-remote" playsinline autoplay></video><video class="cx-self" playsinline autoplay muted></video>'
        + '<div class="cx-top"><span class="cx-lock">End-to-end between the two devices</span><button type="button" class="cx-min" data-cx="min" aria-label="Make small">' + ico('min') + '</button></div>'
        + '<div class="cx-who"><span class="cx-av"></span><b class="cx-name"></b><small class="cx-sub"></small><span class="cx-state"></span></div>'
        + '<div class="cx-bar"></div>';
      document.body.appendChild(ui);
      ui.addEventListener('click', function (e) {
        var b = e.target.closest('[data-cx]'); if (!b) { if (ui.classList.contains('small')) ui.classList.remove('small'); return; }
        var a = b.getAttribute('data-cx');
        if (a === 'accept') accept(); else if (a === 'decline' || a === 'end') hangup(true);
        else if (a === 'mute') toggleTrack('audio', b); else if (a === 'cam') toggleTrack('video', b); else if (a === 'flip') flip();
        else if (a === 'min') { e.stopPropagation(); ui.classList.toggle('small'); }
      });
    }
    ui.className = 'callx on ' + state + ' ' + (info.kind === 'video' ? 'is-video' : 'is-audio');
    ui.querySelector('.cx-av').textContent = (info.name || '?').charAt(0).toUpperCase();
    ui.querySelector('.cx-name').textContent = info.name || '';
    ui.querySelector('.cx-sub').textContent = (info.kind === 'video' ? 'Video call' : 'Voice call') + (info.sub ? ' · ' + info.sub : '');
    var bar = ui.querySelector('.cx-bar');
    if (state === 'incoming') bar.innerHTML = '<button type="button" class="cx-b red" data-cx="decline">' + ico('off') + '<span>Decline</span></button><button type="button" class="cx-b green pulse" data-cx="accept">' + ico(info.kind === 'video' ? 'video' : 'phone') + '<span>Accept</span></button>';
    else bar.innerHTML = '<button type="button" class="cx-b" data-cx="mute">' + ico('mic') + '<span>Mute</span></button>'
      + (info.kind === 'video' ? '<button type="button" class="cx-b" data-cx="cam">' + ico('video') + '<span>Camera</span></button><button type="button" class="cx-b" data-cx="flip">' + ico('flip') + '<span>Flip</span></button>' : '')
      + '<button type="button" class="cx-b red" data-cx="end">' + ico('off') + '<span>End</span></button>';
  }
  function setState(t) { if (ui) ui.querySelector('.cx-state').textContent = t; }
  function closeScreen(msg) {
    stopTone(); if (clockTimer) clearInterval(clockTimer); clockTimer = null;
    if (!ui) return;
    if (msg) { setState(msg); ui.querySelector('.cx-bar').innerHTML = ''; ui.classList.add('ended'); setTimeout(function () { if (ui && !cur) ui.className = 'callx'; }, 2200); }
    else ui.className = 'callx';
    var r = ui.querySelector('.cx-remote'), s = ui.querySelector('.cx-self'); r.srcObject = null; s.srcObject = null;
  }
  function startClock(from) {
    var t0 = Date.now() - (from || 0) * 1000;
    if (clockTimer) clearInterval(clockTimer);
    clockTimer = setInterval(function () { var s = Math.floor((Date.now() - t0) / 1000); setState(Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2)); }, 500);
  }

  // ---- media and connection
  function getMedia(kind, facing) {
    return navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true }, video: kind === 'video' ? { facingMode: facing || 'user', width: { ideal: 1280 }, height: { ideal: 720 } } : false });
  }
  function makePc(ice) {
    var pc = new RTCPeerConnection({ iceServers: ice || [] });
    cur.pc = pc; cur.pendingIce = []; cur.lastSig = 0;
    cur.stream.getTracks().forEach(function (t) { pc.addTrack(t, cur.stream); });
    pc.onicecandidate = function (e) { if (e.candidate && cur && cur.pc === pc) post({ do: 'signal', call: cur.id, kind: 'ice', data: JSON.stringify(e.candidate) }); };
    pc.ontrack = function (e) { var v = ui.querySelector('.cx-remote'); if (v.srcObject !== e.streams[0]) { v.srcObject = e.streams[0]; v.play().catch(function () {}); } };
    pc.onconnectionstatechange = function () {
      if (!cur || cur.pc !== pc) return;
      var st = pc.connectionState;
      if (st === 'connected') { stopTone(); ui.classList.add('live'); if (!clockTimer) startClock(0); if (cur.dropTimer) { clearTimeout(cur.dropTimer); cur.dropTimer = null; } }
      else if (st === 'disconnected') { setState('Reconnecting…'); if (!cur.dropTimer) cur.dropTimer = setTimeout(function () { if (cur && cur.pc === pc && pc.connectionState !== 'connected') hangup(true, 'The connection was lost.'); }, 15000); }
      else if (st === 'failed') hangup(true, 'The call could not connect on this network. Please try WhatsApp or the phone.');
    };
    return pc;
  }
  function addIce(c) { if (!cur || !cur.pc) return; if (cur.pc.remoteDescription && cur.pc.remoteDescription.type) cur.pc.addIceCandidate(c).catch(function () {}); else cur.pendingIce.push(c); }
  function flushIce() { var l = cur.pendingIce; cur.pendingIce = []; l.forEach(function (c) { cur.pc.addIceCandidate(c).catch(function () {}); }); }
  function handle(sig) {
    if (!cur || !cur.pc || !sig.data) return Promise.resolve();
    var pc = cur.pc;
    if (sig.kind === 'offer' && !cur.outgoing) {
      return pc.setRemoteDescription(sig.data).then(function () { flushIce(); return pc.createAnswer(); }).then(function (a) { return pc.setLocalDescription(a); })
        .then(function () { return post({ do: 'signal', call: cur.id, kind: 'answer', data: JSON.stringify(pc.localDescription) }); });
    }
    if (sig.kind === 'answer' && cur.outgoing && !pc.currentRemoteDescription) return pc.setRemoteDescription(sig.data).then(flushIce);
    if (sig.kind === 'ice') addIce(sig.data);
    return Promise.resolve();
  }
  function pollCall() {
    if (!cur) return;
    var id = cur.id;
    get('do=poll&call=' + id + '&after=' + cur.lastSig).then(function (d) {
      if (!cur || cur.id !== id || !d) return;
      if (d.status && !/Ringing|Active/.test(d.status)) {
        var msg = { Declined: 'Call declined', Missed: cur.outgoing ? 'No answer' : 'Missed call', Cancelled: 'Call ended', Ended: 'Call ended' }[d.status] || 'Call ended';
        finish(msg); return;
      }
      if (d.status === 'Active' && cur.outgoing && !cur.answered) { cur.answered = true; stopTone(); setState('Connecting…'); }
      var chain = Promise.resolve();
      (d.signals || []).forEach(function (s) { cur.lastSig = Math.max(cur.lastSig, s.id); chain = chain.then(function () { return handle(s); }).catch(function () {}); });
    });
  }
  function finish(msg) {
    if (!cur) return;
    var c = cur; cur = null;
    if (pollTimer) clearInterval(pollTimer); pollTimer = null;
    if (c.dropTimer) clearTimeout(c.dropTimer);
    try { if (c.pc) c.pc.close(); } catch (e) {}
    if (c.stream) c.stream.getTracks().forEach(function (t) { t.stop(); });
    closeScreen(msg);
    if (window.rhChatRefresh) setTimeout(window.rhChatRefresh, 600);
  }
  function hangup(tell, msg) {
    if (!cur) { closeScreen(); return; }
    var id = cur.id;
    if (tell) post({ do: 'end', call: id });
    finish(msg || 'Call ended');
  }
  function mediaError(e) {
    return e && e.name === 'NotAllowedError' ? 'Please allow the microphone' + (cur && cur.kind === 'video' ? ' and camera' : '') + ' in your browser, then try again.'
      : e && e.name === 'NotFoundError' ? 'No microphone or camera was found on this device.' : 'The microphone or camera could not be started.';
  }

  // ---- outgoing
  function startCall(kind, cid) {
    if (cur) return;
    cur = { kind: kind, outgoing: true, cid: cid, facing: 'user' };
    screen({ kind: kind, name: document.querySelector('[data-call-name]') ? document.querySelector('[data-call-name]').getAttribute('data-call-name') : '', sub: '' }, 'outgoing');
    setState('Starting…');
    getMedia(kind).then(function (stream) {
      if (!cur) { stream.getTracks().forEach(function (t) { t.stop(); }); return null; }
      cur.stream = stream; if (kind === 'video') ui.querySelector('.cx-self').srcObject = stream;
      return post({ do: 'start', kind: kind, cid: cid || '' });
    }).then(function (d) {
      if (!d || !cur) return;
      if (!d.ok) { var m = d.error || 'The call could not start.'; finish(m); return; }
      cur.id = d.call.id; screen(d.call, 'outgoing'); setState('Ringing…'); tone(BACK);
      var pc = makePc(d.ice);
      return pc.createOffer().then(function (o) { return pc.setLocalDescription(o); }).then(function () {
        return post({ do: 'signal', call: cur.id, kind: 'offer', data: JSON.stringify(pc.localDescription) });
      }).then(function () { pollTimer = setInterval(pollCall, 1200); });
    }).catch(function (e) { finish(mediaError(e)); });
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-call]'); if (!b) return;
    e.preventDefault(); startCall(b.getAttribute('data-call'), b.getAttribute('data-cid'));
  });

  // ---- incoming
  function incoming(info) {
    if (cur) return;
    cur = { id: info.id, kind: info.kind, outgoing: false, cid: info.cid, facing: 'user', ringing: true };
    screen(info, 'incoming'); setState('is calling you…'); tone(RING);
    if (document.hidden && window.Notification && Notification.permission === 'granted') try { new Notification(info.name + ' is calling', { body: info.kind === 'video' ? 'Video call' : 'Voice call', tag: 'rh-call' }); } catch (e) {}
    pollTimer = setInterval(function () {
      if (!cur || !cur.ringing) return;
      get('do=poll&call=' + cur.id + '&after=0').then(function (d) { if (cur && cur.ringing && d && d.status && d.status !== 'Ringing') finish(d.status === 'Active' ? 'Answered on another screen' : 'Missed call'); });
    }, 2000);
  }
  function accept() {
    if (!cur || !cur.ringing) return;
    cur.ringing = false; stopTone(); if (pollTimer) clearInterval(pollTimer); pollTimer = null;
    setState('Connecting…');
    getMedia(cur.kind).then(function (stream) {
      if (!cur) { stream.getTracks().forEach(function (t) { t.stop(); }); return null; }
      cur.stream = stream; if (cur.kind === 'video') ui.querySelector('.cx-self').srcObject = stream;
      return post({ do: 'accept', call: cur.id });
    }).then(function (d) {
      if (!d || !cur) return;
      if (!d.ok) { finish(d.error || 'This call has ended.'); return; }
      screen(d.call, 'active'); setState('Connecting…');
      makePc(d.ice); pollCall(); pollTimer = setInterval(pollCall, 1200);
    }).catch(function (e) { post({ do: 'end', call: cur.id }); finish(mediaError(e)); });
  }
  function toggleTrack(kind, btn) {
    if (!cur || !cur.stream) return;
    var tr = kind === 'audio' ? cur.stream.getAudioTracks() : cur.stream.getVideoTracks(); if (!tr.length) return;
    var on = !tr[0].enabled; tr.forEach(function (t) { t.enabled = on; });
    btn.classList.toggle('off', !on);
    btn.innerHTML = ico(kind === 'audio' ? (on ? 'mic' : 'micoff') : (on ? 'video' : 'videooff')) + '<span>' + (kind === 'audio' ? (on ? 'Mute' : 'Unmute') : (on ? 'Camera' : 'Camera off')) + '</span>';
  }
  function flip() {
    if (!cur || !cur.stream || cur.kind !== 'video') return;
    cur.facing = cur.facing === 'user' ? 'environment' : 'user';
    navigator.mediaDevices.getUserMedia({ video: { facingMode: cur.facing } }).then(function (s) {
      var nt = s.getVideoTracks()[0], old = cur.stream.getVideoTracks()[0];
      var sender = cur.pc && cur.pc.getSenders().filter(function (x) { return x.track && x.track.kind === 'video'; })[0];
      if (sender) sender.replaceTrack(nt);
      if (old) { cur.stream.removeTrack(old); old.stop(); } cur.stream.addTrack(nt);
      ui.querySelector('.cx-self').srcObject = cur.stream;
    }).catch(function () {});
  }
  window.addEventListener('beforeunload', function () {
    if (cur && cur.id) { var fd = new FormData(); fd.append('_csrf', csrf); fd.append('call', cur.id); if (navigator.sendBeacon) navigator.sendBeacon('call.php?do=end', fd); }
  });

  // ---- listen for calls (deployment team and candidates)
  if (body.hasAttribute('data-callpoll')) {
    var check = function () { if (cur) return; get('do=poll').then(function (d) { if (d && d.incoming && !cur) incoming(d.incoming); }); };
    setTimeout(check, 1500); setInterval(check, 4000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) check(); });
  }
})();

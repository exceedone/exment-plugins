@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
{{-- A call with the help desk by a link: GuestCallController@page. Voice and a shared screen, browser to browser. --}}
<!doctype html>
<html lang="{{ \App\Plugins\ExmentSupportDesk\PublicLocale::htmlLang() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $T('v_public_call.call_with_the_support_desk') }}</title>
<style>
*{box-sizing:border-box}
html,body{margin:0;min-height:100%;font:15px/1.6 -apple-system,"Segoe UI","Hiragino Sans","Noto Sans JP",sans-serif;color:#1f2328;background:#f4f6f9}
.box{max-width:720px;margin:24px auto;background:#fff;border:1px solid #e3e6ea;border-radius:12px;padding:20px}
h1{font-size:18px;margin:0 0 6px}
.st{color:#5b6470;margin:6px 0 12px}
video{width:100%;background:#000;border-radius:8px;display:none;max-height:60vh}
video.on{display:block}
.bar{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}
button{border:0;border-radius:20px;padding:8px 16px;background:#2563c9;color:#fff;font:inherit;font-weight:600;cursor:pointer}
button.sub{background:#e9edf2;color:#1f2328}
button.end{background:#e5484d}
button.on{outline:2px solid #2563c9}
button:disabled{opacity:.5}
.note{font-size:12px;color:#5b6470;margin-top:14px}
</style>
</head>
<body>
<div class="box">
  <h1>{{ $T('v_public_call.call_with_the_support_desk') }}</h1>
  @if($gone)
  <p class="st">{{ $T('v_public_call.this_link_cannot_be_used') }}</p>
  @else
  <p class="st" id="st">{{ $T('v_public_call.when_you_press_start_the') }}</p>
  <video id="v" autoplay playsinline></video><audio id="a" autoplay></audio>
  <div class="bar">
    <button type="button" id="go">{{ $T('v_public_call.start_the_call') }}</button>
    <button type="button" class="sub" id="mu" disabled>{{ $T('v_public_call.mute') }}</button>
    <button type="button" class="sub" id="sh" disabled>{{ $T('v_public_call.share_screen') }}</button>
    <button type="button" class="end" id="end" disabled>{{ $T('v_public_call.hang_up') }}</button>
  </div>
  <p class="note">{{ $T('v_public_call.voice_and_screen_go_directly') }}</p>
  @endif
</div>
@if(!$gone)
<script nonce="{{ $nonce }}">
var SDL = @json(\App\Plugins\ExmentSupportDesk\Lang::group('js_public_call'));
(function () {
'use strict';
var B = @json($boot);
var $ = function (id) { return document.getElementById(id); };
var TOKEN = location.pathname.split('/').pop();
var BIND = null;
try { BIND = sessionStorage.getItem('sd_call_' + TOKEN); } catch (e) { /* none */ }
var C = { pc: null, mic: null, screen: null, after: 0, timer: null, making: false, ignore: false, ready: false, done: false };
function st(t) { $('st').textContent = t; }
function api(url, body) {
    var o = { credentials: 'omit', headers: { 'Accept': 'application/json', 'X-Call-Token': TOKEN } };
    if (BIND) { o.headers['X-Call-Bind'] = BIND; }
    if (body) { o.method = 'POST'; o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); }
    return fetch(url, o).then(function (r) { return r.json().catch(function () { return { ok: false, message: SDL['could_not_read_the_response'] + r.status + SDL['x'] }; }); });
}
function send(type, payload) { return api(B.signal, { type: type, payload_json: payload == null ? '' : JSON.stringify(payload) }); }
function setup() {
    var pc = new RTCPeerConnection({ iceServers: B.ice || [] });
    C.pc = pc;
    pc.onicecandidate = function (e) { if (e.candidate) { send('ice', e.candidate.toJSON()); } };
    pc.ontrack = function (e) {
        if (e.track.kind === 'video') {
            $('v').srcObject = new MediaStream([e.track]); $('v').classList.add('on');
            e.track.onended = e.track.onmute = function () { $('v').classList.remove('on'); };
            e.track.onunmute = function () { $('v').classList.add('on'); };
        } else { $('a').srcObject = e.streams[0] || new MediaStream([e.track]); }
    };
    pc.onconnectionstatechange = function () {
        var s = pc.connectionState;
        st(s === 'connected' ? SDL['in_a_call'] : s === 'failed' ? SDL['could_not_connect_some_networks'] : s === 'disconnected' ? SDL['the_connection_is_unstable'] : SDL['connecting']);
    };
    pc.onnegotiationneeded = function () {
        if (!C.ready) { return; }
        C.making = true;
        pc.setLocalDescription().then(function () { return send('offer', pc.localDescription.toJSON()); }).finally(function () { C.making = false; });
    };
}
function on(s) {
    var pc = C.pc;
    if (s.type === 'hangup') { finish(SDL['the_agent_ended_the_call']); return; }
    if (s.type === 'offer' || s.type === 'answer') {
        var clash = s.type === 'offer' && (C.making || pc.signalingState !== 'stable');
        // the guest is the polite side: the agent's offer wins
        C.ignore = false;
        if (clash) { /* polite: roll back to take theirs */ }
        var desc = s.payload || {};
        if (desc.sdp && !/\r\n$/.test(desc.sdp)) { desc = { type: desc.type, sdp: desc.sdp + '\r\n' }; }
        return pc.setRemoteDescription(desc).then(function () {
            C.ready = true;
            if (s.type === 'offer') { return pc.setLocalDescription().then(function () { return send('answer', pc.localDescription.toJSON()); }); }
        });
    }
    if (s.type === 'ice' && s.payload) { return pc.addIceCandidate(s.payload).catch(function () { /* late */ }); }
}
function poll() {
    if (C.done) { return; }
    api(B.signals + '?after=' + C.after).then(function (d) {
        if (C.done) { return; }
        if (!d || !d.ok) { finish(d && d.message ? d.message : SDL['the_call_has_ended']); return; }
        var chain = Promise.resolve();
        (d.signals || []).forEach(function (s) { C.after = Math.max(C.after, s.id); chain = chain.then(function () { return on(s); }).catch(function () { /* one bad signal */ }); });
        chain.then(function () { if (d.ended) { finish(SDL['the_call_has_ended']); return; } C.timer = setTimeout(poll, 1000); });
    }).catch(function () { C.timer = setTimeout(poll, 2000); });
}
function finish(msg) {
    if (C.done) { return; }
    C.done = true;
    clearTimeout(C.timer);
    [C.mic, C.screen && C.screen.stream].forEach(function (s) { if (s) { s.getTracks().forEach(function (t) { t.stop(); }); } });
    try { if (C.pc) { C.pc.close(); } } catch (e) { /* closed */ }
    st(msg);
    ['mu', 'sh', 'end', 'go'].forEach(function (id) { $(id).disabled = true; });
}
// once in this browser for a set of servers: the call uses a server outside this site
// (the setting of the call's STUN / TURN names one); the text and the manual come from the server
function callOutsideNote(box, o, before, light) {
    if (!box || !o || !o.hosts || !o.hosts.length) { return; }
    var key = 'exment-call-outside:' + o.hosts.join(',');
    try {
        if (window.localStorage.getItem(key)) { return; }
        window.localStorage.setItem(key, '1');
    } catch (e) { /* no storage (a private window): said on each call */ }
    var n = document.createElement('div');
    n.className = 'call-outside';
    n.setAttribute('role', 'note');
    n.style.cssText = 'display:flex;gap:8px;align-items:flex-start;padding:8px 10px;font-size:12px;line-height:1.5;border-radius:8px;margin:4px;' +
        (light ? 'background:#fff7e6;color:#5c3d00;border:1px solid #f0d199' : 'background:#2b2b2b;color:#eee');
    var tx = document.createElement('span');
    tx.style.flex = '1';
    tx.textContent = o.text + ' ';
    if (o.manual) {
        var a = document.createElement('a');
        a.href = o.manual;
        a.target = '_blank';
        a.rel = 'noopener';
        a.style.color = light ? 'inherit' : '#9cc3ff';
        a.style.textDecoration = 'underline';
        a.textContent = o.more;
        tx.appendChild(a);
    }
    var x = document.createElement('button');
    x.type = 'button';
    x.textContent = '\u00d7';
    x.title = o.close;
    x.setAttribute('aria-label', o.close);
    x.style.cssText = 'border:0;background:none;color:inherit;cursor:pointer;font-size:16px;line-height:1;padding:0 4px;min-width:auto';
    x.onclick = function () { if (n.parentNode) { n.parentNode.removeChild(n); } };
    n.appendChild(tx);
    n.appendChild(x);
    box.insertBefore(n, before || box.firstChild);
}
$('go').onclick = function () {
    if (!window.RTCPeerConnection || !navigator.mediaDevices) { st(SDL['this_browser_cannot_make_calls']); return; }
    $('go').disabled = true;
    callOutsideNote(document.querySelector('.box'), B.ice_outside, document.querySelector('.bar'), true);
    api(B.join, {}).then(function (d) {
        if (!d || !d.ok) { st((d && d.message) || SDL['could_not_join']); return; }
        BIND = d.bind;
        try { sessionStorage.setItem('sd_call_' + TOKEN, BIND); } catch (e) { /* the page only */ }
        return navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
            C.mic = stream;
            setup();
            stream.getTracks().forEach(function (t) { C.pc.addTrack(t, stream); });
            ['mu', 'sh', 'end'].forEach(function (id) { $(id).disabled = false; });
            st(SDL['waiting_for_the_agent']);
            return send('join');
        }).then(poll);
    }).catch(function () { $('go').disabled = false; st(SDL['could_not_use_the_microphone']); });
};
$('mu').onclick = function () {
    if (!C.mic) { return; }
    var t = C.mic.getAudioTracks()[0];
    t.enabled = !t.enabled;
    this.textContent = t.enabled ? SDL['mute'] : SDL['unmute'];
    this.classList.toggle('on', !t.enabled);
};
$('sh').onclick = function () {
    var btn = this;
    if (C.screen) {
        C.screen.stream.getTracks().forEach(function (t) { t.stop(); });
        try { C.pc.removeTrack(C.screen.sender); } catch (e) { /* gone */ }
        C.screen = null; btn.classList.remove('on'); btn.textContent = SDL['share_screen'];
        return;
    }
    if (!navigator.mediaDevices.getDisplayMedia) { st(SDL['this_browser_cannot_share_the']); return; }
    navigator.mediaDevices.getDisplayMedia({ video: true }).then(function (stream) {
        var track = stream.getVideoTracks()[0];
        C.screen = { stream: stream, sender: C.pc.addTrack(track, stream) };
        btn.classList.add('on'); btn.textContent = SDL['stop_sharing'];
        track.onended = function () { if (C.screen) { btn.click(); } };
    }).catch(function () { /* said no */ });
};
$('end').onclick = function () { api(B.end, {}); finish(SDL['you_ended_the_call']); };
window.addEventListener('beforeunload', function () { if (!C.done && BIND) { api(B.end, {}); } });
})();
</script>
@endif
</body>
</html>

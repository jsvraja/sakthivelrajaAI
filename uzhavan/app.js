// Tamil voice demo: record, send to api/ask, show and play the answer.
(function () {
  var MAX_SECONDS = 25; // the speech service refuses recordings over 30 seconds
  var SAY = {
    idle: 'மைக்கைத் தொட்டு, தமிழில் கேளுங்கள்',
    typeOnly: 'உங்கள் கேள்வியைக் கீழே எழுதுங்கள்',
    listening: 'கேட்கிறேன்… முடித்ததும் மீண்டும் தொடுங்கள்',
    thinking: 'யோசிக்கிறேன்… சில நொடிகள் ஆகும்',
    soon: 'விரைவில் தொடங்கும். மீண்டும் வாருங்கள்.',
    full: 'இன்றைய கேள்விகள் முடிந்துவிட்டன. நாளை மீண்டும் கேளுங்கள்.',
    slow: 'நிறைய கேள்விகள் கேட்டுவிட்டீர்கள். ஒரு மணி நேரம் கழித்து முயலுங்கள்.',
    empty: 'கேள்வி கேட்கவில்லை. மைக்குக்கு அருகில் மீண்டும் பேசுங்கள்.',
    long: 'கேள்வி நீளமாக உள்ளது. சுருக்கமாகக் கேளுங்கள்.',
    audio: 'இந்த ஒலிப்பதிவைப் படிக்க முடியவில்லை. கேள்வியைக் கீழே எழுதுங்கள்.',
    declined: 'இந்தக் கேள்விக்குப் பதில் சொல்ல முடியாது. வேறு விவசாயக் கேள்வி கேளுங்கள்.',
    blocked: 'மைக் அனுமதி கிடைக்கவில்லை. அனுமதி கொடுங்கள், அல்லது கேள்வியைக் கீழே எழுதுங்கள்.',
    offline: 'இணைய இணைப்பு இல்லை. மீண்டும் முயலுங்கள்.',
    service: 'இப்போது பதில் சொல்ல முடியவில்லை. சிறிது நேரம் கழித்து முயலுங்கள்.'
  };
  // Phones play sound only from an element that was started by a tap, so one is started silently on the tap.
  var SILENCE = 'data:audio/wav;base64,UklGRiYAAABXQVZFZm10IBAAAAABAAEAQB8AAIA+AAACABAAZGF0YQIAAAAAAA==';

  var mic = document.getElementById('mic'), status = document.getElementById('status'), form = document.getElementById('ask');
  var input = form.elements.text, talk = document.getElementById('talk'), chips = document.querySelectorAll('.uz-chips button');
  var canRecord = !!(window.MediaRecorder && navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
  var recorder = null, starting = false, busy = false, closed = false, primed = null;

  function say(key) { status.textContent = SAY[key] || SAY.service; }
  function lock() {
    var off = busy || closed;
    mic.disabled = off;
    input.disabled = off;
    form.querySelector('button').disabled = off;
    chips.forEach(function (c) { c.disabled = off; });
  }
  function prime() {
    primed = new Audio(SILENCE);
    var p = primed.play();
    if (p) p.catch(function () {});
  }

  function show(turn) {
    document.querySelectorAll('.uz-turn audio').forEach(function (a) { a.pause(); });
    var box = document.createElement('article'), q = document.createElement('h2'), a = document.createElement('p');
    box.className = 'uz-turn';
    q.textContent = turn.question;
    a.textContent = turn.answer;
    box.append(q, a);
    if (turn.audio) {
      var player = primed || new Audio();
      player.controls = true;
      player.src = 'data:audio/mpeg;base64,' + turn.audio;
      player.setAttribute('aria-label', 'பதிலைக் கேளுங்கள்');
      box.append(player);
      var p = player.play();
      if (p) p.catch(function () {}); // blocked by the browser: the play button is on the page
    }
    primed = null;
    talk.prepend(box);
    box.scrollIntoView({ block: 'nearest' });
  }

  function send(data, how) {
    busy = true;
    lock();
    say('thinking');
    fetch('/uzhavan/api/ask', { method: 'POST', body: data }).then(function (r) {
      return r.json().catch(function () { return { error: 'service' }; });
    }, function () { return { error: 'offline' }; }).then(function (r) {
      busy = false;
      if (r.error) {
        closed = r.error === 'full' || r.error === 'soon';
        say(r.error);
      } else {
        show(r);
        input.value = '';
        say(canRecord ? 'idle' : 'typeOnly');
        if (window.gtag) gtag('event', 'voice_demo_question', { method: how });
      }
      lock();
    });
  }

  function sendText(text) {
    if (busy || closed || recorder || starting || !text.trim()) return;
    prime();
    var data = new FormData();
    data.append('text', text);
    send(data, 'text');
  }

  function meter(stream) { // the ring follows the voice, so people see that they are heard
    var Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx) return function () {};
    var ctx = new Ctx(), node = ctx.createAnalyser(), buf = new Uint8Array(512), frame;
    node.fftSize = 512;
    ctx.createMediaStreamSource(stream).connect(node);
    (function draw() {
      node.getByteTimeDomainData(buf);
      var peak = 0;
      for (var i = 0; i < buf.length; i++) peak = Math.max(peak, Math.abs(buf[i] - 128));
      mic.style.setProperty('--level', Math.min(1, peak / 60).toFixed(2));
      frame = requestAnimationFrame(draw);
    })();
    return function () { cancelAnimationFrame(frame); ctx.close(); mic.style.removeProperty('--level'); };
  }

  function record() {
    starting = true;
    document.querySelectorAll('.uz-turn audio').forEach(function (a) { a.pause(); });
    navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
      var type = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus'].find(function (t) { return MediaRecorder.isTypeSupported(t); });
      var parts = [], rec = new MediaRecorder(stream, type ? { mimeType: type, audioBitsPerSecond: 32000 } : {});
      var stopMeter = meter(stream), timer = setTimeout(function () { rec.stop(); }, MAX_SECONDS * 1000);
      rec.ondataavailable = function (e) { if (e.data.size) parts.push(e.data); };
      rec.onstop = function () {
        clearTimeout(timer);
        stopMeter();
        stream.getTracks().forEach(function (t) { t.stop(); });
        recorder = null;
        mic.classList.remove('on');
        mic.setAttribute('aria-label', 'பேசத் தொடங்கு');
        if (!parts.length) { say('empty'); return; }
        var data = new FormData();
        data.append('audio', new Blob(parts, { type: (rec.mimeType || type || 'audio/webm').split(';')[0] }), 'question');
        send(data, 'voice');
      };
      rec.start();
      recorder = rec;
      mic.classList.add('on');
      mic.setAttribute('aria-label', 'பேசி முடித்தேன்');
      say('listening');
    }).catch(function () { say('blocked'); }).then(function () { starting = false; });
  }

  mic.addEventListener('click', function () {
    if (busy || closed || starting) return;
    prime();
    if (recorder) { if (recorder.state !== 'inactive') recorder.stop(); } else record();
  });
  form.addEventListener('submit', function (e) { e.preventDefault(); sendText(input.value); });
  chips.forEach(function (c) { c.addEventListener('click', function () { sendText(c.textContent); }); });

  if (!canRecord) { mic.hidden = true; say('typeOnly'); }
  fetch('/uzhavan/api/status').then(function (r) { return r.json(); }).then(function (s) {
    if (s.ready && s.open) return;
    closed = true;
    say(s.ready ? 'full' : 'soon');
    lock();
  }).catch(function () {}); // a real problem shows when a question is asked
})();

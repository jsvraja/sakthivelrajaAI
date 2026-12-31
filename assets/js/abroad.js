// For visitors outside India: an Indian account leads to the normal checkout, without one they send a request
// (api/lead.php) and get the payment steps by email. In India the page stays as it is, with a link to this choice.
(function () {
  var box = document.getElementById('abroad'), form = document.getElementById('askForm'), buy = document.getElementById('buyPart');
  if (!box || !form || !buy) return;
  var ask = document.getElementById('askPart'), open = document.getElementById('abroadOpen'), msg = document.getElementById('askMsg');
  var T = JSON.parse(document.getElementById('askText').textContent), button = form.querySelector('button'), label = button.textContent;
  var zone = '';
  try { zone = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (ignore) {}
  var india = !zone || /^Asia\/(Kolkata|Calcutta)$/.test(zone);

  function choose() {
    var picked = box.querySelector('input:checked');
    buy.hidden = !picked || picked.value !== 'yes';
    ask.hidden = !picked || picked.value !== 'no';
  }
  function show() { box.hidden = false; open.hidden = true; choose(); }
  if (india) open.hidden = false; else show();
  open.querySelector('button').addEventListener('click', function () { show(); box.querySelector('input').focus(); });
  box.addEventListener('change', choose);

  function error(text, field) {
    msg.className = 'msg err';
    msg.textContent = text;
    if (field) form.elements[field].focus();
  }
  form.noValidate = true;
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (button.disabled) return;
    var f = form.elements;
    if (!f.name.value.trim()) return error(T.name, 'name');
    if (!f.contact.value.trim() || !f.contact.validity.valid) return error(T.contact, 'contact');
    if (!f.country.value.trim()) return error(T.country, 'country');
    var data = new FormData(form), from = new URLSearchParams(location.search).get('utm_source');
    try { from = from || (document.referrer && new URL(document.referrer).hostname); } catch (ignore) {}
    data.delete('country');
    data.set('business', 'Buyer outside India: ' + f.country.value.trim());
    data.set('message', 'Wants to buy "' + form.dataset.item + '" and has no Indian account. ' + f.message.value.trim());
    data.set('page', location.pathname);
    data.set('source', from || 'direct');
    msg.textContent = '';
    button.disabled = true;
    button.textContent = T.sending;
    fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        if (!r.ok) return error(T[(r.fake ? 'fake_' : '') + r.field] || T.fail, r.field);
        form.hidden = true;
        msg.className = 'msg';
        msg.textContent = T.done;
        if (window.gtag) gtag('event', 'abroad_request', { item: form.dataset.item });
      })
      .catch(function () { error(T.fail); })
      .then(function () { button.disabled = false; button.textContent = label; });
  });
})();

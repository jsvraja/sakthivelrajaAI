// Lead capture on every page: enquiry form, mobile contact bar, WhatsApp button, GA4 events.
(function () {
  // Digits with country code, e.g. '919876543210'. Empty = no WhatsApp button is shown.
  var WHATSAPP = '';

  var ta = document.documentElement.lang === 'ta';
  var T = ta ? {
    sending: 'அனுப்புகிறது…', call: 'அழைப்பை பதிவு செய்ய', ask: 'இலவச ஆலோசனை',
    name: 'உங்கள் பெயரை உள்ளிடவும்.', contact: 'சரியான போன் எண் அல்லது இமெயில் உள்ளிடவும்.',
    fake_name: 'உங்கள் உண்மையான பெயரை உள்ளிடவும்.', fake_contact: 'உங்கள் சொந்த போன் எண் அல்லது இமெயிலை உள்ளிடவும்.',
    fail: 'அனுப்ப முடியவில்லை. மீண்டும் முயற்சிக்கவும், அல்லது hello@sakthivelraja.ai-க்கு எழுதவும்.',
    wa: 'வணக்கம், என் தொழிலுக்கு AI பற்றி பேச வேண்டும்.'
  } : {
    sending: 'Sending…', call: 'Book a call', ask: 'Free consultation',
    name: 'Please enter your name.', contact: 'Please enter a valid phone number or email.',
    fake_name: 'Please enter your real name.', fake_contact: 'Please enter your own phone number or email.',
    fail: "That didn't go through. Please try again, or write to hello@sakthivelraja.ai.",
    wa: 'Hi, I want to discuss AI for my business.'
  };
  function track(name, data) { if (window.gtag) gtag('event', name, data || {}); }

  // Where the visit came from, remembered across pages until the tab is closed.
  function source() {
    var s = '';
    try { s = sessionStorage.getItem('leadSource') || ''; } catch (e) {}
    if (s) return s;
    var q = new URLSearchParams(location.search);
    s = ['utm_source', 'utm_medium', 'utm_campaign'].map(function (k) { return q.get(k); }).filter(Boolean).join(' / ');
    if (!s && q.get('gclid')) s = 'google ads';
    if (!s && document.referrer) { try { s = new URL(document.referrer).hostname; } catch (e) {} }
    s = s || 'direct';
    try { sessionStorage.setItem('leadSource', s); } catch (e) {}
    return s;
  }
  var src = source();

  var waUrl = WHATSAPP && 'https://wa.me/' + WHATSAPP + '?text=' + encodeURIComponent(T.wa);
  function link(href, text, cls) {
    var a = document.createElement('a');
    a.href = href; a.textContent = text; a.className = cls;
    if (/^http/.test(href)) { a.target = '_blank'; a.rel = 'noopener'; }
    return a;
  }

  var form = document.getElementById('lead-form');
  if (form) {
    if (waUrl) document.querySelector('.cta-actions').prepend(link(waUrl, 'WhatsApp', 'btn btn-lime'));

    var bar = document.createElement('div');
    bar.className = 'lead-bar';
    bar.append(link('#lead-form', T.ask, 'btn btn-lime'),
      waUrl ? link(waUrl, 'WhatsApp', 'btn btn-ghost') : link('https://cal.com/jsvking/30min', T.call, 'btn btn-ghost'));
    document.body.append(bar);
    if ('IntersectionObserver' in window) new IntersectionObserver(function (es) {
      bar.classList.toggle('is-hidden', es[es.length - 1].isIntersecting);
    }).observe(form);

    var status = form.querySelector('.lead-status'), button = form.querySelector('button'), label = button.textContent;
    var showError = function (text, field) {
      status.textContent = text;
      if (field && form.elements[field]) { form.elements[field].setAttribute('aria-invalid', 'true'); form.elements[field].focus(); }
    };
    form.noValidate = true;
    form.addEventListener('input', function (e) { e.target.removeAttribute('aria-invalid'); });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (button.disabled) return;
      status.textContent = '';
      if (!form.elements.name.value.trim()) return showError(T.name, 'name');
      if (!form.elements.contact.value.trim()) return showError(T.contact, 'contact');
      var data = new FormData(form);
      data.set('page', location.pathname);
      data.set('source', src);
      button.disabled = true;
      button.textContent = T.sending;
      fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (r) {
          if (!r.ok) return showError(T[(r.fake ? 'fake_' : '') + r.field] || T.fail, r.field);
          form.classList.add('is-sent');
          form.querySelector('.lead-done').focus({ preventScroll: true });
          // The form just got much shorter, so bring the thank-you message back into view.
          requestAnimationFrame(function () { form.scrollIntoView({ block: 'center' }); });
          track('generate_lead', { form_page: location.pathname, lead_source: src });
        })
        .catch(function () { showError(T.fail); })
        .then(function () { button.disabled = false; button.textContent = label; });
    });
  }

  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a) return;
    if (a.href.indexOf('https://cal.com/') === 0) track('book_call_click', { form_page: location.pathname });
    else if (a.href.indexOf('https://wa.me/') === 0) track('whatsapp_click', { form_page: location.pathname });
    else if (a.href.indexOf('mailto:') === 0) track('email_click', { form_page: location.pathname });
  });
})();

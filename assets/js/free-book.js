// The details form in front of a free book. api/lead.php saves the details and answers with the PDF's address.
(function () {
  var form = document.getElementById('freeForm'), msg = document.getElementById('freeMsg');
  if (!form) return;
  var button = form.querySelector('button'), label = button.textContent;
  var T = document.documentElement.lang === 'en' ? {
    sending: 'Sending…', name: 'Please enter your name.', contact: 'Please enter a valid email or phone number.',
    fake_name: 'Please enter your real name.', fake_contact: 'Please enter your own email or phone number.',
    done: 'Thank you! If the download did not start, ', link: 'click here',
    fail: 'Could not send your details. Please try again, or write to hello@sakthivelraja.ai.'
  } : {
    sending: 'அனுப்புகிறது…', name: 'உங்கள் பெயரை உள்ளிடவும்.', contact: 'சரியான email அல்லது phone எண்ணை உள்ளிடவும்.',
    fake_name: 'உங்கள் உண்மையான பெயரை உள்ளிடவும்.', fake_contact: 'உங்கள் சொந்த email அல்லது phone எண்ணை உள்ளிடவும்.',
    done: 'நன்றி! Download தொடங்கவில்லை என்றால் ', link: 'இங்கே அழுத்தவும்',
    fail: 'அனுப்ப முடியவில்லை. மீண்டும் முயலுங்கள், அல்லது hello@sakthivelraja.ai-க்கு எழுதுங்கள்.'
  };
  function error(text, field) {
    msg.className = 'msg err';
    msg.textContent = text;
    if (field) form.elements[field].focus();
  }
  // Meta (Facebook) hears about a reader only if they ticked #freeMetaOptIn, once per visit to the page, and never gets the details typed here.
  var told = false;
  function tellMeta(book, consent) {
    try {
      if (told || !consent || typeof window.fbq !== 'function') return;
      told = true;
      window.fbq('trackSingle', '2561940687633370', 'Lead', { content_name: book, content_category: 'Free book' });
    } catch (ignore) {}
  }
  form.noValidate = true;
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    if (button.disabled) return;
    if (!form.elements.name.value.trim()) return error(T.name, 'name');
    if (!form.elements.contact.value.trim()) return error(T.contact, 'contact');
    var opt = document.getElementById('freeMetaOptIn'), consent = !!opt && opt.checked;
    var data = new FormData(form), from = new URLSearchParams(location.search).get('utm_source');
    try { from = from || (document.referrer && new URL(document.referrer).hostname); } catch (x) {}
    data.set('page', location.pathname);
    data.set('source', from || 'direct');
    msg.textContent = '';
    button.disabled = true;
    button.textContent = T.sending;
    fetch(form.action, { method: 'POST', body: data, headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        if (!r.download) return error(T[(r.fake ? 'fake_' : '') + r.field] || T.fail, r.field);
        var a = document.createElement('a');
        a.href = r.download; a.download = ''; a.textContent = T.link;
        msg.className = 'msg';
        msg.textContent = T.done;
        msg.append(a);
        a.click();
        if (window.gtag) gtag('event', 'free_book_download', { book: form.elements.book.value });
        tellMeta(form.elements.book.value, consent);
      })
      .catch(function () { error(T.fail); })
      .then(function () { button.disabled = false; button.textContent = label; });
  });
})();

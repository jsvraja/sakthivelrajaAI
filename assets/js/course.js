// Book checkout, shared by every book's sales page (its form has data-book and data-title).
// The page never sees a PDF address: after payment the server checks with Razorpay
// and only then answers with the buyer's private download page.
// Meta (Facebook) hears about a checkout only if the buyer ticked #bookMetaOptIn; the paid order is
// reported by courses/meta-worker.php, never from here.
(function () {
  var form = document.getElementById('buyForm');
  var again = document.getElementById('againForm');
  var T = JSON.parse(document.getElementById('courseText').textContent);
  var test = new URLSearchParams(location.search).get('test') || '';
  var btn = form.querySelector('button');
  var msg = document.getElementById('buyMsg');
  // The page is written as on sale, so the button works at once instead of saying "Sales open soon" for the
  // second or two the server takes to answer. A submit still waits for that answer (ready).
  var open = true, opening = false, testMode = true;
  form.querySelectorAll('[name=product]').forEach(function (r) { // launch.js may have changed the printed price
    r.dataset.price = r.closest('.opt').querySelector('.amt').textContent.match(/\d+/)[0];
  });

  // The bundle offer on the Books page links here with ?pick=bundle.
  var pick = form.querySelector('[value="bundle"]');
  if (pick && new URLSearchParams(location.search).get('pick') === 'bundle') pick.checked = true;

  function say(el, text, isError) { el.textContent = text; el.classList.toggle('err', !!isError); }
  function track(name, data) {
    try { if (window.gtag) window.gtag('event', name, data); } catch (ignore) {}
  }
  function optedIn() {
    try {
      var opt = document.getElementById("bookMetaOptIn");
      return !test && !testMode && (window.bookMetaConsent === true ||
        (window.bookMetaConsent === undefined && opt && opt.checked === true)) === true;
    } catch (ignore) { return false; }
  }
  function started(order, sku, consent) {
    try {
      if (!consent || !optedIn() || !/^rzp_live_/.test(order.key_id) ||
          typeof window.fbq !== 'function' || !(order.amount > 0)) return;
      window.fbq('trackSingle', '2561940687633370', 'InitiateCheckout', {
        content_ids: [sku], content_type: 'product', num_items: 1,
        value: Number(order.amount) / 100, currency: 'INR'
      });
    } catch (ignore) {}
  }
  function chosen() { return form.querySelector('[name=product]:checked'); }
  function label() { btn.textContent = open ? T.pay.replace('{price}', '₹' + chosen().dataset.price) : T.soon; }

  function call(route, body) {
    return fetch('/courses/api/' + route, body ? {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body)
    } : undefined).then(function (r) {
      return r.json().then(function (d) {
        if (!r.ok) { var e = new Error(d.error); e.fromServer = true; e.fake = d.fake && d.field; throw e; }
        return d;
      });
    });
  }
  var FAKE_TA = { name: 'உங்கள் உண்மையான பெயரை உள்ளிடவும்.', email: 'உங்கள் சொந்த email-ஐ உள்ளிடவும். Download link அங்கேதான் வரும்.' };
  function errorText(e) {
    if (e.fake && document.documentElement.lang === 'ta') return FAKE_TA[e.fake];
    return e.fromServer ? e.message : T.offline;
  }

  // Razorpay's pop-ups do not open inside the Instagram and Facebook apps' own browser. There, payment runs in the
  // same window and Razorpay posts the result to /courses/api/callback, which opens the download page.
  var inApp = /Instagram|FBAN|FBAV|FB_IAB/.test(navigator.userAgent);

  var checkoutScript;
  function loadCheckout() {
    return checkoutScript = checkoutScript || new Promise(function (ok, fail) {
      var s = document.createElement('script');
      s.src = 'https://checkout.razorpay.com/v1/checkout.js';
      s.onload = ok;
      s.onerror = function () { checkoutScript = null; fail(new Error('checkout')); };
      document.head.appendChild(s);
    });
  }
  var ready = call('config' + (test ? '?test=' + encodeURIComponent(test) : '')).then(function (c) {
    testMode = c.test !== false;
    open = Object.keys(c.offers).some(function (id) { return form.querySelector('[value="' + id + '"]'); });
    form.querySelectorAll('[name=product]').forEach(function (r) {
      if (!open) return;
      if (c.offers[r.value]) r.dataset.price = c.offers[r.value];
      else { r.disabled = true; r.closest('.opt').hidden = true; }
    });
    if (open && chosen().disabled) form.querySelector('[name=product]:enabled').checked = true;
    if (c.test) {
      var bar = document.createElement('p');
      bar.className = 'testbar'; bar.textContent = 'Test mode: no real money is taken.';
      form.prepend(bar);
    }
    btn.disabled = !open || opening;
    label();
    if (!open) say(msg, T.closed);
  }).catch(function () {}); // no answer: the order call checks again and says what is wrong
  btn.disabled = false;
  label();
  form.addEventListener('change', label);
  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    if (!open || btn.disabled) return;
    var item = chosen(), shown = item.dataset.price;
    btn.disabled = opening = true;
    say(msg, T.opening);
    ready.then(function () {
      opening = false;
      if (!open) return; // the button and message already say so
      if (chosen() !== item || item.dataset.price !== shown) { btn.disabled = false; return say(msg, ''); } // the offer changed: let the buyer see it first
      pay();
    });
  });

  function pay() {
    var item = chosen(), price = +item.dataset.price, title = item.dataset.title || form.dataset.title;
    var sku = item.value, consent = optedIn();
    var ga = { currency: 'INR', value: price, items: [{ item_id: sku === 'bundle' ? 'two-book-bundle' : form.dataset.book + '-' + sku.split('-').pop(), item_name: title, price: price }] };
    track('begin_checkout', ga);
    Promise.all([
      call('order', { product: sku, name: form.elements.name.value, email: form.elements.email.value,
        test: test, meta_opt_in: consent, meta_path: consent ? location.pathname : '' }),
      loadCheckout()
    ]).then(function (r) {
      var order = r[0];
      var options = {
        key: order.key_id, order_id: order.order_id, amount: order.amount, currency: 'INR',
        name: 'Sakthivel Raja', description: title + ': ' + order.product,
        prefill: { name: form.elements.name.value, email: form.elements.email.value },
        theme: { color: '#0F5C4F' },
        modal: { ondismiss: function () { btn.disabled = false; say(msg, T.cancelled); } }
      };
      if (inApp) { // with a handler, Razorpay would ignore the callback
        options.callback_url = location.origin + '/courses/api/callback';
        options.redirect = true;
      } else options.handler = function (p) { confirmPayment(p, ga, 0); };
      var box = new Razorpay(options);
      say(msg, '');
      box.open();
      started(order, sku, consent);
    }).catch(function (e) {
      btn.disabled = false;
      say(msg, errorText(e), true);
      if (e.fake) form.elements[e.fake].focus();
    });
  }

  // The bank can confirm a few seconds late, so ask a few times before pointing to the email.
  function confirmPayment(p, ga, tries) {
    btn.disabled = true;
    say(msg, T.confirming);
    call('verify', { order_id: p.razorpay_order_id, payment_id: p.razorpay_payment_id, signature: p.razorpay_signature })
      .then(function (d) {
        if (!d.paid) throw new Error('pending');
        track('purchase', Object.assign({ transaction_id: p.razorpay_order_id }, ga));
        location.href = d.url;
      }).catch(function () {
        if (tries < 4) return setTimeout(function () { confirmPayment(p, ga, tries + 1); }, 2500);
        say(msg, T.pending.replace('{id}', p.razorpay_payment_id), true);
      });
  }

  again.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var b = again.querySelector('button'), m = document.getElementById('againMsg');
    b.disabled = true;
    call('resend', { email: again.elements.email.value })
      .then(function () { say(m, T.resent); })
      .catch(function (e) { say(m, errorText(e), true); })
      .then(function () { b.disabled = false; });
  });
})();

// Phones: the price and buy button stay at the bottom of the screen (.buy-bar in course.css) while neither
// the hero's own button nor a form is in view. It only links to the form, so checkout and tracking are the same.
(function () {
  var price = document.querySelector('.c-price strong'), cta = document.querySelector('.hero-ctas .btn-solid');
  if (!price || !cta || !('IntersectionObserver' in window)) return;
  var bar = document.createElement('div'), text = document.createElement('strong'), link = cta.cloneNode(true);
  bar.className = 'buy-bar';
  text.textContent = price.textContent; // after launch.js, so it is today's price
  bar.append(text, link);
  document.body.append(bar);
  var inView = new Set();
  var watch = new IntersectionObserver(function (entries) {
    entries.forEach(function (e) { inView[e.isIntersecting ? 'add' : 'delete'](e.target); });
    bar.classList.toggle('on', !inView.size);
  });
  [cta, document.getElementById('get') || document.getElementById('buy'), document.getElementById('again')]
    .forEach(function (el) { if (el) watch.observe(el); });
})();

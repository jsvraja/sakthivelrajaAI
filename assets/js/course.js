// Book checkout, shared by every book's sales page (its form has data-book and data-title).
// The page never sees a PDF address: after payment the server checks with Razorpay
// and only then answers with the buyer's private download page.
(function () {
  var form = document.getElementById('buyForm');
  var again = document.getElementById('againForm');
  var T = JSON.parse(document.getElementById('courseText').textContent);
  var test = new URLSearchParams(location.search).get('test') || '';
  var btn = form.querySelector('button');
  var msg = document.getElementById('buyMsg');
  var open = false;

  // The bundle offer on the Books page links here with ?pick=bundle.
  var pick = form.querySelector('[value="bundle"]');
  if (pick && new URLSearchParams(location.search).get('pick') === 'bundle') pick.checked = true;

  function say(el, text, isError) { el.textContent = text; el.classList.toggle('err', !!isError); }
  function track(name, data) { if (window.gtag) gtag('event', name, data); }
  function chosen() { return form.querySelector('[name=product]:checked'); }
  function label() { btn.textContent = open ? T.pay.replace('{price}', '₹' + chosen().dataset.price) : T.soon; }

  function call(route, body) {
    return fetch('/courses/api/' + route, body ? {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body)
    } : undefined).then(function (r) {
      return r.json().then(function (d) {
        if (!r.ok) { var e = new Error(d.error); e.fromServer = true; throw e; }
        return d;
      });
    });
  }
  function errorText(e) { return e.fromServer ? e.message : T.offline; }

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

  call('config' + (test ? '?test=' + encodeURIComponent(test) : '')).then(function (c) {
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
    btn.disabled = !open;
    label();
    if (!open) say(msg, T.closed);
  }).catch(function () { say(msg, T.closed); });

  form.addEventListener('change', label);

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    if (!open || btn.disabled) return;
    var item = chosen(), price = +item.dataset.price, title = item.dataset.title || form.dataset.title;
    var ga = { currency: 'INR', value: price, items: [{ item_id: item.value === 'bundle' ? 'two-book-bundle' : form.dataset.book + '-' + item.value.split('-').pop(), item_name: title, price: price }] };
    btn.disabled = true;
    say(msg, T.opening);
    track('begin_checkout', ga);
    Promise.all([
      call('order', { product: item.value, name: form.elements.name.value, email: form.elements.email.value, test: test }),
      loadCheckout()
    ]).then(function (r) {
      var order = r[0];
      var box = new Razorpay({
        key: order.key_id, order_id: order.order_id, amount: order.amount, currency: 'INR',
        name: 'Sakthivel Raja', description: title + ': ' + order.product,
        prefill: { name: form.elements.name.value, email: form.elements.email.value },
        theme: { color: '#0F5C4F' },
        modal: { ondismiss: function () { btn.disabled = false; say(msg, T.cancelled); } },
        handler: function (p) { confirmPayment(p, ga, 0); }
      });
      say(msg, '');
      box.open();
    }).catch(function (e) { btn.disabled = false; say(msg, errorText(e), true); });
  });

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

// A launch price that ends by itself: from data-until on, the element shows data-then instead.
// What is charged changes on the server (launch_until in courses/lib/Shop.php), at the same moment.
document.querySelectorAll('[data-until]').forEach(function (el) {
  if (Date.now() >= Date.parse(el.dataset.until)) el.textContent = el.dataset.then;
});
// The price given to Google (JSON-LD) changes with it: a past priceValidUntil can hide the price in search.
document.querySelectorAll('script[type="application/ld+json"]').forEach(function (el) {
  var regular = document.querySelector('.c-price [data-until]');
  if (!regular || Date.now() < Date.parse(regular.dataset.until)) return;
  var data = JSON.parse(el.textContent);
  data['@graph'].forEach(function (node) {
    [].concat(node.offers || []).forEach(function (offer) {
      if (!offer.priceValidUntil) return;
      offer.price = +regular.dataset.then.replace(/\D/g, '');
      delete offer.priceValidUntil;
    });
  });
  el.textContent = JSON.stringify(data);
});

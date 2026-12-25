// A launch price that ends by itself: from data-until on, the element shows data-then instead.
// What is charged changes on the server (launch_until in courses/lib/Shop.php), at the same moment.
document.querySelectorAll('[data-until]').forEach(function (el) {
  if (Date.now() >= Date.parse(el.dataset.until)) el.textContent = el.dataset.then;
});

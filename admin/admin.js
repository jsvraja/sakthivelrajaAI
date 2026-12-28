// The search box above each list hides the rows that do not contain every typed word.
document.querySelectorAll('[data-filter]').forEach(function (box) {
  var section = document.getElementById(box.dataset.filter);
  var rows = section.querySelectorAll('tbody tr'), count = section.querySelector('.count');
  box.addEventListener('input', function () {
    var words = box.value.toLowerCase().split(/\s+/).filter(Boolean), shown = 0;
    rows.forEach(function (row) {
      var text = row.textContent.toLowerCase();
      row.hidden = !words.every(function (w) { return text.includes(w); });
      if (!row.hidden) shown++;
    });
    count.textContent = words.length ? shown + ' / ' + rows.length : rows.length;
  });
});

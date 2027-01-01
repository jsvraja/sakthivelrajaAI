// Home pages: "What can AI do for my work?" Pick a task, copy its prompt, or carry the task to the enquiry form.
(function () {
  var buttons = document.querySelectorAll('.helper-tasks button');
  var answers = document.querySelectorAll('.helper-answer');
  function track(name, task) { if (window.gtag) gtag('event', name, { task: task }); }

  function show(i) {
    buttons.forEach(function (b, n) { b.setAttribute('aria-pressed', n === i ? 'true' : 'false'); });
    answers.forEach(function (a, n) { a.hidden = n !== i; });
  }
  buttons.forEach(function (b, i) {
    b.addEventListener('click', function () {
      show(i);
      track('ai_helper_pick', answers[i].id);
      // On phones the answer sits below the buttons.
      if (answers[i].getBoundingClientRect().top > innerHeight * 0.7) answers[i].scrollIntoView({ block: 'center' });
    });
  });
  if (buttons.length) show(0);

  answers.forEach(function (a) {
    var copy = a.querySelector('button'), label = copy.textContent, quote = a.querySelector('blockquote');
    copy.addEventListener('click', function () {
      var done = function () {
        copy.textContent = copy.dataset.done;
        setTimeout(function () { copy.textContent = label; }, 2000);
        track('ai_helper_copy', a.id);
      };
      // In-app browsers can block the clipboard: select the text so it can be copied by hand.
      var select = function () { getSelection().selectAllChildren(quote); };
      if (navigator.clipboard) navigator.clipboard.writeText(quote.textContent).then(done, select); else select();
    });
    a.querySelector('a').addEventListener('click', function () {
      var box = document.querySelector('#lead-form [name=message]');
      if (box && !box.value.trim()) box.value = a.querySelector('h3').textContent + ': ';
    });
  });
})();

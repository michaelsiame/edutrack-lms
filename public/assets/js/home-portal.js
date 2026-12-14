// Homepage laptop: switches the portal screen (lessons, exam, certificate).
// Buttons beside the laptop (desktop) and under it (phones) pick a screen. While the laptop is on
// screen it moves on by itself every few seconds, and stops for good once someone picks a screen.
// With reduced motion it never moves by itself. The exam timer counts down only while it shows.
(function () {
  var portal = document.querySelector('[data-portal]');
  if (!portal) return;

  var views = portal.querySelectorAll('[data-view]');
  var buttons = document.querySelectorAll('[data-portal] [data-tab], [data-portal-steps] [data-tab]');
  var timerEl = portal.querySelector('[data-timer]');
  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var current = 0;
  var auto = !reduce;
  var visible = false;
  var cycle = null;
  var tick = null;
  var secondsLeft = 41 * 60 + 20;

  function show(index) {
    if (index === current) return;
    var previous = current;
    views.forEach(function (v, i) {
      v.classList.toggle('is-out', i === previous);
      v.classList.toggle('is-on', i === index);
      if (i !== index && i !== previous) v.classList.remove('is-out');
    });
    setTimeout(function () { views[previous].classList.remove('is-out'); }, 650);
    current = index;
    buttons.forEach(function (b) {
      b.setAttribute('aria-pressed', String(Number(b.getAttribute('data-tab')) === index));
    });
    runTimer();
  }

  function runTimer() {
    clearInterval(tick);
    if (current !== 1 || !visible || !timerEl) return;
    tick = setInterval(function () {
      secondsLeft = secondsLeft > 0 ? secondsLeft - 1 : 41 * 60 + 20;
      var m = Math.floor(secondsLeft / 60), s = secondsLeft % 60;
      timerEl.textContent = m + ':' + (s < 10 ? '0' : '') + s;
    }, 1000);
  }

  function runCycle() {
    clearInterval(cycle);
    if (!auto || !visible) return;
    cycle = setInterval(function () { show((current + 1) % views.length); }, 5200);
  }

  buttons.forEach(function (b) {
    b.addEventListener('click', function () {
      auto = false; // the visitor is in charge now
      clearInterval(cycle);
      show(Number(b.getAttribute('data-tab')));
    });
  });

  if ('IntersectionObserver' in window) {
    // Open the lid just before the laptop scrolls into view.
    new IntersectionObserver(function (entries, obs) {
      if (entries[0].isIntersecting) { portal.classList.add('is-seen'); obs.disconnect(); }
    }, { rootMargin: '0px 0px 20% 0px' }).observe(portal);

    // Only move and count while it can be seen.
    new IntersectionObserver(function (entries) {
      visible = entries[0].isIntersecting;
      runCycle();
      runTimer();
    }, { threshold: 0.35 }).observe(portal);
  }

  document.addEventListener('visibilitychange', function () {
    if (document.hidden) { clearInterval(cycle); clearInterval(tick); }
    else { runCycle(); runTimer(); }
  });
})();

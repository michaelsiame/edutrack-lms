/*!
 * Spindle password fields: Show / Hide on every password box, and a Caps Lock note.
 * Standard: ~/.claude/shared/password-fields.md. Copy this file unchanged to public/js/.
 *
 * Every <input type="password"> gets a real <button> ("Show" / "Hide" with an eye) over
 * its right edge, with aria-pressed and aria-controls. The page layout is not touched:
 * the button is a sibling placed by measurement, so no wrapper breaks the form's CSS.
 *
 * Skipped: inputs that already have their own toggle (data-password, Alpine :type /
 * x-bind:type, a nearby [data-pw-toggle] / [data-toggle-password] / password button),
 * and any input marked data-no-reveal.
 */
(function () {
  'use strict';
  if (window.__spindlePasswordToggle) return;
  window.__spindlePasswordToggle = true;

  var EYE = '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>';
  var EYE_OFF = '<path d="M17.9 17.9A10.6 10.6 0 0 1 12 19c-6.4 0-10-7-10-7a18.4 18.4 0 0 1 5.1-5.9"/>' +
    '<path d="M9.9 5.2A9.7 9.7 0 0 1 12 5c6.4 0 10 7 10 7a18.5 18.5 0 0 1-2.2 3.2"/>' +
    '<path d="M14.1 14.1a3 3 0 0 1-4.2-4.2"/><path d="M2 2l20 20"/>';
  var seq = 0;
  var fields = [];

  function svg(paths) {
    return '<svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
      'stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex:none">' + paths + '</svg>';
  }

  function hasOwnToggle(input) {
    if (input.hasAttribute('data-password') || input.hasAttribute('data-no-reveal') ||
        input.hasAttribute(':type') || input.hasAttribute('x-bind:type') || input.hasAttribute('v-bind:type')) {
      return true;
    }
    var box = input.parentElement;
    for (var i = 0; box && i < 2; i++, box = box.parentElement) {
      if (box.querySelector('[data-pw-toggle], [data-toggle-password], [data-reveal-for]')) return true;
      var buttons = box.querySelectorAll('button[type="button"], [role="button"]');
      for (var j = 0; j < buttons.length; j++) {
        var b = buttons[j];
        if (b.classList.contains('pw-toggle')) continue;
        var words = [b.getAttribute('aria-label'), b.getAttribute('title'), b.getAttribute(':title'),
          b.getAttribute('onclick'), b.getAttribute('@click'), b.getAttribute('x-on:click'), b.className]
          .join(' ');
        if (/password|toggle|reveal|show|eye/i.test(words)) return true;
      }
    }
    return false;
  }

  // Writes a style only when it changes, so the MutationObserver below never feeds itself.
  function set(el, prop, value) {
    if (el.style[prop] !== value) el.style[prop] = value;
  }

  function place(f) {
    var input = f.input, btn = f.btn;
    if (!input.isConnected) return;
    var w = input.offsetWidth, h = input.offsetHeight;
    if (!w || !h || input.disabled || getComputedStyle(input).visibility === 'hidden') {
      set(btn, 'display', 'none');
      return;
    }
    set(btn, 'display', 'inline-flex');
    var narrow = w < 180;
    set(f.label, 'display', narrow ? 'none' : '');
    var bw = narrow ? 40 : 72;
    var cs = getComputedStyle(input);
    var br = parseFloat(cs.borderRightWidth) || 0;
    var bt = parseFloat(cs.borderTopWidth) || 0, bb = parseFloat(cs.borderBottomWidth) || 0;
    set(btn, 'width', bw + 'px');
    set(btn, 'height', Math.max(h - bt - bb, 24) + 'px');
    set(btn, 'top', (input.offsetTop + bt) + 'px');
    set(btn, 'left', (input.offsetLeft + w - br - bw) + 'px');
    set(btn, 'color', cs.color);
    set(btn, 'fontFamily', cs.fontFamily);
    var need = bw + 4;
    if ((parseFloat(cs.paddingRight) || 0) < need) set(input, 'paddingRight', need + 'px');
  }

  function placeAll() {
    for (var i = fields.length - 1; i >= 0; i--) {
      if (!fields[i].input.isConnected) {
        fields[i].btn.remove();
        fields[i].caps.remove();
        fields.splice(i, 1);
      } else {
        place(fields[i]);
      }
    }
  }

  function setShown(f, shown) {
    f.input.type = shown ? 'text' : 'password';
    f.btn.setAttribute('aria-pressed', shown ? 'true' : 'false');
    f.btn.setAttribute('aria-label', shown ? 'Hide password' : 'Show password');
    f.icon.innerHTML = shown ? svg(EYE_OFF) : svg(EYE);
    f.label.textContent = shown ? 'Hide' : 'Show';
  }

  function enhance(input) {
    if (input.__pwToggle || input.type !== 'password' || hasOwnToggle(input)) return;
    input.__pwToggle = true;
    if (!input.id) input.id = 'pw-field-' + (++seq);

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'pw-toggle';
    btn.setAttribute('aria-controls', input.id);
    btn.style.cssText = 'position:absolute;z-index:2;display:inline-flex;align-items:center;justify-content:center;' +
      'gap:6px;padding:0 8px;margin:0;border:0;background:transparent;box-shadow:none;cursor:pointer;' +
      'font-size:14px;font-weight:600;line-height:1;opacity:.85;border-radius:6px;min-height:0;min-width:0;' +
      'text-transform:none;letter-spacing:normal';
    var icon = document.createElement('span');
    icon.style.cssText = 'display:inline-flex';
    var label = document.createElement('span');
    btn.appendChild(icon);
    btn.appendChild(label);

    var caps = document.createElement('p');
    caps.id = input.id + '-caps';
    caps.className = 'pw-caps';
    caps.hidden = true;
    caps.setAttribute('aria-live', 'polite');
    caps.style.cssText = 'margin:4px 0 0;font-size:14px;font-weight:600;color:#b45309;flex-basis:100%';
    caps.textContent = 'Caps Lock is on.';
    var described = (input.getAttribute('aria-describedby') || '').trim();
    input.setAttribute('aria-describedby', (described + ' ' + caps.id).trim());

    input.insertAdjacentElement('afterend', btn);
    var parent = input.parentElement;
    var ps = parent ? getComputedStyle(parent) : null;
    var inRow = ps && /flex|grid/.test(ps.display) && ps.flexDirection !== 'column';
    if (inRow && parent.parentElement) parent.insertAdjacentElement('afterend', caps);
    else btn.insertAdjacentElement('afterend', caps);

    var f = { input: input, btn: btn, icon: icon, label: label, caps: caps };
    fields.push(f);
    setShown(f, false);

    btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
    btn.addEventListener('click', function () {
      var at = input.selectionStart, end = input.selectionEnd;
      setShown(f, input.type === 'password');
      input.focus();
      try { input.setSelectionRange(at, end); } catch (e) { /* not every type allows it */ }
    });
    btn.addEventListener('focus', function () { btn.style.outline = '2px solid currentColor'; btn.style.outlineOffset = '-2px'; });
    btn.addEventListener('blur', function () { btn.style.outline = ''; });

    function capsCheck(e) {
      if (e.getModifierState) caps.hidden = !e.getModifierState('CapsLock');
    }
    input.addEventListener('keydown', capsCheck);
    input.addEventListener('keyup', capsCheck);
    input.addEventListener('blur', function () { caps.hidden = true; });

    if (input.form) {
      input.form.addEventListener('submit', function () { setShown(f, false); });
    }
    if (window.ResizeObserver) new ResizeObserver(function () { place(f); }).observe(input);
    place(f);
  }

  function scan() {
    var list = document.querySelectorAll('input[type="password"]');
    for (var i = 0; i < list.length; i++) enhance(list[i]);
  }

  var queued = false;
  function soon() {
    if (queued) return;
    queued = true;
    requestAnimationFrame(function () {
      queued = false;
      scan();
      placeAll();
    });
  }

  function ours(node) {
    return node && (node.__pwToggle || (node.classList && (node.classList.contains('pw-toggle') ||
      node.classList.contains('pw-caps'))) || (node.parentElement && node.parentElement.classList &&
      node.parentElement.classList.contains('pw-toggle')));
  }

  function start() {
    scan();
    window.addEventListener('resize', soon);
    window.addEventListener('load', soon);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(soon);
    new MutationObserver(function (records) {
      for (var i = 0; i < records.length; i++) {
        if (ours(records[i].target)) continue;
        soon();
        return;
      }
    }).observe(document.body, { childList: true, subtree: true, attributes: true,
      attributeFilter: ['class', 'style', 'hidden', 'open'] });
    document.addEventListener('transitionend', soon, true);
  }

  // Alpine and similar libraries finish their own setup first, so their toggles are seen.
  function later() { setTimeout(start, 0); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', later);
  else later();
})();

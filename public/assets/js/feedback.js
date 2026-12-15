/*
 * Every tap answers. Spindle shared copy: ~/.claude/shared/feedback.js (spindle-standards 18.1,
 * shared/sending-and-waiting.md). Copy it unchanged into public/js/ (or public/assets/js/) and load it in
 * EVERY layout, signed-out pages included, with ?v=filemtime. Set the colour with --feedback-accent.
 * - A thin bar runs along the top while the next page loads.
 * - A form's send button shows a spinner and "Please wait..." while it sends.
 * - A form that is already sending cannot be sent again by a second tap (students tapped Submit
 *   over and over on slow connections). It unlocks on its own after a while, because a form that
 *   starts a download never leaves the page, and a send that truly failed must be possible again.
 * - A form marked data-upload-progress that carries a file sends it in the background and the
 *   button counts "Uploading 37%" with a bar under it. The server answers JSON: {redirect} to move on,
 *   or 422 {message|errors} shown in the form's [data-upload-errors] box (or above the button).
 * A form can opt out with data-no-feedback.
 */
(function () {
    if (window.__spindleFeedback) return;
    window.__spindleFeedback = true;

    var css = ''
        + '.et-progress{position:fixed;top:0;left:0;right:0;height:3px;z-index:9999;background:var(--feedback-accent,#c9a44c);'
        + 'transform-origin:0 50%;transform:scaleX(0);transition:transform 8s cubic-bezier(.1,.7,.2,1);pointer-events:none}'
        + '.et-progress.is-done{transition:transform .2s ease-out}'
        + '.et-busy{position:relative;opacity:.75;cursor:progress!important}'
        + '.et-spin{display:inline-block;width:1em;height:1em;margin-right:.5em;vertical-align:-.15em;border-radius:50%;'
        + 'border:2px solid currentColor;border-right-color:transparent;animation:et-spin .7s linear infinite}'
        + '.et-up{height:6px;border-radius:3px;background:rgba(0,0,0,.1);overflow:hidden;margin-top:.5rem}'
        + '.et-up>i{display:block;height:100%;width:0;background:var(--feedback-accent,#c9a44c);transition:width .2s}'
        + '@keyframes et-spin{to{transform:rotate(360deg)}}'
        + '@media (prefers-reduced-motion:reduce){.et-progress{transition:none}.et-spin{animation-duration:2s}}';
    var style = document.createElement('style');
    style.textContent = css;
    document.head.appendChild(style);

    var bar = document.createElement('div');
    bar.className = 'et-progress';
    bar.setAttribute('role', 'progressbar');
    bar.setAttribute('aria-label', 'Loading');
    bar.hidden = true;
    var barTimer = null;

    function start(giveUpAfter) {
        if (!document.body.contains(bar)) document.body.appendChild(bar);
        clearTimeout(barTimer);
        bar.hidden = false;
        bar.classList.remove('is-done');
        bar.style.transform = 'scaleX(0)';
        void bar.offsetWidth;
        bar.style.transform = 'scaleX(0.85)';
        barTimer = setTimeout(stop, giveUpAfter || 15000);
    }

    function stop() {
        clearTimeout(barTimer);
        bar.classList.add('is-done');
        bar.style.transform = 'scaleX(1)';
        setTimeout(function () { bar.hidden = true; bar.style.transform = 'scaleX(0)'; }, 250);
    }

    function lock(form, btn, unlockAfter) {
        form.dataset.etSending = '1';
        if (btn && !btn.dataset.etLabel) {
            btn.dataset.etLabel = btn.innerHTML;
            btn.style.minWidth = btn.offsetWidth + 'px'; // keep its width: a shrinking button moves the layout
            btn.classList.add('et-busy');
            btn.setAttribute('aria-busy', 'true');
            if (btn.tagName === 'BUTTON') {
                btn.innerHTML = '<span class="et-spin" aria-hidden="true"></span>Please wait…';
            }
        }
        form._etUnlock = setTimeout(function () { unlock(form); }, unlockAfter);
    }

    function unlock(form) {
        clearTimeout(form._etUnlock);
        delete form.dataset.etSending;
        form.querySelectorAll('[data-et-label]').forEach(function (b) { release(b); });
        if (form.id) document.querySelectorAll('[form="' + form.id + '"][data-et-label]').forEach(function (b) { release(b); });
    }

    function release(btn) {
        btn.innerHTML = btn.dataset.etLabel;
        delete btn.dataset.etLabel;
        btn.classList.remove('et-busy');
        btn.style.minWidth = '';
        btn.removeAttribute('aria-busy');
    }

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest && e.target.closest('a[href]');
        if (!a || a.target === '_blank' || a.hasAttribute('download')) return;
        var url;
        try { url = new URL(a.href, location.href); } catch (err) { return; }
        if (url.origin !== location.origin || !/^https?:$/.test(url.protocol)) return;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return;
        if (/\.(pdf|xlsx?|csv|docx?|zip)$/i.test(url.pathname)) return;
        setTimeout(function () { if (!e.defaultPrevented) start(); }, 0);
    });

    // Capture phase, so a second tap is stopped before any other handler sends anything.
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.hasAttribute('data-no-feedback') || form.target === '_blank') return;
        var isPost = (form.getAttribute('method') || 'get').toLowerCase() === 'post';
        if (isPost && form.dataset.etSending === '1') {
            e.preventDefault();
            e.stopImmediatePropagation();
            return;
        }
        // Let the page's own handlers decide first (a "some answers are blank" check, for example).
        setTimeout(function () {
            if (e.defaultPrevented) return;
            var sendsFiles = Array.prototype.some.call(form.querySelectorAll('input[type="file"]'), function (i) { return i.files && i.files.length; });
            start(sendsFiles ? 180000 : 20000);
            if (!isPost) return;
            var btn = e.submitter || form.querySelector('[type="submit"]') || (form.id && document.querySelector('[type="submit"][form="' + form.id + '"]'));
            lock(form, btn, sendsFiles ? 180000 : 25000);
        }, 0);
    }, true);

    // Uploads with a real count. Bubble phase: the page's own checks have already had their say.
    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (e.defaultPrevented || !form || !form.hasAttribute('data-upload-progress') || form.hasAttribute('data-no-feedback')) return;
        if (!window.FormData || !window.XMLHttpRequest) return;
        var hasFile = Array.prototype.some.call(form.querySelectorAll('input[type="file"]'), function (i) { return i.files && i.files.length; });
        if (!hasFile) return; // a plain send: the ordinary lock handles it
        e.preventDefault();

        var btn = e.submitter || form.querySelector('[type="submit"]');
        var box = form.querySelector('[data-upload-errors]');
        var track = document.createElement('div');
        track.className = 'et-up';
        track.innerHTML = '<i></i>';
        var fill = track.firstChild;
        if (btn && btn.parentNode) btn.parentNode.insertBefore(track, btn.nextSibling); else form.appendChild(track);
        if (box) { box.textContent = ''; box.classList.add('hidden'); }

        lock(form, btn, 600000);
        start(600000);
        var data = new FormData(form);
        if (btn && btn.name) data.append(btn.name, btn.value);

        function say(text) {
            if (!box) {
                box = document.createElement('div');
                box.setAttribute('role', 'alert');
                box.style.cssText = 'margin:.75rem 0;padding:.75rem;border-radius:8px;background:#fdecec;border:1px solid #f3b4b4;color:#8a1c1c';
                form.insertBefore(box, form.firstChild);
            }
            box.textContent = text;
            box.classList.remove('hidden');
            box.scrollIntoView({ block: 'center' });
        }
        function fail(text) { track.remove(); stop(); unlock(form); say(text); }

        var xhr = new XMLHttpRequest();
        xhr.open('POST', form.action || location.href);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.upload.onprogress = function (ev) {
            if (!ev.lengthComputable) return;
            var pct = Math.min(99, Math.round(ev.loaded / ev.total * 100));
            fill.style.width = pct + '%';
            if (btn && btn.tagName === 'BUTTON') btn.innerHTML = '<span class="et-spin" aria-hidden="true"></span>Uploading ' + pct + '%';
        };
        xhr.upload.onload = function () {
            fill.style.width = '100%';
            if (btn && btn.tagName === 'BUTTON') btn.innerHTML = '<span class="et-spin" aria-hidden="true"></span>Saving…';
        };
        xhr.onload = function () {
            var json = null;
            try { json = JSON.parse(xhr.responseText); } catch (err) {}
            if (xhr.status >= 200 && xhr.status < 300 && json && json.redirect) { location.href = json.redirect; return; }
            if (xhr.status >= 200 && xhr.status < 400 && !json) { location.reload(); return; }
            if (xhr.status === 419) { fail('This page was open too long. Reload the page and send it again.'); return; }
            if (xhr.status === 413) { fail('That file is too big to send. Choose a smaller file.'); return; }
            var text = json && json.message ? json.message : 'That did not go through. Try again.';
            if (json && json.errors) {
                var first = Object.keys(json.errors)[0];
                if (first && json.errors[first][0]) text = json.errors[first][0];
            }
            fail(text);
        };
        xhr.onerror = function () { fail('Upload failed. Check your connection and try again.'); };
        xhr.send(data);
    });

    // Back and forward bring the old page from memory: clear everything.
    window.addEventListener('pageshow', function () {
        stop();
        document.querySelectorAll('form[data-et-sending]').forEach(unlock);
    });
})();

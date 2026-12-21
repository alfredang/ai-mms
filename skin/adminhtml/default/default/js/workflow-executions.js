/* Agentic Workflows → Execution tab, laid out like the LMS's. Data: adminhtml/workflowguides/executions
   (newest first, each run with its steps). window.wfxShow(on) is called by the page's tabs. Text goes
   in as textContent. */
(function () {
    var root = document.getElementById('wfx');
    if (!root) return;
    var url = root.getAttribute('data-url');
    var rows = document.getElementById('wfx-rows'), empty = document.getElementById('wfx-empty');
    var search = document.getElementById('wfx-search'), more = document.getElementById('wfx-more');
    var count = document.getElementById('wfx-count'), refresh = document.getElementById('wfx-refresh');
    var filters = root.querySelectorAll('.wfx-filter');
    var RUN = { success: 'Completed', waiting: 'Processing', error: 'Failed', stopped: 'Stopped' };
    var STEP = { ok: 'Completed', error: 'Failed', wait: 'Processing', skip: 'Not needed', none: 'Not reached', stop: 'Stopped' };
    var MARK = {
        ok: '<circle cx="12" cy="12" r="10"/><path d="M7.5 12.5l3 3 6-6.5"/>',
        error: '<circle cx="12" cy="12" r="10"/><path d="M8.5 8.5l7 7M15.5 8.5l-7 7"/>',
        wait: '<circle cx="12" cy="12" r="10"/><path d="M12 7v5.5l3.5 2"/>',
        stop: '<circle cx="12" cy="12" r="10"/><path d="M9 9h6v6H9z"/>',
        skip: '<circle cx="12" cy="12" r="10"/><path d="M8 12h8"/>',
        none: '<circle cx="12" cy="12" r="10" stroke-dasharray="3 3"/>'
    };
    var EVERY = 15000, runs = [], info = {}, status = '', open = '', shown = false, older = false, timer = null, typing = null, ask = 0;

    function el(tag, cls, text) {
        var n = document.createElement(tag);
        if (cls) n.className = cls;
        if (text !== undefined) n.textContent = text;
        return n;
    }
    function add(parent) {
        for (var i = 1; i < arguments.length; i++) if (arguments[i]) parent.appendChild(arguments[i]);
        return parent;
    }
    function mark(state) {
        var n = el('span', 'wfx-mark is-' + state);
        n.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + MARK[state] + '</svg>';
        return n;
    }
    function say(text) { empty.textContent = text; empty.hidden = !text; }

    function load(opts) {
        opts = opts || {};
        var q = (url.indexOf('?') < 0 ? '?' : '&') + 'status=' + status + '&q=' + encodeURIComponent(search.value.trim())
            + (opts.sync ? '&sync=1' : '') + (opts.before ? '&before=' + encodeURIComponent(opts.before) : '');
        var mine = ++ask, xhr = new XMLHttpRequest();
        xhr.open('GET', url + q);
        xhr.onload = function () {
            if (mine !== ask) return;
            var d = null;
            try { d = JSON.parse(xhr.responseText); } catch (e) {}
            if (!d || !d.ok) return fail();
            info = d;
            runs = opts.before ? runs.concat(d.runs) : d.runs;
            older = !!opts.before || (older && !opts.fresh);
            paint();
        };
        xhr.onerror = function () { if (mine === ask) fail(); };
        xhr.send();
    }
    function fail() { if (!runs.length) say('The executions could not be loaded. Reload the page and try again.'); }

    function paint() {
        var focused = rows.contains(document.activeElement) ? document.activeElement.getAttribute('data-id') : '';
        for (var i = 0; i < filters.length; i++) {
            filters[i].querySelector('i').textContent = info.counts[filters[i].getAttribute('data-status')];
        }
        rows.textContent = '';
        runs.forEach(function (r) {
            rows.appendChild(row(r));
            if (r.id === open) rows.appendChild(detail(r));
        });
        say(runs.length ? '' : (info.counts[''] ? 'No execution matches.'
            : 'No execution yet. The next run of this workflow is listed here with its steps, and is kept for ' + info.keep_days + ' days.'));
        more.hidden = !info.more;
        count.textContent = (runs.length ? 'Showing ' + runs.length + ' of ' + info.total + ', newest first. ' : '') + (info.notice || '');
        if (focused) {
            var back = rows.querySelector('.wfx-open[data-id="' + focused + '"]');
            if (back) back.focus({ preventScroll: true });
        }
    }

    function row(r) {
        var on = r.id === open, tr = el('tr', 'wfx-row is-' + r.status), what = el('td', 'wfx-what'), steps = el('td', 'wfx-steps-cell');
        tr.setAttribute('data-id', r.id);
        // Not a <button>: the shared button style repaints every admin button.
        var name = el('span', 'wfx-open', (on ? '▾ ' : '▸ ') + (r.subject || 'Execution ' + r.id));
        name.setAttribute('role', 'button');
        name.setAttribute('tabindex', '0');
        name.setAttribute('aria-expanded', on ? 'true' : 'false');
        name.setAttribute('data-id', r.id);
        add(what, name, r.about ? el('div', '', r.about) : null, el('div', 'wfx-sub', (r.trigger ? 'Started by: ' + r.trigger : '') + (r.attempts > 1 ? ' · ' + r.attempts + ' attempts' : '')));
        var dots = el('div', 'wfx-dots');
        r.steps.forEach(function (s) {
            var m = mark(s.state);
            m.title = s.title + ': ' + STEP[s.state];
            dots.appendChild(m);
        });
        var names = function (state) { return r.steps.filter(function (s) { return s.state === state; }).map(function (s) { return s.title; }); };
        var bad = names('error'), now = names('wait'), stop = names('stop');
        add(steps, dots, el('div', 'wfx-now', bad.length ? 'Issue at: ' + bad.join(', ')
            : r.status === 'stopped' ? 'Stopped at: ' + stop.join(', ')
            : r.status === 'waiting' ? 'Now at: ' + (now.length ? now.join(', ') : 'the next step') : 'All steps done'));
        return add(tr, add(el('td'), el('span', 'wfx-pill', RUN[r.status])), what, el('td', '', r.start),
            el('td', r.end ? '' : 'wfx-sub', r.end || (r.status === 'waiting' ? 'In progress' : 'Not recorded')), el('td', '', r.duration + (r.status === 'waiting' ? ' so far' : '')), steps);
    }

    function detail(r) {
        var td = el('td'), flow = el('ol', 'wfx-flow');
        td.colSpan = 6;
        r.steps.forEach(function (s, i) {
            var box = el('div', 'wfx-box');
            add(box, add(el('div', 'wfx-title'), mark(s.state), el('span', '', (i + 1) + '. ' + s.title)),
                el('p', 'wfx-label', STEP[s.state] + (s.at ? ' · ' + s.at : '')), s.message ? el('p', 'wfx-note', s.message) : null);
            add(flow, add(el('li', 'wfx-step is-' + s.state), box));
        });
        return add(el('tr', 'wfx-detail'), add(td, flow));
    }

    function toggle(e) {
        var tr = e.target.closest('.wfx-row');
        if (!tr) return;
        var id = tr.getAttribute('data-id');
        open = open === id ? '' : id;
        paint();
    }
    rows.addEventListener('click', toggle);
    rows.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle(e); } });
    for (var i = 0; i < filters.length; i++) {
        filters[i].onclick = function () {
            status = this.getAttribute('data-status');
            for (var k = 0; k < filters.length; k++) {
                filters[k].classList.toggle('is-on', filters[k] === this);
                filters[k].setAttribute('aria-pressed', filters[k] === this ? 'true' : 'false');
            }
            load({ fresh: true });
        };
    }
    search.oninput = function () { clearTimeout(typing); typing = setTimeout(function () { load({ fresh: true }); }, 300); };
    refresh.onclick = function () { load({ sync: true, fresh: true }); };
    more.onclick = function () { load({ before: runs[runs.length - 1].id }); };

    window.wfxShow = function (on) {
        if (on === shown) return;
        shown = on;
        clearInterval(timer);
        if (!on) return;
        load({ sync: true, fresh: true });
        // New runs appear by themselves, except while staff read older ones.
        timer = setInterval(function () { if (!document.hidden && !older) load(); }, EVERY);
    };
})();

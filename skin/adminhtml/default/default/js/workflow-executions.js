/* Agentic Workflows → Execution tab. Data: adminhtml/workflowguides/executions (newest first, each
   run with its steps). window.wfxShow(on) is called by the page's tabs. Text goes in as textContent. */
(function () {
    var root = document.getElementById('wfx');
    if (!root) return;
    var url = root.getAttribute('data-url');
    var list = document.getElementById('wfx-list'), pane = document.getElementById('wfx-run');
    var filter = document.getElementById('wfx-filter'), more = document.getElementById('wfx-more');
    var RUN = { success: 'Completed', waiting: 'Processing', error: 'Failed' };
    var STEP = { ok: 'Done', error: 'Failed', wait: 'Processing', skip: 'Skipped', none: 'Not run' };
    var MARK = {
        ok: '<circle cx="12" cy="12" r="10"/><path d="M7.5 12.5l3 3 6-6.5"/>',
        error: '<circle cx="12" cy="12" r="10"/><path d="M8.5 8.5l7 7M15.5 8.5l-7 7"/>',
        wait: '<circle cx="12" cy="12" r="10"/><path d="M12 7v5.5l3.5 2"/>',
        skip: '<circle cx="12" cy="12" r="10"/><path d="M8 12h8"/>',
        none: '<circle cx="12" cy="12" r="10" stroke-dasharray="3 3"/>'
    };
    var EVERY = 15000, runs = [], hasMore = false, picked = 0, shown = false, timer = null, ask = 0, info = {}, older = false;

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
    function empty(node, text) { node.textContent = ''; add(node, el('div', 'wfx-empty', text)); }

    function load(opts) {
        opts = opts || {};
        var q = (url.indexOf('?') < 0 ? '?' : '&') + 'status=' + encodeURIComponent(filter.value)
            + (opts.sync ? '&sync=1' : '') + (opts.before ? '&before=' + opts.before : '');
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
            hasMore = d.more;
            paint();
        };
        xhr.onerror = function () { if (mine === ask) fail(); };
        xhr.send();
    }
    function fail() {
        if (!runs.length) empty(list, 'The executions could not be loaded. Reload the page and try again.');
    }

    function paint() {
        var top = list.scrollTop, focused = list.contains(document.activeElement);
        list.textContent = '';
        more.hidden = !hasMore;
        if (!runs.length) {
            picked = 0;
            pane.textContent = '';
            empty(list, filter.value ? 'No ' + RUN[filter.value].toLowerCase() + ' execution.' : 'No execution yet.');
            if (!filter.value) empty(pane, 'The next run of this workflow shows here with each of its steps. Executions are kept for ' + info.keep_days + ' days.');
            return;
        }
        var run = runs.filter(function (r) { return r.id === picked; })[0] || runs[0];
        picked = run.id;
        runs.forEach(function (r) {
            var on = r === run, item = el('div', 'wfx-item is-' + r.status + (on ? ' is-on' : ''));
            item.setAttribute('role', 'button');
            item.setAttribute('tabindex', '0');
            item.setAttribute('aria-pressed', on ? 'true' : 'false');
            item.setAttribute('data-id', r.id);
            item.title = r.subject;
            var state = el('div', 'wfx-item-state');
            add(state, el('b', '', RUN[r.status]), document.createTextNode(r.status === 'waiting' ? ' for ' + r.duration : ' in ' + r.duration));
            add(item, el('div', 'wfx-item-when', r.start), state, el('div', 'wfx-item-subject', r.subject));
            list.appendChild(item);
        });
        list.scrollTop = top;
        if (focused) list.querySelector('.is-on').focus({ preventScroll: true });
        detail(run);
    }

    function detail(r) {
        pane.textContent = '';
        var sub = [r.trigger, r.attempts > 1 ? r.attempts + ' attempts' : '', 'Execution ' + r.id].filter(Boolean).join(' · ');
        add(pane, el('p', 'wfx-run-subject', r.subject || 'Execution ' + r.id), el('p', 'wfx-run-sub', sub));
        var facts = el('dl', 'wfx-facts is-' + r.status);
        [['Start Time', r.start], ['End Time', r.end || 'Not ended yet'], ['Duration', r.duration], ['Status', RUN[r.status]]].forEach(function (f) {
            add(facts, el('dt', '', f[0]), el('dd', f[0] === 'Status' ? 'wfx-state' : '', f[1]));
        });
        var steps = el('ol', 'wfx-steps');
        r.steps.forEach(function (s) {
            var box = el('div', 'wfx-box'), mark = el('span', 'wfx-mark');
            mark.innerHTML = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + MARK[s.state] + '</svg>';
            add(box, mark, el('span', 'wfx-title', s.title), el('span', 'wfx-label', STEP[s.state]),
                s.message ? el('span', 'wfx-note', s.message) : null, s.at ? el('span', 'wfx-at', s.at) : null);
            add(steps, add(el('li', 'wfx-step is-' + s.state), box));
        });
        add(pane, facts, steps);
    }

    function pick(e) {
        var item = e.target.closest ? e.target.closest('.wfx-item') : null;
        if (!item) return;
        picked = parseInt(item.getAttribute('data-id'), 10);
        paint();
    }
    list.addEventListener('click', pick);
    list.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(e); } });
    filter.onchange = function () { picked = 0; list.scrollTop = 0; load({ fresh: true }); };
    document.getElementById('wfx-refresh').onclick = function () { load({ sync: true, fresh: true }); };
    more.onclick = function () { load({ before: runs[runs.length - 1].id }); };

    window.wfxShow = function (on) {
        if (on === shown) return;
        shown = on;
        clearInterval(timer);
        if (!on) return;
        if (!runs.length) empty(list, 'Loading…');
        load({ sync: true, fresh: true });
        // New runs appear by themselves, except while staff read older ones.
        timer = setInterval(function () { if (!document.hidden && !older) load(); }, EVERY);
    };
})();

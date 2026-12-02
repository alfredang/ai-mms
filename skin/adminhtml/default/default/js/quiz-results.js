/**
 * Class page -> Quiz Results card and the full-screen Quiz Leaderboard (template lessonquiz/quiz-results.phtml,
 * styles quiz-results.css). A plain-JS port of ai-lms-tms components/trainer/ClassQuizResultsSection.tsx and
 * QuizLeaderboardOverlay.tsx, so both LMSs show the same table and the same board.
 *
 * Data: GET [data-board-url] -> {success, data: {classId, title, quizzes: [{id, title, topic, questionCount}],
 *       learners: [{userId, name, results: {quizId: {bestScore, bestTotal, lastScore, lastTotal, attempts, lastAt}}}]}}
 * Idempotent: a card is wired once (data-mqr-ready), so re-running the script after an instant-nav swap is safe.
 */
(function () {
    'use strict';

    var QUIZ_COLOURS = ['#60a5fa', '#34d399', '#fbbf24', '#f472b6', '#a78bfa', '#22d3ee', '#fb923c', '#a3e635', '#f87171', '#2dd4bf'];
    var MEDAL = {
        1: { ring: '#fbbf24', from: '#fde68a', to: '#d97706', text: '#451a03' },
        2: { ring: '#cbd5e1', from: '#f1f5f9', to: '#94a3b8', text: '#1e293b' },
        3: { ring: '#f59e0b', from: '#fdba74', to: '#b45309', text: '#431407' }
    };
    var PODIUM_HEIGHT = { 1: 100, 2: 74, 3: 56 };
    var ICON = {
        trophy: '<path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/>',
        refresh: '<path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/>',
        max: '<polyline points="15 3 21 3 21 9"/><polyline points="9 21 3 21 3 15"/><line x1="21" x2="14" y1="3" y2="10"/><line x1="3" x2="10" y1="21" y2="14"/>',
        min: '<polyline points="4 14 10 14 10 20"/><polyline points="20 10 14 10 14 4"/><line x1="14" x2="21" y1="10" y2="3"/><line x1="3" x2="10" y1="21" y2="14"/>',
        x: '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>'
    };

    function svg(name, size, style, label) {
        var s = '<svg xmlns="http://www.w3.org/2000/svg" width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"'
            + (style ? ' style="' + style + '"' : '') + (label ? ' role="img" aria-label="' + esc(label) + '"' : ' aria-hidden="true"') + '>' + ICON[name] + '</svg>';
        return s;
    }
    function esc(s) {
        return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function has(o, k) { return o && Object.prototype.hasOwnProperty.call(o, k); }
    function pct(score, max) { return max > 0 ? Math.round((score / max) * 100) : 0; }
    function fmtTime(iso) {
        var d = new Date(iso);
        return isNaN(d) ? '' : d.toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
    }
    function tone(score, total) {
        return total > 0 && score === total ? 'mqr-ok' : total > 0 && score * 2 >= total ? 'mqr-mid' : 'mqr-low';
    }
    function initials(name) {
        var w = String(name).replace(/\b(s\/o|d\/o|bin|binte|bte)\b/gi, ' ').split(/\s+/).filter(Boolean).slice(0, 2);
        return w.map(function (x) { return x.charAt(0).toUpperCase(); }).join('') || '?';
    }

    /** "T1" from "Topic 1 quiz: ..." (else the topic's title), "Q<n>" when no topic number is found or two quizzes share one. */
    function quizShortLabels(quizzes) {
        var labels = quizzes.map(function (q, i) {
            var m = /\btopic\s*(\d+)/i.exec(q.title) || /\b(?:topic|learning unit|lu)\s*(\d+)/i.exec(q.topic);
            return m ? 'T' + m[1] : 'Q' + (i + 1);
        });
        var uniq = {};
        labels.forEach(function (l) { uniq[l] = 1; });
        return Object.keys(uniq).length === labels.length ? labels : quizzes.map(function (_, i) { return 'Q' + (i + 1); });
    }

    /** Highest total of best scores first, then more quizzes taken, then fewer attempts, then name. No quiz taken = unranked, last. */
    function rankLearners(learners, quizIds) {
        var rows = learners.map(function (l) {
            var cells = quizIds.filter(function (id) { return has(l.results, id); }).map(function (id) { return l.results[id]; });
            return {
                learner: l,
                score: cells.reduce(function (n, c) { return n + c.bestScore; }, 0),
                taken: cells.length,
                attempts: cells.reduce(function (n, c) { return n + c.attempts; }, 0)
            };
        });
        rows.sort(function (a, b) {
            return b.score - a.score || b.taken - a.taken || a.attempts - b.attempts || a.learner.name.localeCompare(b.learner.name);
        });
        var rank = 0;
        return rows.map(function (r, i) {
            if (r.taken === 0) { r.rank = null; return r; }
            var prev = rows[i - 1];
            if (!prev || prev.score !== r.score || prev.taken !== r.taken) rank = i + 1;
            r.rank = rank;
            return r;
        });
    }

    function getJson(url) {
        return fetch(url, { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.json().then(function (j) { if (!r.ok || !j.success) throw new Error(j.error || 'Could not load the quiz results'); return j.data; }); });
    }

    /* ------------------------------------------------------------------ card */

    function wire(sec) {
        if (sec.getAttribute('data-mqr-ready')) return;
        sec.setAttribute('data-mqr-ready', '1');
        var st = { data: null, loading: false, board: null };
        var body = sec.querySelector('[data-mqr-body]');
        var btnBoard = sec.querySelector('[data-mqr-board]');
        var btnRefresh = sec.querySelector('[data-mqr-refresh]');

        function load() {
            if (st.loading) return Promise.resolve();
            st.loading = true;
            btnRefresh.textContent = 'Refreshing…';
            btnRefresh.disabled = true;
            if (st.board) st.board.setRefreshing(true);
            return getJson(sec.getAttribute('data-board-url')).then(function (d) {
                st.data = d;
                render();
                if (st.board) st.board.update(model());
            }).catch(function (e) {
                if (!st.data) {
                    body.innerHTML = '<div class="mqr-error-row"><p class="mqr-error">' + esc(e.message) + '</p><button type="button" class="mqr-refresh" data-mqr-retry>Try again</button></div>';
                }
            }).then(function () {
                st.loading = false;
                btnRefresh.textContent = 'Refresh';
                btnRefresh.disabled = false;
                if (st.board) st.board.setRefreshing(false);
            });
        }

        function model() {
            var d = st.data;
            var labels = quizShortLabels(d.quizzes);
            var ranked = rankLearners(d.learners, d.quizzes.map(function (q) { return q.id; }));
            return {
                classTitle: d.title,
                quizzes: d.quizzes.map(function (q, i) { return { id: q.id, label: labels[i], title: q.title, questionCount: q.questionCount }; }),
                rows: ranked.map(function (r) {
                    var best = {};
                    Object.keys(r.learner.results || {}).forEach(function (id) {
                        var c = r.learner.results[id];
                        best[id] = { score: c.bestScore, total: c.bestTotal, attempts: c.attempts };
                    });
                    return { userId: r.learner.userId, name: r.learner.name, rank: r.rank, score: r.score, taken: r.taken, attempts: r.attempts, best: best };
                }),
                maxTotal: d.quizzes.reduce(function (n, q) { return n + q.questionCount; }, 0),
                learnerCount: d.learners.length
            };
        }

        function render() {
            var d = st.data;
            btnRefresh.hidden = false;
            btnBoard.hidden = !(d.quizzes.length > 0 && d.learners.length > 0);
            if (!d.quizzes.length) {
                body.innerHTML = '<p class="mqr-muted mqr-italic">This course has no quizzes. Add one to a sub topic in the course editor.</p>';
                return;
            }
            if (!d.learners.length) {
                body.innerHTML = '<p class="mqr-muted mqr-italic">No learners in this class yet.</p>';
                return;
            }
            var labels = quizShortLabels(d.quizzes);
            var ranked = rankLearners(d.learners, d.quizzes.map(function (q) { return q.id; }));
            var maxTotal = d.quizzes.reduce(function (n, q) { return n + q.questionCount; }, 0);
            var taken = d.learners.filter(function (l) { return Object.keys(l.results || {}).length > 0; }).length;
            var h = '<p class="mqr-note">' + taken + ' of ' + d.learners.length + ' learner' + (d.learners.length === 1 ? ' has' : 's have')
                + ' taken a quiz. Ranked by the total of best scores, shown as a percentage of all quiz points; hover a score for the last score and attempts.</p>';
            h += '<div class="mqr-table-wrap"><table class="mqr-table"><thead><tr><th class="mqr-c">#</th><th class="mqr-l">Learner</th>';
            d.quizzes.forEach(function (q, i) {
                h += '<th class="mqr-c" title="' + esc(q.title + ' · ' + q.questionCount + ' questions') + '">' + esc(labels[i]) + '</th>';
            });
            h += '<th class="mqr-c">Total</th></tr></thead><tbody>';
            ranked.forEach(function (r) {
                var l = r.learner;
                h += '<tr><td class="mqr-c mqr-rank">' + (r.rank || '–') + '</td><td class="mqr-l mqr-name">' + esc(l.name) + '</td>';
                d.quizzes.forEach(function (q) {
                    var c = has(l.results, q.id) ? l.results[q.id] : null;
                    var tip = c ? q.title + ': last ' + c.lastScore + '/' + c.lastTotal + ' · ' + c.attempts + ' attempt' + (c.attempts === 1 ? '' : 's') + ' · ' + fmtTime(c.lastAt)
                        : q.title + ': not attempted';
                    h += '<td class="mqr-c" title="' + esc(tip) + '">' + (c ? '<span class="mqr-score ' + tone(c.bestScore, c.bestTotal) + '">' + c.bestScore + '/' + c.bestTotal + '</span>' : '<span class="mqr-dash">–</span>') + '</td>';
                });
                h += '<td class="mqr-c mqr-total">' + (r.rank ? '<span title="' + r.score + '/' + maxTotal + ' points">' + pct(r.score, maxTotal) + '%</span>' : '<span class="mqr-dash">–</span>') + '</td></tr>';
            });
            h += '</tbody></table></div>';
            body.innerHTML = h;
        }

        sec.addEventListener('click', function (e) {
            if (e.target.closest('[data-mqr-refresh]') || e.target.closest('[data-mqr-retry]')) {
                e.preventDefault();
                e.stopPropagation();
                load();
            } else if (e.target.closest('[data-mqr-board]')) {
                e.preventDefault();
                e.stopPropagation();
                if (st.data && !st.board) {
                    st.board = openBoard(model(), load, function () { st.board = null; });
                }
            }
        });
        load();
    }

    /* ------------------------------------------------------------ leaderboard */

    function openBoard(m, onRefresh, onClose) {
        var root = document.createElement('div');
        root.id = 'mqlb';
        root.className = 'mqlb';
        root.setAttribute('role', 'dialog');
        root.setAttribute('aria-modal', 'true');
        root.setAttribute('aria-label', 'Quiz leaderboard full screen');
        document.body.appendChild(root);
        var prevOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        var grown = false, refreshing = false, current = m;

        function stageButton(act, label, icon) {
            return '<button type="button" class="mqlb-sbtn" data-mqlb="' + act + '" aria-label="' + esc(label) + '" title="' + esc(label) + '">' + icon + '</button>';
        }
        function isFs() { return !!document.fullscreenElement; }

        function draw() {
            var mm = current;
            var ranked = mm.rows.filter(function (r) { return r.rank !== null; });
            var notYet = mm.rows.filter(function (r) { return r.rank === null; });
            var podium = ranked.slice(0, 3);
            var slots = [podium[1], podium[0], podium[2]];
            var h = '<header class="mqlb-head">'
                + '<div class="mqlb-logo">' + svg('trophy', 32, 'color:#78350f') + '</div>'
                + '<div class="mqlb-titles"><h2 class="mqlb-h">Quiz Leaderboard</h2>'
                + '<p class="mqlb-sub">' + esc(mm.classTitle) + ' · ' + ranked.length + ' of ' + mm.learnerCount + ' learner' + (mm.learnerCount === 1 ? '' : 's') + ' on the board · '
                + mm.quizzes.length + ' quiz' + (mm.quizzes.length === 1 ? '' : 'zes') + ' · score = all best scores as a % of ' + mm.maxTotal + ' points</p></div>'
                + '<div class="mqlb-actions">'
                + stageButton('refresh', refreshing ? 'Refreshing' : 'Refresh', svg('refresh', 20, null).replace('<svg ', '<svg class="' + (refreshing ? 'mqlb-spin' : '') + '" '))
                + stageButton('fs', isFs() ? 'Exit full screen' : 'Full screen', svg(isFs() ? 'min' : 'max', 20))
                + stageButton('close', 'Close leaderboard', svg('x', 24))
                + '</div></header>';

            if (!ranked.length) {
                h += '<div class="mqlb-empty">' + svg('trophy', 80, 'color:rgba(253,230,138,0.6)')
                    + '<p class="mqlb-empty-h">No scores yet</p><p class="mqlb-dim">The board fills in as learners finish a quiz. It refreshes by itself.</p></div>';
            } else {
                h += '<main class="mqlb-main"><section class="mqlb-podium" aria-label="Top three"><div class="mqlb-podium-grid">';
                slots.forEach(function (r, slot) {
                    var place = slot === 1 ? 1 : slot === 0 ? 2 : 3;
                    if (!r) { h += '<div></div>'; return; }
                    var md = MEDAL[r.rank] || MEDAL[place];
                    var win = r.rank === 1;
                    h += '<div class="mqlb-col">';
                    if (win) {
                        h += '<div class="mqlb-cup mqlb-float"><div class="mqlb-glow"></div>' + svg('trophy', 80, 'position:relative;color:#fbbf24;filter:drop-shadow(0 6px 18px rgba(251,191,36,0.6))', 'Winner') + '</div>';
                    }
                    h += '<div class="mqlb-avatar' + (win ? ' mqlb-avatar-win' : '') + '" style="background:linear-gradient(135deg,' + md.from + ',' + md.to + ');color:' + md.text
                        + ';box-shadow:0 0 0 4px ' + md.ring + ',0 12px 30px -10px ' + md.ring + '">' + esc(initials(r.name)) + '</div>'
                        + '<p class="mqlb-pname' + (win ? ' mqlb-pname-win' : '') + '" title="' + esc(r.name) + '">' + esc(r.name) + '</p>'
                        + '<p class="mqlb-ppct"><span class="' + (win ? 'mqlb-ppct-win' : '') + '">' + pct(r.score, mm.maxTotal) + '%</span></p>'
                        + '<p class="mqlb-ppts">' + r.score + '/' + mm.maxTotal + ' points</p>'
                        + '<div class="mqlb-block" data-h="' + (PODIUM_HEIGHT[place] * 2.2) + '" style="height:' + (grown ? PODIUM_HEIGHT[place] * 2.2 : 0) + 'px;transition-delay:' + (place === 1 ? 300 : place === 2 ? 150 : 0)
                        + 'ms;background:linear-gradient(180deg,' + md.from + ',' + md.to + ');box-shadow:inset 0 2px 0 rgba(255,255,255,0.5),0 20px 40px -20px ' + md.ring + '">'
                        + '<span style="color:' + md.text + '">' + r.rank + '</span></div></div>';
                });
                h += '</div></section><section class="mqlb-bars" aria-label="All scores"><div class="mqlb-legend">';
                mm.quizzes.forEach(function (q, i) {
                    h += '<span class="mqlb-leg" title="' + esc(q.title + ' · ' + q.questionCount + ' questions') + '"><span class="mqlb-sw" style="background:' + QUIZ_COLOURS[i % QUIZ_COLOURS.length] + '"></span>'
                        + '<span class="mqlb-leg-l">' + esc(q.label) + '</span><span class="mqlb-leg-t">' + esc(q.title.replace(/^topic\s*\d+\s*quiz\s*:\s*/i, '')) + '</span></span>';
                });
                h += '</div><ol class="mqlb-list">';
                ranked.forEach(function (r, i) {
                    var md = MEDAL[r.rank];
                    h += '<li class="mqlb-row"><span class="mqlb-rank" style="' + (md ? 'background:linear-gradient(135deg,' + md.from + ',' + md.to + ');color:' + md.text
                        : 'background:rgba(255,255,255,0.1);color:rgba(255,255,255,0.85)') + '">' + r.rank + '</span>'
                        + '<span class="mqlb-rname"><span class="mqlb-trunc" title="' + esc(r.name) + '">' + esc(r.name) + '</span>' + (r.rank === 1 ? svg('trophy', 16, 'flex:0 0 auto;color:#fbbf24', 'Winner') : '') + '</span>'
                        + '<div class="mqlb-bar">';
                    mm.quizzes.forEach(function (q, qi) {
                        var c = r.best[q.id];
                        if (!c || c.score <= 0 || mm.maxTotal <= 0) return;
                        var col = QUIZ_COLOURS[qi % QUIZ_COLOURS.length];
                        var w = (c.score / mm.maxTotal) * 100;
                        h += '<div class="mqlb-seg" data-w="' + w + '" style="width:' + (grown ? w : 0) + '%;transition-delay:' + (200 + i * 70) + 'ms;background:linear-gradient(180deg,' + col + ',' + col + 'cc)" title="'
                            + esc(q.label + ' ' + q.title + ': best ' + c.score + '/' + c.total + ' · ' + c.attempts + ' attempt' + (c.attempts === 1 ? '' : 's')) + '"></div>';
                    });
                    h += '</div><span class="mqlb-rpct"><span class="mqlb-rpct-n">' + pct(r.score, mm.maxTotal) + '%</span><span class="mqlb-rpct-s">' + r.score + '/' + mm.maxTotal + '</span></span></li>';
                });
                h += '</ol>';
                if (notYet.length) {
                    h += '<p class="mqlb-notyet"><span>Not on the board yet:</span> ' + esc(notYet.map(function (r) { return r.name; }).join(', ')) + '</p>';
                }
                h += '</section></main>';
            }
            root.innerHTML = h;
        }

        function grow() {
            grown = true;
            var b = root.querySelectorAll('.mqlb-block');
            for (var i = 0; i < b.length; i++) b[i].style.height = b[i].getAttribute('data-h') + 'px';
            var s = root.querySelectorAll('.mqlb-seg');
            for (i = 0; i < s.length; i++) s[i].style.width = s[i].getAttribute('data-w') + '%';
        }

        function close() {
            clearInterval(timer);
            document.removeEventListener('keydown', onKey);
            document.removeEventListener('fullscreenchange', draw);
            document.body.style.overflow = prevOverflow;
            if (document.fullscreenElement && document.exitFullscreen) document.exitFullscreen().catch(function () {});
            if (root.parentNode) root.parentNode.removeChild(root);
            onClose();
        }
        function onKey(e) { if (e.key === 'Escape' && !document.fullscreenElement) close(); }

        root.addEventListener('click', function (e) {
            var b = e.target.closest('[data-mqlb]');
            if (!b) return;
            var act = b.getAttribute('data-mqlb');
            if (act === 'close') close();
            else if (act === 'refresh') onRefresh();
            else if (act === 'fs') {
                if (document.fullscreenElement) document.exitFullscreen().catch(function () {});
                else if (document.documentElement.requestFullscreen) document.documentElement.requestFullscreen().catch(function () {});
            }
        });
        document.addEventListener('keydown', onKey);
        document.addEventListener('fullscreenchange', draw);
        // Live while open: scores arrive as learners finish.
        var timer = setInterval(onRefresh, 15000);

        draw();
        requestAnimationFrame(function () { requestAnimationFrame(grow); });

        return {
            update: function (nm) { current = nm; draw(); },
            setRefreshing: function (v) { refreshing = v; var b = root.querySelector('[data-mqlb="refresh"] svg'); if (b) b.setAttribute('class', v ? 'mqlb-spin' : ''); }
        };
    }

    function run() {
        var secs = document.querySelectorAll('[data-mqr]');
        for (var i = 0; i < secs.length; i++) wire(secs[i]);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run);
    else run();
    document.addEventListener('instant-nav:after-swap', run);
})();

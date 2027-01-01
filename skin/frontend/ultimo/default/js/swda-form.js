/*
 * MMD_SwdaForm: SWDA Company Form and SWDA Personal Form (user request 2026-12-21).
 * The form posts by fetch and the server answers JSON: { success } or { fieldErrors: { key: message },
 * error, captcha }. Field keys are the input names in dotted form (learners.0.nric), shown in the
 * element with the same data-err. Learner blocks are numbered again after every add or remove.
 * Turnstile: the token is used once, so it is reset after any answer that says captcha.
 */
(function () {
    'use strict';

    function $(sel, root) { return (root || document).querySelector(sel); }
    function $all(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
    function size(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }

    window.SwdaForm = function (cfg) {
        var form = document.getElementById(cfg.formId);
        if (!form) { return; }
        var alertBox = $('.sw-alert', form);
        var btn = $('.sw-submit', form);
        var files = [];
        var pending = false;

        // ---- learners (company form) ----
        var list = $('#sw-learners', form);
        var tpl = document.getElementById('sw-learner-tpl');
        function renumber() {
            var blocks = $all('.sw-learner', list);
            blocks.forEach(function (b, i) {
                $('.sw-learner-num', b).textContent = String(i + 1);
                $all('[data-f]', b).forEach(function (el) {
                    var f = el.getAttribute('data-f');
                    el.name = 'learners[' + i + '][' + f + ']';
                    el.id = 'l' + i + '-' + f;
                });
                $all('[data-lf]', b).forEach(function (el) { el.htmlFor = 'l' + i + '-' + el.getAttribute('data-lf'); });
                $all('[data-ef]', b).forEach(function (el) { el.setAttribute('data-err', 'learners.' + i + '.' + el.getAttribute('data-ef')); });
                var rm = $('.sw-remove', b);
                if (rm) { rm.style.display = blocks.length > 1 ? '' : 'none'; }
            });
            var count = $('#sw-learner-count', form);
            if (count) { count.textContent = String(blocks.length); }
            var add = $('#sw-add-learner', form);
            if (add) { add.disabled = blocks.length >= cfg.maxLearners; }
            if (btn && cfg.kind === 'company') {
                btn.textContent = 'Submit ' + blocks.length + ' learner' + (blocks.length === 1 ? '' : 's');
            }
        }
        function addLearner() {
            var holder = document.createElement('div');
            holder.innerHTML = tpl.innerHTML.trim();
            list.appendChild(holder.firstChild);
            renumber();
        }
        if (list && tpl) {
            addLearner();
            $('#sw-add-learner', form).addEventListener('click', function () {
                addLearner();
                var last = $all('.sw-learner', list).pop();
                var first = last && $('input', last);
                if (first) { first.focus(); }
            });
            list.addEventListener('click', function (e) {
                var rm = e.target.closest('.sw-remove');
                if (!rm) { return; }
                rm.closest('.sw-learner').remove();
                clearErrors();
                renumber();
            });
        }

        // ---- documents (company form) ----
        var docInput = $('#sw-docs', form);
        var docList = $('#sw-doc-list', form);
        function drawFiles() {
            docList.innerHTML = '';
            files.forEach(function (f, i) {
                var li = document.createElement('li');
                var span = document.createElement('span');
                span.textContent = f.name + ' · ' + size(f.size);
                var rm = document.createElement('button');
                rm.type = 'button'; rm.className = 'sw-link'; rm.textContent = 'Remove';
                rm.addEventListener('click', function () { files.splice(i, 1); drawFiles(); });
                li.appendChild(span); li.appendChild(rm); docList.appendChild(li);
            });
            var c = $('#sw-doc-count', form);
            if (c) { c.textContent = files.length + ' file' + (files.length === 1 ? '' : 's') + ' chosen'; }
        }
        // Ticked when the company's network blocks uploads: the form goes without files, the documents follow in the company's Google Drive folder or by email.
        var byEmail = $('#sw-documentsByEmail', form);
        function emailsDocs() { return !!(byEmail && byEmail.checked); }
        if (byEmail) {
            var drawByEmail = function () {
                [$('.sw-file', form), docList, $('#sw-doc-count', form)].forEach(function (el) { el.style.display = emailsDocs() ? 'none' : ''; });
            };
            byEmail.addEventListener('change', drawByEmail); drawByEmail();
        }
        if (docInput) {
            docInput.addEventListener('change', function () {
                var err = $('[data-err="documents"]', form);
                err.textContent = '';
                Array.prototype.slice.call(docInput.files || []).forEach(function (f) {
                    if (cfg.fileTypes.indexOf(f.name.split('.').pop().toLowerCase()) < 0) { err.textContent = f.name + ': upload a PDF, Word (.docx), Excel (.xlsx) or image file.'; return; }
                    if (f.size > cfg.maxFileBytes) { err.textContent = f.name + ' is larger than ' + size(cfg.maxFileBytes) + '.'; return; }
                    if (files.length >= cfg.maxFiles) { err.textContent = 'Upload at most ' + cfg.maxFiles + ' files: put several pages in one PDF.'; return; }
                    if (files.reduce(function (sum, x) { return sum + x.size; }, f.size) > cfg.maxTotalBytes) { err.textContent = f.name + ' was not added: the documents come to more than ' + size(cfg.maxTotalBytes) + ' in all.'; return; }
                    files.push(f);
                });
                docInput.value = '';
                drawFiles();
            });
        }

        // ---- sponsorship (personal form) ----
        function sponsorship() {
            var on = $('input[name="sponsorshipType"]:checked', form);
            if (!on) { return; }
            $all('input[name="sponsorshipType"]', form).forEach(function (r) { r.closest('label').classList.toggle('on', r.checked); });
            var employer = on.value === 'Employer';
            var emp = $('#sw-employer', form), sfc = $('#sw-sfc', form);
            if (emp) { emp.style.display = employer ? '' : 'none'; }
            if (sfc) { sfc.style.display = employer ? 'none' : ''; }
        }
        $all('input[name="sponsorshipType"]', form).forEach(function (r) { r.addEventListener('change', sponsorship); });
        sponsorship();
        var sfcBox = $('#sw-usesSfc', form);
        if (sfcBox) {
            var sfcText = function () { $('#sw-usesSfc-text', form).textContent = sfcBox.checked ? 'Yes' : 'No'; };
            sfcBox.addEventListener('change', sfcText); sfcText();
        }

        // ---- errors ----
        function clearErrors() {
            alertBox.textContent = '';
            $all('[data-err]', form).forEach(function (el) { el.textContent = ''; });
            $all('.sw-bad', form).forEach(function (el) { el.classList.remove('sw-bad'); });
        }
        function showErrors(map, message) {
            var first = null;
            Object.keys(map || {}).forEach(function (key) {
                var el = $('[data-err="' + key + '"]', form);
                if (!el) { return; }
                el.textContent = map[key];
                var field = el.closest('.sw-field');
                if (field) { field.classList.add('sw-bad'); }
                if (!first) { first = field || el; }
            });
            alertBox.textContent = message || '';
            var target = first || alertBox;
            if (target && target.scrollIntoView) { target.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
        }
        form.addEventListener('input', function (e) {
            var field = e.target.closest('.sw-field');
            if (field && field.classList.contains('sw-bad')) {
                field.classList.remove('sw-bad');
                var err = $('[data-err]', field);
                if (err) { err.textContent = ''; }
            }
        });

        // ---- submit ----
        function token() { var t = $('[name="cf-turnstile-response"]', form); return t ? t.value : ''; }
        function resetCaptcha() {
            $all('[name="cf-turnstile-response"]', form).forEach(function (t) { t.value = ''; });
            if (cfg.turnstile && window.turnstile) { try { window.turnstile.reset(); } catch (e) { /* ignore */ } }
        }
        // The Thank-you panel: reference, and for SkillsFuture Credit the proforma invoice and Claim ID step.
        function afterSubmit(done, j) {
            var show = function (sel, on) { var el = $(sel, done); if (el) { el.style.display = on ? '' : 'none'; } return el; };
            var text = function (sel, v) { var el = $(sel, done); if (el) { el.textContent = v; } };
            var ref = show('.sw-done-ref', !!j.reference);
            if (ref && j.reference) { $('strong', ref).textContent = j.reference; }
            show('.sw-done-enrolled', !!j.alreadyEnrolled);
            show('.sw-done-plain', !j.alreadyEnrolled && !j.sfc);
            // Company: its own Google Drive folder (anyone with the link can edit). No url: the link went by email only.
            var f = j.uploadFolder;
            show('.sw-done-infolder', !!(f && f.url));
            show('.sw-done-foldermailed', !!(f && !f.url && f.emailed));
            if (show('#sw-folder', !!(f && f.url)) && f && f.url) {
                var a = $('.sw-folder-link', done);
                a.href = f.url; a.textContent = f.name || f.url;
                show('.sw-folder-mailed', !!f.emailed); show('.sw-folder-keep', !f.emailed);
            }
            var claim = $('#sw-claim', done);
            if (!claim || !j.sfc || j.alreadyEnrolled) { return; }
            var p = j.sfc.proforma;
            show('.sw-claim-pf', !!p); show('.sw-claim-nopf', !p);
            if (p) {
                text('.sw-pf-number', p.number); text('.sw-pf-fee', p.fee); text('.sw-pf-grant', p.grant);
                text('.sw-pf-grant-label', p.grantLabel ? '(' + p.grantLabel + ')' : '');
                text('.sw-pf-gst', p.gst); text('.sw-pf-net', p.netFee);
                $('.sw-pf-link', done).href = p.url;
            }
            var msf = $('.sw-msf-link', done);
            if (msf) { if (j.sfc.mySkillsFutureUrl) { msf.href = j.sfc.mySkillsFutureUrl; } else { msf.style.display = 'none'; } }
            claim.style.display = '';
            var input = $('#sw-claimId', done), cbtn = $('#sw-claim-btn', done), err = $('#sw-claim-err', done), ok = $('#sw-claim-ok', done);
            cbtn.addEventListener('click', function () {
                err.textContent = '';
                var id = input.value.replace(/\s+/g, '').toUpperCase();
                if (!/^[A-Z0-9-]{6,20}$/.test(id)) { err.textContent = 'Enter the Claim ID shown on MySkillsFuture after you submitted the claim.'; return; }
                var body = new FormData(); body.append('claimId', id);
                cbtn.disabled = true;
                var label = cbtn.textContent; cbtn.textContent = 'Checking…';
                fetch(cfg.claimUrl, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(function (r) { return r.json(); })
                    .then(function (c) {
                        if (c.success) {
                            claim.style.display = 'none';
                            ok.textContent = c.verified
                                ? 'Thank you. Your Claim ID ' + id + ' is confirmed' + (c.amount ? ' ($' + c.amount + ')' : '') + '. We will email you the invoice for the net fee.'
                                : 'Thank you. We have recorded your Claim ID ' + id + '. Our Finance team will confirm it with SSG and email you the invoice for the net fee.';
                            ok.style.display = '';
                            return;
                        }
                        err.textContent = c.error || 'Could not check the Claim ID.';
                        if (c.closed) { input.disabled = true; cbtn.style.display = 'none'; }
                    })
                    .catch(function () { err.textContent = 'Could not check the Claim ID. Please check your connection and try again.'; })
                    .then(function () { cbtn.disabled = false; cbtn.textContent = label; });
            });
        }
        function send() {
            var body = new FormData(form);
            var sent = emailsDocs() ? [] : files;
            sent.forEach(function (f) { body.append('documents[]', f, f.name); });
            btn.disabled = true;
            var label = btn.textContent;
            btn.textContent = 'Submitting…';
            fetch(cfg.postUrl, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (j.success) {
                        var done = document.getElementById(cfg.doneId);
                        var n = $('.sw-done-learners', done), d = $('.sw-done-docs', done);
                        if (n) { n.textContent = j.learners + ' learner' + (j.learners === 1 ? '' : 's'); }
                        if (d) { d.textContent = j.documents + ' document' + (j.documents === 1 ? '' : 's'); }
                        var up = $('.sw-done-uploaded', done), mail = $('.sw-done-byemail', done);
                        if (up) { up.style.display = j.documentsByEmail ? 'none' : ''; }
                        if (mail) { mail.style.display = j.documentsByEmail ? '' : 'none'; }
                        afterSubmit(done, j);
                        form.style.display = 'none';
                        done.style.display = '';
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                        return;
                    }
                    if (j.captcha) { resetCaptcha(); }
                    showErrors(j.fieldErrors, j.error || 'Could not submit the form.');
                })
                .catch(function () {
                    resetCaptcha();
                    showErrors({}, 'Could not submit the form. Please check your connection and try again.' + (sent.length
                        ? ' If your company network blocks file uploads, tick "We will send the supporting documents after this form" in section 3 and submit again.' : ''));
                })
                .then(function () { btn.disabled = false; btn.textContent = label; });
        }
        window.swdaTurnstileOk = function (t) {
            var input = $('[name="cf-turnstile-response"]', form);
            if (input) { input.value = t; }
            if (pending) { pending = false; send(); }
        };
        window.swdaTurnstileError = function () {
            pending = false;
            showErrors({}, 'The spam check could not run. Please refresh the page and try again.');
        };
        window.swdaTurnstileExpired = function () { var i = $('[name="cf-turnstile-response"]', form); if (i) { i.value = ''; } };

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            clearErrors();
            if (!cfg.turnstile || !window.turnstile || token()) { send(); return; }
            pending = true;
            try { window.turnstile.execute(); } catch (err) { pending = false; send(); }
        });
    };
})();

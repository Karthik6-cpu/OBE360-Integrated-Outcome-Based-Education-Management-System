/* OBE360 Core Client Utilities (Zero external dependencies) */
(function () {
    'use strict';

    function getCsrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    async function fetchJson(url, options) {
        var opts = Object.assign({ credentials: 'same-origin', headers: {} }, options || {});
        opts.headers = Object.assign({
            'Accept': 'application/json',
            'X-CSRF-Token': getCsrfToken()
        }, opts.headers);
        var response = await fetch(url, opts);
        var data = await response.json().catch(function () { return { ok: false, error: 'Invalid server response' }; });
        if (!response.ok) {
            throw new Error(data.error || ('Request failed with status ' + response.status));
        }
        return data;
    }

    async function postJson(url, payload) {
        return fetchJson(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload || {})
        });
    }

    function toast(message, type) {
        var stack = document.getElementById('obeToastStack');
        if (!stack) {
            stack = document.createElement('div');
            stack.id = 'obeToastStack';
            stack.className = 'obe-toast-stack';
            document.body.appendChild(stack);
        }
        var el = document.createElement('div');
        el.className = 'obe-toast obe-toast--' + (type || 'info');
        var span = document.createElement('span');
        span.textContent = message;
        var closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'obe-btn obe-btn--ghost obe-btn--sm';
        closeBtn.style.color = '#fff';
        closeBtn.textContent = '×';
        closeBtn.setAttribute('aria-label', 'Dismiss notification');
        closeBtn.addEventListener('click', function () { el.remove(); });
        el.appendChild(span);
        el.appendChild(closeBtn);
        stack.appendChild(el);
        setTimeout(function () { if (el.parentNode) el.remove(); }, 4200);
    }

    function confirmDialog(title, message, onConfirm, confirmLabel) {
        var backdrop = document.getElementById('obeConfirmModal');
        if (!backdrop) {
            if (window.confirm(message)) onConfirm();
            return;
        }
        var titleEl = backdrop.querySelector('[data-confirm-title]');
        var msgEl = backdrop.querySelector('[data-confirm-message]');
        var okBtn = backdrop.querySelector('[data-confirm-ok]');
        var cancelBtns = backdrop.querySelectorAll('[data-confirm-cancel]');

        if (titleEl) titleEl.textContent = title || 'Confirm Action';
        if (msgEl) msgEl.textContent = message || 'Are you sure?';
        if (okBtn) okBtn.textContent = confirmLabel || 'Confirm';

        function close() {
            backdrop.classList.remove('is-open');
            okBtn.onclick = null;
        }

        cancelBtns.forEach(function (btn) { btn.onclick = close; });
        backdrop.onclick = function (e) { if (e.target === backdrop) close(); };
        okBtn.onclick = function () {
            close();
            if (typeof onConfirm === 'function') onConfirm();
        };
        backdrop.classList.add('is-open');
    }

    function initTabs() {
        document.querySelectorAll('[data-tabs]').forEach(function (container) {
            var buttons = container.querySelectorAll('[data-tab-target]');
            var panels = container.querySelectorAll('[data-tab-panel]');
            buttons.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var target = btn.getAttribute('data-tab-target');
                    buttons.forEach(function (b) { b.classList.remove('is-active'); });
                    panels.forEach(function (p) {
                        p.classList.toggle('is-active', p.getAttribute('data-tab-panel') === target);
                    });
                    btn.classList.add('is-active');
                });
            });
        });
    }

    function initTableFilters() {
        document.querySelectorAll('[data-table-search]').forEach(function (input) {
            var tableId = input.getAttribute('data-table-search');
            var table = document.getElementById(tableId);
            if (!table) return;
            input.addEventListener('input', function () {
                var q = input.value.trim().toLowerCase();
                table.querySelectorAll('tbody tr').forEach(function (tr) {
                    var text = tr.textContent.toLowerCase();
                    tr.style.display = text.indexOf(q) !== -1 ? '' : 'none';
                });
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var targetId = btn.getAttribute('data-toggle-password');
                var input = document.getElementById(targetId);
                if (!input) return;
                var showing = input.type === 'text';
                input.type = showing ? 'password' : 'text';
                btn.textContent = showing ? 'Show' : 'Hide';
            });
        });

        document.querySelectorAll('form[data-prevent-double-submit]').forEach(function (form) {
            form.addEventListener('submit', function () {
                var submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.dataset.origText = submitBtn.textContent;
                    submitBtn.textContent = 'Processing...';
                }
            });
        });

        document.querySelectorAll('[data-confirm-submit]').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                if (form.dataset.confirmed === '1') return;
                e.preventDefault();
                confirmDialog(
                    form.getAttribute('data-confirm-title') || 'Confirm Sign Out',
                    form.getAttribute('data-confirm-submit'),
                    function () {
                        form.dataset.confirmed = '1';
                        form.submit();
                    },
                    form.getAttribute('data-confirm-btn') || 'Confirm'
                );
            });
        });

        initTabs();
        initTableFilters();
    });

    window.OBE360 = {
        getCsrfToken: getCsrfToken,
        fetchJson: fetchJson,
        postJson: postJson,
        toast: toast,
        confirm: confirmDialog
    };
})();

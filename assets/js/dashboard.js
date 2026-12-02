/* OBE360 Shell Interactions (Sidebar, Dropdowns, Notifications) */
(function () {
    'use strict';

    var STORAGE_KEY = 'obe360_sidebar_collapsed';

    function closeAllDropdowns() {
        document.querySelectorAll('.obe-dropdown-menu.is-open').forEach(function (menu) {
            menu.classList.remove('is-open');
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var sidebarToggle = document.getElementById('sidebarToggleBtn');
        var mobileBackdrop = document.getElementById('mobileBackdrop');

        if (localStorage.getItem(STORAGE_KEY) === '1' && window.innerWidth > 900) {
            document.body.classList.add('sidebar-collapsed');
        }

        if (sidebarToggle) {
            sidebarToggle.addEventListener('click', function () {
                if (window.innerWidth <= 900) {
                    document.body.classList.toggle('sidebar-mobile-open');
                } else {
                    var collapsed = document.body.classList.toggle('sidebar-collapsed');
                    localStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0');
                }
            });
        }

        if (mobileBackdrop) {
            mobileBackdrop.addEventListener('click', function () {
                document.body.classList.remove('sidebar-mobile-open');
            });
        }

        // Dropdown toggles
        document.querySelectorAll('[data-dropdown-toggle]').forEach(function (trigger) {
            trigger.addEventListener('click', function (e) {
                e.stopPropagation();
                var targetId = trigger.getAttribute('data-dropdown-toggle');
                var menu = document.getElementById(targetId);
                if (!menu) return;
                var wasOpen = menu.classList.contains('is-open');
                closeAllDropdowns();
                if (!wasOpen) {
                    menu.classList.add('is-open');
                }
            });
        });

        document.addEventListener('click', function (e) {
            if (!e.target.closest('.obe-dropdown')) {
                closeAllDropdowns();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeAllDropdowns();
                document.body.classList.remove('sidebar-mobile-open');
                var modal = document.getElementById('obeConfirmModal');
                if (modal) modal.classList.remove('is-open');
            }
        });

        // Mark individual notification or all notifications read
        var markAllBtn = document.getElementById('markAllNotifsRead');
        if (markAllBtn) {
            markAllBtn.addEventListener('click', async function (e) {
                e.stopPropagation();
                var apiUrl = markAllBtn.getAttribute('data-api-url');
                try {
                    await window.OBE360.fetchJson(apiUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'mark_all_read' })
                    });
                    document.querySelectorAll('.notif-row.is-unread').forEach(function (r) {
                        r.classList.remove('is-unread');
                    });
                    var dot = document.getElementById('notifUnreadDot');
                    if (dot) dot.remove();
                    window.OBE360.toast('All notifications marked as read.', 'success');
                } catch (err) {
                    window.OBE360.toast(err.message, 'error');
                }
            });
        }

        document.querySelectorAll('[data-notif-id]').forEach(function (row) {
            row.addEventListener('click', async function () {
                if (!row.classList.contains('is-unread')) return;
                var notifId = row.getAttribute('data-notif-id');
                var apiUrl = row.getAttribute('data-api-url');
                try {
                    var res = await window.OBE360.fetchJson(apiUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ action: 'mark_read', notification_id: Number(notifId) })
                    });
                    row.classList.remove('is-unread');
                    var dot = document.getElementById('notifUnreadDot');
                    if (dot && typeof res.unread_count === 'number') {
                        if (res.unread_count <= 0) {
                            dot.remove();
                        } else {
                            dot.textContent = String(res.unread_count);
                        }
                    }
                } catch (err) {
                    window.OBE360.toast(err.message, 'error');
                }
            });
        });

        // Global topbar quick-filter links across dashboard tables
        var globalSearch = document.getElementById('topbarQuickFilter');
        if (globalSearch) {
            globalSearch.addEventListener('input', function () {
                var q = globalSearch.value.trim().toLowerCase();
                document.querySelectorAll('.app-content table tbody tr').forEach(function (tr) {
                    if (tr.querySelector('.obe-empty')) return;
                    tr.style.display = q === '' || tr.textContent.toLowerCase().indexOf(q) !== -1 ? '' : 'none';
                });
            });
        }
    });
})();

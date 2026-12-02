/* OBE360 Phase 4 Interactive Modules (CO-PO Matrix, Paper Review, Admin Controls) */
(function () {
    'use strict';

    function updateHeatmapCell(selectEl) {
        var td = selectEl.closest('td');
        if (!td) return;
        td.classList.remove('hm-0', 'hm-1', 'hm-2', 'hm-3');
        td.classList.add('hm-' + (selectEl.value || '0'));
    }

    document.addEventListener('DOMContentLoaded', function () {
        // CO-PO Matrix Interactive Heatmap + AJAX Save
        var matrixForm = document.getElementById('coPoMatrixForm');
        if (matrixForm) {
            var selects = matrixForm.querySelectorAll('.matrix-cell-select');
            selects.forEach(function (sel) {
                updateHeatmapCell(sel);
                sel.addEventListener('change', function () {
                    updateHeatmapCell(sel);
                });
            });

            var saveBtn = document.getElementById('saveCoPoMatrixBtn');
            if (saveBtn) {
                saveBtn.addEventListener('click', async function () {
                    var courseId = Number(matrixForm.getAttribute('data-course-id'));
                    var apiUrl = matrixForm.getAttribute('data-api-url');
                    var entries = [];
                    selects.forEach(function (sel) {
                        entries.push({
                            co_id: Number(sel.getAttribute('data-co-id')),
                            po_id: Number(sel.getAttribute('data-po-id')),
                            level: Number(sel.value)
                        });
                    });

                    saveBtn.disabled = true;
                    saveBtn.textContent = 'Saving...';
                    try {
                        var res = await window.OBE360.fetchJson(apiUrl, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ course_id: courseId, entries: entries })
                        });
                        window.OBE360.toast(res.message || 'Mappings saved.', 'success');
                        if (res.summary) {
                            var covBadge = document.getElementById('matrixCoverageBadge');
                            if (covBadge) {
                                covBadge.textContent = res.summary.mapped_cells + ' / ' + res.summary.total_cells + ' Mapped (' + res.summary.coverage_pct + '%)';
                            }
                        }
                    } catch (err) {
                        window.OBE360.toast(err.message, 'error');
                    } finally {
                        saveBtn.disabled = false;
                        saveBtn.textContent = 'Save CO–PO Matrix';
                    }
                });
            }
        }

        // Paper Review AJAX actions (Approve / Reject / Request Corrections)
        document.querySelectorAll('[data-paper-review-form]').forEach(function (form) {
            var buttons = form.querySelectorAll('[data-review-decision]');
            buttons.forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var decision = btn.getAttribute('data-review-decision');
                    var commentsInput = form.querySelector('textarea[name="comments"]');
                    var comments = commentsInput ? commentsInput.value.trim() : '';
                    var paperId = Number(form.getAttribute('data-paper-id'));
                    var apiUrl = form.getAttribute('data-api-url');

                    if (decision !== 'approve' && comments === '') {
                        window.OBE360.toast('Please enter mandatory review comments before rejecting or requesting corrections.', 'warning');
                        if (commentsInput) commentsInput.focus();
                        return;
                    }

                    var actionLabel = decision === 'approve' ? 'Approve Paper' : (decision === 'reject' ? 'Reject Paper' : 'Request Corrections');
                    var confirmMsg = decision === 'approve'
                        ? 'Approving this examination paper will freeze its questions against unauthorized edits. Continue?'
                        : 'Return this paper to the Examination Cell with your mandatory review comments?';

                    window.OBE360.confirm(actionLabel, confirmMsg, async function () {
                        buttons.forEach(function (b) { b.disabled = true; });
                        try {
                            var res = await window.OBE360.fetchJson(apiUrl, {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json' },
                                body: JSON.stringify({ paper_id: paperId, decision: decision, comments: comments })
                            });
                            window.OBE360.toast(res.message || 'Decision saved.', 'success');
                            setTimeout(function () { window.location.reload(); }, 600);
                        } catch (err) {
                            window.OBE360.toast(err.message, 'error');
                            buttons.forEach(function (b) { b.disabled = false; });
                        }
                    }, actionLabel);
                });
            });
        });

        // Admin AJAX User Status Toggle
        document.querySelectorAll('[data-toggle-user-id]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var userId = Number(btn.getAttribute('data-toggle-user-id'));
                var apiUrl = btn.getAttribute('data-api-url');
                var isActive = btn.getAttribute('data-is-active') === '1';
                var nextAction = isActive ? 'Deactivate' : 'Activate';

                window.OBE360.confirm(nextAction + ' Account', 'Are you sure you want to ' + nextAction.toLowerCase() + ' this user account?', async function () {
                    btn.disabled = true;
                    try {
                        var res = await window.OBE360.fetchJson(apiUrl, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ action: 'toggle_status', user_id: userId })
                        });
                        window.OBE360.toast(res.message, 'success');
                        setTimeout(function () { window.location.reload(); }, 500);
                    } catch (err) {
                        window.OBE360.toast(err.message, 'error');
                        btn.disabled = false;
                    }
                }, nextAction);
            });
        });
    });
})();

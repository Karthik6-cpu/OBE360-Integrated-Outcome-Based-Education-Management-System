/**
 * OBE360 Phase 5 — Faculty Interactive Behavior
 * - Question Bank MCQ vs Descriptive field toggle
 * - Question Bank AJAX active toggle
 * - Attendance status <-> mark input guard (missing/non-present never coerced to 0)
 */
(function () {
    'use strict';

    // 1. Toggle MCQ vs Descriptive inputs in Question Bank form
    document.querySelectorAll('[data-question-type-toggle]').forEach((selectEl) => {
        const form = selectEl.closest('form');
        if (!form) return;
        const mcqBox = form.querySelector('[data-mcq-fields]');
        const descBox = form.querySelector('[data-desc-fields]');

        const sync = () => {
            const isDesc = selectEl.value === 'descriptive';
            if (mcqBox) mcqBox.style.display = isDesc ? 'none' : '';
            if (descBox) descBox.style.display = isDesc ? '' : 'none';
        };
        selectEl.addEventListener('change', sync);
        sync();
    });

    // 2. Toggle question active status via AJAX
    document.querySelectorAll('[data-toggle-question-id]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const qid = Number(btn.getAttribute('data-toggle-question-id'));
            const apiUrl = btn.getAttribute('data-api-url');
            if (!qid || !apiUrl) return;

            btn.disabled = true;
            try {
                const res = await window.OBE360.postJson(apiUrl, {
                    action: 'toggle',
                    question_id: qid,
                });
                window.OBE360.toast(res.message || 'Question status updated.', 'ok');
                setTimeout(() => window.location.reload(), 400);
            } catch (err) {
                window.OBE360.toast(err.message || 'Failed to update question.', 'err');
                btn.disabled = false;
            }
        });
    });

    // 3. Attendance status select -> enable/disable mark inputs cleanly (NULL when non-present)
    document.querySelectorAll('[data-attendance-select]').forEach((sel) => {
        const row = sel.closest('tr');
        if (!row) return;
        const inputs = row.querySelectorAll('[data-mark-input]');

        const syncRow = () => {
            const isPresent = sel.value === 'present';
            inputs.forEach((inp) => {
                inp.disabled = !isPresent;
                if (!isPresent) {
                    inp.value = '';
                }
            });
        };
        sel.addEventListener('change', syncRow);
    });
})();

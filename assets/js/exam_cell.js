/**
 * OBE360 Phase 6 — Examination Cell Interactive Question Swap
 */
(function () {
    'use strict';

    document.querySelectorAll('[data-swap-btn]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const row = btn.closest('[data-swap-row]');
            const select = row ? row.querySelector('[data-swap-select]') : null;
            const apiUrl = btn.getAttribute('data-api-url');
            const paperId = Number(btn.getAttribute('data-paper-id'));
            const slotId = Number(btn.getAttribute('data-slot-id'));
            const newQId = select ? Number(select.value) : 0;

            if (!apiUrl || !paperId || !slotId || !newQId) {
                window.OBE360.toast('Select a replacement question from the Exam Pool.', 'warn');
                return;
            }

            btn.disabled = true;
            try {
                const res = await window.OBE360.postJson(apiUrl, {
                    paper_id: paperId,
                    slot_id: slotId,
                    new_question_id: newQId,
                });
                window.OBE360.toast(res.message || 'Question swapped.', 'ok');
                setTimeout(() => window.location.reload(), 450);
            } catch (err) {
                window.OBE360.toast(err.message || 'Failed to swap question.', 'err');
                btn.disabled = false;
            }
        });
    });
})();

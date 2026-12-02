/**
 * OBE360 Phase 7 — Student Practice Dynamic Course/Unit Loader
 */
(function () {
    'use strict';

    const courseSel = document.querySelector('[data-practice-course-select]');
    const unitSel = document.getElementById('pr_unit');
    const poolHint = document.getElementById('practicePoolHint');

    if (courseSel && unitSel) {
        courseSel.addEventListener('change', async () => {
            const cid = Number(courseSel.value);
            const apiUrl = courseSel.getAttribute('data-api-url');
            if (!cid || !apiUrl) return;

            try {
                const res = await fetch(`${apiUrl}?course_id=${encodeURIComponent(cid)}`, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                });
                const json = await res.json();
                if (!res.ok || !json.ok || !json.meta) return;

                unitSel.innerHTML = '<option value="">All Units</option>';
                json.meta.units.forEach((u) => {
                    const opt = document.createElement('option');
                    opt.value = String(u.id);
                    opt.textContent = `Unit ${u.unit_number}: ${u.unit_title}`;
                    unitSel.appendChild(opt);
                });

                if (poolHint) {
                    poolHint.textContent = `Practice Pool: ${json.meta.mcq_count} MCQs, ${json.meta.desc_count} Descriptive items`;
                }
            } catch (err) {
                console.error(err);
            }
        });
    }
})();

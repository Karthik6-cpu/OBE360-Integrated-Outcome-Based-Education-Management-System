/**
 * OBE360 Phase 8 — Non-Destructive What-If Simulator Controller
 */
(function () {
    'use strict';

    const form = document.getElementById('simulatorForm');
    if (!form) return;

    const apiUrl = form.getAttribute('data-api-url');
    const courseId = Number(form.getAttribute('data-course-id'));
    const resetBtn = document.getElementById('resetSimBtn');

    function fmtPct(v) {
        return v === null || v === undefined ? 'N/A' : Number(v).toFixed(1) + '%';
    }

    function fmtDelta(d) {
        if (d === null || d === undefined) return '-';
        const num = Number(d);
        const sign = num > 0 ? '+' : '';
        return `${sign}${num.toFixed(1)}%`;
    }

    function renderSimulation(sim) {
        if (!sim || !sim.summary) return;
        const s = sim.summary;
        const kSimCo = document.getElementById('kpiSimCo');
        const kSimPo = document.getElementById('kpiSimPo');
        if (kSimCo) kSimCo.textContent = fmtPct(s.sim_avg_co);
        if (kSimPo) kSimPo.textContent = fmtPct(s.sim_avg_po);

        // Update CO rows
        (sim.co_comparison || []).forEach((co) => {
            const tr = document.querySelector(`[data-sim-co-id="${co.co_id}"]`);
            if (!tr) return;
            const resCell = tr.querySelector('[data-co-result-cell]');
            if (resCell) {
                const lvl = co.sim_level !== null ? `L${co.sim_level}` : 'N/A';
                const dCls = co.delta_pct > 0 ? 'obe-badge--ok' : (co.delta_pct < 0 ? 'obe-badge--err' : 'obe-badge--neutral');
                resCell.innerHTML = `<strong>${fmtPct(co.sim_final_pct)}</strong> <span class="obe-badge ${dCls}">${fmtDelta(co.delta_pct)}</span> <span class="obe-text-xs">(${lvl})</span>`;
            }
        });

        // Update PO table & Chart.js
        const poTbody = document.getElementById('simPoTbody');
        const labels = [];
        const baseData = [];
        const simData = [];

        if (poTbody) {
            poTbody.innerHTML = '';
        }
        (sim.po_comparison || []).forEach((po) => {
            if (po.mapped_co_count === 0 && po.baseline_final_pct === null) return;
            labels.push(po.po_code);
            baseData.push(po.baseline_final_pct ?? 0);
            simData.push(po.sim_final_pct ?? 0);

            if (poTbody) {
                const tr = document.createElement('tr');
                const lvlText = po.sim_level !== null ? `L${po.sim_level}` : 'N/A';
                const dCls = po.delta_pct > 0 ? 'obe-badge--ok' : (po.delta_pct < 0 ? 'obe-badge--err' : 'obe-badge--neutral');
                tr.innerHTML = `
                    <td><strong>${po.po_code}</strong></td>
                    <td class="is-num">${fmtPct(po.baseline_final_pct)}</td>
                    <td class="is-num"><strong>${fmtPct(po.sim_final_pct)}</strong></td>
                    <td class="is-num"><span class="obe-badge ${dCls}">${fmtDelta(po.delta_pct)}</span></td>
                    <td><span class="obe-badge obe-badge--info">${lvlText}</span></td>
                `;
                poTbody.appendChild(tr);
            }
        });

        if (typeof window.Chart !== 'undefined') {
            const chart = Chart.getChart('simPoChart');
            if (chart) {
                chart.data.labels = labels;
                chart.data.datasets[0].data = baseData;
                chart.data.datasets[1].data = simData;
                chart.update();
            }
        }
    }

    async function runSimulation() {
        const coInputs = {};
        form.querySelectorAll('[data-sim-co-id]').forEach((tr) => {
            const cid = tr.getAttribute('data-sim-co-id');
            const dInp = tr.querySelector(`[data-co-direct="${cid}"]`);
            const iInp = tr.querySelector(`[data-co-indirect="${cid}"]`);
            coInputs[cid] = {
                direct_pct: dInp ? dInp.value.trim() : '',
                indirect_pct: iInp ? iInp.value.trim() : '',
            };
        });

        const payload = {
            course_id: courseId,
            direct_weight_pct: document.getElementById('simDirectW')?.value ?? 80,
            indirect_weight_pct: document.getElementById('simIndirectW')?.value ?? 20,
            level_1_min_pct: document.getElementById('simL1')?.value ?? 50,
            level_2_min_pct: document.getElementById('simL2')?.value ?? 60,
            level_3_min_pct: document.getElementById('simL3')?.value ?? 70,
            co_inputs: coInputs,
        };

        try {
            const res = await window.OBE360.postJson(apiUrl, payload);
            renderSimulation(res.simulation);
            window.OBE360.toast(res.message || 'Simulation updated.', 'ok');
        } catch (err) {
            window.OBE360.toast(err.message || 'Invalid simulation parameters.', 'err');
        }
    }

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        runSimulation();
    });

    if (resetBtn) {
        resetBtn.addEventListener('click', () => {
            form.querySelectorAll('[data-default]').forEach((inp) => {
                inp.value = inp.getAttribute('data-default') || '';
            });
            window.location.reload();
        });
    }
})();

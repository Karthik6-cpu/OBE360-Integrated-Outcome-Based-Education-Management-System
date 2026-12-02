/* OBE360 Chart.js Integration & Visualization Renderer (Offline Bundled) */
(function () {
    'use strict';

    var PALETTE = {
        navy: '#0F172A',
        indigo: '#4F46E5',
        indigoDeep: '#3730A3',
        teal: '#0D9488',
        emerald: '#059669',
        amber: '#D97706',
        rose: '#DC2626',
        slate: '#94A3B8',
        grid: '#E2E8F0'
    };

    function initCharts() {
        if (typeof window.Chart === 'undefined') {
            return;
        }

        Chart.defaults.font.family = "'Inter', 'Segoe UI', system-ui, -apple-system, sans-serif";
        Chart.defaults.font.size = 12;
        Chart.defaults.color = '#64748B';

        var configs = window.OBE360_CHARTS || {};
        Object.keys(configs).forEach(function (canvasId) {
            var canvas = document.getElementById(canvasId);
            if (!canvas) return;
            var cfg = configs[canvasId];

            var options = Object.assign({
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: cfg.showLegend !== false,
                        position: cfg.legendPosition || 'bottom',
                        labels: { boxWidth: 12, padding: 14, usePointStyle: true }
                    },
                    tooltip: {
                        backgroundColor: PALETTE.navy,
                        padding: 10,
                        cornerRadius: 6
                    }
                }
            }, cfg.options || {});

            if (cfg.type === 'bar' || cfg.type === 'line') {
                options.scales = Object.assign({
                    x: {
                        grid: { display: false },
                        ticks: { color: '#475569' }
                    },
                    y: {
                        beginAtZero: true,
                        max: cfg.yMax !== undefined ? cfg.yMax : undefined,
                        grid: { color: PALETTE.grid },
                        ticks: {
                            color: '#475569',
                            callback: cfg.isPercent ? function (v) { return v + '%'; } : undefined
                        }
                    }
                }, options.scales || {});
            }

            new Chart(canvas.getContext('2d'), {
                type: cfg.type,
                data: cfg.data,
                options: options
            });
        });
    }

    document.addEventListener('DOMContentLoaded', initCharts);

    window.OBE360_PALETTE = PALETTE;
})();

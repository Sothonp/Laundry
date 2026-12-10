import Chart from 'chart.js/auto';

// One consistent colour per meaning, used by every chart in the app.
const COLORS = {
    khr_cash: '#0d9488', // teal
    usd_cash: '#f59e0b', // amber
    aba_khqr: '#2563eb', // blue
    income: '#0d9488',
    gross: '#0d9488',
    expenses: '#e11d48', // rose
    refunds: '#9333ea', // purple
    net: '#334155', // slate
    other: '#94a3b8',
};

const fmt = {
    khr: (v) => '៛' + Math.round(Number(v) || 0).toLocaleString('en-US'),
    usd: (v) => '$' + (Number(v) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
    count: (v) => String(Math.round(Number(v) || 0)),
};

// Compact axis labels: ៛1.5k, ៛2M, $250
function short(v, format) {
    const n = Number(v) || 0;
    const abs = Math.abs(n);
    const sym = format === 'usd' ? '$' : format === 'count' ? '' : '៛';
    const trim = (x) => String(Math.round(x * 10) / 10);
    if (abs >= 1e6) return sym + trim(n / 1e6) + 'M';
    if (abs >= 1e3) return sym + trim(n / 1e3) + 'k';
    return sym + trim(n);
}

Chart.defaults.font.family = "'Segoe UI', 'Khmer UI', system-ui, sans-serif";
Chart.defaults.color = '#64748b';
Chart.defaults.plugins.legend.labels.usePointStyle = true;
Chart.defaults.plugins.legend.labels.boxWidth = 8;

function build(cfg) {
    const format = fmt[cfg.format] ?? fmt.khr;
    const type = cfg.type ?? 'bar';
    const isDoughnut = type === 'doughnut';

    const datasets = (cfg.datasets ?? []).map((ds) => {
        const base = { ...ds };
        if (isDoughnut) {
            base.backgroundColor = (ds.keys ?? []).map((k) => COLORS[k] ?? COLORS.other);
            base.borderWidth = 2;
            base.borderColor = '#fff';
        } else {
            const color = COLORS[ds.key] ?? COLORS.other;
            base.backgroundColor = type === 'line' || ds.type === 'line' ? color + '22' : color;
            base.borderColor = color;
            base.borderRadius = type === 'bar' && ds.type !== 'line' ? 4 : 0;
            base.tension = 0.3;
            base.fill = ds.fill ?? false;
            base.pointRadius = ds.type === 'line' || type === 'line' ? 2 : 0;
        }

        return base;
    });

    return {
        type,
        data: { labels: cfg.labels ?? [], datasets },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 250 },
            interaction: { mode: isDoughnut ? 'nearest' : 'index', intersect: false },
            plugins: {
                legend: { position: 'bottom', display: cfg.legend ?? true },
                tooltip: {
                    callbacks: {
                        label: (ctx) => ` ${ctx.dataset.label ?? ctx.label}: ${format(isDoughnut ? ctx.parsed : ctx.parsed.y)}`,
                    },
                },
            },
            ...(isDoughnut
                ? { cutout: '62%' }
                : {
                      scales: {
                          x: { stacked: !!cfg.stacked, grid: { display: false } },
                          y: {
                              stacked: !!cfg.stacked,
                              beginAtZero: true,
                              grace: '5%',
                              ticks: { callback: (v) => short(v, cfg.format) },
                          },
                      },
                  }),
        },
    };
}

document.addEventListener('alpine:init', () => {
    // <div x-data="lwChart('charts.daily')"><canvas x-ref="canvas"></canvas></div>
    // Reads the config from the Livewire component property `path` and redraws whenever it changes,
    // so dashboards and reports update in place after every poll / filter change.
    window.Alpine.data('lwChart', (path) => ({
        chart: null,
        init() {
            const draw = () => {
                const cfg = this.$wire.$get(path);
                if (!cfg || !this.$refs.canvas) return;
                const next = build(cfg);
                if (this.chart && this.chart.config.type === next.type) {
                    this.chart.data = next.data;
                    this.chart.options = next.options;
                    this.chart.update();
                } else {
                    this.chart?.destroy();
                    this.chart = new Chart(this.$refs.canvas, next);
                }
            };
            draw();
            this.$wire.$watch(path, draw);
        },
        destroy() {
            this.chart?.destroy();
        },
    }));
});

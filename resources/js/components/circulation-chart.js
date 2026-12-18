import Chart from 'chart.js/auto';
import { request } from '../lib/api';

export default ({ endpoint, range = '14d' } = {}) => ({
    range,
    loading: true,
    error: null,
    days: [],
    chart: null,
    _seq: 0,

    init() {
        this.load();
        this.$watch('range', () => this.load());
    },

    destroy() {
        this.chart?.destroy();
    },

    get totals() {
        const sum = (k) => this.days.reduce((a, d) => a + d[k], 0);
        return { in: sum('in'), out: sum('out'), net: sum('in') - sum('out') };
    },
    get empty() {
        return !this.days.length || (this.totals.in === 0 && this.totals.out === 0);
    },
    signed(n) {
        return (n > 0 ? '+' : n < 0 ? '−' : '') + Math.abs(n).toLocaleString('id-ID');
    },

    renderChart() {
        this.chart?.destroy();
        this.chart = null;
        if (!this.$refs.canvas || this.empty) return;

        this.chart = new Chart(this.$refs.canvas, {
            type: 'line',
            data: {
                labels: this.days.map((day) => day.label),
                datasets: [
                    {
                        label: 'Barang masuk',
                        data: this.days.map((day) => day.in),
                        borderColor: '#f59e0b',
                        backgroundColor: '#f59e0b',
                        pointRadius: 2.5,
                        pointHoverRadius: 5,
                        borderWidth: 2,
                        tension: 0,
                    },
                    {
                        label: 'Barang keluar',
                        data: this.days.map((day) => day.out),
                        borderColor: '#16a34a',
                        backgroundColor: '#16a34a',
                        pointRadius: 2.5,
                        pointHoverRadius: 5,
                        borderWidth: 2,
                        tension: 0,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { usePointStyle: true, boxWidth: 8, padding: 14 },
                    },
                },
                scales: {
                    y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#e5e7eb' } },
                    x: { grid: { display: false }, ticks: { maxRotation: 45, autoSkip: true, maxTicksLimit: 16 } },
                },
            },
        });
    },

    async load() {
        const seq = ++this._seq; // ganti rentang cepat: hanya respons terakhir yang dipakai
        this.loading = true;
        this.error = null;
        this.chart?.destroy();
        this.chart = null;
        try {
            const raw = await request(`${endpoint}?range=${this.range}`);
            if (seq !== this._seq) return;
            const labels = Array.isArray(raw?.labels) ? raw.labels.map(String) : [];
            const val = (list, i) => Math.max(0, Number(list?.[i]) || 0);
            this.days = labels.map((label, i) => ({ label, in: val(raw?.in, i), out: val(raw?.out, i) }));
            this.$nextTick(() => {
                if (seq === this._seq) this.renderChart();
            });
        } catch (error) {
            if (seq === this._seq) this.error = error.status === 501 ? 'Data grafik belum disediakan server (endpoint statistik belum dibuat).' : error.message;
        } finally {
            if (seq === this._seq) this.loading = false;
        }
    },
});

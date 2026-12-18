import Chart from 'chart.js/auto';

const colors = {
    incoming: '#f59e0b',
    outgoing: '#16a34a',
    loans: '#ef4444',
    stock: '#087bff',
};

function makeDatasets(points) {
    const series = [
        ['incoming', 'Barang masuk'],
        ['outgoing', 'Barang keluar'],
        ['loans', 'Peminjaman'],
        ['stock', 'Stok tersedia'],
    ];

    return series.map(([key, label]) => ({
        label,
        data: points.map((point) => point[key]),
        borderColor: colors[key],
        backgroundColor: colors[key],
        pointRadius: 2.5,
        pointHoverRadius: 5,
        borderWidth: 2,
        tension: 0,
    }));
}

function createChart(canvas, points) {
    return new Chart(canvas, {
        type: 'line',
        data: {
            labels: points.map((point) => point.label),
            datasets: makeDatasets(points),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, padding: 14 } },
            },
            scales: {
                y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#e5e7eb' } },
                x: { grid: { display: false }, ticks: { maxRotation: 45, autoSkip: true, maxTicksLimit: 16 } },
            },
        },
    });
}

export default (daily = [], monthly = []) => ({
    dailyChart: null,
    monthlyChart: null,

    init() {
        this.$nextTick(() => {
            this.dailyChart = createChart(this.$refs.daily, daily);
            this.monthlyChart = createChart(this.$refs.monthly, monthly);
        });
    },

    destroy() {
        this.dailyChart?.destroy();
        this.monthlyChart?.destroy();
    },
});

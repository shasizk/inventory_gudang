import { request } from '../lib/api';

/*
 * Grafik arus barang (desain A): batang divergen, masuk ke atas (biru), keluar ke bawah (oranye),
 * dengan satu garis nol. Digambar dengan HTML biasa (tanpa Chart.js) agar ringan dan mengikuti token warna.
 *
 * Format respons endpoint (GET ?range=14d):
 *   { labels: ['24 Nov', ...], in: [3, 0, ...], out: [1, 4, ...] }   // panjang ketiganya sama
 */
export default ({ endpoint, range = '14d' } = {}) => ({
    range,
    loading: true,
    error: null,
    days: [],
    hover: null,
    _seq: 0,

    init() {
        this.load();
        this.$watch('range', () => this.load());
    },

    get totals() {
        const sum = (k) => this.days.reduce((a, d) => a + d[k], 0);
        return { in: sum('in'), out: sum('out'), net: sum('in') - sum('out') };
    },
    get empty() {
        return !this.days.length || (this.totals.in === 0 && this.totals.out === 0);
    },
    /** Skala bersama untuk atas & bawah agar tinggi batang masuk dan keluar bisa dibandingkan */
    get max() {
        return Math.max(1, ...this.days.map((d) => Math.max(d.in, d.out)));
    },
    pct(value) {
        return `${(value / this.max) * 100}%`;
    },
    /** Label sumbu: cukup tiap ~2 hari agar tidak berdesakan di layar kecil */
    showLabel(index) {
        const step = this.days.length > 16 ? 5 : this.days.length > 8 ? 2 : 1;
        return (this.days.length - 1 - index) % step === 0;
    },
    get readout() {
        const d = this.days[this.hover];
        return d ? `${d.label}: masuk ${d.in}, keluar ${d.out}` : '';
    },
    signed(n) {
        return (n > 0 ? '+' : n < 0 ? '−' : '') + Math.abs(n).toLocaleString('id-ID');
    },

    async load() {
        const seq = ++this._seq; // ganti rentang cepat: hanya respons terakhir yang dipakai
        this.loading = true;
        this.error = null;
        try {
            const raw = await request(`${endpoint}?range=${this.range}`);
            if (seq !== this._seq) return;
            const labels = Array.isArray(raw?.labels) ? raw.labels.map(String) : [];
            const val = (list, i) => Math.max(0, Number(list?.[i]) || 0);
            this.days = labels.map((label, i) => ({ label, in: val(raw?.in, i), out: val(raw?.out, i) }));
        } catch (error) {
            if (seq === this._seq) this.error = error.status === 501 ? 'Data grafik belum disediakan server (endpoint statistik belum dibuat).' : error.message;
        } finally {
            if (seq === this._seq) this.loading = false;
        }
    },
});

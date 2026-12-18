export default () => ({
    visible: false,
    starting: false,
    error: '',
    controls: null,
    handled: false,
    mode: 'tool',

    async open(mode = 'tool') {
        this.mode = mode;
        this.visible = true;
        this.starting = true;
        this.error = '';
        this.handled = false;

        await this.$nextTick();
        await this.startCamera();
    },

    async startCamera() {
        if (!navigator.mediaDevices?.getUserMedia || !window.isSecureContext) {
            this.starting = false;
            this.error = 'Kamera perlu dibuka melalui HTTPS atau localhost.';
            return;
        }

        try {
            const { BrowserMultiFormatReader } = await import('@zxing/browser');

            const reader = new BrowserMultiFormatReader(undefined, {
                delayBetweenScanAttempts: 120,
                delayBetweenScanSuccess: 600,
            });

            this.controls = await reader.decodeFromConstraints(
                {
                    video: {
                        facingMode: { ideal: 'environment' },
                        width: { ideal: 1280 },
                        height: { ideal: 720 },
                    },
                    audio: false,
                },
                this.$refs.video,
                result => {
                    if (!result || this.handled) return;

                    const code = result.getText().trim();
                    if (!code) return;

                    this.handled = true;

                    const eventName = this.mode === 'member'
                        ? 'member-barcode-scanned'
                        : 'equipment-code-scanned';

                    window.dispatchEvent(
                        new CustomEvent(eventName, { detail: { code } })
                    );

                    this.close();
                }
            );

            // Fokus kontinu hanya digunakan jika kamera mendukungnya.
            try {
                const track = this.$refs.video.srcObject
                    ?.getVideoTracks?.()[0];
                const capabilities = track?.getCapabilities?.() ?? {};

                if (capabilities.focusMode?.includes('continuous')) {
                    await track.applyConstraints({
                        advanced: [{ focusMode: 'continuous' }],
                    });
                }
            } catch (_) {
                // Beberapa kamera tidak menyediakan pengaturan fokus.
            }

            this.starting = false;
        } catch (error) {
            this.starting = false;
            this.error = error?.name === 'NotAllowedError'
                ? 'Izin kamera ditolak. Izinkan kamera di browser lalu coba lagi.'
                : error?.name === 'NotFoundError'
                    ? 'Kamera tidak ditemukan di perangkat ini.'
                    : `Kamera gagal dibuka: ${error?.message || error}`;
        }
    },

    close() {
        this.controls?.stop();
        this.controls = null;
        this.visible = false;
        this.starting = false;
    },

    destroy() {
        this.close();
    },
});
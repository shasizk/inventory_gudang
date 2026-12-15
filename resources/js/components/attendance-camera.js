import graphUrl from '@mediapipe/face_detection/face_detection_short.binarypb?url';
import modelUrl from '@mediapipe/face_detection/face_detection_short_range.tflite?url';
import simdDataUrl from '@mediapipe/face_detection/face_detection_solution_simd_wasm_bin.data?url';
import simdScriptUrl from '@mediapipe/face_detection/face_detection_solution_simd_wasm_bin.js?url';
import simdWasmUrl from '@mediapipe/face_detection/face_detection_solution_simd_wasm_bin.wasm?url';
import wasmScriptUrl from '@mediapipe/face_detection/face_detection_solution_wasm_bin.js?url';
import wasmUrl from '@mediapipe/face_detection/face_detection_solution_wasm_bin.wasm?url';

const runtimeAssetUrl = (url) => {
    if (import.meta.env.DEV) return url;

    return new URL(url.slice(url.lastIndexOf('/') + 1), import.meta.url).href;
};

const faceDetectionAssets = {
    'face_detection_short.binarypb': runtimeAssetUrl(graphUrl),
    'face_detection_short_range.tflite': runtimeAssetUrl(modelUrl),
    'face_detection_solution_simd_wasm_bin.data': runtimeAssetUrl(simdDataUrl),
    'face_detection_solution_simd_wasm_bin.js': runtimeAssetUrl(simdScriptUrl),
    'face_detection_solution_simd_wasm_bin.wasm': runtimeAssetUrl(simdWasmUrl),
    'face_detection_solution_wasm_bin.js': runtimeAssetUrl(wasmScriptUrl),
    'face_detection_solution_wasm_bin.wasm': runtimeAssetUrl(wasmUrl),
};

export default function attendanceCamera() {
    let faceDetector = null;
    return {
        captured: false,
        consented: false,
        submitting: false,
        preview: null,
        error: '',
        cameraStream: null,
        cameraReady: false,
        cameraStarting: false,
        faceDetectionReady: false,
        faceCount: 0,
        faceInside: false,
        detectionTimer: null,
        capturing: false,

        faceMessage() {
            if (!this.cameraReady) return 'Kamera belum aktif';
            if (!this.faceDetectionReady) return 'Menyiapkan deteksi wajah...';
            if (this.faceCount > 1) return 'Pastikan hanya satu wajah terlihat';
            if (this.faceInside) return 'Wajah pas di oval · siap difoto';
            if (this.faceCount === 1) return 'Geser wajah sepenuhnya ke dalam oval';
            return 'Posisikan wajah di dalam oval';
        },

        async startCamera() {
            if (this.cameraStarting || this.cameraReady || this.captured) return;

            this.cameraStarting = true;
            this.error = '';

            if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
                this.cameraStarting = false;
                this.error = 'Kamera web memerlukan HTTPS. Buka aplikasi melalui alamat HTTPS atau localhost.';
                return;
            }

            try {
                this.cameraStream = await navigator.mediaDevices.getUserMedia({
                    audio: false,
                    video: {
                        facingMode: { ideal: 'user' },
                        width: { ideal: 1280 },
                        height: { ideal: 960 },
                    },
                });

                const video = this.$refs.video;
                video.srcObject = this.cameraStream;
                await video.play();
                this.cameraReady = true;

                if (!faceDetector) {
                    const { FaceDetection } = await import('@mediapipe/face_detection');
                    faceDetector = new FaceDetection({
                        locateFile: (file) => faceDetectionAssets[file] ?? file,
                    });
                    faceDetector.setOptions({
                        model: 'short',
                        minDetectionConfidence: 0.7,
                        selfieMode: true,
                    });
                    faceDetector.onResults(({ detections }) => this.updateFacePosition(detections));
                    await faceDetector.initialize();
                }

                this.faceDetectionReady = true;
                this.cameraStarting = false;
                this.detectFace();
                } catch (exception) {
                    if (this.capturing || !this.cameraReady || this.captured) return;

                    console.error('Face detection failed:', exception);
                    this.error = 'Deteksi wajah terhenti. Aktifkan ulang kamera untuk mencoba lagi.';
                    this.stopCamera();
                    faceDetector?.close();
                    faceDetector = null;
                    return;
                }
        },

        cameraErrorMessage(exception) {
            if (exception?.name === 'NotAllowedError' || exception?.name === 'SecurityError') {
                return 'Izin kamera ditolak. Izinkan kamera di browser lalu coba lagi.';
            }
            if (exception?.name === 'NotFoundError' || exception?.name === 'DevicesNotFoundError') {
                return 'Kamera tidak ditemukan pada perangkat ini.';
            }
            if (!faceDetector && exception instanceof TypeError) {
                return 'Deteksi wajah tidak dapat dimuat. Periksa koneksi lalu coba lagi.';
            }

            return 'Kamera atau deteksi wajah gagal dijalankan. Coba muat ulang halaman.';
        },

        async detectFace() {
            if (!this.cameraReady || !faceDetector || this.captured || this.capturing) return;

            try {
                await faceDetector.send({ image: this.$refs.video });
            } catch {
                this.error = 'Deteksi wajah terhenti. Muat ulang halaman untuk mencoba lagi.';
                this.stopCamera();
                faceDetector?.close();
                faceDetector = null;
                return;
            }

            if (this.cameraReady && !this.captured) {
                this.detectionTimer = window.setTimeout(() => this.detectFace(), 120);
            }
        },

        updateFacePosition(detections) {
            this.faceCount = detections?.length ?? 0;
            this.faceInside = this.faceCount === 1 && this.isFaceInsideOval(detections[0]);
        },

        isFaceInsideOval(detection) {
            const video = this.$refs.video;
            const frame = this.$refs.cameraFrame;
            if (!video?.videoWidth || !frame?.clientWidth || !frame?.clientHeight) return false;

            const { xCenter, yCenter, width, height } = detection.boundingBox;
            const videoAspect = video.videoWidth / video.videoHeight;
            const frameAspect = frame.clientWidth / frame.clientHeight;
            let visibleWidth = 1;
            let visibleHeight = 1;
            let cropX = 0;
            let cropY = 0;

            if (videoAspect > frameAspect) {
                visibleWidth = frameAspect / videoAspect;
                cropX = (1 - visibleWidth) / 2;
            } else if (videoAspect < frameAspect) {
                visibleHeight = videoAspect / frameAspect;
                cropY = (1 - visibleHeight) / 2;
            }

            const left = (xCenter - width / 2 - cropX) / visibleWidth;
            const right = (xCenter + width / 2 - cropX) / visibleWidth;
            const top = (yCenter - height / 2 - cropY) / visibleHeight;
            const bottom = (yCenter + height / 2 - cropY) / visibleHeight;
            const radiusX = 0.36 * 0.9;
            const radiusY = 0.32 * 0.9;

            return [
                [left, top],
                [right, top],
                [left, bottom],
                [right, bottom],
            ].every(([x, y]) => ((x - 0.5) / radiusX) ** 2 + ((y - 0.5) / radiusY) ** 2 <= 1);
        },

        async capturePhoto() {
            if (!this.cameraReady || !this.faceInside || this.capturing) return;

            this.capturing = true;
            this.error = '';

            try {
                const video = this.$refs.video;
                const canvas = document.createElement('canvas');
                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);

                const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.9));
                if (!blob) throw new Error('Foto gagal diproses.');

                const file = new File([blob], `attendance-${Date.now()}.jpg`, { type: 'image/jpeg' });
                const files = new DataTransfer();
                files.items.add(file);
                this.$refs.photo.files = files.files;

                this.stopCamera();
                await this.selectPhoto({ target: this.$refs.photo });
            } catch {
                this.error = 'Foto gagal diambil. Pastikan wajah berada di dalam oval lalu coba lagi.';
            } finally {
                this.capturing = false;
            }
        },

        async selectPhoto(event) {
            const file = event.target.files?.[0];
            this.clearPreview();

            try {
                this.error = '';
                this.captured = false;
                this.consented = false;
                if (!file) return;

                const image = await createImageBitmap(file);
                const maxSide = 1280;
                const scale = Math.min(1, maxSide / Math.max(image.width, image.height));
                const canvas = document.createElement('canvas');
                canvas.width = Math.round(image.width * scale);
                canvas.height = Math.round(image.height * scale);
                canvas.getContext('2d').drawImage(image, 0, 0, canvas.width, canvas.height);
                image.close();

                const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.82));
                if (!blob) throw new Error('Foto gagal diproses.');

                const compressed = new File([blob], `attendance-${Date.now()}.jpg`, { type: 'image/jpeg' });
                const files = new DataTransfer();
                files.items.add(compressed);
                this.$refs.photo.files = files.files;
                this.preview = URL.createObjectURL(blob);
                this.captured = true;
            } catch {
                this.clearPreview();
                this.$refs.photo.value = '';
                this.error = 'Foto tidak dapat dibaca. Coba ambil ulang menggunakan kamera.';
            }
        },

        clearPreview() {
            if (this.preview) URL.revokeObjectURL(this.preview);
            this.preview = null;
        },

        clearPhoto() {
            this.clearPreview();
            this.captured = false;
            this.consented = false;
            this.$refs.photo.value = '';
            this.error = '';
            this.startCamera();
        },

        stopCamera() {
            if (this.detectionTimer) window.clearTimeout(this.detectionTimer);
            this.detectionTimer = null;
            this.cameraStream?.getTracks().forEach((track) => track.stop());
            this.cameraStream = null;
            if (this.$refs.video) this.$refs.video.srcObject = null;
            this.cameraReady = false;
            this.faceDetectionReady = false;
            this.faceInside = false;
            this.faceCount = 0;
        },

        submitAttendance(event) {
            if (this.submitting || !this.captured || !this.consented) return;

            this.submitting = true;
            const form = event.currentTarget;
            const submit = () => HTMLFormElement.prototype.submit.call(form);

            if (!navigator.geolocation) {
                submit();
                return;
            }

            navigator.geolocation.getCurrentPosition(
                ({ coords }) => {
                    this.$refs.latitude.value = coords.latitude;
                    this.$refs.longitude.value = coords.longitude;
                    submit();
                },
                submit,
                { enableHighAccuracy: false, maximumAge: 60_000, timeout: 8_000 },
            );
        },

        destroy() {
            this.stopCamera();
            faceDetector?.close();
            faceDetector = null;
            this.clearPreview();
        },
    };
}

export default ({ templates = [] } = {}) => ({
    templates,
    cardForm: null,
    templateId: null,
    photoUrl: null,
    ratio: 1.586,
    cropEditing: false,
    crop: { x: 0, y: 0, zoom: 1 },
    drag: null,

    get selectedTemplate() {
        return this.templates.find(
            (template) =>
                String(template.id) === String(this.cardForm?.template_id ?? ''),
        ) ?? null;
    },

    get photoLayout() {
        return this.selectedTemplate?.layout?.photo ?? {};
    },

    sync(form) {
        if (this.cardForm !== form) {
            this.cardForm = form;
            this.templateId = null;
            this.clearPhoto();
        }

        const id = String(form?.template_id ?? '');

        if (id !== this.templateId) {
            this.templateId = id;
            this.ratio = 1.586;
            this.cropEditing = false;
            this.crop = { x: 0, y: 0, zoom: 1 };
        }
    },

    setRatio(image) {
        if (image.naturalWidth && image.naturalHeight) {
            this.ratio = image.naturalWidth / image.naturalHeight;
        }
    },

    setPhoto(event) {
        const file = event.target.files?.[0];
        if (!file) return;

        this.clearPhoto();
        this.photoUrl = URL.createObjectURL(file);
        this.crop = { x: 0, y: 0, zoom: 1.2 };
        this.cropEditing = false;
    },

    clearPhoto() {
        if (this.photoUrl) URL.revokeObjectURL(this.photoUrl);
        this.photoUrl = null;
    },

    photoFrameStyle() {
        const frame = this.photoLayout;

        return {
            left: `${Number(frame.x ?? 8)}%`,
            top: `${Number(frame.y ?? 18)}%`,
            width: `${Number(frame.width ?? 30)}%`,
            height: `${Number(frame.height ?? 30)}%`,
            borderRadius: frame.shape === 'rect' ? '8px' : '50%',
        };
    },

    cropImageStyle() {
        return {
            transform: `translate(${this.crop.x * 100}%, ${this.crop.y * 100}%) scale(${this.crop.zoom})`,
            transformOrigin: 'center',
        };
    },

    textStyle(type) {
        const style = this.selectedTemplate?.layout?.[type] ?? {};
        const fontFamily = style.font_family ?? 'Barlow Semi Condensed';

        return {
            left: `${Number(style.x ?? 45)}%`,
            top: `${Number(style.y ?? (type === 'name' ? 38 : 55))}%`,
            color: style.color ?? '#ffffff',
            fontSize: `${Number(style.font_size ?? (type === 'name' ? 22 : 14))}px`,
            fontFamily: `"${fontFamily}", sans-serif`,
            fontWeight: String(style.font_weight ?? 700),
            textAlign: style.align ?? 'left',
        };
    },

    toggleCrop() {
        if (!this.photoUrl) return;

        this.cropEditing = !this.cropEditing;
        this.drag = null;
    },

    startCropDrag(event) {
        if (!this.cropEditing || !this.photoUrl) return;

        event.preventDefault();
        event.currentTarget.setPointerCapture(event.pointerId);

        this.drag = {
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            cropX: this.crop.x,
            cropY: this.crop.y,
            width: event.currentTarget.getBoundingClientRect().width,
            height: event.currentTarget.getBoundingClientRect().height,
        };
    },

    moveCrop(event) {
        if (!this.drag || event.pointerId !== this.drag.pointerId) return;

        const maxOffset = Math.max(0, (this.crop.zoom - 1) / 2);
        const dx = (event.clientX - this.drag.startX) / this.drag.width;
        const dy = (event.clientY - this.drag.startY) / this.drag.height;

        this.crop.x = Math.min(maxOffset, Math.max(-maxOffset, this.drag.cropX + dx));
        this.crop.y = Math.min(maxOffset, Math.max(-maxOffset, this.drag.cropY + dy));
    },

    clampCrop() {
        this.crop.zoom = Math.min(3, Math.max(1, Number(this.crop.zoom) || 1));

        const maxOffset = (this.crop.zoom - 1) / 2;
        this.crop.x = Math.min(maxOffset, Math.max(-maxOffset, Number(this.crop.x) || 0));
        this.crop.y = Math.min(maxOffset, Math.max(-maxOffset, Number(this.crop.y) || 0));
    },

    stopCropDrag(event) {
        if (this.drag && event.pointerId === this.drag.pointerId) {
            this.drag = null;
        }
    },

    destroy() {
        this.clearPhoto();
    },
});
/**
 * Image crop selector for the media edit screen.
 *
 * The selection is kept in displayed pixels while the user drags; it is
 * converted to the image's natural pixels only when it is sent to Livewire,
 * because the server validates the box against the real file. Registered by
 * app.js as Alpine.data('tardisImageCrop').
 */
export default function imageCrop(config) {
    config = config || {};

    function clamp(value, min, max) {
        return Math.max(min, Math.min(max, value));
    }

    return {
        src: config.src || '',
        aspect: 'free',
        box: null,
        stageWidth: 0,
        stageHeight: 0,
        drag: null,
        confirmOpen: false,
        busy: false,

        init() {
            this.onPointerMove = (event) => this.pointerMove(event);
            this.onPointerUp = () => this.pointerUp();
            this.onWindowResize = () => this.measure();

            window.addEventListener('resize', this.onWindowResize);

            this.$nextTick(() => {
                if (this.$refs.image && this.$refs.image.complete) {
                    this.measure();
                }
            });
        },

        destroy() {
            window.removeEventListener('resize', this.onWindowResize);
            this.stopListening();
        },

        get boxStyle() {
            if (!this.box) {
                return '';
            }

            return 'left:' + this.box.x + 'px;top:' + this.box.y + 'px;width:' + this.box.w + 'px;height:' + this.box.h + 'px';
        },

        measure() {
            const image = this.$refs.image;

            if (!image) {
                return;
            }

            const rect = image.getBoundingClientRect();

            // Not laid out (a hidden tab or a page still loading): keep the
            // selection instead of squeezing it into nothing.
            if (!rect.width || !rect.height) {
                return;
            }

            // The image got another size on screen, so the selection follows
            // it and keeps covering the same part of the picture.
            if (this.box && this.stageWidth && this.stageHeight) {
                const scaleX = rect.width / this.stageWidth;
                const scaleY = rect.height / this.stageHeight;

                this.box = {
                    x: this.box.x * scaleX,
                    y: this.box.y * scaleY,
                    w: this.box.w * scaleX,
                    h: this.box.h * scaleY,
                };
            }

            this.stageWidth = rect.width;
            this.stageHeight = rect.height;
        },

        ratio() {
            const parts = String(this.aspect).split(':').map(Number);

            return parts.length === 2 && parts[0] > 0 && parts[1] > 0 ? parts[0] / parts[1] : null;
        },

        point(event) {
            const rect = this.$refs.image.getBoundingClientRect();

            this.stageWidth = rect.width;
            this.stageHeight = rect.height;

            return {
                x: clamp(event.clientX - rect.left, 0, rect.width),
                y: clamp(event.clientY - rect.top, 0, rect.height),
            };
        },

        listen() {
            this.stopListening();

            window.addEventListener('pointermove', this.onPointerMove);
            window.addEventListener('pointerup', this.onPointerUp);
            window.addEventListener('pointercancel', this.onPointerUp);
        },

        stopListening() {
            if (!this.onPointerMove) {
                return;
            }

            window.removeEventListener('pointermove', this.onPointerMove);
            window.removeEventListener('pointerup', this.onPointerUp);
            window.removeEventListener('pointercancel', this.onPointerUp);
        },

        startSelection(event) {
            if (event.pointerType === 'mouse' && event.button !== 0) {
                return;
            }

            const point = this.point(event);

            this.box = { x: point.x, y: point.y, w: 0, h: 0 };
            this.drag = { mode: 'new', startX: point.x, startY: point.y, origin: null };
            this.listen();
        },

        startMove(event) {
            if (!this.box || (event.pointerType === 'mouse' && event.button !== 0)) {
                return;
            }

            const point = this.point(event);

            this.drag = { mode: 'move', startX: point.x, startY: point.y, origin: { ...this.box } };
            this.listen();
        },

        startResize(event, corner) {
            if (!this.box || (event.pointerType === 'mouse' && event.button !== 0)) {
                return;
            }

            const point = this.point(event);

            this.drag = { mode: corner, startX: point.x, startY: point.y, origin: { ...this.box } };
            this.listen();
        },

        pointerMove(event) {
            if (!this.drag || !this.box) {
                return;
            }

            const point = this.point(event);

            if (this.drag.mode === 'new') {
                this.box = this.clampRect(this.newRect(point, this.drag));
            } else if (this.drag.mode === 'move') {
                const origin = this.drag.origin;

                this.box = {
                    x: clamp(origin.x + (point.x - this.drag.startX), 0, this.stageWidth - origin.w),
                    y: clamp(origin.y + (point.y - this.drag.startY), 0, this.stageHeight - origin.h),
                    w: origin.w,
                    h: origin.h,
                };
            } else {
                this.box = this.resizeRect(point, this.drag);
            }
        },

        pointerUp() {
            this.stopListening();
            this.drag = null;

            if (this.box && (this.box.w < 4 || this.box.h < 4)) {
                this.clear();
            }
        },

        newRect(point, drag) {
            const dx = point.x - drag.startX;
            const dy = point.y - drag.startY;
            const ratio = this.ratio();
            let width = Math.abs(dx);
            let height = Math.abs(dy);

            if (ratio) {
                // Fit the wanted ratio inside what the pointer dragged.
                if (width > height * ratio) {
                    width = height * ratio;
                } else {
                    height = width / ratio;
                }
            }

            return {
                x: dx >= 0 ? drag.startX : drag.startX - width,
                y: dy >= 0 ? drag.startY : drag.startY - height,
                w: width,
                h: height,
            };
        },

        resizeRect(point, drag) {
            const origin = drag.origin;
            const mode = drag.mode;
            const ratio = this.ratio();
            const dx = point.x - drag.startX;
            const dy = point.y - drag.startY;

            let width = origin.w;
            let height = origin.h;

            if (mode === 'se') {
                width = origin.w + dx;
                height = origin.h + dy;
            } else if (mode === 'sw') {
                width = origin.w - dx;
                height = origin.h + dy;
            } else if (mode === 'ne') {
                width = origin.w + dx;
                height = origin.h - dy;
            } else if (mode === 'nw') {
                width = origin.w - dx;
                height = origin.h - dy;
            }

            // The corner opposite the dragged one stays put, so the box can
            // grow only into the space that corner has.
            const maxWidth = mode === 'sw' || mode === 'nw' ? origin.x + origin.w : this.stageWidth - origin.x;
            const maxHeight = mode === 'ne' || mode === 'nw' ? origin.y + origin.h : this.stageHeight - origin.y;

            if (ratio) {
                width = Math.min(Math.max(1, width), maxWidth, maxHeight * ratio);
                height = width / ratio;
            } else {
                width = Math.min(Math.max(1, width), maxWidth);
                height = Math.min(Math.max(1, height), maxHeight);
            }

            width = Math.max(10, width);
            height = Math.max(10, height);

            return {
                x: mode === 'sw' || mode === 'nw' ? origin.x + origin.w - width : origin.x,
                y: mode === 'ne' || mode === 'nw' ? origin.y + origin.h - height : origin.y,
                w: width,
                h: height,
            };
        },

        clampRect(rect) {
            const maxWidth = this.stageWidth || this.$refs.image?.clientWidth || 0;
            const maxHeight = this.stageHeight || this.$refs.image?.clientHeight || 0;
            const width = Math.max(1, Math.min(rect.w, maxWidth));
            const height = Math.max(1, Math.min(rect.h, maxHeight));

            return {
                x: clamp(rect.x, 0, Math.max(0, maxWidth - width)),
                y: clamp(rect.y, 0, Math.max(0, maxHeight - height)),
                w: width,
                h: height,
            };
        },

        applyAspect() {
            if (!this.box) {
                return;
            }

            const ratio = this.ratio();

            if (!ratio) {
                return;
            }

            let width = this.box.w;
            let height = width / ratio;

            if (this.box.y + height > this.stageHeight) {
                height = this.stageHeight - this.box.y;
                width = height * ratio;
            }

            if (this.box.x + width > this.stageWidth) {
                width = this.stageWidth - this.box.x;
                height = width / ratio;
            }

            this.box = this.clampRect({ x: this.box.x, y: this.box.y, w: width, h: height });
        },

        clear() {
            this.box = null;
            this.drag = null;
            this.confirmOpen = false;
            this.stopListening();
        },

        payload() {
            const image = this.$refs.image;
            const box = this.box;

            if (!image || !box || box.w < 4 || box.h < 4) {
                return null;
            }

            const rect = image.getBoundingClientRect();

            if (!rect.width || !rect.height || !image.naturalWidth || !image.naturalHeight) {
                return null;
            }

            const naturalWidth = image.naturalWidth;
            const naturalHeight = image.naturalHeight;
            const scaleX = naturalWidth / rect.width;
            const scaleY = naturalHeight / rect.height;

            const x = clamp(Math.round(box.x * scaleX), 0, naturalWidth - 1);
            const y = clamp(Math.round(box.y * scaleY), 0, naturalHeight - 1);

            return {
                x,
                y,
                width: clamp(Math.round(box.w * scaleX), 1, naturalWidth - x),
                height: clamp(Math.round(box.h * scaleY), 1, naturalHeight - y),
            };
        },

        async saveCopy() {
            const box = this.payload();

            if (!box || this.busy) {
                return;
            }

            this.busy = true;

            try {
                await this.$wire.cropAsCopy(box.x, box.y, box.width, box.height);
            } finally {
                this.busy = false;
            }
        },

        async saveReplace() {
            this.confirmOpen = false;

            const box = this.payload();

            if (!box || this.busy) {
                return;
            }

            this.busy = true;

            try {
                await this.$wire.cropReplace(box.x, box.y, box.width, box.height);
            } finally {
                this.busy = false;
            }
        },

        refresh(url) {
            this.box = null;
            this.drag = null;
            this.stopListening();
            this.src = url;
        },
    };
}

import { createSourceCanvasStore } from '../document-studio/source-store.js';
import { clientToViewport, createEditorTransform } from '../document-studio/transform.js';
import {
    BATCH_LIMITS,
    IMAGE_PRESETS,
    applyImagePreset,
    createStoredZip,
    decodeImageFile,
    defaultCrop,
    dimensionsFromSettings,
    encodeOutput,
    formatBytes,
    moveCropRect,
    outputFilename,
    pixelsToMm,
    renderOutputCanvas,
    resizeCropRect,
    updateLockedDimension,
    validateBatchFiles,
    validateOutputSettings,
    validateSourcePixels,
} from './processing.js';

document.addEventListener('alpine:init', () => {
    const sources = createSourceCanvasStore((item) => Alpine.raw(item));
    const resultBlobs = new WeakMap();

    Alpine.data('imageToolkit', () => ({
        items: [],
        activeId: '',
        nextId: 1,
        presets: IMAGE_PRESETS,
        notice: '',
        processing: false,
        previewFrame: 0,
        editorObserver: null,
        editorTransform: null,
        cropDrag: null,
        settings: {
            preset: 'custom',
            unit: 'px',
            width: 200,
            height: 230,
            dpi: 300,
            lockAspect: false,
            fit: 'cover',
            format: 'jpeg',
            quality: 90,
            targetEnabled: true,
            targetKb: 50,
            background: '#ffffff',
            rotation: 0,
            flipX: false,
            flipY: false,
        },
        beforeUnloadHandler: null,
        navigateHandler: null,

        init() {
            this.$nextTick(() => {
                this.editorObserver = new ResizeObserver(() => this.renderActive());
                if (this.$refs.editorViewport) this.editorObserver.observe(this.$refs.editorViewport);
            });
            this.beforeUnloadHandler = (event) => {
                if (!this.items.length) return;
                event.preventDefault();
                event.returnValue = '';
            };
            this.navigateHandler = (event) => {
                if (this.items.length && !window.confirm('Leave Image Toolkit? Customer images and processed results will be cleared.')) event.preventDefault();
            };
            window.addEventListener('beforeunload', this.beforeUnloadHandler);
            document.addEventListener('livewire:navigate', this.navigateHandler);
        },

        destroy() {
            this.editorObserver?.disconnect();
            cancelAnimationFrame(this.previewFrame);
            window.removeEventListener('beforeunload', this.beforeUnloadHandler);
            document.removeEventListener('livewire:navigate', this.navigateHandler);
            this.items.forEach((item) => this.releaseItem(item));
        },

        get active() {
            return this.items.find((item) => item.id === this.activeId) || null;
        },

        get outputDimensions() {
            return dimensionsFromSettings(this.settings);
        },

        get settingsErrors() {
            return validateOutputSettings(this.settings);
        },

        get canProcess() {
            return this.items.length > 0 && !this.processing && this.settingsErrors.length === 0;
        },

        get batchSummary() {
            const bytes = this.items.reduce((sum, item) => sum + item.bytes, 0);
            return `${this.items.length}/${BATCH_LIMITS.maxFiles} images · ${formatBytes(bytes)} local input`;
        },

        get qualityWarning() {
            const item = this.active;
            if (!item) return '';
            const cropWidth = this.settings.rotation % 180 ? item.crop.height : item.crop.width;
            const cropHeight = this.settings.rotation % 180 ? item.crop.width : item.crop.height;
            const output = this.outputDimensions;
            if (output.width > cropWidth * 1.5 || output.height > cropHeight * 1.5) return `Low-resolution warning: ${Math.round(cropWidth)} × ${Math.round(cropHeight)} source pixels are being enlarged to ${output.width} × ${output.height} px.`;
            return '';
        },

        source(item) {
            return item ? sources.get(item) : null;
        },

        async addFiles(event) {
            const files = [...event.target.files];
            event.target.value = '';
            const validated = validateBatchFiles(this.items, files);
            this.notice = validated.errors.join(' ');
            for (const file of validated.accepted) await this.addFile(file);
        },

        async addFile(file) {
            const item = {
                id: `image-${this.nextId++}`,
                name: file.name,
                bytes: file.size,
                previewUrl: URL.createObjectURL(file),
                width: 0,
                height: 0,
                loaded: false,
                crop: { x: 0, y: 0, width: 1, height: 1 },
                busy: true,
                error: '',
                result: null,
            };
            this.items.push(item);
            if (!this.activeId) this.activeId = item.id;
            const reactiveItem = this.items.find((candidate) => candidate.id === item.id);
            try {
                const canvas = await decodeImageFile(file);
                const pixels = canvas.width * canvas.height;
                const existingPixels = this.items.reduce((sum, other) => sum + (other === item ? 0 : other.width * other.height), 0);
                const pixelError = validateSourcePixels(canvas.width, canvas.height, existingPixels);
                if (pixelError) throw new Error(`${file.name}: ${pixelError}`);
                reactiveItem.width = canvas.width;
                reactiveItem.height = canvas.height;
                reactiveItem.crop = defaultCrop(canvas.width, canvas.height);
                sources.set(reactiveItem, canvas);
                reactiveItem.loaded = true;
                if (this.items.length === 1 && this.settings.preset === 'custom') {
                    this.settings.width = Math.min(canvas.width, 2000);
                    this.settings.height = Math.round(this.settings.width * canvas.height / canvas.width);
                }
            } catch (error) {
                reactiveItem.error = error.message || `Could not read ${file.name}.`;
            } finally {
                reactiveItem.busy = false;
                if (reactiveItem.id === this.activeId) this.$nextTick(() => this.renderActive());
            }
        },

        selectItem(item) {
            this.activeId = item.id;
            this.$nextTick(() => this.renderActive());
        },

        releaseItem(item) {
            if (item.previewUrl) URL.revokeObjectURL(item.previewUrl);
            if (item.result?.url) URL.revokeObjectURL(item.result.url);
            sources.clear(item);
            resultBlobs.delete(Alpine.raw(item));
        },

        removeItem(item) {
            const index = this.items.indexOf(item);
            this.releaseItem(item);
            this.items.splice(index, 1);
            if (this.activeId === item.id) this.activeId = this.items[Math.min(index, this.items.length - 1)]?.id || '';
            this.$nextTick(() => this.renderActive());
        },

        clearAll() {
            if (this.items.length && !window.confirm('Clear all local images and processed results?')) return;
            this.items.forEach((item) => this.releaseItem(item));
            this.items = [];
            this.activeId = '';
            this.notice = '';
            this.renderActive();
        },

        applyPreset(key) {
            applyImagePreset(this.settings, key);
            this.schedulePreview();
        },

        changeDimension(changed, event) {
            updateLockedDimension(this.settings, changed, event.target.value);
            this.schedulePreview();
        },

        changeUnit(unit) {
            if (unit === this.settings.unit) return;
            if (unit === 'mm') {
                this.settings.width = Number(pixelsToMm(this.settings.width, this.settings.dpi).toFixed(2));
                this.settings.height = Number(pixelsToMm(this.settings.height, this.settings.dpi).toFixed(2));
            } else {
                const dimensions = dimensionsFromSettings(this.settings);
                this.settings.width = dimensions.width;
                this.settings.height = dimensions.height;
            }
            this.settings.unit = unit;
            this.settings.preset = 'custom';
            this.schedulePreview();
        },

        rotate(direction) {
            this.settings.rotation = (this.settings.rotation + direction * 90 + 360) % 360;
            this.schedulePreview();
        },

        resetEdits() {
            const item = this.active;
            if (!item) return;
            item.crop = defaultCrop(item.width, item.height);
            this.settings.rotation = 0;
            this.settings.flipX = false;
            this.settings.flipY = false;
            this.schedulePreview();
        },

        schedulePreview() {
            cancelAnimationFrame(this.previewFrame);
            this.previewFrame = requestAnimationFrame(() => this.renderActive());
        },

        renderActive() {
            const item = this.active;
            const source = this.source(item);
            const editor = this.$refs.editorCanvas;
            const viewport = this.$refs.editorViewport;
            const outputPreview = this.$refs.outputCanvas;
            if (!editor || !viewport || !outputPreview) return;
            if (!item || !source) {
                editor.width = editor.height = outputPreview.width = outputPreview.height = 1;
                this.editorTransform = null;
                return;
            }

            const width = Math.max(1, viewport.clientWidth);
            const height = Math.max(1, viewport.clientHeight);
            const ratio = Math.min(window.devicePixelRatio || 1, 2);
            editor.width = Math.round(width * ratio);
            editor.height = Math.round(height * ratio);
            editor.style.width = `${width}px`;
            editor.style.height = `${height}px`;
            const context = editor.getContext('2d');
            context.setTransform(ratio, 0, 0, ratio, 0, 0);
            context.clearRect(0, 0, width, height);
            this.editorTransform = createEditorTransform({ viewportWidth: width, viewportHeight: height, imageWidth: source.width, imageHeight: source.height, padding: 18 });
            const transform = this.editorTransform;
            context.drawImage(source, transform.x, transform.y, transform.width, transform.height);

            if (this.settingsErrors.length) {
                outputPreview.width = outputPreview.height = 1;
                return;
            }
            const rendered = renderOutputCanvas(source, item.crop, this.settings, 720).canvas;
            outputPreview.width = rendered.width;
            outputPreview.height = rendered.height;
            outputPreview.getContext('2d').drawImage(rendered, 0, 0);
        },

        get cropStyle() {
            const item = this.active;
            const transform = this.editorTransform;
            if (!item || !transform) return 'display:none';
            return `left:${transform.x + item.crop.x * transform.scale}px;top:${transform.y + item.crop.y * transform.scale}px;width:${item.crop.width * transform.scale}px;height:${item.crop.height * transform.scale}px;`;
        },

        cropPointerDown(event, target = 'move') {
            const item = this.active;
            if (!item || !this.editorTransform) return;
            event.preventDefault();
            event.currentTarget.setPointerCapture?.(event.pointerId);
            const bounds = this.$refs.editorViewport.getBoundingClientRect();
            const point = clientToViewport({ x: event.clientX, y: event.clientY }, bounds, bounds.width, bounds.height);
            this.cropDrag = { pointerId: event.pointerId, target, point, crop: { ...item.crop } };
        },

        cropPointerMove(event) {
            if (!this.cropDrag || event.pointerId !== this.cropDrag.pointerId || !this.active || !this.editorTransform) return;
            const bounds = this.$refs.editorViewport.getBoundingClientRect();
            const point = clientToViewport({ x: event.clientX, y: event.clientY }, bounds, bounds.width, bounds.height);
            const dx = (point.x - this.cropDrag.point.x) / this.editorTransform.scale;
            const dy = (point.y - this.cropDrag.point.y) / this.editorTransform.scale;
            this.active.crop = this.cropDrag.target === 'move'
                ? moveCropRect(this.cropDrag.crop, dx, dy, this.active.width, this.active.height)
                : resizeCropRect(this.cropDrag.crop, this.cropDrag.target, dx, dy, this.active.width, this.active.height);
            this.schedulePreview();
        },

        cropPointerUp(event) {
            if (this.cropDrag?.pointerId === event.pointerId) this.cropDrag = null;
        },

        async processItem(item) {
            if (!this.source(item)) return;
            item.busy = true;
            item.error = '';
            if (item.result?.url) URL.revokeObjectURL(item.result.url);
            item.result = null;
            try {
                const rendered = renderOutputCanvas(this.source(item), item.crop, this.settings);
                const encoded = await encodeOutput(rendered.canvas, this.settings);
                resultBlobs.set(Alpine.raw(item), encoded.blob);
                const name = outputFilename(item.name, this.settings.format);
                item.result = {
                    url: URL.createObjectURL(encoded.blob),
                    name,
                    bytes: encoded.blob.size,
                    width: rendered.exactWidth,
                    height: rendered.exactHeight,
                    quality: Math.round(encoded.quality * 100),
                    targetMet: encoded.targetMet,
                    warning: encoded.warning,
                };
            } catch (error) {
                item.error = error.message || `Could not process ${item.name}.`;
            } finally {
                item.busy = false;
            }
        },

        async processAll(shouldDownload = false) {
            if (!this.canProcess) return;
            this.processing = true;
            this.notice = '';
            for (const item of this.items) await this.processItem(item);
            if (shouldDownload) {
                const ready = this.items.filter((item) => item.result && resultBlobs.has(Alpine.raw(item)));
                if (ready.length === 1) this.downloadItem(ready[0]);
                if (ready.length > 1) await this.downloadBatch(ready);
            }
            this.processing = false;
        },

        async downloadBatch(items) {
            const blob = await createStoredZip(items.map((item) => ({ name: item.result.name, blob: resultBlobs.get(Alpine.raw(item)) })));
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = 'kdh-image-toolkit-results.zip';
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        },

        downloadItem(item) {
            if (!item.result?.url) return;
            const link = document.createElement('a');
            link.href = item.result.url;
            link.download = item.result.name;
            link.click();
        },

        formatBytes,
    }));
});

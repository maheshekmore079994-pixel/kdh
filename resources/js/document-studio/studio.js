import { cropDimensions, defaultCorners, effectiveDpi, enhanceRgba, printPixelSize, rotateQuadClockwise, validateQuad, warpRgba } from './geometry.js';
import { fitAspectToPage, packDocumentCards } from './layout.js';
import { fitPreviewScale } from '../photo-studio/layout.js';
import { createSourceCanvasStore } from './source-store.js';

const SUPPORTED_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const MAX_SOURCE_PIXELS = 20_000_000;
const MAX_PRINT_PIXELS = 9_000_000;

function makeCanvas(width, height, pixels = null) {
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    if (pixels) canvas.getContext('2d', { alpha: false }).putImageData(new ImageData(pixels, width, height), 0, 0);
    return canvas;
}

function canvasBlobUrl(canvas) {
    return new Promise((resolve, reject) => canvas.toBlob((blob) => {
        if (!blob) reject(new Error('Could not create the corrected preview.'));
        else resolve(URL.createObjectURL(blob));
    }, 'image/png'));
}

function straightenCanvas(canvas, degrees) {
    if (!Number(degrees)) return canvas;
    const result = makeCanvas(canvas.width, canvas.height);
    const context = result.getContext('2d', { alpha: false });
    context.fillStyle = '#fff';
    context.fillRect(0, 0, result.width, result.height);
    context.translate(result.width / 2, result.height / 2);
    context.rotate((Number(degrees) * Math.PI) / 180);
    context.drawImage(canvas, -canvas.width / 2, -canvas.height / 2);
    return result;
}

function sideState(key, label) {
    return {
        key, label, fileName: '', sourceWidth: 0, sourceHeight: 0, loaded: false,
        corners: [], mode: 'color', brightness: 0, contrast: 0, straighten: 0,
        beforeUrl: '', previewUrl: '', printUrl: '', error: '', busy: false, version: 0,
        editorScale: null, previewTimer: null,
    };
}

const sourceCanvases = createSourceCanvasStore((side) => Alpine.raw(side));

function revoke(url) {
    if (url) URL.revokeObjectURL(url);
}

async function decodeImage(file) {
    if ('createImageBitmap' in window) {
        try {
            return await createImageBitmap(file, { imageOrientation: 'from-image' });
        } catch {
            return createImageBitmap(file);
        }
    }

    const url = URL.createObjectURL(file);
    try {
        const image = new Image();
        image.src = url;
        await image.decode();
        return image;
    } finally {
        URL.revokeObjectURL(url);
    }
}

document.addEventListener('alpine:init', () => {
    Alpine.data('documentStudio', () => ({
        sides: [sideState('front', 'Front'), sideState('back', 'Back')],
        orientation: 'portrait',
        margin: 8,
        horizontalGap: 4,
        verticalGap: 4,
        layoutMode: 'pair',
        preset: 'id1',
        width: 85.6,
        height: 54,
        copies: 1,
        lockAspect: false,
        manualPreviewZoom: null,
        previewWidth: 0,
        previewHeight: 0,
        previewObserver: null,
        notice: '',
        drag: null,
        printing: false,
        printRoot: null,
        beforeUnloadHandler: null,
        navigateHandler: null,
        afterPrintHandler: null,

        init() {
            this.$nextTick(() => {
                const viewport = this.$refs.previewViewport;
                if (!viewport) return;
                const measure = () => {
                    this.previewWidth = Math.max(1, viewport.clientWidth - 16);
                    this.previewHeight = Math.max(1, viewport.clientHeight - 40);
                };
                this.previewObserver = new ResizeObserver(measure);
                this.previewObserver.observe(viewport);
                measure();
            });
            this.beforeUnloadHandler = (event) => {
                if (!this.hasImages) return;
                event.preventDefault();
                event.returnValue = '';
            };
            this.navigateHandler = (event) => {
                if (this.hasImages && !window.confirm('Leave Document / ID Card Studio? Local images and edits will be cleared.')) event.preventDefault();
            };
            this.afterPrintHandler = () => this.clearPrintDocument();
            window.addEventListener('beforeunload', this.beforeUnloadHandler);
            window.addEventListener('afterprint', this.afterPrintHandler);
            document.addEventListener('livewire:navigate', this.navigateHandler);
        },

        destroy() {
            this.previewObserver?.disconnect();
            window.removeEventListener('beforeunload', this.beforeUnloadHandler);
            window.removeEventListener('afterprint', this.afterPrintHandler);
            document.removeEventListener('livewire:navigate', this.navigateHandler);
            this.clearPrintDocument();
            this.sides.forEach((side) => this.releaseSide(side));
        },

        get hasImages() {
            return this.sides.some((side) => side.loaded);
        },

        get availableSides() {
            return this.sides.filter((side) => side.loaded && side.previewUrl).map((side) => side.key);
        },

        get layout() {
            return packDocumentCards({
                orientation: this.orientation,
                margin: this.margin,
                horizontalGap: this.horizontalGap,
                verticalGap: this.verticalGap,
                width: this.width,
                height: this.height,
                copies: this.copies,
                mode: this.layoutMode,
                availableSides: this.availableSides,
            });
        },

        get previewZoom() {
            return this.manualPreviewZoom ?? fitPreviewScale(this.orientation, this.previewWidth, this.previewHeight);
        },

        get paperStyle() {
            const paper = this.orientation === 'landscape' ? { width: 297, height: 210 } : { width: 210, height: 297 };
            return `width:${paper.width}mm;height:${paper.height}mm;transform:scale(${this.previewZoom});transform-origin:top left;`;
        },

        get previewFrameStyle() {
            const paper = this.orientation === 'landscape' ? { width: 297, height: 210 } : { width: 210, height: 297 };
            return `width:${paper.width * this.previewZoom}mm;height:${paper.height * this.previewZoom}mm;`;
        },

        get pageRule() {
            return `@page { size: A4 ${this.orientation}; margin: 0; }`;
        },

        side(key) {
            return this.sides.find((side) => side.key === key);
        },

        rawSide(side) {
            return Alpine.raw(side);
        },

        sourceCanvas(side) {
            return sourceCanvases.get(side);
        },

        async loadSide(event, key) {
            const file = event.target.files[0];
            event.target.value = '';
            if (!file) return;
            const side = this.side(key);
            this.notice = '';
            if (side.loaded && !window.confirm(`Replace the ${side.label.toLowerCase()} image? Its crop and appearance edits will be lost.`)) return;
            if (!SUPPORTED_TYPES.includes(file.type)) {
                side.error = `${file.name} is not a supported JPG, PNG or WebP image.`;
                return;
            }
            side.busy = true;
            try {
                const bitmap = await decodeImage(file);
                const sourcePixels = bitmap.width * bitmap.height;
                const scale = sourcePixels > MAX_SOURCE_PIXELS ? Math.sqrt(MAX_SOURCE_PIXELS / sourcePixels) : 1;
                const width = Math.max(2, Math.round(bitmap.width * scale));
                const height = Math.max(2, Math.round(bitmap.height * scale));
                const canvas = makeCanvas(width, height);
                const context = canvas.getContext('2d', { alpha: false });
                context.fillStyle = '#fff';
                context.fillRect(0, 0, width, height);
                context.drawImage(bitmap, 0, 0, width, height);
                bitmap.close?.();
                this.releaseSide(side);
                sourceCanvases.set(side, canvas);
                side.fileName = file.name;
                side.sourceWidth = width;
                side.sourceHeight = height;
                side.corners = defaultCorners(width, height);
                side.mode = 'color';
                side.brightness = 0;
                side.contrast = 0;
                side.straighten = 0;
                side.error = '';
                if (scale < 1) this.notice = `${file.name} was limited to ${width} × ${height} px for browser memory safety; print quality is shown below.`;
                await this.$nextTick();
                this.drawEditor(side);
                await this.updatePreview(side);
                if (this.preset === 'general') this.applyGeneralAspect();
            } catch (error) {
                side.error = error.message || `Could not read ${file.name}.`;
            } finally {
                side.busy = false;
            }
        },

        releaseSide(side) {
            const raw = this.rawSide(side);
            clearTimeout(raw.previewTimer);
            revoke(side.beforeUrl);
            revoke(side.previewUrl);
            revoke(side.printUrl);
            sourceCanvases.clear(side);
            side.beforeUrl = '';
            side.previewUrl = '';
            side.printUrl = '';
            side.fileName = '';
            side.sourceWidth = 0;
            side.sourceHeight = 0;
            side.corners = [];
            side.error = '';
            side.busy = false;
            side.version += 1;
        },

        clearSide(side) {
            if (side.loaded && !window.confirm(`Clear the ${side.label.toLowerCase()} image and its edits?`)) return;
            this.releaseSide(side);
        },

        resetAll() {
            if (this.hasImages && !window.confirm('Clear both images, crop edits and sheet settings?')) return;
            this.sides.forEach((side) => this.releaseSide(side));
            Object.assign(this, {
                orientation: 'portrait', margin: 8, horizontalGap: 4, verticalGap: 4,
                layoutMode: 'pair', preset: 'id1', width: 85.6, height: 54, copies: 1,
                lockAspect: false, manualPreviewZoom: null, notice: '',
            });
        },

        editorCanvas(side) {
            return this.$root.querySelector(`[data-crop-canvas="${side.key}"]`);
        },

        drawEditor(side) {
            const source = this.sourceCanvas(side);
            const canvas = this.editorCanvas(side);
            if (!source || !canvas) return;
            const maxWidth = 760;
            const maxHeight = 430;
            const scale = Math.min(maxWidth / source.width, maxHeight / source.height, 1);
            canvas.width = Math.max(2, Math.round(source.width * scale));
            canvas.height = Math.max(2, Math.round(source.height * scale));
            const context = canvas.getContext('2d');
            context.drawImage(source, 0, 0, canvas.width, canvas.height);
            const scaleX = canvas.width / source.width;
            const scaleY = canvas.height / source.height;
            this.rawSide(side).editorScale = { scaleX, scaleY };
            context.lineWidth = 3;
            context.strokeStyle = '#10b981';
            context.fillStyle = '#fff';
            context.beginPath();
            side.corners.forEach((point, index) => {
                const x = point.x * scaleX;
                const y = point.y * scaleY;
                if (index === 0) context.moveTo(x, y);
                else context.lineTo(x, y);
            });
            context.closePath();
            context.stroke();
            side.corners.forEach((point, index) => {
                const x = point.x * scaleX;
                const y = point.y * scaleY;
                context.beginPath();
                context.arc(x, y, 9, 0, Math.PI * 2);
                context.fill();
                context.stroke();
                context.fillStyle = '#111827';
                context.font = 'bold 11px sans-serif';
                context.textAlign = 'center';
                context.textBaseline = 'middle';
                context.fillText(String(index + 1), x, y);
                context.fillStyle = '#fff';
            });
        },

        pointerPosition(event, canvas) {
            const bounds = canvas.getBoundingClientRect();
            return { x: (event.clientX - bounds.left) * (canvas.width / bounds.width), y: (event.clientY - bounds.top) * (canvas.height / bounds.height) };
        },

        startCornerDrag(event, side) {
            if (!side.loaded) return;
            const canvas = event.currentTarget;
            const position = this.pointerPosition(event, canvas);
            const scale = this.rawSide(side).editorScale;
            let nearest = -1;
            let nearestDistance = 28;
            side.corners.forEach((point, index) => {
                const handleDistance = Math.hypot(position.x - point.x * scale.scaleX, position.y - point.y * scale.scaleY);
                if (handleDistance < nearestDistance) {
                    nearestDistance = handleDistance;
                    nearest = index;
                }
            });
            if (nearest < 0) return;
            canvas.setPointerCapture(event.pointerId);
            this.drag = { key: side.key, corner: nearest, pointerId: event.pointerId };
        },

        moveCorner(event, side) {
            if (!this.drag || this.drag.key !== side.key || this.drag.pointerId !== event.pointerId) return;
            const canvas = event.currentTarget;
            const position = this.pointerPosition(event, canvas);
            const scale = this.rawSide(side).editorScale;
            const x = Math.max(0, Math.min(side.sourceWidth - 1, position.x / scale.scaleX));
            const y = Math.max(0, Math.min(side.sourceHeight - 1, position.y / scale.scaleY));
            side.corners[this.drag.corner] = { x, y };
            this.drawEditor(side);
            this.queuePreview(side);
        },

        endCornerDrag(event) {
            if (this.drag?.pointerId === event.pointerId) this.drag = null;
        },

        queuePreview(side) {
            const raw = this.rawSide(side);
            clearTimeout(raw.previewTimer);
            raw.previewTimer = setTimeout(() => this.updatePreview(side), 160);
        },

        warpSide(side, outputWidth, outputHeight) {
            const source = this.sourceCanvas(side);
            if (!source) throw new Error('The source image is no longer available. Select it again.');
            const validation = validateQuad(side.corners, source.width, source.height);
            if (!validation.valid) throw new Error(validation.error);
            const sourceData = source.getContext('2d', { willReadFrequently: true }).getImageData(0, 0, source.width, source.height).data;

            return warpRgba(sourceData, source.width, source.height, side.corners, outputWidth, outputHeight);
        },

        renderCorrected(side, outputWidth, outputHeight, enhanced = true) {
            let pixels = this.warpSide(side, outputWidth, outputHeight);
            if (enhanced) pixels = enhanceRgba(pixels, side);
            return straightenCanvas(makeCanvas(outputWidth, outputHeight, pixels), enhanced ? side.straighten : 0);
        },

        async updatePreview(side) {
            const source = this.sourceCanvas(side);
            if (!source) return;
            const version = ++side.version;
            side.busy = true;
            side.error = '';
            await new Promise((resolve) => requestAnimationFrame(resolve));
            try {
                const validation = validateQuad(side.corners, source.width, source.height);
                if (!validation.valid) throw new Error(validation.error);
                const crop = cropDimensions(side.corners);
                const width = crop.aspect >= 1 ? 720 : Math.max(2, Math.round(720 * crop.aspect));
                const height = crop.aspect >= 1 ? Math.max(2, Math.round(720 / crop.aspect)) : 720;
                const corrected = this.warpSide(side, width, height);
                const beforeCanvas = makeCanvas(width, height, corrected);
                const afterCanvas = straightenCanvas(makeCanvas(width, height, enhanceRgba(corrected, side)), side.straighten);
                const [beforeUrl, previewUrl] = await Promise.all([canvasBlobUrl(beforeCanvas), canvasBlobUrl(afterCanvas)]);
                if (version !== side.version) {
                    revoke(beforeUrl);
                    revoke(previewUrl);
                    return;
                }
                revoke(side.beforeUrl);
                revoke(side.previewUrl);
                side.beforeUrl = beforeUrl;
                side.previewUrl = previewUrl;
            } catch (error) {
                side.error = error.message || 'Could not correct this crop.';
                revoke(side.beforeUrl);
                revoke(side.previewUrl);
                side.beforeUrl = '';
                side.previewUrl = '';
            } finally {
                if (version === side.version) side.busy = false;
            }
        },

        async rotateSide(side) {
            const source = this.sourceCanvas(side);
            if (!source) return;
            const rotated = makeCanvas(source.height, source.width);
            const context = rotated.getContext('2d', { alpha: false });
            context.translate(rotated.width, 0);
            context.rotate(Math.PI / 2);
            context.drawImage(source, 0, 0);
            side.corners = rotateQuadClockwise(side.corners, source.width, source.height);
            sourceCanvases.set(side, rotated);
            side.sourceWidth = rotated.width;
            side.sourceHeight = rotated.height;
            await this.$nextTick();
            this.drawEditor(side);
            await this.updatePreview(side);
            if (this.preset === 'general') this.applyGeneralAspect();
        },

        resetCrop(side) {
            if (!side.loaded) return;
            side.corners = defaultCorners(side.sourceWidth, side.sourceHeight);
            side.straighten = 0;
            this.drawEditor(side);
            this.queuePreview(side);
        },

        resetEnhancements(side) {
            side.mode = 'color';
            side.brightness = 0;
            side.contrast = 0;
            this.queuePreview(side);
        },

        applyPreset(value) {
            this.preset = value;
            if (value === 'id1') {
                this.width = 85.6;
                this.height = 54;
                this.lockAspect = false;
            } else if (value === 'general') {
                this.lockAspect = true;
                this.applyGeneralAspect();
            } else {
                this.lockAspect = false;
            }
        },

        applyGeneralAspect() {
            const source = this.sides.find((side) => side.loaded && validateQuad(side.corners, side.sourceWidth, side.sourceHeight).valid);
            const aspect = source ? cropDimensions(source.corners).aspect : 1.414;
            const fitted = fitAspectToPage(aspect, this.orientation, Number(this.margin));
            this.width = Number(fitted.width.toFixed(2));
            this.height = Number(fitted.height.toFixed(2));
        },

        widthChanged() {
            if (!this.lockAspect) return;
            const source = this.sides.find((side) => side.loaded);
            if (source) this.height = Number((Number(this.width) / cropDimensions(source.corners).aspect).toFixed(2));
        },

        heightChanged() {
            if (!this.lockAspect) return;
            const source = this.sides.find((side) => side.loaded);
            if (source) this.width = Number((Number(this.height) * cropDimensions(source.corners).aspect).toFixed(2));
        },

        quality(side) {
            if (!side.loaded || !side.corners.length || !(this.width > 0 && this.height > 0)) return null;
            const dpi = effectiveDpi(side.corners, Number(this.width), Number(this.height));
            return { dpi, label: dpi >= 300 ? '300+ DPI' : dpi >= 200 ? `${dpi} DPI · usable` : `${dpi} DPI · low source quality`, low: dpi < 200 };
        },

        fitPreview() {
            this.manualPreviewZoom = null;
            this.$nextTick(() => this.$refs.previewViewport?.scrollTo({ top: 0, left: 0 }));
        },

        placementStyle(item) {
            return `left:${item.x}mm;top:${item.y}mm;width:${item.width}mm;height:${item.height}mm;`;
        },

        stateSignature() {
            return JSON.stringify({
                orientation: this.orientation, margin: this.margin, horizontalGap: this.horizontalGap,
                verticalGap: this.verticalGap, layoutMode: this.layoutMode, width: this.width,
                height: this.height, copies: this.copies,
                sides: this.sides.map((side) => ({ key: side.key, version: side.version, corners: side.corners, mode: side.mode, brightness: side.brightness, contrast: side.contrast, straighten: side.straighten })),
            });
        },

        async createPrintAsset(side) {
            const size = printPixelSize(side.corners, Number(this.width), Number(this.height), 300);
            let width = size.width;
            let height = size.height;
            if (width * height > MAX_PRINT_PIXELS) {
                const scale = Math.sqrt(MAX_PRINT_PIXELS / (width * height));
                width = Math.max(2, Math.round(width * scale));
                height = Math.max(2, Math.round(height * scale));
            }
            const canvas = this.renderCorrected(side, width, height, true);
            revoke(side.printUrl);
            side.printUrl = await canvasBlobUrl(canvas);
            return side.printUrl;
        },

        preparePrintDocument(layout, assets) {
            this.clearPrintDocument(false);
            const root = document.createElement('div');
            root.className = 'document-studio-print';
            root.setAttribute('data-document-studio-print', '');
            for (const page of layout.pages) {
                const sheet = document.createElement('div');
                sheet.className = 'document-print-page';
                sheet.style.cssText = `width:${page.width}mm;height:${page.height}mm;`;
                for (const item of page.placements) {
                    const placement = document.createElement('div');
                    placement.className = 'document-placement';
                    placement.style.cssText = this.placementStyle(item);
                    const image = document.createElement('img');
                    image.src = assets[item.side];
                    image.alt = '';
                    placement.append(image);
                    sheet.append(placement);
                }
                root.append(sheet);
            }
            document.body.append(root);
            document.body.classList.add('document-studio-printing');
            this.printRoot = root;
            this.printing = true;
            return root;
        },

        clearPrintDocument(revokeAssets = true) {
            this.printRoot?.remove();
            this.printRoot = null;
            document.body.classList.remove('document-studio-printing');
            if (revokeAssets) this.sides.forEach((side) => {
                revoke(side.printUrl);
                side.printUrl = '';
            });
            this.printing = false;
        },

        async printSheet() {
            const layout = this.layout;
            if (this.printing || layout.errors.length) return;
            const low = this.sides.filter((side) => this.availableSides.includes(side.key) && this.quality(side)?.dpi < 200);
            if (low.length && !window.confirm('One or more corrected sides are below 200 DPI at this physical size. Print without inventing extra detail?')) return;
            this.printing = true;
            const signature = this.stateSignature();
            try {
                const used = [...new Set(layout.pages.flatMap((page) => page.placements.map((item) => item.side)))];
                const assets = {};
                for (const key of used) assets[key] = await this.createPrintAsset(this.side(key));
                if (signature !== this.stateSignature()) throw new Error('The document changed while preparing. Please print again.');
                const root = this.preparePrintDocument(layout, assets);
                await Promise.all([...root.querySelectorAll('img')].map((image) => image.decode()));
                window.print();
            } catch (error) {
                this.clearPrintDocument();
                window.alert(error.message || 'Could not prepare the corrected document for printing.');
            }
        },
    }));
});

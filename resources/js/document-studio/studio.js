import { cropDimensions, defaultCorners, effectiveDpi, enhanceRgba, printPixelSize, rotateQuadClockwise, validateQuad, warpRgba } from './geometry.js';
import { fitAspectToPage, packDocumentCards } from './layout.js';
import { fitPreviewScale } from '../photo-studio/layout.js';
import { createSourceCanvasStore } from './source-store.js';
import { coordinateScale, createPreviewStore, makeReducedCanvas } from './preview-store.js';
import { clientToViewport, createEditorTransform, hitTestCrop, imageToViewport, moveCrop, rotateCorners, viewportToImage } from './transform.js';
import { detectDocumentBoundary } from './boundary-detection.js';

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
        previewTimer: null, undoCorners: null,
    };
}

const sourceCanvases = createSourceCanvasStore((side) => Alpine.raw(side));
const previewSources = createPreviewStore((side) => Alpine.raw(side));
let cropWorking = null;
let cropPointerSurface = null;

function rotateCanvas(source, quarterTurns) {
    let current = source;
    const turns = ((quarterTurns % 4) + 4) % 4;
    for (let turn = 0; turn < turns; turn += 1) {
        const rotated = makeCanvas(current.height, current.width);
        const context = rotated.getContext('2d', { alpha: false });
        context.translate(rotated.width, 0);
        context.rotate(Math.PI / 2);
        context.drawImage(current, 0, 0);
        current = rotated;
    }
    return current;
}

function revoke(url) {
    if (url) URL.revokeObjectURL(url);
}

function isWholeImageCrop(corners, width, height, tolerance = 2) {
    const whole = defaultCorners(width, height);
    return corners.length === whole.length && corners.every((point, index) => (
        Math.abs(point.x - whole[index].x) <= tolerance && Math.abs(point.y - whole[index].y) <= tolerance
    ));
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
        arrangement: 'side-by-side',
        preset: 'id1',
        width: 85.6,
        height: 54,
        copies: 1,
        activeSideKey: 'front',
        comparisonMode: 'after',
        currentPage: 0,
        lockAspect: false,
        manualPreviewZoom: null,
        previewWidth: 0,
        previewHeight: 0,
        previewObserver: null,
        cropObserver: null,
        notice: '',
        cropOpen: false,
        cropSideKey: null,
        cropDraft: [],
        cropOriginalCorners: [],
        cropRotation: 0,
        cropWidth: 1,
        cropHeight: 1,
        cropZoom: 1,
        cropPanX: 0,
        cropPanY: 0,
        cropViewportWidth: 900,
        cropViewportHeight: 560,
        cropTool: 'crop',
        cropDrag: null,
        cropSelectedTarget: { type: 'frame' },
        cropError: '',
        cropDetectBusy: false,
        cropDetectionStatus: 'idle',
        cropDetectionMessage: '',
        cropRaf: null,
        cropPendingPoint: null,
        performanceMetrics: { dragFrames: 0, maximumDragFrameMs: 0, totalDragFrameMs: 0, canvasResizes: 0, previewRuns: 0, previewTotalMs: 0, previewDurationsMs: [], boundaryDetectionMs: [] },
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

                const cropViewport = this.$refs.cropViewport;
                if (cropViewport) {
                    const measureCrop = () => {
                        this.cropViewportWidth = Math.max(1, cropViewport.clientWidth);
                        this.cropViewportHeight = Math.max(1, cropViewport.clientHeight);
                    };
                    this.cropObserver = new ResizeObserver(measureCrop);
                    this.cropObserver.observe(cropViewport);
                    measureCrop();
                }
            });
            this.beforeUnloadHandler = (event) => {
                if (!this.hasImages) return;
                event.preventDefault();
                event.returnValue = '';
            };
            this.navigateHandler = (event) => {
                if (this.hasImages && !window.confirm('Leave Document & ID Card Print? Local images and edits will be cleared.')) event.preventDefault();
            };
            this.afterPrintHandler = () => this.clearPrintDocument();
            window.addEventListener('beforeunload', this.beforeUnloadHandler);
            window.addEventListener('afterprint', this.afterPrintHandler);
            document.addEventListener('livewire:navigate', this.navigateHandler);
        },

        destroy() {
            this.previewObserver?.disconnect();
            this.cropObserver?.disconnect();
            if (this.cropRaf) cancelAnimationFrame(this.cropRaf);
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

        get activeSide() {
            return this.side(this.activeSideKey);
        },

        get previewPage() {
            const pages = this.layout.pages;
            if (!pages.length) return null;
            return pages[Math.min(this.currentPage, pages.length - 1)];
        },

        get hasBusySide() {
            return this.sides.some((side) => side.busy);
        },

        get canPrint() {
            return !this.printing && !this.hasBusySide && this.layout.errors.length === 0;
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
                arrangement: this.arrangement,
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

        get cropTransform() {
            return createEditorTransform({
                viewportWidth: this.cropViewportWidth,
                viewportHeight: this.cropViewportHeight,
                imageWidth: this.cropWidth,
                imageHeight: this.cropHeight,
                zoom: this.cropZoom,
                panX: this.cropPanX,
                panY: this.cropPanY,
            });
        },

        get cropScreenCorners() {
            // No draft until a side is opened for cropping: keep the (hidden) SVG overlay bindings numeric instead of undefined.
            if (this.cropDraft.length !== 4) return Array.from({ length: 4 }, () => ({ x: 0, y: 0 }));

            return this.cropDraft.map((point) => imageToViewport(point, this.cropTransform));
        },

        get cropPolygonPoints() {
            return this.cropScreenCorners.map((point) => `${point.x},${point.y}`).join(' ');
        },

        get cropEdgeHandles() {
            return this.cropScreenCorners.map((start, index, points) => {
                const end = points[(index + 1) % points.length];
                return {
                    start,
                    end,
                    mid: { x: (start.x + end.x) / 2, y: (start.y + end.y) / 2 },
                    angle: (Math.atan2(end.y - start.y, end.x - start.x) * 180) / Math.PI,
                };
            });
        },

        get cropShadePath() {
            const outer = `M0 0H${this.cropViewportWidth}V${this.cropViewportHeight}H0Z`;
            const inner = this.cropScreenCorners.map((point, index) => `${index ? 'L' : 'M'}${point.x} ${point.y}`).join(' ');
            return `${outer} ${inner}Z`;
        },

        get cropImageStyle() {
            const transform = this.cropTransform;
            return `left:${transform.x}px;top:${transform.y}px;width:${transform.width}px;height:${transform.height}px;`;
        },

        get cropValidation() {
            return validateQuad(this.cropDraft, this.cropWidth, this.cropHeight);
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
            await this.loadFile(file, key);
        },

        async loadDropped(event, key) {
            const file = [...(event.dataTransfer?.files || [])][0];
            if (file) await this.loadFile(file, key);
        },

        async loadFile(file, key) {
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
                previewSources.set(side, canvas);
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
                await this.updatePreview(side);
                this.activeSideKey = key;
                this.syncPresetAspect(side);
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
            previewSources.clear(side);
            side.beforeUrl = '';
            side.previewUrl = '';
            side.printUrl = '';
            side.fileName = '';
            side.sourceWidth = 0;
            side.sourceHeight = 0;
            side.corners = [];
            side.undoCorners = null;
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
                layoutMode: 'pair', arrangement: 'side-by-side', preset: 'id1', width: 85.6, height: 54, copies: 1,
                lockAspect: false, manualPreviewZoom: null, notice: '',
            });
            this.activeSideKey = 'front';
            this.currentPage = 0;
            this.closeCrop();
        },

        selectSide(key) {
            this.activeSideKey = key;
            this.comparisonMode = 'after';
        },

        swapSides() {
            const front = this.side('front');
            const back = this.side('back');
            if (!front.loaded || !back.loaded) return;
            const frontCanvas = this.sourceCanvas(front);
            const backCanvas = this.sourceCanvas(back);
            const fields = ['fileName', 'sourceWidth', 'sourceHeight', 'corners', 'mode', 'brightness', 'contrast', 'straighten', 'beforeUrl', 'previewUrl', 'printUrl', 'error', 'busy', 'version', 'undoCorners'];
            const snapshot = (side) => Object.fromEntries(fields.map((field) => [field, side[field]]));
            const frontState = snapshot(front);
            const backState = snapshot(back);
            sourceCanvases.clear(front);
            sourceCanvases.clear(back);
            previewSources.clear(front);
            previewSources.clear(back);
            Object.assign(front, backState);
            Object.assign(back, frontState);
            sourceCanvases.set(front, backCanvas);
            sourceCanvases.set(back, frontCanvas);
            previewSources.set(front, backCanvas);
            previewSources.set(back, frontCanvas);
            this.notice = 'Front and back sides were swapped. Crop and appearance edits moved with each image.';
        },

        changeCopies(delta) {
            this.copies = Math.max(1, Math.round(Number(this.copies) || 1) + delta);
            this.currentPage = 0;
        },

        changePage(delta) {
            this.currentPage = Math.max(0, Math.min(this.layout.pages.length - 1, this.currentPage + delta));
        },

        async openCrop(side) {
            if (!side?.loaded) return;
            this.activeSideKey = side.key;
            this.cropSideKey = side.key;
            this.cropOriginalCorners = side.corners.map((point) => ({ ...point }));
            this.cropDraft = side.corners.map((point) => ({ ...point }));
            this.cropRotation = 0;
            this.cropWidth = side.sourceWidth;
            this.cropHeight = side.sourceHeight;
            this.cropZoom = 1;
            this.cropPanX = 0;
            this.cropPanY = 0;
            this.cropTool = 'crop';
            this.cropSelectedTarget = { type: 'frame' };
            this.cropError = '';
            this.cropDetectBusy = false;
            this.cropDetectionStatus = 'idle';
            this.cropDetectionMessage = '';
            this.cropOpen = true;
            await this.$nextTick();
            this.drawCropWorkspace();
            if (isWholeImageCrop(this.cropDraft, this.cropWidth, this.cropHeight)) await this.autoDetectCrop(true);
            else {
                this.cropDetectionStatus = 'manual';
                this.cropDetectionMessage = 'Saved crop loaded. Drag any corner or edge to refine it.';
            }
            this.$refs.cropDialog?.focus();
        },

        closeCrop() {
            this.cropOpen = false;
            this.cropSideKey = null;
            this.cropDrag = null;
            cropPointerSurface = null;
            this.cropDetectBusy = false;
        },

        cancelCrop() {
            this.closeCrop();
        },

        cropSide() {
            return this.side(this.cropSideKey);
        },

        drawCropWorkspace() {
            const side = this.cropSide();
            const source = side ? this.sourceCanvas(side) : null;
            const display = this.$root.querySelector('[data-crop-image]');
            if (!source || !display) return;
            const reduced = makeReducedCanvas(source, 1600);
            const rotated = rotateCanvas(reduced.canvas, this.cropRotation);
            display.width = rotated.width;
            display.height = rotated.height;
            display.getContext('2d', { alpha: false }).drawImage(rotated, 0, 0);
            const context = rotated.getContext('2d', { willReadFrequently: true });
            cropWorking = {
                canvas: rotated,
                pixels: context.getImageData(0, 0, rotated.width, rotated.height).data,
                scaleX: coordinateScale(this.cropWidth, rotated.width),
                scaleY: coordinateScale(this.cropHeight, rotated.height),
            };
            this.performanceMetrics.canvasResizes += 1;
        },

        async autoDetectCrop(automatic = false) {
            if (!cropWorking || !this.cropOpen || this.cropDetectBusy) return;
            this.cropDetectBusy = true;
            this.cropDetectionStatus = 'checking';
            this.cropDetectionMessage = automatic ? 'Finding the document boundary…' : 'Checking this photo again…';
            await new Promise((resolve) => requestAnimationFrame(resolve));
            try {
                const detectionStartedAt = performance.now();
                const detection = detectDocumentBoundary(cropWorking.pixels, cropWorking.canvas.width, cropWorking.canvas.height);
                this.performanceMetrics.boundaryDetectionMs.push(performance.now() - detectionStartedAt);
                if (!this.cropOpen) return;
                if (!detection.found) {
                    this.cropDetectionStatus = 'manual';
                    this.cropDetectionMessage = `${detection.reason} Manual corner adjustment is ready.`;
                    return;
                }
                const candidate = detection.corners.map((point) => ({
                    x: point.x / cropWorking.scaleX,
                    y: point.y / cropWorking.scaleY,
                }));
                const validation = validateQuad(candidate, this.cropWidth, this.cropHeight);
                if (!validation.valid) {
                    this.cropDetectionStatus = 'manual';
                    this.cropDetectionMessage = 'The automatic suggestion was uncertain. Adjust the four corners manually.';
                    return;
                }
                this.cropDraft = candidate;
                this.cropSelectedTarget = { type: 'frame' };
                this.cropDetectionStatus = 'suggested';
                this.cropDetectionMessage = `Boundary suggested (${Math.round(detection.confidence * 100)}%). Check all four corners before applying.`;
                this.fitCrop();
            } finally {
                this.cropDetectBusy = false;
            }
        },

        cropPointerDown(event) {
            if (!this.cropOpen) return;
            const bounds = event.currentTarget.getBoundingClientRect();
            const viewportPoint = clientToViewport({ x: event.clientX, y: event.clientY }, bounds, this.cropViewportWidth, this.cropViewportHeight);
            const target = this.cropTool === 'pan' ? { type: 'pan' } : hitTestCrop(this.cropDraft, this.cropTransform, viewportPoint);
            if (target.type === 'none') return;
            event.preventDefault();
            event.currentTarget.setPointerCapture(event.pointerId);
            cropPointerSurface = event.currentTarget;
            this.cropSelectedTarget = target.type === 'pan' ? this.cropSelectedTarget : target;
            this.cropDrag = {
                pointerId: event.pointerId,
                target,
                lastViewport: viewportPoint,
                lastImage: viewportToImage(viewportPoint, this.cropTransform),
            };
        },

        cropPointerMove(event) {
            if (!this.cropDrag || this.cropDrag.pointerId !== event.pointerId) return;
            event.preventDefault();
            this.cropPendingPoint = { x: event.clientX, y: event.clientY };
            if (this.cropRaf) return;
            this.cropRaf = requestAnimationFrame(() => {
                this.cropRaf = null;
                this.applyCropPointer(this.cropPendingPoint);
            });
        },

        applyCropPointer(clientPoint) {
            if (!this.cropDrag || !cropPointerSurface || !clientPoint) return;
            const startedAt = performance.now();
            const bounds = cropPointerSurface.getBoundingClientRect();
            const viewportPoint = clientToViewport(clientPoint, bounds, this.cropViewportWidth, this.cropViewportHeight);
            if (this.cropDrag.target.type === 'pan') {
                this.cropPanX += viewportPoint.x - this.cropDrag.lastViewport.x;
                this.cropPanY += viewportPoint.y - this.cropDrag.lastViewport.y;
            } else {
                const imagePoint = viewportToImage(viewportPoint, this.cropTransform);
                const candidate = moveCrop(
                    this.cropDraft,
                    this.cropDrag.target,
                    imagePoint.x - this.cropDrag.lastImage.x,
                    imagePoint.y - this.cropDrag.lastImage.y,
                    this.cropWidth,
                    this.cropHeight,
                );
                const validation = validateQuad(candidate, this.cropWidth, this.cropHeight);
                if (validation.valid) {
                    this.cropDraft = candidate;
                    this.cropError = '';
                    this.cropDetectionStatus = 'manual';
                    this.cropDetectionMessage = 'Manual adjustment active. Check all four corners before applying.';
                } else this.cropError = validation.error;
                this.cropDrag.lastImage = imagePoint;
            }
            this.cropDrag.lastViewport = viewportPoint;
            const duration = performance.now() - startedAt;
            this.performanceMetrics.dragFrames += 1;
            this.performanceMetrics.totalDragFrameMs += duration;
            this.performanceMetrics.maximumDragFrameMs = Math.max(this.performanceMetrics.maximumDragFrameMs, duration);
        },

        cropPointerUp(event) {
            if (!this.cropDrag || this.cropDrag.pointerId !== event.pointerId) return;
            if (this.cropRaf) {
                cancelAnimationFrame(this.cropRaf);
                this.cropRaf = null;
                this.applyCropPointer(this.cropPendingPoint);
            }
            this.cropDrag = null;
            cropPointerSurface = null;
        },

        cropKeydown(event) {
            if (!this.cropOpen) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                return this.cancelCrop();
            }
            if (event.key === 'Enter' && !['INPUT', 'SELECT', 'BUTTON'].includes(event.target.tagName)) {
                event.preventDefault();
                return this.applyCrop();
            }
            const directions = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] };
            if (!directions[event.key] || ['INPUT', 'SELECT'].includes(event.target.tagName)) return;
            event.preventDefault();
            const amount = event.shiftKey ? 10 : 1;
            const [x, y] = directions[event.key];
            const target = this.cropSelectedTarget?.type === 'none' ? { type: 'frame' } : this.cropSelectedTarget;
            const candidate = moveCrop(this.cropDraft, target, x * amount, y * amount, this.cropWidth, this.cropHeight);
            const validation = validateQuad(candidate, this.cropWidth, this.cropHeight);
            if (validation.valid) {
                this.cropDraft = candidate;
                this.cropError = '';
                this.cropDetectionStatus = 'manual';
                this.cropDetectionMessage = 'Manual adjustment active. Check all four corners before applying.';
            } else this.cropError = validation.error;
        },

        setCropZoom(value) {
            this.cropZoom = Math.min(4, Math.max(0.5, Number(value)));
        },

        fitCrop() {
            this.cropZoom = 1;
            this.cropPanX = 0;
            this.cropPanY = 0;
        },

        useWholeImage() {
            this.cropDraft = defaultCorners(this.cropWidth, this.cropHeight);
            this.cropError = '';
            this.cropDetectionStatus = 'manual';
            this.cropDetectionMessage = 'Whole image selected. Drag the four corners if the document needs perspective correction.';
        },

        async rotateCrop(direction) {
            const rotated = rotateCorners(this.cropDraft, this.cropWidth, this.cropHeight, direction);
            this.cropDraft = rotated.corners;
            this.cropWidth = rotated.width;
            this.cropHeight = rotated.height;
            this.cropRotation = ((this.cropRotation + direction) % 4 + 4) % 4;
            this.cropDetectionStatus = 'manual';
            this.cropDetectionMessage = 'Image rotated. Use Auto detect or adjust the corners manually.';
            this.fitCrop();
            await this.$nextTick();
            this.drawCropWorkspace();
        },

        async applyCrop() {
            const validation = this.cropValidation;
            if (!validation.valid) {
                this.cropError = validation.error;
                return;
            }
            const side = this.cropSide();
            const source = this.sourceCanvas(side);
            side.undoCorners = this.cropRotation === 0 ? side.corners.map((point) => ({ ...point })) : null;
            if (this.cropRotation) {
                const rotated = rotateCanvas(source, this.cropRotation);
                sourceCanvases.set(side, rotated);
                previewSources.set(side, rotated);
                side.sourceWidth = rotated.width;
                side.sourceHeight = rotated.height;
            }
            side.corners = this.cropDraft.map((point) => ({ ...point }));
            this.closeCrop();
            await this.updatePreview(side);
            this.syncPresetAspect(side);
        },

        undoCrop(side) {
            if (!side?.undoCorners) return;
            const current = side.corners;
            side.corners = side.undoCorners;
            side.undoCorners = current;
            this.updatePreview(side);
            this.syncPresetAspect(side);
        },

        queuePreview(side) {
            const raw = this.rawSide(side);
            clearTimeout(raw.previewTimer);
            raw.previewTimer = setTimeout(() => this.updatePreview(side), 160);
        },

        warpSide(side, outputWidth, outputHeight, interactive = false) {
            if (interactive) {
                const cached = previewSources.get(side);
                if (!cached) throw new Error('The interactive source image is no longer available. Select it again.');
                const corners = side.corners.map((point) => ({ x: point.x * cached.scaleX, y: point.y * cached.scaleY }));
                const validation = validateQuad(corners, cached.canvas.width, cached.canvas.height);
                if (!validation.valid) throw new Error(validation.error);
                return warpRgba(cached.pixels, cached.canvas.width, cached.canvas.height, corners, outputWidth, outputHeight);
            }
            const source = this.sourceCanvas(side);
            if (!source) throw new Error('The source image is no longer available. Select it again.');
            const validation = validateQuad(side.corners, source.width, source.height);
            if (!validation.valid) throw new Error(validation.error);
            const sourceData = source.getContext('2d', { willReadFrequently: true }).getImageData(0, 0, source.width, source.height).data;

            return warpRgba(sourceData, source.width, source.height, side.corners, outputWidth, outputHeight);
        },

        renderCorrected(side, outputWidth, outputHeight, enhanced = true, interactive = false) {
            let pixels = this.warpSide(side, outputWidth, outputHeight, interactive);
            if (enhanced) pixels = enhanceRgba(pixels, side);
            return straightenCanvas(makeCanvas(outputWidth, outputHeight, pixels), enhanced ? side.straighten : 0);
        },

        async updatePreview(side) {
            const source = this.sourceCanvas(side);
            if (!source) return;
            const version = ++side.version;
            side.busy = true;
            side.error = '';
            const startedAt = performance.now();
            await new Promise((resolve) => requestAnimationFrame(resolve));
            try {
                const validation = validateQuad(side.corners, source.width, source.height);
                if (!validation.valid) throw new Error(validation.error);
                const crop = cropDimensions(side.corners);
                const width = crop.aspect >= 1 ? 720 : Math.max(2, Math.round(720 * crop.aspect));
                const height = crop.aspect >= 1 ? Math.max(2, Math.round(720 / crop.aspect)) : 720;
                const corrected = this.warpSide(side, width, height, true);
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
                if (version === side.version) {
                    const duration = performance.now() - startedAt;
                    side.busy = false;
                    this.performanceMetrics.previewRuns += 1;
                    this.performanceMetrics.previewTotalMs += duration;
                    this.performanceMetrics.previewDurationsMs.push(duration);
                }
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
            previewSources.set(side, rotated);
            side.sourceWidth = rotated.width;
            side.sourceHeight = rotated.height;
            await this.$nextTick();
            await this.updatePreview(side);
            this.syncPresetAspect(side);
        },

        resetCrop(side) {
            if (!side.loaded) return;
            side.undoCorners = side.corners.map((point) => ({ ...point }));
            side.corners = defaultCorners(side.sourceWidth, side.sourceHeight);
            side.straighten = 0;
            this.updatePreview(side);
            this.syncPresetAspect(side);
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
                this.lockAspect = true;
                this.applyCustomAspect();
            }
        },

        aspectSource(preferred = this.activeSide) {
            if (preferred?.loaded && validateQuad(preferred.corners, preferred.sourceWidth, preferred.sourceHeight).valid) return preferred;

            return this.sides.find((side) => side.loaded && validateQuad(side.corners, side.sourceWidth, side.sourceHeight).valid);
        },

        syncPresetAspect(preferred = this.activeSide) {
            if (this.preset === 'general') this.applyGeneralAspect(preferred);
            else if (this.preset === 'custom' && this.lockAspect) this.applyCustomAspect(preferred);
        },

        applyGeneralAspect(preferred = this.activeSide) {
            const source = this.aspectSource(preferred);
            const aspect = source ? cropDimensions(source.corners).aspect : 1.414;
            const fitted = fitAspectToPage(aspect, this.orientation, Number(this.margin));
            this.width = Number(fitted.width.toFixed(2));
            this.height = Number(fitted.height.toFixed(2));
        },

        applyCustomAspect(preferred = this.activeSide) {
            const source = this.aspectSource(preferred);
            if (!source) return;
            const aspect = cropDimensions(source.corners).aspect;
            const desiredWidth = Number(this.width) > 0 ? Number(this.width) : 85.6;
            const desiredHeight = desiredWidth / aspect;
            const maximum = fitAspectToPage(aspect, this.orientation, Number(this.margin));
            if (desiredWidth > maximum.width || desiredHeight > maximum.height) {
                this.width = Number(maximum.width.toFixed(2));
                this.height = Number(maximum.height.toFixed(2));
            } else {
                this.width = Number(desiredWidth.toFixed(2));
                this.height = Number(desiredHeight.toFixed(2));
            }
        },

        widthChanged() {
            if (!this.lockAspect) return;
            const source = this.aspectSource();
            if (source) this.height = Number((Number(this.width) / cropDimensions(source.corners).aspect).toFixed(2));
        },

        heightChanged() {
            if (!this.lockAspect) return;
            const source = this.aspectSource();
            if (source) this.width = Number((Number(this.height) * cropDimensions(source.corners).aspect).toFixed(2));
        },

        quality(side) {
            if (!side.loaded || !side.corners.length || !(this.width > 0 && this.height > 0)) return null;
            const dpi = effectiveDpi(side.corners, Number(this.width), Number(this.height));
            return {
                dpi,
                label: dpi >= 300 ? '300+ DPI' : dpi >= 200 ? `${dpi} DPI · usable` : `${dpi} DPI · low source quality`,
                details: dpi >= 300
                    ? 'Source quality supports at least 300 DPI at the contained print size.'
                    : dpi >= 200
                        ? `${dpi} DPI is usable for counter printing. Inspect small text before printing.`
                        : `${dpi} DPI is below the recommended quality. Use a larger source or a smaller physical size.`,
                low: dpi < 200,
            };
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
                height: this.height, copies: this.copies, arrangement: this.arrangement,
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
                    placement.dataset.side = item.side;
                    placement.dataset.widthMm = String(item.width);
                    placement.dataset.heightMm = String(item.height);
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
            if (!this.canPrint || layout.errors.length) return;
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

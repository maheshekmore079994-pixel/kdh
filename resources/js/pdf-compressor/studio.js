import {
    LIMITS,
    QUALITY,
    TARGET_PRESETS,
    chooseAttempt,
    dpiCandidates,
    formatBytes,
    midQuality,
    outputFilename,
    renderScale,
    savings,
    toGrayscale,
    validateInput,
    validateTarget,
} from './processing.js';

let pdfjsPromise = null;
async function loadPdfjs() {
    if (!pdfjsPromise) {
        pdfjsPromise = (async () => {
            const pdfjs = await import('pdfjs-dist');
            const worker = await import('pdfjs-dist/build/pdf.worker.min.mjs?url');
            pdfjs.GlobalWorkerOptions.workerSrc = worker.default;
            return pdfjs;
        })();
    }
    return pdfjsPromise;
}

function canvasToJpeg(canvas, quality) {
    return new Promise((resolve, reject) => {
        canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('The browser could not encode a page.'))), 'image/jpeg', quality);
    });
}

document.addEventListener('alpine:init', () => {
    Alpine.data('pdfCompressor', () => ({
        presets: TARGET_PRESETS,
        file: null,
        name: '',
        inputBytes: 0,
        pages: 0,
        targetKb: 200,
        customKb: '',
        useCustom: false,
        grayscale: false,
        maxDpi: 150,
        busy: false,
        progress: '',
        error: '',
        result: null,
        bytes: null,

        get targetValue() { return this.useCustom ? this.customKb : this.targetKb; },
        get targetLabel() { const t = validateTarget(this.targetValue); return t.ok ? formatBytes(t.kb * 1024) : '—'; },
        format: formatBytes,

        reset() {
            if (this.result?.url) URL.revokeObjectURL(this.result.url);
            this.result = null;
            this.error = '';
            this.progress = '';
        },

        async pick(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            this.reset();
            const check = validateInput(file);
            if (!check.ok) { this.error = check.message; return; }
            this.busy = true;
            try {
                const bytes = new Uint8Array(await file.arrayBuffer());
                const pdfjs = await loadPdfjs();
                const task = pdfjs.getDocument({ data: bytes.slice(0) });
                const pages = (await task.promise).numPages;
                await task.destroy();
                if (pages > LIMITS.pages) throw new Error(`This PDF has ${pages} pages; the limit is ${LIMITS.pages}. Split it first in PDF Toolkit.`);
                this.file = file;
                this.name = file.name;
                this.inputBytes = file.size;
                this.pages = pages;
                this.bytes = bytes;
            } catch (e) {
                this.file = null;
                this.bytes = null;
                this.error = /password/i.test(e?.name || e?.message || '') ? 'This PDF is password-protected. Ask the customer for an unlocked copy.' : (e?.message || 'Could not read this PDF.');
            } finally {
                this.busy = false;
            }
        },

        async compress() {
            if (!this.bytes || this.busy) return;
            const target = validateTarget(this.targetValue);
            if (!target.ok) { this.error = target.message; return; }
            this.reset();
            this.busy = true;
            const targetBytes = target.kb * 1024;
            const attempts = [];
            let task = null;
            try {
                const pdfjs = await loadPdfjs();
                const { PDFDocument } = await import('pdf-lib');
                task = pdfjs.getDocument({ data: this.bytes.slice(0) });
                const doc = await task.promise;
                const pageHandles = [];
                for (let i = 1; i <= doc.numPages; i++) pageHandles.push(await doc.getPage(i));
                const sizesPt = pageHandles.map((p) => { const v = p.getViewport({ scale: 1 }); return { w: v.width, h: v.height }; });

                const buildAt = async (canvases, quality) => {
                    const out = await PDFDocument.create();
                    for (let i = 0; i < canvases.length; i++) {
                        const jpeg = await canvasToJpeg(canvases[i], quality);
                        const image = await out.embedJpg(await jpeg.arrayBuffer());
                        out.addPage([sizesPt[i].w, sizesPt[i].h]).drawImage(image, { x: 0, y: 0, width: sizesPt[i].w, height: sizesPt[i].h });
                    }
                    return out.save({ useObjectStreams: true });
                };

                let chosen = null;
                for (const dpi of dpiCandidates(this.maxDpi)) {
                    this.progress = `Rendering ${pageHandles.length} page(s) at ${dpi} DPI…`;
                    const canvases = [];
                    for (let i = 0; i < pageHandles.length; i++) {
                        const page = pageHandles[i];
                        const viewport = page.getViewport({ scale: renderScale(sizesPt[i].w, sizesPt[i].h, dpi) });
                        const canvas = document.createElement('canvas');
                        canvas.width = Math.max(1, Math.round(viewport.width));
                        canvas.height = Math.max(1, Math.round(viewport.height));
                        const ctx = canvas.getContext('2d', { willReadFrequently: this.grayscale });
                        ctx.fillStyle = '#ffffff';
                        ctx.fillRect(0, 0, canvas.width, canvas.height);
                        await page.render({ canvas, canvasContext: ctx, viewport }).promise;
                        if (this.grayscale) {
                            const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
                            toGrayscale(img.data);
                            ctx.putImageData(img, 0, 0);
                        }
                        canvases.push(canvas);
                        this.progress = `Rendered page ${i + 1} of ${pageHandles.length} at ${dpi} DPI…`;
                    }

                    const probe = async (quality) => {
                        this.progress = `Trying ${dpi} DPI, quality ${Math.round(quality * 100)}%…`;
                        const bytes = await buildAt(canvases, quality);
                        attempts.push({ bytes: bytes.length, dpi, quality, data: bytes });
                        return bytes.length;
                    };

                    if ((await probe(QUALITY.max)) <= targetBytes) { chosen = chooseAttempt(attempts, targetBytes); break; }
                    if ((await probe(QUALITY.min)) > targetBytes) continue; // even the ugliest encode is too big: lower the resolution
                    let lo = QUALITY.min;
                    let hi = QUALITY.max;
                    for (let i = 0; i < QUALITY.iterations; i++) {
                        const q = midQuality(lo, hi);
                        if (q <= lo || q >= hi) break;
                        if ((await probe(q)) <= targetBytes) lo = q; else hi = q;
                    }
                    chosen = chooseAttempt(attempts, targetBytes);
                    break;
                }
                if (!chosen) chosen = chooseAttempt(attempts, targetBytes);
                if (!chosen) throw new Error('Nothing could be produced from this PDF.');

                const blob = new Blob([chosen.data], { type: 'application/pdf' });
                const { saved, pct } = savings(this.inputBytes, chosen.bytes);
                this.result = {
                    url: URL.createObjectURL(blob),
                    name: outputFilename(this.name),
                    bytes: chosen.bytes,
                    dpi: chosen.dpi,
                    quality: Math.round(chosen.quality * 100),
                    reached: chosen.reached,
                    saved,
                    pct,
                    target: targetBytes,
                };
                this.progress = '';
            } catch (e) {
                this.error = e?.message || 'Compression failed.';
                this.progress = '';
            } finally {
                if (task) await task.destroy().catch(() => {});
                this.busy = false;
            }
        },
    }));
});

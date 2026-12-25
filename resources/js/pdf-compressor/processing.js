// Pure helpers for the PDF Compressor. No DOM, no pdf.js: unit-tested with node.

export const LIMITS = Object.freeze({ bytes: 50 * 1024 * 1024, pages: 100, minKb: 20, maxKb: 20 * 1024 });

/** Common upload ceilings on Indian government portals. */
export const TARGET_PRESETS = Object.freeze([
    { kb: 100, label: '100 KB' },
    { kb: 200, label: '200 KB' },
    { kb: 300, label: '300 KB' },
    { kb: 500, label: '500 KB' },
    { kb: 1024, label: '1 MB' },
    { kb: 2048, label: '2 MB' },
]);

/** Render resolutions tried from best to worst until the target is met. */
export const DPI_LADDER = Object.freeze([200, 150, 120, 100, 72]);

export const QUALITY = Object.freeze({ min: 0.22, max: 0.92, iterations: 5 });

export function formatBytes(bytes) {
    const n = Number(bytes) || 0;
    if (n < 1024) return `${n} B`;
    if (n < 1024 * 1024) return `${(n / 1024).toFixed(n < 100 * 1024 ? 1 : 0)} KB`;
    return `${(n / (1024 * 1024)).toFixed(2)} MB`;
}

/** @returns {{ok: boolean, kb: number, message: string}} */
export function validateTarget(value) {
    const kb = Math.round(Number(value));
    if (!Number.isFinite(kb) || kb <= 0) return { ok: false, kb: 0, message: 'Enter the size limit in KB.' };
    if (kb < LIMITS.minKb) return { ok: false, kb, message: `Targets below ${LIMITS.minKb} KB are not realistic for a readable page.` };
    if (kb > LIMITS.maxKb) return { ok: false, kb, message: `Targets above ${LIMITS.maxKb / 1024} MB rarely need compression.` };
    return { ok: true, kb, message: '' };
}

/** @returns {{ok: boolean, message: string}} */
export function validateInput(file) {
    if (!file) return { ok: false, message: 'Choose a PDF file.' };
    const isPdf = file.type === 'application/pdf' || /\.pdf$/i.test(file.name || '');
    if (!isPdf) return { ok: false, message: 'Only PDF files are supported here. Use Image Toolkit for photos.' };
    if (file.size > LIMITS.bytes) return { ok: false, message: 'The PDF is larger than 50 MB.' };
    return { ok: true, message: '' };
}

/** Resolutions to try, never above the operator's chosen ceiling. */
export function dpiCandidates(maxDpi) {
    const cap = Number(maxDpi) || DPI_LADDER[0];
    const list = DPI_LADDER.filter((d) => d <= cap);
    return list.length ? list : [DPI_LADDER[DPI_LADDER.length - 1]];
}

/**
 * Scale factor for pdf.js so the page renders at `dpi`, capped so the longest side stays under `maxPx`
 * (very large drawings would otherwise exhaust canvas memory).
 */
export function renderScale(widthPt, heightPt, dpi, maxPx = 4000) {
    const scale = dpi / 72;
    const longest = Math.max(widthPt, heightPt) * scale;
    return longest > maxPx ? maxPx / Math.max(widthPt, heightPt) : scale;
}

/** Next JPEG quality to probe in a bisection between lo (too small/ugly) and hi (too big). */
export function midQuality(lo, hi) {
    return Math.round(((lo + hi) / 2 + 1e-9) * 100) / 100;
}

/**
 * Picks the attempt to keep: the largest result that fits under the target, otherwise the smallest one overall.
 * @param {{bytes:number, dpi:number, quality:number}[]} attempts
 */
export function chooseAttempt(attempts, targetBytes) {
    const fitting = attempts.filter((a) => a.bytes <= targetBytes);
    if (fitting.length) return { ...fitting.sort((a, b) => b.bytes - a.bytes)[0], reached: true };
    if (!attempts.length) return null;
    return { ...attempts.slice().sort((a, b) => a.bytes - b.bytes)[0], reached: false };
}

export function outputFilename(name, suffix = '-compressed') {
    let base = String(name || 'document').replace(/\.pdf$/i, '').replace(/[<>:"/\\|?*\x00-\x1f]/g, '_').replace(/[. ]+$/g, '').trim();
    if (!base) base = 'document';
    if (/^(con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\.|$)/i.test(base)) base = `_${base}`;
    return `${base.slice(0, 100)}${suffix}.pdf`;
}

export function savings(before, after) {
    if (!before) return { saved: 0, pct: 0 };
    const saved = Math.max(0, before - after);
    return { saved, pct: Math.round((saved / before) * 100) };
}

/** Converts an RGBA buffer to luminance grey in place (BT.601 weights). */
export function toGrayscale(data) {
    for (let i = 0; i < data.length; i += 4) {
        const y = Math.round(0.299 * data[i] + 0.587 * data[i + 1] + 0.114 * data[i + 2]);
        data[i] = y;
        data[i + 1] = y;
        data[i + 2] = y;
    }
    return data;
}

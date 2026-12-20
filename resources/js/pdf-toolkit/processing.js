export const LIMITS = { bytes: 50 * 1024 * 1024, pages: 200, files: 20 };
export function parsePages(input, count) {
    if (!Number.isInteger(count) || count < 1 || count > LIMITS.pages) throw new Error('Unsupported page count.');
    if (!input.trim()) return Array.from({length: count}, (_, i) => i);
    const result = [];
    for (const part of input.split(',')) {
        const match = /^(\d+)(?:\s*-\s*(\d+))?$/.exec(part.trim());
        if (!match) throw new Error('Use page numbers or ranges, e.g. 1,3-5.');
        const start = Number(match[1]), end = Number(match[2] ?? match[1]);
        if (start < 1 || end > count || start > end) throw new Error('Page range is outside the document.');
        for (let n = start; n <= end; n++) {
            if (result.length >= LIMITS.pages) throw new Error('Too many output pages.');
            result.push(n - 1);
        }
    }
    return result;
}
export function imagePlacement(width, height, landscape = false, margin = 8) {
    if (![width,height,margin].every(Number.isFinite) || width <= 0 || height <= 0 || margin < 0 || margin >= 105) throw new Error('Invalid image dimensions or margin.');
    const pt = 72 / 25.4;
    const pageWidth = (landscape ? 297 : 210) * pt, pageHeight = (landscape ? 210 : 297) * pt;
    const scale = Math.min((pageWidth - 2 * margin * pt) / width, (pageHeight - 2 * margin * pt) / height);
    const w = width * scale, h = height * scale;
    return {pageWidth,pageHeight,width:w,height:h,x:(pageWidth-w)/2,y:(pageHeight-h)/2};
}

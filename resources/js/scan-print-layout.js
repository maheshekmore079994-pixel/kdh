export const A4 = [210 * 72 / 25.4, 297 * 72 / 25.4];
export function cropBox(width, height, crop) {
    const [top, right, bottom, left] = crop.map(Number);
    if (![width, height, top, right, bottom, left].every(Number.isFinite) || width <= 0 || height <= 0 ||
        [top, right, bottom, left].some(v => v < 0 || v > 80) || top + bottom >= 90 || left + right >= 90) {
        throw new Error('Crop must leave at least 10% of each dimension.');
    }
    return { left: width * left / 100, bottom: height * bottom / 100, right: width * (1 - right / 100), top: height * (1 - top / 100) };
}
export function placement(width, height, angle, landscape, margin = 8 * 72 / 25.4) {
    angle = ((angle % 360) + 360) % 360;
    if (![0, 90, 180, 270].includes(angle) || !Number.isFinite(width) || !Number.isFinite(height) || width <= 0 || height <= 0) throw new Error('Invalid page dimensions or rotation.');
    const [pageWidth, pageHeight] = landscape ? [A4[1], A4[0]] : A4;
    const swapped = angle === 90 || angle === 270;
    const scale = Math.min((pageWidth - 2 * margin) / (swapped ? height : width), (pageHeight - 2 * margin) / (swapped ? width : height));
    const w = width * scale, h = height * scale;
    const left = (pageWidth - (swapped ? h : w)) / 2;
    const bottom = (pageHeight - (swapped ? w : h)) / 2;
    return {pageWidth, pageHeight, width: w, height: h, x: left + (angle === 90 ? h : angle === 180 ? w : 0), y: bottom + (angle === 180 ? h : angle === 270 ? w : 0), angle};
}

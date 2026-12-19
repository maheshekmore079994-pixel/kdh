export const IMAGE_FORMATS = Object.freeze({
    jpeg: { mime: 'image/jpeg', extension: 'jpg', label: 'JPG' },
    png: { mime: 'image/png', extension: 'png', label: 'PNG' },
    webp: { mime: 'image/webp', extension: 'webp', label: 'WebP' },
});

export const IMAGE_PRESETS = Object.freeze([
    { key: 'custom', label: 'Custom requirements', unit: 'px' },
    { key: 'signature-140', label: 'Signature · 140 × 60 px', unit: 'px', width: 140, height: 60, targetKb: 20 },
    { key: 'signature-200', label: 'Signature · 200 × 80 px', unit: 'px', width: 200, height: 80, targetKb: 30 },
    { key: 'signature-300', label: 'Signature · 300 × 100 px', unit: 'px', width: 300, height: 100, targetKb: 50 },
    { key: 'application-photo', label: 'Application photo · 200 × 230 px', unit: 'px', width: 200, height: 230, targetKb: 50 },
    { key: 'photo-35x45', label: 'Photo · 35 × 45 mm', unit: 'mm', width: 35, height: 45, dpi: 300, targetKb: 100 },
]);

export const BATCH_LIMITS = Object.freeze({
    maxFiles: 20,
    maxFileBytes: 25 * 1024 * 1024,
    maxTotalBytes: 100 * 1024 * 1024,
    maxSourcePixels: 40_000_000,
    maxBatchPixels: 60_000_000,
    maxOutputPixels: 40_000_000,
    maxOutputDimension: 12_000,
});

const clamp = (value, minimum, maximum) => Math.min(maximum, Math.max(minimum, value));
const roundedDimension = (value) => Math.max(1, Math.round(Number(value) || 1));

export function mmToPixels(mm, dpi) {
    return roundedDimension((Number(mm) / 25.4) * Number(dpi));
}

export function pixelsToMm(pixels, dpi) {
    return (Number(pixels) * 25.4) / Number(dpi);
}

export function dimensionsFromSettings(settings) {
    const dpi = clamp(Number(settings.dpi) || 300, 36, 1200);
    const width = settings.unit === 'mm' ? mmToPixels(settings.width, dpi) : roundedDimension(settings.width);
    const height = settings.unit === 'mm' ? mmToPixels(settings.height, dpi) : roundedDimension(settings.height);

    return { width, height, dpi };
}

export function applyImagePreset(settings, key) {
    const preset = IMAGE_PRESETS.find((item) => item.key === key);
    if (!preset) return settings;
    settings.preset = key;
    if (key === 'custom') return settings;
    settings.unit = preset.unit;
    settings.width = preset.width;
    settings.height = preset.height;
    settings.dpi = preset.dpi ?? settings.dpi;
    settings.targetKb = preset.targetKb ?? settings.targetKb;
    return settings;
}

export function updateLockedDimension(settings, changed, nextValue) {
    const currentWidth = Math.max(0.01, Number(settings.width) || 1);
    const currentHeight = Math.max(0.01, Number(settings.height) || 1);
    const value = Math.max(0.01, Number(nextValue) || 0.01);
    if (changed === 'width') {
        settings.width = value;
        if (settings.lockAspect) settings.height = Number((value * currentHeight / currentWidth).toFixed(settings.unit === 'mm' ? 2 : 0));
    } else {
        settings.height = value;
        if (settings.lockAspect) settings.width = Number((value * currentWidth / currentHeight).toFixed(settings.unit === 'mm' ? 2 : 0));
    }
    settings.preset = 'custom';
    return settings;
}

export function validateOutputSettings(settings) {
    const { width, height } = dimensionsFromSettings(settings);
    const errors = [];
    if (!(Number(settings.width) > 0) || !(Number(settings.height) > 0)) errors.push('Width and height must be greater than zero.');
    if (width > BATCH_LIMITS.maxOutputDimension || height > BATCH_LIMITS.maxOutputDimension) errors.push(`Output dimensions cannot exceed ${BATCH_LIMITS.maxOutputDimension.toLocaleString()} px per side.`);
    if ((width * height) > BATCH_LIMITS.maxOutputPixels) errors.push('Output is too large for safe browser processing. Reduce the dimensions or DPI.');
    if (settings.targetEnabled && (!(Number(settings.targetKb) > 0) || Number(settings.targetKb) > 25_000)) errors.push('Target size must be between 1 KB and 25,000 KB.');
    if (!IMAGE_FORMATS[settings.format]) errors.push('Choose JPG, PNG or WebP output.');
    return errors;
}

export function validateBatchFiles(existingItems, files) {
    const accepted = [];
    const errors = [];
    let totalBytes = existingItems.reduce((sum, item) => sum + Number(item.bytes || 0), 0);
    for (const file of files) {
        if ((existingItems.length + accepted.length) >= BATCH_LIMITS.maxFiles) {
            errors.push(`A batch can contain up to ${BATCH_LIMITS.maxFiles} images.`);
            break;
        }
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            errors.push(`${file.name} is not a supported JPG, PNG or WebP image.`);
            continue;
        }
        if (file.size > BATCH_LIMITS.maxFileBytes) {
            errors.push(`${file.name} exceeds the 25 MB per-image limit.`);
            continue;
        }
        if ((totalBytes + file.size) > BATCH_LIMITS.maxTotalBytes) {
            errors.push('The batch exceeds the 100 MB browser-memory input limit. Process fewer images at once.');
            break;
        }
        accepted.push(file);
        totalBytes += file.size;
    }
    return { accepted, errors };
}

export function validateSourcePixels(width, height, existingPixels = 0) {
    const pixels = Number(width) * Number(height);
    if (pixels > BATCH_LIMITS.maxSourcePixels) return 'Image exceeds the 40 megapixel source limit.';
    if ((existingPixels + pixels) > BATCH_LIMITS.maxBatchPixels) return 'The decoded batch exceeds the 60 megapixel browser-memory limit. Process fewer images at once.';
    return '';
}

export function defaultCrop(width, height) {
    return { x: 0, y: 0, width: roundedDimension(width), height: roundedDimension(height) };
}

export function clampCrop(crop, sourceWidth, sourceHeight, minimumSize = 8) {
    const width = clamp(Number(crop.width) || minimumSize, minimumSize, sourceWidth);
    const height = clamp(Number(crop.height) || minimumSize, minimumSize, sourceHeight);
    return {
        x: clamp(Number(crop.x) || 0, 0, sourceWidth - width),
        y: clamp(Number(crop.y) || 0, 0, sourceHeight - height),
        width,
        height,
    };
}

export function moveCropRect(crop, dx, dy, sourceWidth, sourceHeight) {
    return clampCrop({ ...crop, x: crop.x + dx, y: crop.y + dy }, sourceWidth, sourceHeight);
}

export function resizeCropRect(crop, corner, dx, dy, sourceWidth, sourceHeight) {
    const next = { ...crop };
    if (corner.includes('w')) { next.x += dx; next.width -= dx; }
    if (corner.includes('e')) next.width += dx;
    if (corner.includes('n')) { next.y += dy; next.height -= dy; }
    if (corner.includes('s')) next.height += dy;
    if (next.width < 8) {
        if (corner.includes('w')) next.x -= 8 - next.width;
        next.width = 8;
    }
    if (next.height < 8) {
        if (corner.includes('n')) next.y -= 8 - next.height;
        next.height = 8;
    }
    return clampCrop(next, sourceWidth, sourceHeight);
}

export function fitRect(sourceWidth, sourceHeight, destinationWidth, destinationHeight, mode = 'cover') {
    const scale = mode === 'contain'
        ? Math.min(destinationWidth / sourceWidth, destinationHeight / sourceHeight)
        : Math.max(destinationWidth / sourceWidth, destinationHeight / sourceHeight);
    const width = sourceWidth * scale;
    const height = sourceHeight * scale;
    return { x: (destinationWidth - width) / 2, y: (destinationHeight - height) / 2, width, height, scale };
}

export function outputFilename(inputName, format, suffix = 'kdh') {
    const base = String(inputName || 'image').replace(/\.[^.]+$/, '').replace(/[^a-zA-Z0-9_-]+/g, '-').replace(/^-|-$/g, '') || 'image';
    return `${base}-${suffix}.${IMAGE_FORMATS[format]?.extension || 'jpg'}`;
}

export async function findTargetEncoding(encode, targetBytes, options = {}) {
    const minimumQuality = options.minimumQuality ?? 0.05;
    const maximumQuality = options.maximumQuality ?? 0.95;
    const iterations = options.iterations ?? 9;
    const maximum = await encode(maximumQuality);
    if (maximum.size <= targetBytes) return { blob: maximum, quality: maximumQuality, targetMet: true, warning: '' };

    const minimum = await encode(minimumQuality);
    if (minimum.size > targetBytes) {
        return {
            blob: minimum,
            quality: minimumQuality,
            targetMet: false,
            warning: `The requested size is not possible at these exact dimensions. Smallest result is ${Math.ceil(minimum.size / 1024)} KB. Reduce dimensions or choose a larger target.`,
        };
    }

    let low = minimumQuality;
    let high = maximumQuality;
    let best = { blob: minimum, quality: minimumQuality };
    for (let index = 0; index < iterations; index += 1) {
        const quality = (low + high) / 2;
        const blob = await encode(quality);
        if (blob.size <= targetBytes) {
            best = { blob, quality };
            low = quality;
        } else {
            high = quality;
        }
    }
    return { ...best, targetMet: true, warning: '' };
}

export function canvasToBlob(canvas, mime, quality) {
    return new Promise((resolve, reject) => canvas.toBlob(
        (blob) => blob ? resolve(blob) : reject(new Error(`This browser could not create ${mime} output.`)),
        mime,
        quality,
    ));
}

export async function encodeOutput(canvas, settings) {
    const format = IMAGE_FORMATS[settings.format] || IMAGE_FORMATS.jpeg;
    const quality = clamp(Number(settings.quality) || 90, 1, 100) / 100;
    if (!settings.targetEnabled) {
        return { blob: await canvasToBlob(canvas, format.mime, quality), quality, targetMet: true, warning: '' };
    }

    const targetBytes = Math.round(Number(settings.targetKb) * 1024);
    if (settings.format === 'png') {
        const blob = await canvasToBlob(canvas, format.mime);
        return {
            blob,
            quality: 1,
            targetMet: blob.size <= targetBytes,
            warning: blob.size <= targetBytes ? '' : `PNG is lossless and cannot reach ${settings.targetKb} KB at these dimensions. Choose JPG/WebP or reduce dimensions.`,
        };
    }

    return findTargetEncoding((nextQuality) => canvasToBlob(canvas, format.mime, nextQuality), targetBytes);
}

export async function decodeImageFile(file) {
    let bitmap;
    try {
        bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch {
        const url = URL.createObjectURL(file);
        try {
            const image = await new Promise((resolve, reject) => {
                const element = new Image();
                element.onload = () => resolve(element);
                element.onerror = () => reject(new Error(`Could not read ${file.name}.`));
                element.src = url;
            });
            bitmap = image;
        } finally {
            URL.revokeObjectURL(url);
        }
    }
    const width = bitmap.width || bitmap.naturalWidth;
    const height = bitmap.height || bitmap.naturalHeight;
    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    canvas.getContext('2d', { alpha: true }).drawImage(bitmap, 0, 0);
    bitmap.close?.();
    return canvas;
}

function transformedCropCanvas(source, crop, settings) {
    const clipped = clampCrop(crop, source.width, source.height);
    const quarterTurns = ((Number(settings.rotation) || 0) / 90 % 4 + 4) % 4;
    const rotated = quarterTurns % 2 === 1;
    const canvas = document.createElement('canvas');
    canvas.width = roundedDimension(rotated ? clipped.height : clipped.width);
    canvas.height = roundedDimension(rotated ? clipped.width : clipped.height);
    const context = canvas.getContext('2d', { alpha: true });
    context.translate(canvas.width / 2, canvas.height / 2);
    context.rotate(quarterTurns * Math.PI / 2);
    context.scale(settings.flipX ? -1 : 1, settings.flipY ? -1 : 1);
    context.drawImage(source, clipped.x, clipped.y, clipped.width, clipped.height, -clipped.width / 2, -clipped.height / 2, clipped.width, clipped.height);
    return canvas;
}

export function renderOutputCanvas(source, crop, settings, previewLimit = 0) {
    const exact = dimensionsFromSettings(settings);
    const previewScale = previewLimit > 0 ? Math.min(1, previewLimit / Math.max(exact.width, exact.height)) : 1;
    const outputWidth = roundedDimension(exact.width * previewScale);
    const outputHeight = roundedDimension(exact.height * previewScale);
    const output = document.createElement('canvas');
    output.width = outputWidth;
    output.height = outputHeight;
    const context = output.getContext('2d', { alpha: settings.format !== 'jpeg' });
    if (settings.format === 'jpeg') {
        context.fillStyle = settings.background || '#ffffff';
        context.fillRect(0, 0, outputWidth, outputHeight);
    }
    const transformed = transformedCropCanvas(source, crop, settings);
    const placement = fitRect(transformed.width, transformed.height, outputWidth, outputHeight, settings.fit);
    context.imageSmoothingEnabled = true;
    context.imageSmoothingQuality = 'high';
    context.drawImage(transformed, placement.x, placement.y, placement.width, placement.height);
    return { canvas: output, exactWidth: exact.width, exactHeight: exact.height };
}

export function formatBytes(bytes) {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / 1024 / 1024).toFixed(2)} MB`;
}

const crcTable = Array.from({ length: 256 }, (_, value) => {
    let crc = value;
    for (let bit = 0; bit < 8; bit += 1) crc = (crc & 1) ? (0xedb88320 ^ (crc >>> 1)) : (crc >>> 1);
    return crc >>> 0;
});

export function crc32(bytes) {
    let crc = 0xffffffff;
    for (const byte of bytes) crc = crcTable[(crc ^ byte) & 0xff] ^ (crc >>> 8);
    return (crc ^ 0xffffffff) >>> 0;
}

const zipHeader = (size) => new DataView(new ArrayBuffer(size));
const zipBytes = (view) => new Uint8Array(view.buffer);

export async function createStoredZip(entries) {
    const encoder = new TextEncoder();
    const localParts = [];
    const centralParts = [];
    let offset = 0;

    for (const entry of entries) {
        const name = encoder.encode(entry.name);
        const data = new Uint8Array(await entry.blob.arrayBuffer());
        const checksum = crc32(data);
        const local = zipHeader(30);
        local.setUint32(0, 0x04034b50, true);
        local.setUint16(4, 20, true);
        local.setUint32(14, checksum, true);
        local.setUint32(18, data.length, true);
        local.setUint32(22, data.length, true);
        local.setUint16(26, name.length, true);
        localParts.push(zipBytes(local), name, data);

        const central = zipHeader(46);
        central.setUint32(0, 0x02014b50, true);
        central.setUint16(4, 20, true);
        central.setUint16(6, 20, true);
        central.setUint32(16, checksum, true);
        central.setUint32(20, data.length, true);
        central.setUint32(24, data.length, true);
        central.setUint16(28, name.length, true);
        central.setUint32(42, offset, true);
        centralParts.push(zipBytes(central), name);
        offset += 30 + name.length + data.length;
    }

    const centralSize = centralParts.reduce((sum, part) => sum + part.length, 0);
    const end = zipHeader(22);
    end.setUint32(0, 0x06054b50, true);
    end.setUint16(8, entries.length, true);
    end.setUint16(10, entries.length, true);
    end.setUint32(12, centralSize, true);
    end.setUint32(16, offset, true);
    return new Blob([...localParts, ...centralParts, zipBytes(end)], { type: 'application/zip' });
}

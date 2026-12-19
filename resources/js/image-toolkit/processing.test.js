import assert from 'node:assert/strict';
import test from 'node:test';
import {
    applyImagePreset,
    createStoredZip,
    crc32,
    defaultCrop,
    dimensionsFromSettings,
    findTargetEncoding,
    fitRect,
    mmToPixels,
    moveCropRect,
    outputFilename,
    pixelsToMm,
    resizeCropRect,
    updateLockedDimension,
    validateBatchFiles,
    validateOutputSettings,
    validateSourcePixels,
} from './processing.js';

test('converts millimetres and DPI to accurate integer pixel dimensions', () => {
    assert.equal(mmToPixels(25.4, 300), 300);
    assert.ok(Math.abs(pixelsToMm(300, 300) - 25.4) < 0.001);
    assert.deepEqual(dimensionsFromSettings({ unit: 'mm', width: 35, height: 45, dpi: 300 }), { width: 413, height: 531, dpi: 300 });
});

test('applies editable signature and photo starting presets', () => {
    const settings = { dpi: 300, targetKb: 100 };
    applyImagePreset(settings, 'signature-200');
    assert.deepEqual({ unit: settings.unit, width: settings.width, height: settings.height, targetKb: settings.targetKb }, { unit: 'px', width: 200, height: 80, targetKb: 30 });
    applyImagePreset(settings, 'photo-35x45');
    assert.deepEqual(dimensionsFromSettings(settings), { width: 413, height: 531, dpi: 300 });
});

test('keeps aspect ratio only when requested and switches to custom', () => {
    const settings = { width: 200, height: 80, unit: 'px', lockAspect: true, preset: 'signature-200' };
    updateLockedDimension(settings, 'width', 300);
    assert.deepEqual({ width: settings.width, height: settings.height, preset: settings.preset }, { width: 300, height: 120, preset: 'custom' });
    settings.lockAspect = false;
    updateLockedDimension(settings, 'height', 100);
    assert.equal(settings.width, 300);
});

test('validates unsafe output dimensions and invalid targets', () => {
    assert.deepEqual(validateOutputSettings({ unit: 'px', width: 200, height: 80, dpi: 300, targetEnabled: true, targetKb: 20, format: 'jpeg' }), []);
    assert.ok(validateOutputSettings({ unit: 'px', width: 20_000, height: 20_000, targetEnabled: true, targetKb: 0, format: 'gif' }).length >= 3);
});

test('batch validation enforces type, per-file, count and total memory limits', () => {
    const file = (name, type, size) => ({ name, type, size });
    const result = validateBatchFiles([], [file('photo.jpg', 'image/jpeg', 1000), file('bad.gif', 'image/gif', 1000)]);
    assert.deepEqual(result.accepted.map((item) => item.name), ['photo.jpg']);
    assert.match(result.errors[0], /not a supported/);
    assert.match(validateBatchFiles([], [file('large.jpg', 'image/jpeg', 26 * 1024 * 1024)]).errors[0], /25 MB/);
    assert.match(validateBatchFiles(Array.from({ length: 20 }, () => ({ bytes: 1 })), [file('extra.jpg', 'image/jpeg', 1000)]).errors[0], /up to 20/);
    assert.match(validateBatchFiles([{ bytes: 99 * 1024 * 1024 }], [file('extra.jpg', 'image/jpeg', 2 * 1024 * 1024)]).errors[0], /100 MB/);
    assert.match(validateSourcePixels(8000, 6000), /40 megapixel/);
    assert.match(validateSourcePixels(5000, 4000, 45_000_000), /60 megapixel/);
    assert.equal(validateSourcePixels(4000, 3000, 20_000_000), '');
});

test('crop movement and corner resize stay inside source bounds', () => {
    const crop = defaultCrop(100, 80);
    assert.deepEqual(moveCropRect(crop, 40, 20, 100, 80), crop);
    const inset = resizeCropRect(crop, 'se', -20, -10, 100, 80);
    assert.deepEqual(inset, { x: 0, y: 0, width: 80, height: 70 });
    assert.deepEqual(moveCropRect(inset, 50, 50, 100, 80), { x: 20, y: 10, width: 80, height: 70 });
});

test('contain and cover geometry preserve source proportions', () => {
    assert.deepEqual(fitRect(200, 100, 100, 100, 'contain'), { x: 0, y: 25, width: 100, height: 50, scale: 0.5 });
    assert.deepEqual(fitRect(200, 100, 100, 100, 'cover'), { x: -50, y: 0, width: 200, height: 100, scale: 1 });
});

test('target encoding selects the highest result below the requested bytes', async () => {
    const result = await findTargetEncoding(async (quality) => ({ size: Math.round(10_000 + (quality * 90_000)) }), 50_000);
    assert.equal(result.targetMet, true);
    assert.ok(result.blob.size <= 50_000 && result.blob.size > 49_500);
    assert.equal(result.warning, '');
});

test('target encoding returns a clear impossible-target warning without changing dimensions', async () => {
    const result = await findTargetEncoding(async (quality) => ({ size: 80_000 + Math.round(quality * 10_000) }), 50_000);
    assert.equal(result.targetMet, false);
    assert.match(result.warning, /not possible at these exact dimensions/);
    assert.equal(result.quality, 0.05);
});

test('download names are safe and use the selected extension', () => {
    assert.equal(outputFilename('My sign (final).PNG', 'webp'), 'My-sign-final-kdh.webp');
});

test('creates a dependency-free stored ZIP containing every batch filename', async () => {
    assert.equal(crc32(new TextEncoder().encode('123456789')), 0xcbf43926);
    const zip = await createStoredZip([
        { name: 'photo-kdh.jpg', blob: new Blob(['photo']) },
        { name: 'sign-kdh.png', blob: new Blob(['sign']) },
    ]);
    const bytes = new Uint8Array(await zip.arrayBuffer());
    const text = new TextDecoder().decode(bytes);
    assert.equal(new DataView(bytes.buffer).getUint32(0, true), 0x04034b50);
    assert.match(text, /photo-kdh\.jpg/);
    assert.match(text, /sign-kdh\.png/);
    assert.equal(new DataView(bytes.buffer).getUint32(bytes.length - 22, true), 0x06054b50);
});

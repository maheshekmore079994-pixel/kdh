import assert from 'node:assert/strict';
import test from 'node:test';
import {
    LIMITS,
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

test('formats byte counts the way operators read them', () => {
    assert.equal(formatBytes(512), '512 B');
    assert.equal(formatBytes(1536), '1.5 KB');
    assert.equal(formatBytes(204800), '200 KB');
    assert.equal(formatBytes(1572864), '1.50 MB');
});

test('validates the target size window', () => {
    assert.equal(validateTarget('').ok, false);
    assert.equal(validateTarget(5).ok, false);
    assert.equal(validateTarget(LIMITS.maxKb + 1).ok, false);
    assert.deepEqual(validateTarget('200'), { ok: true, kb: 200, message: '' });
});

test('accepts only PDFs under the size limit', () => {
    assert.equal(validateInput(null).ok, false);
    assert.equal(validateInput({ type: 'image/jpeg', name: 'a.jpg', size: 10 }).ok, false);
    assert.equal(validateInput({ type: '', name: 'scan.PDF', size: 10 }).ok, true);
    assert.equal(validateInput({ type: 'application/pdf', name: 'a.pdf', size: LIMITS.bytes + 1 }).ok, false);
});

test('dpi ladder respects the operator ceiling and never goes empty', () => {
    assert.deepEqual(dpiCandidates(150), [150, 120, 100, 72]);
    assert.deepEqual(dpiCandidates(50), [72]);
    assert.deepEqual(dpiCandidates(undefined), [200, 150, 120, 100, 72]);
});

test('render scale targets the dpi but caps huge pages', () => {
    assert.ok(Math.abs(renderScale(595, 842, 144) - 2) < 1e-9);
    assert.ok(Math.abs(renderScale(20000, 100, 200, 4000) - 0.2) < 1e-9);
});

test('bisection probes the midpoint quality rounded to two decimals', () => {
    assert.equal(midQuality(0.22, 0.92), 0.57);
    assert.equal(midQuality(0.5, 0.57), 0.54);
});

test('chooses the best fitting attempt or the smallest fallback', () => {
    const attempts = [
        { bytes: 900, dpi: 150, quality: 0.9 },
        { bytes: 480, dpi: 150, quality: 0.6 },
        { bytes: 300, dpi: 150, quality: 0.3 },
    ];
    assert.deepEqual(chooseAttempt(attempts, 500), { bytes: 480, dpi: 150, quality: 0.6, reached: true });
    assert.deepEqual(chooseAttempt(attempts, 100), { bytes: 300, dpi: 150, quality: 0.3, reached: false });
    assert.equal(chooseAttempt([], 100), null);
});

test('output filename is safe and keeps the suffix', () => {
    assert.equal(outputFilename('Aadhaar scan.pdf'), 'Aadhaar scan-compressed.pdf');
    assert.equal(outputFilename('con.pdf'), '_con-compressed.pdf');
    assert.equal(outputFilename('a/b:c?.PDF'), 'a_b_c_-compressed.pdf');
    assert.equal(outputFilename(''), 'document-compressed.pdf');
});

test('reports savings without going negative', () => {
    assert.deepEqual(savings(1000, 250), { saved: 750, pct: 75 });
    assert.deepEqual(savings(100, 120), { saved: 0, pct: 0 });
});

test('grayscale conversion keeps alpha and uses luminance', () => {
    const px = toGrayscale(new Uint8ClampedArray([255, 0, 0, 255, 0, 0, 255, 128]));
    assert.deepEqual(Array.from(px), [76, 76, 76, 255, 29, 29, 29, 128]);
});

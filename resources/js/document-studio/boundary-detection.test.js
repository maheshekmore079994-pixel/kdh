import test from 'node:test';
import assert from 'node:assert/strict';
import { detectDocumentBoundary } from './boundary-detection.js';

function insideConvex(point, corners) {
    let sign = 0;
    for (let index = 0; index < corners.length; index += 1) {
        const start = corners[index];
        const end = corners[(index + 1) % corners.length];
        const cross = ((end.x - start.x) * (point.y - start.y)) - ((end.y - start.y) * (point.x - start.x));
        if (Math.abs(cross) < 0.001) continue;
        if (!sign) sign = Math.sign(cross);
        else if (Math.sign(cross) !== sign) return false;
    }
    return true;
}

function photographedDocument(width, height, corners) {
    const pixels = new Uint8ClampedArray(width * height * 4);
    for (let y = 0; y < height; y += 1) {
        for (let x = 0; x < width; x += 1) {
            const index = ((y * width) + x) * 4;
            const texture = ((x * 7 + y * 11) % 13) - 6;
            const document = insideConvex({ x, y }, corners);
            const base = document ? 232 + Math.round((x / width) * 8) : 48 + Math.round((y / height) * 14);
            pixels[index] = Math.max(0, base + texture);
            pixels[index + 1] = Math.max(0, base + (document ? 2 : 8) + texture);
            pixels[index + 2] = Math.max(0, base + (document ? 5 : 12) + texture);
            pixels[index + 3] = 255;
        }
    }
    return pixels;
}

test('suggests a perspective document boundary from a realistic textured photo', () => {
    const width = 360;
    const height = 240;
    const expected = [{ x: 45, y: 30 }, { x: 318, y: 23 }, { x: 329, y: 211 }, { x: 34, y: 218 }];
    const result = detectDocumentBoundary(photographedDocument(width, height, expected), width, height);

    assert.equal(result.found, true, result.reason);
    assert.ok(result.confidence >= 0.62);
    result.corners.forEach((corner, index) => {
        assert.ok(Math.abs(corner.x - expected[index].x) <= 8, `corner ${index} x drifted: ${corner.x}`);
        assert.ok(Math.abs(corner.y - expected[index].y) <= 8, `corner ${index} y drifted: ${corner.y}`);
    });
});

test('fails safely on an image without a reliable boundary', () => {
    const width = 200;
    const height = 120;
    const pixels = new Uint8ClampedArray(width * height * 4);
    for (let index = 0; index < pixels.length; index += 4) {
        pixels[index] = 118;
        pixels[index + 1] = 121;
        pixels[index + 2] = 124;
        pixels[index + 3] = 255;
    }

    const result = detectDocumentBoundary(pixels, width, height);
    assert.equal(result.found, false);
    assert.deepEqual(result.corners, []);
    assert.match(result.reason, /boundary/i);
});

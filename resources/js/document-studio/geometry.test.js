import test from 'node:test';
import assert from 'node:assert/strict';
import { containAspectSize, cropDimensions, defaultCorners, effectiveDpi, enhanceRgba, printPixelSize, project, quadArea, rotateQuadClockwise, unitSquareToQuad, validateQuad, warpRgba } from './geometry.js';

test('default four corners preserve the complete source image', () => {
    const corners = defaultCorners(1000, 600);
    assert.deepEqual(corners, [{ x: 0, y: 0 }, { x: 999, y: 0 }, { x: 999, y: 599 }, { x: 0, y: 599 }]);
    assert.equal(validateQuad(corners, 1000, 600).valid, true);
    assert.ok(quadArea(corners) > 500_000);
    assert.deepEqual(cropDimensions([{ x: 0, y: 0 }, { x: 99, y: 0 }, { x: 99, y: 49 }, { x: 0, y: 49 }]), { width: 99, height: 49, aspect: 99 / 49 });
});

test('homography maps every output corner to the selected source corner', () => {
    const corners = [{ x: 20, y: 10 }, { x: 180, y: 20 }, { x: 160, y: 100 }, { x: 5, y: 90 }];
    const homography = unitSquareToQuad(corners);
    for (const [u, v, expected] of [[0, 0, corners[0]], [1, 0, corners[1]], [1, 1, corners[2]], [0, 1, corners[3]]]) {
        const actual = project(homography, u, v);
        assert.ok(Math.abs(actual.x - expected.x) < 1e-8);
        assert.ok(Math.abs(actual.y - expected.y) < 1e-8);
    }
});

test('perspective warp preserves a synthetic rectangular image exactly', () => {
    const width = 4;
    const height = 4;
    const source = new Uint8ClampedArray(width * height * 4);
    for (let index = 0; index < width * height; index += 1) {
        source[index * 4] = index;
        source[index * 4 + 1] = 50 + index;
        source[index * 4 + 2] = 100 + index;
        source[index * 4 + 3] = 255;
    }
    const warped = warpRgba(source, width, height, [{ x: 0, y: 0 }, { x: 3, y: 0 }, { x: 3, y: 3 }, { x: 0, y: 3 }], 4, 4);
    assert.deepEqual(warped, source);
});

test('perspective warp uses bilinear inverse mapping on a synthetic skewed crop', () => {
    const source = new Uint8ClampedArray(5 * 5 * 4);
    for (let y = 0; y < 5; y += 1) for (let x = 0; x < 5; x += 1) {
        const offset = ((y * 5) + x) * 4;
        source[offset] = x * 40;
        source[offset + 1] = y * 40;
        source[offset + 3] = 255;
    }
    const corners = [{ x: 1, y: 0 }, { x: 4, y: 1 }, { x: 3, y: 4 }, { x: 0, y: 3 }];
    const warped = warpRgba(source, 5, 5, corners, 3, 3);
    assert.deepEqual([...warped.slice(0, 4)], [40, 0, 0, 255]);
    assert.deepEqual([...warped.slice(-4)], [120, 160, 0, 255]);
    assert.ok(warped[(4 * 4)] > 60 && warped[(4 * 4)] < 100);
});

test('self-crossing, concave, outside and degenerate crops are rejected with actionable errors', () => {
    assert.match(validateQuad([{ x: 0, y: 0 }, { x: 10, y: 10 }, { x: 0, y: 10 }, { x: 10, y: 0 }], 20, 20).error, /non-crossing convex/);
    assert.match(validateQuad([{ x: 0, y: 0 }, { x: 10, y: 0 }, { x: 5, y: 2 }, { x: 0, y: 10 }], 20, 20).error, /non-crossing convex/);
    assert.match(validateQuad([{ x: -1, y: 0 }, { x: 10, y: 0 }, { x: 10, y: 10 }, { x: 0, y: 10 }], 20, 20).error, /inside/);
    assert.match(validateQuad([{ x: 1, y: 1 }, { x: 2, y: 1 }, { x: 2, y: 2 }, { x: 1, y: 2 }], 1000, 1000).error, /too small/);
});

test('quarter-turn rotation transforms corners into the rotated image bounds', () => {
    const corners = [{ x: 0, y: 0 }, { x: 99, y: 0 }, { x: 99, y: 49 }, { x: 0, y: 49 }];
    assert.deepEqual(rotateQuadClockwise(corners, 100, 50), [{ x: 0, y: 0 }, { x: 49, y: 0 }, { x: 49, y: 99 }, { x: 0, y: 99 }]);
    assert.equal(validateQuad(rotateQuadClockwise(corners, 100, 50), 50, 100).valid, true);
});

test('grayscale and Xerox enhancement preserve alpha and reset color is unchanged', () => {
    const source = new Uint8ClampedArray([30, 120, 220, 180, 240, 200, 50, 255]);
    assert.deepEqual(enhanceRgba(source, { mode: 'color', brightness: 0, contrast: 0 }), source);
    const grayscale = enhanceRgba(source, { mode: 'grayscale' });
    assert.equal(grayscale[0], grayscale[1]);
    assert.equal(grayscale[1], grayscale[2]);
    assert.equal(grayscale[3], 180);
    const xerox = enhanceRgba(source, { mode: 'xerox' });
    assert.equal(xerox[0], xerox[1]);
    assert.notEqual(xerox[0], grayscale[0]);
    assert.equal(xerox[7], 255);
});

test('print resolution targets 300 DPI without fabricating unavailable detail', () => {
    const rich = [{ x: 0, y: 0 }, { x: 1199, y: 0 }, { x: 1199, y: 759 }, { x: 0, y: 759 }];
    assert.ok(effectiveDpi(rich, 85.6, 54) > 300);
    const richSize = printPixelSize(rich, 85.6, 54);
    assert.deepEqual(richSize, { width: 1008, height: 638, dpi: 300, targetDpi: 300, limited: false });
    assert.ok(Math.abs((richSize.width / richSize.height) - cropDimensions(rich).aspect) < 0.002);
    const poor = [{ x: 0, y: 0 }, { x: 399, y: 0 }, { x: 399, y: 249 }, { x: 0, y: 249 }];
    const limited = printPixelSize(poor, 85.6, 54);
    assert.equal(limited.limited, true);
    assert.ok(limited.dpi < 300);
    assert.ok(limited.width <= 400 && limited.height <= 250);
});

test('mismatched source ratios are contained inside fixed print sizes without stretching', () => {
    assert.deepEqual(containAspectSize(2, 85.6, 54), { width: 85.6, height: 42.8 });
    assert.deepEqual(containAspectSize(0.5, 85.6, 54), { width: 27, height: 54 });

    const wide = [{ x: 0, y: 0 }, { x: 1999, y: 0 }, { x: 1999, y: 999 }, { x: 0, y: 999 }];
    const tall = [{ x: 0, y: 0 }, { x: 499, y: 0 }, { x: 499, y: 999 }, { x: 0, y: 999 }];
    const wideOutput = printPixelSize(wide, 85.6, 54);
    const tallOutput = printPixelSize(tall, 85.6, 54);
    assert.ok(Math.abs((wideOutput.width / wideOutput.height) - 2) < 0.002);
    assert.ok(Math.abs((tallOutput.width / tallOutput.height) - 0.5) < 0.002);
    assert.ok(wideOutput.height < Math.round((54 / 25.4) * 300));
    assert.ok(tallOutput.width < Math.round((85.6 / 25.4) * 300));
});

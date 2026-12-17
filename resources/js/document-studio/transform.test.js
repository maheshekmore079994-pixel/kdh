import test from 'node:test';
import assert from 'node:assert/strict';
import { clientToViewport, createEditorTransform, hitTestCrop, imageToViewport, moveCrop, rotateCorners, viewportToImage } from './transform.js';

test('wide and tall images keep safe fit clearance with reversible coordinates', () => {
    for (const [width, height] of [[1600, 400], [400, 1600]]) {
        const transform = createEditorTransform({ viewportWidth: 800, viewportHeight: 600, imageWidth: width, imageHeight: height });
        const source = { x: width * 0.37, y: height * 0.63 };
        const viewport = imageToViewport(source, transform);
        const roundTrip = viewportToImage(viewport, transform);
        assert.ok(Math.abs(roundTrip.x - source.x) < 1e-9);
        assert.ok(Math.abs(roundTrip.y - source.y) < 1e-9);
        assert.ok(transform.x > 0 || transform.y > 0, 'object-fit containment must expose letterboxing');
        assert.ok(transform.x >= 20 - 1e-9);
        assert.ok(transform.y >= 20 - 1e-9);
        assert.ok(transform.x + transform.width <= 780 + 1e-9);
        assert.ok(transform.y + transform.height <= 580 + 1e-9);
    }
});

test('fit clearance is configurable without changing coordinate accuracy', () => {
    const transform = createEditorTransform({ viewportWidth: 500, viewportHeight: 400, imageWidth: 500, imageHeight: 400, padding: 24 });
    assert.equal(transform.padding, 24);
    assert.equal(transform.x, 30);
    assert.equal(transform.y, 24);
    assert.deepEqual(viewportToImage(imageToViewport({ x: 499, y: 399 }, transform), transform), { x: 499, y: 399 });
});

test('client coordinates account for scaled element bounds and device-independent viewport pixels', () => {
    assert.deepEqual(clientToViewport({ x: 450, y: 275 }, { left: 50, top: 25, width: 800, height: 500 }, 400, 250), { x: 200, y: 125 });
});

test('zoom and pan remain part of the same exact image transform', () => {
    const transform = createEditorTransform({ viewportWidth: 900, viewportHeight: 500, imageWidth: 1200, imageHeight: 800, zoom: 2, panX: 35, panY: -20 });
    const point = { x: 333, y: 222 };
    const roundTrip = viewportToImage(imageToViewport(point, transform), transform);
    assert.ok(Math.abs(roundTrip.x - point.x) < 1e-9);
    assert.ok(Math.abs(roundTrip.y - point.y) < 1e-9);
});

test('hit testing distinguishes corners, edges, frame and outside using stable CSS-pixel radii', () => {
    const transform = createEditorTransform({ viewportWidth: 500, viewportHeight: 400, imageWidth: 500, imageHeight: 400, padding: 0 });
    const corners = [{ x: 50, y: 50 }, { x: 450, y: 50 }, { x: 450, y: 350 }, { x: 50, y: 350 }];
    assert.deepEqual(hitTestCrop(corners, transform, { x: 55, y: 55 }), { type: 'corner', index: 0 });
    assert.deepEqual(hitTestCrop(corners, transform, { x: 250, y: 54 }), { type: 'edge', index: 0 });
    assert.deepEqual(hitTestCrop(corners, transform, { x: 250, y: 200 }), { type: 'frame' });
    assert.deepEqual(hitTestCrop(corners, transform, { x: 10, y: 10 }), { type: 'none' });
});

test('corner, edge and frame movement stay inside the source image', () => {
    const corners = [{ x: 10, y: 10 }, { x: 90, y: 10 }, { x: 90, y: 70 }, { x: 10, y: 70 }];
    assert.deepEqual(moveCrop(corners, { type: 'corner', index: 0 }, -50, -50, 100, 80)[0], { x: 0, y: 0 });
    const edge = moveCrop(corners, { type: 'edge', index: 1 }, 50, 0, 100, 80);
    assert.equal(edge[1].x, 99);
    assert.equal(edge[2].x, 99);
    const frame = moveCrop(corners, { type: 'frame' }, 50, 50, 100, 80);
    assert.equal(Math.max(...frame.map((point) => point.x)), 99);
    assert.equal(Math.max(...frame.map((point) => point.y)), 79);
});

test('temporary clockwise and counter-clockwise rotation preserves coordinates and dimensions', () => {
    const original = [{ x: 0, y: 0 }, { x: 99, y: 0 }, { x: 99, y: 49 }, { x: 0, y: 49 }];
    const clockwise = rotateCorners(original, 100, 50, 1);
    assert.equal(clockwise.width, 50);
    assert.equal(clockwise.height, 100);
    const restored = rotateCorners(clockwise.corners, clockwise.width, clockwise.height, -1);
    assert.deepEqual(restored.corners, original);
});

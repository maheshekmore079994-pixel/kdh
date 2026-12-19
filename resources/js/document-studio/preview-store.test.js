import test from 'node:test';
import assert from 'node:assert/strict';
import { coordinateScale } from './preview-store.js';

test('reduced preview mapping keeps whole-image corners inside the pixel coordinate extent', () => {
    const sourceWidth = 2400;
    const reducedWidth = 1600;
    const scale = coordinateScale(sourceWidth, reducedWidth);

    assert.equal((sourceWidth - 1) * scale, reducedWidth - 1);
    assert.equal(0 * scale, 0);
});

test('single-pixel sources use a stable identity scale', () => {
    assert.equal(coordinateScale(1, 2), 1);
});

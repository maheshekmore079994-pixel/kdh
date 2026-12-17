import assert from 'node:assert/strict';
import { createSourceCanvasStore } from './source-store.js';

const rawSide = { loaded: false };
const writes = [];
const side = new Proxy(rawSide, {
    set(target, property, value) {
        writes.push([property, value]);
        return Reflect.set(target, property, value);
    },
});
const store = createSourceCanvasStore((value) => value === side ? rawSide : value);
const firstCanvas = { id: 'front-v1' };
const replacementCanvas = { id: 'front-v2' };

store.set(side, firstCanvas);
assert.equal(side.loaded, true, 'loading must update reactive state through the proxy');
assert.equal(store.get(side), firstCanvas, 'the raw canvas must remain available outside reactive state');
assert.deepEqual(writes.at(-1), ['loaded', true]);
assert.equal('sourceCanvas' in rawSide, false, 'DOM canvas objects must not be added to Alpine state');

store.set(side, replacementCanvas);
assert.equal(store.get(side), replacementCanvas, 'replacement must atomically use the latest canvas');

store.clear(side);
assert.equal(side.loaded, false, 'clearing must update reactive state through the proxy');
assert.equal(store.get(side), null, 'clearing must release the raw canvas reference');
assert.deepEqual(writes.at(-1), ['loaded', false]);

console.log('Document Studio source store tests passed.');

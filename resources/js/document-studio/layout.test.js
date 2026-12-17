import test from 'node:test';
import assert from 'node:assert/strict';
import { fitAspectToPage, packDocumentCards, placementInsidePage, placementsOverlap } from './layout.js';

function assertSafe(result) {
    assert.deepEqual(result.errors, []);
    for (const page of result.pages) {
        page.placements.forEach((item) => assert.equal(placementInsidePage(item, page), true));
        for (let first = 0; first < page.placements.length; first += 1) for (let second = first + 1; second < page.placements.length; second += 1) {
            assert.equal(placementsOverlap(page.placements[first], page.placements[second]), false);
        }
    }
}

test('pairs front and back adjacently with exact nominal ID-1 dimensions', () => {
    const result = packDocumentCards({ orientation: 'portrait', margin: 8, horizontalGap: 4, verticalGap: 4, width: 85.6, height: 54, copies: 2, mode: 'pair', availableSides: ['front', 'back'] });
    assertSafe(result);
    assert.equal(result.pages.length, 1);
    assert.equal(result.totalItems, 4);
    assert.deepEqual(result.pages[0].placements.map(({ side, copy, width, height }) => ({ side, copy, width, height })), [
        { side: 'front', copy: 1, width: 85.6, height: 54 }, { side: 'back', copy: 1, width: 85.6, height: 54 },
        { side: 'front', copy: 2, width: 85.6, height: 54 }, { side: 'back', copy: 2, width: 85.6, height: 54 },
    ]);
});

test('stacked front and back remain grouped with exact physical dimensions', () => {
    const result = packDocumentCards({ orientation: 'portrait', margin: 8, horizontalGap: 4, verticalGap: 5, width: 85.6, height: 54, copies: 2, mode: 'pair', arrangement: 'stacked', availableSides: ['front', 'back'] });
    assertSafe(result);
    const [front, back] = result.pages[0].placements;
    assert.equal(front.x, back.x);
    assert.equal(back.y, front.y + 59);
    assert.equal(front.width, 85.6);
    assert.equal(back.height, 54);
});

test('general document aspect is preserved while fitting inside either A4 orientation', () => {
    for (const orientation of ['portrait', 'landscape']) {
        for (const aspect of [0.2, 0.707, 1.414, 4]) {
            const fitted = fitAspectToPage(aspect, orientation, 8);
            assert.ok(Math.abs((fitted.width / fitted.height) - aspect) < 1e-10);
            const paper = orientation === 'portrait' ? { width: 210, height: 297 } : { width: 297, height: 210 };
            assert.ok(fitted.width <= paper.width - 16 + 1e-10);
            assert.ok(fitted.height <= paper.height - 16 + 1e-10);
        }
    }
    assert.throws(() => fitAspectToPage(0, 'portrait', 8), /valid printable area/);
});

test('one available side works in pair mode and can repeat across pages', () => {
    const result = packDocumentCards({ orientation: 'portrait', margin: 10, horizontalGap: 3, verticalGap: 3, width: 90, height: 120, copies: 7, mode: 'pair', availableSides: ['front'] });
    assertSafe(result);
    assert.ok(result.pages.length > 1);
    assert.equal(result.totalItems, 7);
    assert.ok(result.pages.flatMap((page) => page.placements).every((item) => item.side === 'front'));
});

test('front-only and back-only modes select the requested side', () => {
    for (const mode of ['front', 'back']) {
        const result = packDocumentCards({ orientation: 'landscape', margin: 8, horizontalGap: 4, verticalGap: 4, width: 85.6, height: 54, copies: 5, mode, availableSides: ['front', 'back'] });
        assertSafe(result);
        assert.equal(result.paper.width, 297);
        assert.equal(result.paper.height, 210);
        assert.ok(result.pages.flatMap((page) => page.placements).every((item) => item.side === mode));
    }
});

test('custom general-document dimensions overflow to extra A4 pages without clipping', () => {
    const result = packDocumentCards({ orientation: 'portrait', margin: 8, horizontalGap: 3, verticalGap: 3, width: 180, height: 110, copies: 6, mode: 'front', availableSides: ['front'] });
    assertSafe(result);
    assert.equal(result.pages.length, 3);
    assert.equal(result.pages.flatMap((page) => page.placements).length, 6);
});

test('invalid dimensions, counts, margins and missing sides are rejected', () => {
    const result = packDocumentCards({ orientation: 'portrait', margin: -1, horizontalGap: -1, verticalGap: -1, width: 0, height: 0, copies: 1.5, mode: 'pair', availableSides: [] });
    assert.ok(result.errors.length >= 7);
    assert.equal(result.pages.length, 0);
    assert.equal(result.totalItems, 0);
});

test('a requested unavailable side and an oversized pair return actionable errors', () => {
    const unavailable = packDocumentCards({ orientation: 'portrait', margin: 8, horizontalGap: 4, verticalGap: 4, width: 85.6, height: 54, copies: 1, mode: 'back', availableSides: ['front'] });
    assert.match(unavailable.errors.join(' '), /back image/);
    assert.equal(unavailable.totalItems, 0);
    const oversized = packDocumentCards({ orientation: 'portrait', margin: 8, horizontalGap: 4, verticalGap: 4, width: 100, height: 54, copies: 1, mode: 'pair', availableSides: ['front', 'back'] });
    assert.match(oversized.errors.join(' '), /pair does not fit/);
});

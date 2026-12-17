import test from 'node:test';
import assert from 'node:assert/strict';
import { A4, applyPhotoPreset, DAILY_SHEET_SETTINGS, dailyPhotoRows, fitPreviewScale, PHOTO_PRESETS, swapPhotoDimensions, estimatePrintDpi, isPlacementInsidePage, packAuto, packMixed, placementsOverlap, printQuality } from './layout.js';

function assertSafe(result) {
    assert.deepEqual(result.errors, []);
    for (const page of result.pages) {
        for (const item of page.placements) assert.equal(isPlacementInsidePage(item, page), true);
        for (let first = 0; first < page.placements.length; first += 1) {
            for (let second = first + 1; second < page.placements.length; second += 1) {
                assert.equal(placementsOverlap(page.placements[first], page.placements[second]), false);
            }
        }
    }
}

test('uses exact A4 physical dimensions in both orientations', () => {
    assert.deepEqual(A4.portrait, { width: 210, height: 297 });
    assert.deepEqual(A4.landscape, { width: 297, height: 210 });

    const portrait = packAuto({ orientation: 'portrait', margin: 8, horizontalGap: 3, verticalGap: 3, width: 35, height: 45, copies: 1 });
    const landscape = packAuto({ orientation: 'landscape', margin: 8, horizontalGap: 3, verticalGap: 3, width: 35, height: 45, copies: 1 });
    assert.deepEqual(portrait.paper, { width: 210, height: 297, orientation: 'portrait' });
    assert.deepEqual(landscape.paper, { width: 297, height: 210, orientation: 'landscape' });
});

test('fit preview keeps the entire sheet inside its viewport in either orientation', () => {
    const pixelsPerMm = 96 / 25.4;
    for (const [orientation, width, height] of [
        ['portrait', 500, 480], ['landscape', 500, 480],
        ['portrait', 280, 650], ['landscape', 280, 650],
    ]) {
        const zoom = fitPreviewScale(orientation, width, height);
        assert.ok(A4[orientation].width * pixelsPerMm * zoom <= width);
        assert.ok(A4[orientation].height * pixelsPerMm * zoom <= height);
        assert.ok(zoom > 0 && zoom <= 1);
    }
    assert.equal(fitPreviewScale('portrait', 2000, 2000), 1);
    assert.equal(fitPreviewScale('portrait', 0, 0), 0.5);
});

test('auto packs passport copies deterministically and centers each line', () => {
    const result = packAuto({
        orientation: 'portrait', margin: 8, horizontalGap: 3, verticalGap: 3,
        photoId: 'person-a', width: 35, height: 45, copies: 8,
    });

    assertSafe(result);
    assert.equal(result.pages.length, 1);
    assert.equal(result.pages[0].placements.length, 8);
    assert.equal(result.pages[0].placements[0].x, 11.5);
    assert.equal(result.pages[0].placements[5].x, 49.5);
    assert.equal(result.pages[0].placements[5].y, 56);
});

test('auto pack continues excess copies onto additional pages', () => {
    const result = packAuto({ orientation: 'portrait', margin: 10, horizontalGap: 2, verticalGap: 2, width: 50.8, height: 50.8, copies: 31 });

    assertSafe(result);
    assert.equal(result.pages.length, 3);
    assert.deepEqual(result.pages.map((page) => page.placements.length), [15, 15, 1]);
});

test('mixed rows support independent photos, sizes, copy counts and gaps', () => {
    const result = packMixed({
        orientation: 'portrait', margin: 8, horizontalGap: 3, verticalGap: 3,
        rows: [
            { id: 'large', photoId: 'a', width: 90, height: 55, copies: 2, horizontalGap: 4, rowGap: 6 },
            { id: 'medium', photoId: 'b', width: 42, height: 45, copies: 4, horizontalGap: 2, rowGap: 5 },
            { id: 'small', photoId: 'c', width: 22, height: 30, copies: 8, horizontalGap: 1, rowGap: 3 },
        ],
    });

    assertSafe(result);
    assert.equal(result.totalCopies, 14);
    assert.equal(result.pages.length, 1);
    assert.deepEqual(result.pages[0].placements.map((item) => item.photoId), [
        'a', 'a', 'b', 'b', 'b', 'b', 'c', 'c', 'c', 'c', 'c', 'c', 'c', 'c',
    ]);
    assert.equal(result.pages[0].placements[2].y, 69);
    assert.equal(result.pages[0].placements[6].y, 119);
});

test('a mixed row wraps and later rows preserve order', () => {
    const result = packMixed({
        orientation: 'landscape', margin: 5, horizontalGap: 2, verticalGap: 4,
        rows: [
            { id: 'first', photoId: 'a', width: 70, height: 40, copies: 7, rowGap: 8 },
            { id: 'second', photoId: 'b', width: 40, height: 30, copies: 2 },
        ],
    });

    assertSafe(result);
    assert.equal(result.pages[0].placements.filter((item) => item.rowId === 'first').length, 7);
    assert.equal(result.pages[0].placements.at(-1).rowId, 'second');
    assert.equal(result.pages[0].placements.at(-1).y, 97);
});

test('mixed rows overflow whole lines onto new pages without clipping', () => {
    const result = packMixed({
        orientation: 'portrait', margin: 10, horizontalGap: 2, verticalGap: 4,
        rows: [
            { id: 'one', photoId: 'a', width: 60, height: 80, copies: 6 },
            { id: 'two', photoId: 'b', width: 45, height: 60, copies: 8 },
        ],
    });

    assertSafe(result);
    assert.ok(result.pages.length > 1);
    assert.equal(result.pages.flatMap((page) => page.placements).length, 14);
});

test('rejects a photo larger than the available page area', () => {
    const result = packAuto({ orientation: 'portrait', margin: 8, horizontalGap: 3, verticalGap: 3, width: 200, height: 290, copies: 1 });

    assert.equal(result.pages.length, 0);
    assert.match(result.errors[0], /does not fit/);
});

test('rejects invalid dimensions, counts, gaps and empty mixed sheets', () => {
    const invalid = packAuto({ orientation: 'portrait', margin: -1, horizontalGap: -2, verticalGap: -3, width: 0, height: 'x', copies: 1.5 });
    assert.ok(invalid.errors.length >= 6);

    const empty = packMixed({ orientation: 'portrait', margin: 8, horizontalGap: 3, verticalGap: 3, rows: [] });
    assert.deepEqual(empty.errors, ['Add at least one mixed row.']);
});

test('preserves crop metadata on every generated placement', () => {
    const result = packAuto({
        orientation: 'portrait', margin: 8, horizontalGap: 3, verticalGap: 3,
        width: 35, height: 45, copies: 2, photoId: 'person', fit: 'contain',
        zoom: 1.4, positionX: 20, positionY: 80, rotation: 90,
    });

    assertSafe(result);
    assert.deepEqual(
        result.pages[0].placements.map(({ photoId, fit, zoom, positionX, positionY, rotation }) => ({ photoId, fit, zoom, positionX, positionY, rotation })),
        Array(2).fill({ photoId: 'person', fit: 'contain', zoom: 1.4, positionX: 20, positionY: 80, rotation: 90 }),
    );
});


test('estimates effective print DPI without resizing the source image', () => {
    const photo = { width: 1333, height: 2000 };
    const dpi = estimatePrintDpi(photo, { width: 35, height: 45, zoom: 1, rotation: 0 });

    assert.ok(dpi > 900);
    assert.deepEqual(printQuality(dpi), { label: 'Excellent', tone: 'good', dpi });
    assert.equal(printQuality(250).label, 'Good');
    assert.equal(printQuality(200).label, 'Fair');
    assert.equal(printQuality(150).label, 'Low');
});

test('quality estimate accounts for zoom crop and quarter-turn rotation', () => {
    const photo = { width: 1200, height: 1800 };
    const normal = estimatePrintDpi(photo, { width: 35, height: 45, zoom: 1, rotation: 0 });
    const zoomed = estimatePrintDpi(photo, { width: 35, height: 45, zoom: 2, rotation: 0 });
    const rotated = estimatePrintDpi(photo, { width: 35, height: 45, zoom: 1, rotation: 90 });

    assert.equal(zoomed, Math.floor(normal / 2));
    assert.ok(rotated > 0);
});

test('photo preset catalogue uses exact physical sizes and unique keys', () => {
    assert.equal(new Set(PHOTO_PRESETS.map((p) => p.key)).size, PHOTO_PRESETS.length);
    for (const [key, width, height] of [
        ['passport', 35, 45], ['pan', 25, 35], ['stamp', 20, 25],
        ['2x2', 50.8, 50.8], ['4r', 101.6, 152.4], ['id-card', 85.6, 53.98],
    ]) {
        const target = { copies: 4, photoId: 'original' };
        applyPhotoPreset(target, key);
        assert.deepEqual(target, { copies: 4, photoId: 'original', preset: key, width, height });
    }
});

test('custom size preserves current dimensions and swap does not affect other rows', () => {
    const first = { preset: '4r', width: 101.6, height: 152.4, copies: 2 };
    const second = { preset: 'passport', width: 35, height: 45, copies: 8 };
    swapPhotoDimensions(first);
    assert.deepEqual([first.width, first.height], [152.4, 101.6]);
    applyPhotoPreset(first, 'custom');
    assert.deepEqual(first, { preset: 'custom', width: 152.4, height: 101.6, copies: 2 });
    assert.deepEqual(second, { preset: 'passport', width: 35, height: 45, copies: 8 });
    applyPhotoPreset(first, 'unknown');
    assert.equal(first.preset, 'custom');
});

test('mixed photo presets fit a single A4 sheet with independent row sizes', () => {
    const rows = [{ id: 'a', copies: 2 }, { id: 'b', copies: 4 }, { id: 'c', copies: 8 }];
    applyPhotoPreset(rows[0], '2r');
    applyPhotoPreset(rows[1], 'passport');
    applyPhotoPreset(rows[2], 'stamp');
    const result = packMixed({ orientation: 'portrait', margin: 8, horizontalGap: 3, verticalGap: 3, rows });
    assertSafe(result);
    assert.equal(result.pages.length, 1);
    assert.equal(result.totalCopies, 14);
});

test('daily sheet packs two passport lines, three PAN lines and three stamp lines on one A4 portrait page', () => {
    const rows = dailyPhotoRows('person').map((row, index) => ({ ...row, id: String(index) }));
    const result = packMixed({ ...DAILY_SHEET_SETTINGS, rows });
    assertSafe(result);
    assert.equal(result.pages.length, 1);
    assert.equal(result.totalCopies, 55);
    assert.equal(result.pages[0].placements.length, 55);
    assert.deepEqual(rows.map((row) => [row.preset, row.copies]), [
        ['passport', 10], ['pan', 21], ['stamp', 24],
    ]);
    assert.ok(rows.every((row) => row.photoId === 'person'));
    assert.ok(rows.every((row, index) => index === 0 || row.height <= rows[index - 1].height));
    const lines = new Map();
    for (const item of result.pages[0].placements) {
        const line = lines.get(item.y) ?? [];
        line.push(item);
        lines.set(item.y, line);
        assert.ok(item.x >= DAILY_SHEET_SETTINGS.margin);
        assert.ok(item.x + item.width <= A4.portrait.width - DAILY_SHEET_SETTINGS.margin);
        assert.ok(item.y >= DAILY_SHEET_SETTINGS.margin);
        assert.ok(item.y + item.height <= A4.portrait.height - DAILY_SHEET_SETTINGS.margin);
        assert.equal(item.photoId, 'person');
    }
    assert.deepEqual([...lines.entries()].map(([y, line]) => [y, line.length, line[0].width, line[0].height]), [
        [8, 5, 35, 45], [54.5, 5, 35, 45],
        [101, 7, 25, 35], [137.5, 7, 25, 35], [174, 7, 25, 35],
        [210.5, 8, 20, 25], [237, 8, 20, 25], [263.5, 8, 20, 25],
    ]);
    rows[0].copies = 1;
    assert.equal(dailyPhotoRows('another')[0].copies, 10);
    assert.equal(dailyPhotoRows('another')[0].photoId, 'another');
});

export const A4 = Object.freeze({
    portrait: Object.freeze({ width: 210, height: 297 }),
    landscape: Object.freeze({ width: 297, height: 210 }),
});

// Preview-only scale: CSS physical units use 96 CSS pixels per inch.
export function fitPreviewScale(orientation, availableWidth, availableHeight) {
    const paper = orientation === 'landscape' ? A4.landscape : A4.portrait;
    if (!(availableWidth > 0 && availableHeight > 0)) return 0.5;
    const pixelsPerMm = 96 / 25.4;
    const scale = Math.min(1, availableWidth / (paper.width * pixelsPerMm), availableHeight / (paper.height * pixelsPerMm));

    // Round down to prevent a fractional-pixel overflow in the scroll container.
    return Math.max(0.01, Math.floor(scale * 100) / 100);
}

// Physical print sizes, not digital-upload specifications. Studio sizes are conventions.
// Width and height are millimetres; inch sizes use the exact 25.4 mm conversion.
export const PHOTO_PRESETS = Object.freeze([
    Object.freeze({ key: 'stamp', label: 'Stamp Size (20 × 25 mm)', width: 20, height: 25 }),
    Object.freeze({ key: 'pan', label: 'PAN Application Photo (25 × 35 mm)', width: 25, height: 35 }),
    Object.freeze({ key: 'passport', label: 'Passport – India (35 × 45 mm)', width: 35, height: 45 }),
    Object.freeze({ key: 'large-passport', label: 'Large Passport / Studio (40 × 50 mm)', width: 40, height: 50 }),
    Object.freeze({ key: '2x2', label: 'US Visa / 2 × 2 inch', width: 50.8, height: 50.8 }),
    Object.freeze({ key: 'wallet', label: 'Wallet Photo (2 × 3 inch)', width: 50.8, height: 76.2 }),
    Object.freeze({ key: '2r', label: '2R – Small (2.5 × 3.5 inch)', width: 63.5, height: 88.9 }),
    Object.freeze({ key: '3r', label: '3R – Medium (3.5 × 5 inch)', width: 88.9, height: 127 }),
    Object.freeze({ key: '4r', label: '4R – Postcard (4 × 6 inch)', width: 101.6, height: 152.4 }),
    Object.freeze({ key: '5r', label: '5R – Large (5 × 7 inch)', width: 127, height: 177.8 }),
    Object.freeze({ key: '6r', label: '6R – Large (6 × 8 inch)', width: 152.4, height: 203.2 }),
    Object.freeze({ key: 'id-card', label: 'PVC / ID Card (CR80)', width: 85.6, height: 53.98 }),
    Object.freeze({ key: 'a6', label: 'A6 Photo (105 × 148 mm)', width: 105, height: 148 }),
    Object.freeze({ key: 'a5', label: 'A5 Photo (148 × 210 mm)', width: 148, height: 210 }),
]);

export function applyPhotoPreset(target, key) {
    if (key === 'custom') {
        target.preset = 'custom';
        return;
    }

    const preset = PHOTO_PRESETS.find((item) => item.key === key);
    if (!preset) return;
    target.preset = preset.key;
    target.width = preset.width;
    target.height = preset.height;
}

// KDH daily counter template: two passport lines, three PAN lines and three stamp lines.
export const DAILY_SHEET_SETTINGS = Object.freeze({
    orientation: 'portrait', margin: 8, horizontalGap: 3, verticalGap: 1.5,
});

export function dailyPhotoRows(photoId = '') {
    return [
        ['passport', 10], ['pan', 21], ['stamp', 24],
    ].map(([preset, copies]) => {
        const row = { photoId, copies };
        applyPhotoPreset(row, preset);
        return row;
    });
}

export function swapPhotoDimensions(target) {
    [target.width, target.height] = [target.height, target.width];
}

const EPSILON = 0.0001;

function number(value) {
    const parsed = Number(value);

    return Number.isFinite(parsed) ? parsed : NaN;
}

function positiveInteger(value) {
    const parsed = number(value);

    return Number.isInteger(parsed) && parsed > 0 ? parsed : NaN;
}

function createPage(size) {
    return { width: size.width, height: size.height, placements: [] };
}

function commonSettings(options) {
    const orientation = options.orientation === 'landscape' ? 'landscape' : 'portrait';
    const size = A4[orientation];
    const margin = number(options.margin);
    const horizontalGap = number(options.horizontalGap);
    const verticalGap = number(options.verticalGap);
    const errors = [];

    if (!Number.isFinite(margin) || margin < 0) errors.push('Outer margin must be zero or greater.');
    if (!Number.isFinite(horizontalGap) || horizontalGap < 0) errors.push('Horizontal gap must be zero or greater.');
    if (!Number.isFinite(verticalGap) || verticalGap < 0) errors.push('Vertical gap must be zero or greater.');

    const usableWidth = size.width - (margin * 2);
    const usableHeight = size.height - (margin * 2);

    if (Number.isFinite(margin) && (usableWidth <= 0 || usableHeight <= 0)) {
        errors.push('Outer margin leaves no printable area on the A4 sheet.');
    }

    return { orientation, size, margin, horizontalGap, verticalGap, usableWidth, usableHeight, errors };
}

function rowValues(row, position) {
    const width = number(row.width);
    const height = number(row.height);
    const copies = positiveInteger(row.copies);
    const horizontalGap = row.horizontalGap === '' || row.horizontalGap === null || row.horizontalGap === undefined
        ? null
        : number(row.horizontalGap);
    const rowGap = row.rowGap === '' || row.rowGap === null || row.rowGap === undefined
        ? null
        : number(row.rowGap);
    const errors = [];
    const label = `Row ${position + 1}`;

    if (!Number.isFinite(width) || width <= 0) errors.push(`${label}: width must be greater than zero.`);
    if (!Number.isFinite(height) || height <= 0) errors.push(`${label}: height must be greater than zero.`);
    if (!Number.isFinite(copies)) errors.push(`${label}: copies must be a whole number greater than zero.`);
    if (horizontalGap !== null && (!Number.isFinite(horizontalGap) || horizontalGap < 0)) errors.push(`${label}: horizontal gap must be zero or greater.`);
    if (rowGap !== null && (!Number.isFinite(rowGap) || rowGap < 0)) errors.push(`${label}: row gap must be zero or greater.`);

    return { width, height, copies, horizontalGap, rowGap, errors };
}

function placement(row, x, y, width, height, copy, rowIndex) {
    return {
        rowId: row.id,
        rowIndex,
        photoId: row.photoId || null,
        copy,
        x,
        y,
        width,
        height,
        fit: row.fit || 'cover',
        zoom: number(row.zoom) || 1,
        positionX: Number.isFinite(number(row.positionX)) ? number(row.positionX) : 50,
        positionY: Number.isFinite(number(row.positionY)) ? number(row.positionY) : 50,
        rotation: number(row.rotation) || 0,
    };
}

function result(pages, errors, warnings, totalCopies, size, orientation) {
    return {
        pages: errors.length ? [] : pages,
        errors,
        warnings,
        totalCopies,
        paper: { ...size, orientation },
    };
}

export function estimatePrintDpi(photo, target) {
    const widthMm = number(target?.width);
    const heightMm = number(target?.height);
    if (!photo || !Number.isFinite(widthMm) || !Number.isFinite(heightMm) || widthMm <= 0 || heightMm <= 0) return null;

    const quarterTurn = Math.abs(number(target?.rotation) || 0) % 180 === 90;
    const sourceWidth = quarterTurn ? number(photo.height) : number(photo.width);
    const sourceHeight = quarterTurn ? number(photo.width) : number(photo.height);
    if (!Number.isFinite(sourceWidth) || !Number.isFinite(sourceHeight) || sourceWidth <= 0 || sourceHeight <= 0) return null;

    const zoom = Math.max(1, number(target?.zoom) || 1);
    const widthInches = widthMm / 25.4;
    const heightInches = heightMm / 25.4;

    return Math.floor(Math.min(sourceWidth / widthInches, sourceHeight / heightInches) / zoom);
}

export function printQuality(dpi) {
    if (!Number.isFinite(dpi)) return null;
    if (dpi >= 300) return { label: 'Excellent', tone: 'good', dpi };
    if (dpi >= 240) return { label: 'Good', tone: 'good', dpi };
    if (dpi >= 180) return { label: 'Fair', tone: 'warn', dpi };

    return { label: 'Low', tone: 'bad', dpi };
}

export function packAuto(options) {
    const settings = commonSettings(options);
    const row = {
        id: options.id || 'auto',
        photoId: options.photoId,
        width: options.width,
        height: options.height,
        copies: options.copies,
        fit: options.fit,
        zoom: options.zoom,
        positionX: options.positionX,
        positionY: options.positionY,
        rotation: options.rotation,
    };
    const values = rowValues(row, 0);
    const errors = [...settings.errors, ...values.errors];
    const warnings = settings.margin < 5 ? ['Margins under 5 mm may exceed some printers\' printable area.'] : [];

    if (errors.length) return result([], errors, warnings, 0, settings.size, settings.orientation);
    if (values.width > settings.usableWidth + EPSILON || values.height > settings.usableHeight + EPSILON) {
        errors.push('The selected photo size does not fit inside the printable A4 area.');

        return result([], errors, warnings, values.copies, settings.size, settings.orientation);
    }

    const columns = Math.max(1, Math.floor((settings.usableWidth + settings.horizontalGap + EPSILON) / (values.width + settings.horizontalGap)));
    const rows = Math.max(1, Math.floor((settings.usableHeight + settings.verticalGap + EPSILON) / (values.height + settings.verticalGap)));
    const capacity = columns * rows;
    const pages = [];
    let produced = 0;

    while (produced < values.copies) {
        const page = createPage(settings.size);
        const onPage = Math.min(capacity, values.copies - produced);
        let pageCopy = 0;

        while (pageCopy < onPage) {
            const lineCopies = Math.min(columns, onPage - pageCopy);
            const lineWidth = (lineCopies * values.width) + ((lineCopies - 1) * settings.horizontalGap);
            const startX = settings.margin + ((settings.usableWidth - lineWidth) / 2);
            const line = Math.floor(pageCopy / columns);
            const y = settings.margin + (line * (values.height + settings.verticalGap));

            for (let column = 0; column < lineCopies; column += 1) {
                page.placements.push(placement(row, startX + (column * (values.width + settings.horizontalGap)), y, values.width, values.height, produced + pageCopy + column + 1, 0));
            }

            pageCopy += lineCopies;
        }

        produced += onPage;
        pages.push(page);
    }

    return result(pages, errors, warnings, values.copies, settings.size, settings.orientation);
}

export function packMixed(options) {
    const settings = commonSettings(options);
    const rows = Array.isArray(options.rows) ? options.rows : [];
    const errors = [...settings.errors];
    const warnings = settings.margin < 5 ? ['Margins under 5 mm may exceed some printers\' printable area.'] : [];
    const normalized = rows.map((row, index) => ({ row, index, values: rowValues(row, index) }));

    if (!rows.length) errors.push('Add at least one mixed row.');
    for (const item of normalized) errors.push(...item.values.errors);

    if (!errors.length) {
        for (const item of normalized) {
            if (item.values.width > settings.usableWidth + EPSILON || item.values.height > settings.usableHeight + EPSILON) {
                errors.push(`Row ${item.index + 1}: the selected photo size does not fit inside the printable A4 area.`);
            }
        }
    }

    const totalCopies = normalized.reduce((sum, item) => sum + (Number.isFinite(item.values.copies) ? item.values.copies : 0), 0);
    if (errors.length) return result([], errors, warnings, totalCopies, settings.size, settings.orientation);

    const pages = [createPage(settings.size)];
    let page = pages[0];
    let y = settings.margin;

    for (const item of normalized) {
        const { row, index, values } = item;
        const horizontalGap = values.horizontalGap ?? settings.horizontalGap;
        const rowGap = values.rowGap ?? settings.verticalGap;
        const columns = Math.max(1, Math.floor((settings.usableWidth + horizontalGap + EPSILON) / (values.width + horizontalGap)));
        let remaining = values.copies;
        let copy = 1;

        while (remaining > 0) {
            if (y + values.height > settings.size.height - settings.margin + EPSILON) {
                page = createPage(settings.size);
                pages.push(page);
                y = settings.margin;
            }

            const lineCopies = Math.min(columns, remaining);
            const lineWidth = (lineCopies * values.width) + ((lineCopies - 1) * horizontalGap);
            const startX = settings.margin + ((settings.usableWidth - lineWidth) / 2);

            for (let column = 0; column < lineCopies; column += 1) {
                page.placements.push(placement(row, startX + (column * (values.width + horizontalGap)), y, values.width, values.height, copy, index));
                copy += 1;
            }

            remaining -= lineCopies;
            y += values.height + (remaining > 0 ? settings.verticalGap : rowGap);
        }
    }

    return result(pages, errors, warnings, totalCopies, settings.size, settings.orientation);
}

export function isPlacementInsidePage(placementItem, page) {
    return placementItem.x >= -EPSILON
        && placementItem.y >= -EPSILON
        && placementItem.x + placementItem.width <= page.width + EPSILON
        && placementItem.y + placementItem.height <= page.height + EPSILON;
}

export function placementsOverlap(first, second) {
    return first.x < second.x + second.width - EPSILON
        && first.x + first.width > second.x + EPSILON
        && first.y < second.y + second.height - EPSILON
        && first.y + first.height > second.y + EPSILON;
}

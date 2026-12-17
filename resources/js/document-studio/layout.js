import { A4 } from '../photo-studio/layout.js';

const EPSILON = 0.0001;

function numeric(value) {
    const parsed = Number(value);
    return Number.isFinite(parsed) ? parsed : NaN;
}

export function fitAspectToPage(aspect, orientation = 'portrait', margin = 8) {
    const paper = orientation === 'landscape' ? A4.landscape : A4.portrait;
    const ratio = numeric(aspect);
    const inset = numeric(margin);
    if (!(ratio > 0) || !(inset >= 0) || paper.width - (inset * 2) <= 0 || paper.height - (inset * 2) <= 0) {
        throw new Error('Aspect ratio and page margin must leave a valid printable area.');
    }
    const maximumWidth = paper.width - (inset * 2);
    const maximumHeight = paper.height - (inset * 2);
    if (ratio >= maximumWidth / maximumHeight) return { width: maximumWidth, height: maximumWidth / ratio };

    return { width: maximumHeight * ratio, height: maximumHeight };
}

export function packDocumentCards(options) {
    const orientation = options.orientation === 'landscape' ? 'landscape' : 'portrait';
    const paper = A4[orientation];
    const margin = numeric(options.margin);
    const horizontalGap = numeric(options.horizontalGap);
    const verticalGap = numeric(options.verticalGap);
    const width = numeric(options.width);
    const height = numeric(options.height);
    const copies = numeric(options.copies);
    const availableSides = [...new Set((options.availableSides || []).filter((side) => ['front', 'back'].includes(side)))];
    const mode = ['pair', 'front', 'back'].includes(options.mode) ? options.mode : 'pair';
    const arrangement = options.arrangement === 'stacked' ? 'stacked' : 'side-by-side';
    const errors = [];
    const warnings = [];

    if (!(margin >= 0)) errors.push('Outer margin must be zero or greater.');
    if (!(horizontalGap >= 0)) errors.push('Horizontal spacing must be zero or greater.');
    if (!(verticalGap >= 0)) errors.push('Vertical spacing must be zero or greater.');
    if (!(width > 0)) errors.push('Output width must be greater than zero.');
    if (!(height > 0)) errors.push('Output height must be greater than zero.');
    if (!(Number.isInteger(copies) && copies > 0)) errors.push('Copies must be a whole number greater than zero.');
    if (!availableSides.length) errors.push('Add a front or back image.');
    if (mode === 'front' && !availableSides.includes('front')) errors.push('Add a front image or choose another layout.');
    if (mode === 'back' && !availableSides.includes('back')) errors.push('Add a back image or choose another layout.');
    if (margin < 5) warnings.push('Margins under 5 mm may exceed some printers\' printable area.');

    const usableWidth = paper.width - (margin * 2);
    const usableHeight = paper.height - (margin * 2);
    if (usableWidth <= 0 || usableHeight <= 0) errors.push('Outer margin leaves no printable A4 area.');
    if (width > usableWidth + EPSILON || height > usableHeight + EPSILON) errors.push('The selected document size does not fit inside the printable A4 area.');

    let sequence;
    if (mode === 'front') sequence = availableSides.includes('front') ? ['front'] : [];
    else if (mode === 'back') sequence = availableSides.includes('back') ? ['back'] : [];
    else sequence = ['front', 'back'].filter((side) => availableSides.includes(side));

    const pair = mode === 'pair' && sequence.length === 2;
    const groupWidth = pair && arrangement === 'side-by-side' ? (width * 2) + horizontalGap : width;
    const groupHeight = pair && arrangement === 'stacked' ? (height * 2) + verticalGap : height;
    if (groupWidth > usableWidth + EPSILON) errors.push('A front/back pair does not fit on one line. Reduce its width, spacing or margin.');
    if (groupHeight > usableHeight + EPSILON) errors.push('A stacked front/back pair does not fit on one page. Reduce its height, spacing or margin.');
    if (errors.length) return { pages: [], errors, warnings, totalItems: Number.isFinite(copies) ? copies * sequence.length : 0, paper: { ...paper, orientation } };

    const groupsPerLine = Math.max(1, Math.floor((usableWidth + horizontalGap + EPSILON) / (groupWidth + horizontalGap)));
    const rowsPerPage = Math.max(1, Math.floor((usableHeight + verticalGap + EPSILON) / (groupHeight + verticalGap)));
    const groupsPerPage = groupsPerLine * rowsPerPage;
    const pages = [];
    let produced = 0;

    while (produced < copies) {
        const page = { width: paper.width, height: paper.height, placements: [] };
        const pageGroups = Math.min(groupsPerPage, copies - produced);
        let pageIndex = 0;
        while (pageIndex < pageGroups) {
            const lineGroups = Math.min(groupsPerLine, pageGroups - pageIndex);
            const lineWidth = (lineGroups * groupWidth) + ((lineGroups - 1) * horizontalGap);
            const startX = margin + ((usableWidth - lineWidth) / 2);
            const row = Math.floor(pageIndex / groupsPerLine);
            const y = margin + (row * (groupHeight + verticalGap));
            for (let group = 0; group < lineGroups; group += 1) {
                const groupX = startX + (group * (groupWidth + horizontalGap));
                sequence.forEach((side, sideIndex) => page.placements.push({
                    side,
                    copy: produced + pageIndex + group + 1,
                    x: groupX + (arrangement === 'side-by-side' ? sideIndex * (width + horizontalGap) : 0),
                    y: y + (arrangement === 'stacked' ? sideIndex * (height + verticalGap) : 0),
                    width,
                    height,
                }));
            }
            pageIndex += lineGroups;
        }
        produced += pageGroups;
        pages.push(page);
    }

    return { pages, errors, warnings, totalItems: copies * sequence.length, paper: { ...paper, orientation } };
}

export function placementInsidePage(item, page) {
    return item.x >= -EPSILON && item.y >= -EPSILON
        && item.x + item.width <= page.width + EPSILON
        && item.y + item.height <= page.height + EPSILON;
}

export function placementsOverlap(first, second) {
    return first.x < second.x + second.width - EPSILON
        && first.x + first.width > second.x + EPSILON
        && first.y < second.y + second.height - EPSILON
        && first.y + first.height > second.y + EPSILON;
}

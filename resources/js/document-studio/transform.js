const clamp = (value, minimum, maximum) => Math.min(maximum, Math.max(minimum, value));

export function createEditorTransform({ viewportWidth, viewportHeight, imageWidth, imageHeight, zoom = 1, panX = 0, panY = 0, padding = 20 }) {
    const safeViewportWidth = Math.max(1, Number(viewportWidth) || 1);
    const safeViewportHeight = Math.max(1, Number(viewportHeight) || 1);
    const safeImageWidth = Math.max(1, Number(imageWidth) || 1);
    const safeImageHeight = Math.max(1, Number(imageHeight) || 1);
    const safeZoom = clamp(Number(zoom) || 1, 0.25, 6);
    const safePadding = clamp(Number(padding) || 0, 0, Math.max(0, (Math.min(safeViewportWidth, safeViewportHeight) - 1) / 2));
    const availableWidth = Math.max(1, safeViewportWidth - (safePadding * 2));
    const availableHeight = Math.max(1, safeViewportHeight - (safePadding * 2));
    const fitScale = Math.min(availableWidth / safeImageWidth, availableHeight / safeImageHeight);
    const scale = fitScale * safeZoom;
    const width = safeImageWidth * scale;
    const height = safeImageHeight * scale;

    return {
        viewportWidth: safeViewportWidth,
        viewportHeight: safeViewportHeight,
        imageWidth: safeImageWidth,
        imageHeight: safeImageHeight,
        zoom: safeZoom,
        padding: safePadding,
        scale,
        x: ((safeViewportWidth - width) / 2) + Number(panX || 0),
        y: ((safeViewportHeight - height) / 2) + Number(panY || 0),
        width,
        height,
    };
}

export function imageToViewport(point, transform) {
    return {
        x: transform.x + (point.x * transform.scale),
        y: transform.y + (point.y * transform.scale),
    };
}

export function viewportToImage(point, transform, shouldClamp = false) {
    const mapped = {
        x: (point.x - transform.x) / transform.scale,
        y: (point.y - transform.y) / transform.scale,
    };

    if (!shouldClamp) return mapped;

    return {
        x: clamp(mapped.x, 0, transform.imageWidth - 1),
        y: clamp(mapped.y, 0, transform.imageHeight - 1),
    };
}

export function clientToViewport(point, bounds, viewportWidth, viewportHeight) {
    return {
        x: (point.x - bounds.left) * (viewportWidth / Math.max(1, bounds.width)),
        y: (point.y - bounds.top) * (viewportHeight / Math.max(1, bounds.height)),
    };
}

function pointSegmentDistance(point, start, end) {
    const dx = end.x - start.x;
    const dy = end.y - start.y;
    const lengthSquared = (dx * dx) + (dy * dy);
    if (!lengthSquared) return Math.hypot(point.x - start.x, point.y - start.y);
    const t = clamp((((point.x - start.x) * dx) + ((point.y - start.y) * dy)) / lengthSquared, 0, 1);
    return Math.hypot(point.x - (start.x + (t * dx)), point.y - (start.y + (t * dy)));
}

function pointInPolygon(point, polygon) {
    let inside = false;
    for (let current = 0, previous = polygon.length - 1; current < polygon.length; previous = current, current += 1) {
        const a = polygon[current];
        const b = polygon[previous];
        if ((a.y > point.y) !== (b.y > point.y)
            && point.x < (((b.x - a.x) * (point.y - a.y)) / (b.y - a.y)) + a.x) inside = !inside;
    }
    return inside;
}

export function hitTestCrop(corners, transform, point, cornerRadius = 15, edgeRadius = 10) {
    const screen = corners.map((corner) => imageToViewport(corner, transform));
    const corner = screen.findIndex((handle) => Math.hypot(point.x - handle.x, point.y - handle.y) <= cornerRadius);
    if (corner >= 0) return { type: 'corner', index: corner };

    for (let index = 0; index < screen.length; index += 1) {
        if (pointSegmentDistance(point, screen[index], screen[(index + 1) % screen.length]) <= edgeRadius) {
            return { type: 'edge', index };
        }
    }

    return pointInPolygon(point, screen) ? { type: 'frame' } : { type: 'none' };
}

function constrainedDelta(points, dx, dy, imageWidth, imageHeight) {
    const minimumX = Math.min(...points.map((point) => point.x));
    const maximumX = Math.max(...points.map((point) => point.x));
    const minimumY = Math.min(...points.map((point) => point.y));
    const maximumY = Math.max(...points.map((point) => point.y));
    return {
        x: clamp(dx, -minimumX, (imageWidth - 1) - maximumX),
        y: clamp(dy, -minimumY, (imageHeight - 1) - maximumY),
    };
}

export function moveCrop(corners, target, dx, dy, imageWidth, imageHeight) {
    const next = corners.map((point) => ({ ...point }));
    if (target.type === 'corner') {
        next[target.index] = {
            x: clamp(next[target.index].x + dx, 0, imageWidth - 1),
            y: clamp(next[target.index].y + dy, 0, imageHeight - 1),
        };
        return next;
    }

    if (target.type === 'edge') {
        const indices = [target.index, (target.index + 1) % next.length];
        const delta = constrainedDelta(indices.map((index) => next[index]), dx, dy, imageWidth, imageHeight);
        indices.forEach((index) => {
            next[index].x += delta.x;
            next[index].y += delta.y;
        });
        return next;
    }

    if (target.type === 'frame') {
        const delta = constrainedDelta(next, dx, dy, imageWidth, imageHeight);
        return next.map((point) => ({ x: point.x + delta.x, y: point.y + delta.y }));
    }

    return next;
}

export function rotateCorners(corners, width, height, quarterTurns) {
    let rotated = corners.map((point) => ({ ...point }));
    let currentWidth = width;
    let currentHeight = height;
    const turns = ((quarterTurns % 4) + 4) % 4;
    for (let turn = 0; turn < turns; turn += 1) {
        rotated = rotated.map((point) => ({ x: currentHeight - 1 - point.y, y: point.x }));
        [currentWidth, currentHeight] = [currentHeight, currentWidth];
    }
    return { corners: rotated, width: currentWidth, height: currentHeight };
}

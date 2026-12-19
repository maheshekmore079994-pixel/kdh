const EPSILON = 1e-7;

export function defaultCorners(width, height) {
    const right = Math.max(0, width - 1);
    const bottom = Math.max(0, height - 1);

    return [{ x: 0, y: 0 }, { x: right, y: 0 }, { x: right, y: bottom }, { x: 0, y: bottom }];
}

export function distance(first, second) {
    return Math.hypot(second.x - first.x, second.y - first.y);
}

function cross(first, second, third) {
    return ((second.x - first.x) * (third.y - first.y)) - ((second.y - first.y) * (third.x - first.x));
}

export function quadArea(corners) {
    if (!Array.isArray(corners) || corners.length !== 4) return 0;

    return Math.abs(corners.reduce((sum, point, index) => {
        const next = corners[(index + 1) % corners.length];
        return sum + (point.x * next.y) - (next.x * point.y);
    }, 0) / 2);
}

export function validateQuad(corners, width, height) {
    if (!Array.isArray(corners) || corners.length !== 4) return { valid: false, error: 'Choose exactly four crop corners.' };
    if (corners.some((point) => !Number.isFinite(point?.x) || !Number.isFinite(point?.y))) return { valid: false, error: 'Every crop corner must be a valid point.' };
    if (Number.isFinite(width) && Number.isFinite(height) && corners.some((point) => point.x < 0 || point.y < 0 || point.x > width - 1 || point.y > height - 1)) {
        return { valid: false, error: 'Keep all crop corners inside the image.' };
    }

    const turns = corners.map((point, index) => cross(point, corners[(index + 1) % 4], corners[(index + 2) % 4]));
    if (turns.some((turn) => Math.abs(turn) < EPSILON) || !(turns.every((turn) => turn > 0) || turns.every((turn) => turn < 0))) {
        return { valid: false, error: 'Crop corners must form a non-crossing convex quadrilateral.' };
    }

    const area = quadArea(corners);
    const minimumArea = Number.isFinite(width) && Number.isFinite(height) ? Math.max(1, width * height * 0.0001) : EPSILON;
    if (area < minimumArea) return { valid: false, error: 'Crop area is too small. Move the four corners farther apart.' };

    return { valid: true, error: null, area };
}

export function cropDimensions(corners) {
    const width = (distance(corners[0], corners[1]) + distance(corners[3], corners[2])) / 2;
    const height = (distance(corners[0], corners[3]) + distance(corners[1], corners[2])) / 2;

    return { width, height, aspect: height > 0 ? width / height : 1 };
}

function solveLinearSystem(matrix, values) {
    const size = values.length;
    const augmented = matrix.map((row, index) => [...row, values[index]]);

    for (let column = 0; column < size; column += 1) {
        let pivot = column;
        for (let row = column + 1; row < size; row += 1) {
            if (Math.abs(augmented[row][column]) > Math.abs(augmented[pivot][column])) pivot = row;
        }
        if (Math.abs(augmented[pivot][column]) < EPSILON) throw new Error('Crop corners are degenerate and cannot be corrected.');
        [augmented[column], augmented[pivot]] = [augmented[pivot], augmented[column]];

        const divisor = augmented[column][column];
        for (let index = column; index <= size; index += 1) augmented[column][index] /= divisor;
        for (let row = 0; row < size; row += 1) {
            if (row === column) continue;
            const factor = augmented[row][column];
            for (let index = column; index <= size; index += 1) augmented[row][index] -= factor * augmented[column][index];
        }
    }

    return augmented.map((row) => row[size]);
}

// Returns a homography that maps unit-square output coordinates to source pixels.
export function unitSquareToQuad(corners) {
    const check = validateQuad(corners);
    if (!check.valid) throw new Error(check.error);
    const destinations = [{ u: 0, v: 0 }, { u: 1, v: 0 }, { u: 1, v: 1 }, { u: 0, v: 1 }];
    const matrix = [];
    const values = [];

    destinations.forEach(({ u, v }, index) => {
        const { x, y } = corners[index];
        matrix.push([u, v, 1, 0, 0, 0, -u * x, -v * x]);
        values.push(x);
        matrix.push([0, 0, 0, u, v, 1, -u * y, -v * y]);
        values.push(y);
    });

    return solveLinearSystem(matrix, values);
}

export function project(homography, u, v) {
    const denominator = (homography[6] * u) + (homography[7] * v) + 1;
    if (Math.abs(denominator) < EPSILON) throw new Error('Crop perspective is invalid at this position.');

    return {
        x: ((homography[0] * u) + (homography[1] * v) + homography[2]) / denominator,
        y: ((homography[3] * u) + (homography[4] * v) + homography[5]) / denominator,
    };
}

export function rotateQuadClockwise(corners, sourceWidth, sourceHeight) {
    const rotated = corners.map((point) => ({ x: sourceHeight - 1 - point.y, y: point.x }));

    // Old bottom-left becomes the new top-left after a clockwise turn.
    return [rotated[3], rotated[0], rotated[1], rotated[2]];
}

export function warpRgba(source, sourceWidth, sourceHeight, corners, outputWidth, outputHeight) {
    const check = validateQuad(corners, sourceWidth, sourceHeight);
    if (!check.valid) throw new Error(check.error);
    if (!(Number.isInteger(outputWidth) && outputWidth > 1 && Number.isInteger(outputHeight) && outputHeight > 1)) throw new Error('Corrected output dimensions must be at least 2 × 2 pixels.');
    if (!(source instanceof Uint8ClampedArray) || source.length !== sourceWidth * sourceHeight * 4) throw new Error('Source pixel buffer does not match its dimensions.');
    const homography = unitSquareToQuad(corners);
    const output = new Uint8ClampedArray(outputWidth * outputHeight * 4);

    for (let y = 0; y < outputHeight; y += 1) {
        const v = y / (outputHeight - 1);
        for (let x = 0; x < outputWidth; x += 1) {
            const u = x / (outputWidth - 1);
            const denominator = (homography[6] * u) + (homography[7] * v) + 1;
            const sourceX = ((homography[0] * u) + (homography[1] * v) + homography[2]) / denominator;
            const sourceY = ((homography[3] * u) + (homography[4] * v) + homography[5]) / denominator;
            const left = Math.max(0, Math.min(sourceWidth - 1, Math.floor(sourceX)));
            const top = Math.max(0, Math.min(sourceHeight - 1, Math.floor(sourceY)));
            const right = Math.min(sourceWidth - 1, left + 1);
            const bottom = Math.min(sourceHeight - 1, top + 1);
            const dx = Math.max(0, Math.min(1, sourceX - left));
            const dy = Math.max(0, Math.min(1, sourceY - top));
            const topLeft = ((top * sourceWidth) + left) * 4;
            const topRight = ((top * sourceWidth) + right) * 4;
            const bottomLeft = ((bottom * sourceWidth) + left) * 4;
            const bottomRight = ((bottom * sourceWidth) + right) * 4;
            const topWeight = 1 - dy;
            const leftWeight = 1 - dx;
            const offset = ((y * outputWidth) + x) * 4;
            for (let channel = 0; channel < 4; channel += 1) {
                const topValue = (source[topLeft + channel] * leftWeight) + (source[topRight + channel] * dx);
                const bottomValue = (source[bottomLeft + channel] * leftWeight) + (source[bottomRight + channel] * dx);
                output[offset + channel] = Math.round((topValue * topWeight) + (bottomValue * dy));
            }
        }
    }

    return output;
}

function adjustChannel(value, brightness, contrast) {
    const boundedContrast = Math.max(-100, Math.min(100, contrast));
    const factor = (259 * (boundedContrast + 255)) / (255 * (259 - boundedContrast));

    return Math.max(0, Math.min(255, Math.round(factor * (value - 128) + 128 + (brightness * 2.55))));
}

export function enhanceRgba(source, options = {}) {
    const mode = ['color', 'grayscale', 'xerox'].includes(options.mode) ? options.mode : 'color';
    const brightness = Math.max(-100, Math.min(100, Number(options.brightness) || 0));
    const contrast = Math.max(-100, Math.min(100, (Number(options.contrast) || 0) + (mode === 'xerox' ? 55 : 0)));
    const output = new Uint8ClampedArray(source);

    for (let index = 0; index < output.length; index += 4) {
        let red = output[index];
        let green = output[index + 1];
        let blue = output[index + 2];
        if (mode !== 'color') {
            const gray = Math.round((red * 0.299) + (green * 0.587) + (blue * 0.114));
            red = gray;
            green = gray;
            blue = gray;
        }
        output[index] = adjustChannel(red, brightness, contrast);
        output[index + 1] = adjustChannel(green, brightness, contrast);
        output[index + 2] = adjustChannel(blue, brightness, contrast);
    }

    return output;
}

export function containAspectSize(aspect, boxWidth, boxHeight) {
    const ratio = Number(aspect);
    const width = Number(boxWidth);
    const height = Number(boxHeight);
    if (!(ratio > 0 && width > 0 && height > 0)) return { width: 0, height: 0 };
    if (ratio >= width / height) return { width, height: width / ratio };

    return { width: height * ratio, height };
}

export function effectiveDpi(corners, widthMm, heightMm) {
    const crop = cropDimensions(corners);
    const contained = containAspectSize(crop.aspect, widthMm, heightMm);
    if (!(contained.width > 0 && contained.height > 0)) return 0;

    return Math.floor(Math.min(crop.width / (contained.width / 25.4), crop.height / (contained.height / 25.4)));
}

export function printPixelSize(corners, widthMm, heightMm, targetDpi = 300) {
    const crop = cropDimensions(corners);
    const contained = containAspectSize(crop.aspect, widthMm, heightMm);
    const available = effectiveDpi(corners, widthMm, heightMm);
    const dpi = Math.max(1, Math.min(targetDpi, available));

    return {
        width: Math.max(2, Math.round((contained.width / 25.4) * dpi)),
        height: Math.max(2, Math.round((contained.height / 25.4) * dpi)),
        dpi,
        targetDpi,
        limited: available < targetDpi,
    };
}

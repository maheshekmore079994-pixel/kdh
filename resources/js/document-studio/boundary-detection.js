const clamp = (value, minimum, maximum) => Math.min(maximum, Math.max(minimum, value));

function percentile(values, ratio) {
    if (!values.length) return 0;
    const sorted = [...values].sort((first, second) => first - second);
    return sorted[Math.min(sorted.length - 1, Math.max(0, Math.round((sorted.length - 1) * ratio)))];
}

function median(values) {
    return percentile(values, 0.5);
}

function closeMask(mask, width, height) {
    const dilated = new Uint8Array(mask.length);
    for (let y = 0; y < height; y += 1) {
        for (let x = 0; x < width; x += 1) {
            let value = 0;
            for (let offsetY = -1; offsetY <= 1 && !value; offsetY += 1) {
                for (let offsetX = -1; offsetX <= 1; offsetX += 1) {
                    const sampleX = x + offsetX;
                    const sampleY = y + offsetY;
                    if (sampleX >= 0 && sampleX < width && sampleY >= 0 && sampleY < height && mask[(sampleY * width) + sampleX]) {
                        value = 1;
                        break;
                    }
                }
            }
            dilated[(y * width) + x] = value;
        }
    }

    const closed = new Uint8Array(mask.length);
    for (let y = 1; y < height - 1; y += 1) {
        for (let x = 1; x < width - 1; x += 1) {
            let value = 1;
            for (let offsetY = -1; offsetY <= 1 && value; offsetY += 1) {
                for (let offsetX = -1; offsetX <= 1; offsetX += 1) {
                    if (!dilated[((y + offsetY) * width) + x + offsetX]) {
                        value = 0;
                        break;
                    }
                }
            }
            closed[(y * width) + x] = value;
        }
    }

    return closed;
}

function polygonArea(points) {
    return Math.abs(points.reduce((area, point, index) => {
        const next = points[(index + 1) % points.length];
        return area + (point.x * next.y) - (next.x * point.y);
    }, 0) / 2);
}

function failure(reason, confidence = 0) {
    return { found: false, confidence, corners: [], reason };
}

/**
 * Suggests a document boundary from browser-local RGBA pixels. The result is
 * deliberately a suggestion: callers must keep a manual four-corner fallback
 * and must not commit it without an explicit user action.
 */
export function detectDocumentBoundary(pixels, width, height, options = {}) {
    const sourceWidth = Math.max(0, Math.round(Number(width)));
    const sourceHeight = Math.max(0, Math.round(Number(height)));
    if (!pixels || sourceWidth < 20 || sourceHeight < 20 || pixels.length < sourceWidth * sourceHeight * 4) {
        return failure('The image is too small for automatic boundary detection.');
    }

    const maximumDimension = Math.max(160, Number(options.maximumDimension) || 480);
    const step = Math.max(1, Math.ceil(Math.max(sourceWidth, sourceHeight) / maximumDimension));
    const workWidth = Math.floor((sourceWidth - 1) / step) + 1;
    const workHeight = Math.floor((sourceHeight - 1) / step) + 1;
    const red = new Uint8Array(workWidth * workHeight);
    const green = new Uint8Array(red.length);
    const blue = new Uint8Array(red.length);
    const borderRed = [];
    const borderGreen = [];
    const borderBlue = [];
    const borderBand = Math.max(2, Math.round(Math.min(workWidth, workHeight) * 0.025));

    for (let y = 0; y < workHeight; y += 1) {
        const sourceY = Math.min(sourceHeight - 1, y * step);
        for (let x = 0; x < workWidth; x += 1) {
            const sourceX = Math.min(sourceWidth - 1, x * step);
            const sourceIndex = ((sourceY * sourceWidth) + sourceX) * 4;
            const index = (y * workWidth) + x;
            red[index] = pixels[sourceIndex];
            green[index] = pixels[sourceIndex + 1];
            blue[index] = pixels[sourceIndex + 2];
            if (x < borderBand || x >= workWidth - borderBand || y < borderBand || y >= workHeight - borderBand) {
                borderRed.push(red[index]);
                borderGreen.push(green[index]);
                borderBlue.push(blue[index]);
            }
        }
    }

    const background = { red: median(borderRed), green: median(borderGreen), blue: median(borderBlue) };
    const scores = new Float32Array(red.length);
    const borderScores = [];
    for (let y = 0; y < workHeight; y += 1) {
        for (let x = 0; x < workWidth; x += 1) {
            const index = (y * workWidth) + x;
            const deltaRed = red[index] - background.red;
            const deltaGreen = green[index] - background.green;
            const deltaBlue = blue[index] - background.blue;
            scores[index] = Math.sqrt((deltaRed * deltaRed) + (deltaGreen * deltaGreen) + (deltaBlue * deltaBlue));
            if (x < borderBand || x >= workWidth - borderBand || y < borderBand || y >= workHeight - borderBand) borderScores.push(scores[index]);
        }
    }

    const threshold = clamp(percentile(borderScores, 0.9) + 18, 28, 110);
    const rawMask = new Uint8Array(scores.length);
    for (let index = 0; index < scores.length; index += 1) rawMask[index] = scores[index] >= threshold ? 1 : 0;
    const mask = closeMask(rawMask, workWidth, workHeight);
    const visited = new Uint8Array(mask.length);
    const queue = new Int32Array(mask.length);
    let best = null;

    for (let start = 0; start < mask.length; start += 1) {
        if (!mask[start] || visited[start]) continue;
        let head = 0;
        let tail = 0;
        queue[tail++] = start;
        visited[start] = 1;
        const component = {
            count: 0,
            contrast: 0,
            minX: workWidth,
            maxX: 0,
            minY: workHeight,
            maxY: 0,
            minSum: { value: Infinity, x: 0, y: 0 },
            maxSum: { value: -Infinity, x: 0, y: 0 },
            minDifference: { value: Infinity, x: 0, y: 0 },
            maxDifference: { value: -Infinity, x: 0, y: 0 },
        };

        while (head < tail) {
            const index = queue[head++];
            const x = index % workWidth;
            const y = Math.floor(index / workWidth);
            const sum = x + y;
            const difference = x - y;
            component.count += 1;
            component.contrast += scores[index];
            component.minX = Math.min(component.minX, x);
            component.maxX = Math.max(component.maxX, x);
            component.minY = Math.min(component.minY, y);
            component.maxY = Math.max(component.maxY, y);
            if (sum < component.minSum.value) component.minSum = { value: sum, x, y };
            if (sum > component.maxSum.value) component.maxSum = { value: sum, x, y };
            if (difference < component.minDifference.value) component.minDifference = { value: difference, x, y };
            if (difference > component.maxDifference.value) component.maxDifference = { value: difference, x, y };

            const neighbours = [index - 1, index + 1, index - workWidth, index + workWidth];
            for (const neighbour of neighbours) {
                if (neighbour < 0 || neighbour >= mask.length || visited[neighbour] || !mask[neighbour]) continue;
                const neighbourX = neighbour % workWidth;
                if (Math.abs(neighbourX - x) > 1) continue;
                visited[neighbour] = 1;
                queue[tail++] = neighbour;
            }
        }

        const touches = Number(component.minX === 0) + Number(component.maxX === workWidth - 1) + Number(component.minY === 0) + Number(component.maxY === workHeight - 1);
        const weightedArea = component.count * (touches >= 2 ? 0.1 : touches === 1 ? 0.55 : 1);
        if (!best || weightedArea > best.weightedArea) best = { ...component, touches, weightedArea };
    }

    if (!best) return failure('No clear document boundary was found.');
    const total = workWidth * workHeight;
    const areaFraction = best.count / total;
    const boxArea = (best.maxX - best.minX + 1) * (best.maxY - best.minY + 1);
    const fillRatio = best.count / Math.max(1, boxArea);
    if (best.touches >= 2 || areaFraction < 0.08 || areaFraction > 0.9 || fillRatio < 0.42) {
        return failure('No reliable document boundary was found. Adjust the four corners manually.');
    }

    const workCorners = [best.minSum, best.maxDifference, best.maxSum, best.minDifference]
        .map(({ x, y }) => ({ x, y }));
    const centre = workCorners.reduce((point, corner) => ({ x: point.x + corner.x / 4, y: point.y + corner.y / 4 }), { x: 0, y: 0 });
    const safety = Math.max(1, Math.min(workWidth, workHeight) * 0.006);
    const expanded = workCorners.map((corner) => ({
        x: clamp(corner.x + Math.sign(corner.x - centre.x) * safety, 0, workWidth - 1),
        y: clamp(corner.y + Math.sign(corner.y - centre.y) * safety, 0, workHeight - 1),
    }));
    const quadFraction = polygonArea(expanded) / total;
    if (quadFraction < 0.07) return failure('The detected boundary was too small. Adjust the four corners manually.');

    const contrast = best.contrast / best.count;
    const confidence = clamp(
        0.38
        + Math.min(0.24, areaFraction * 0.55)
        + Math.min(0.2, fillRatio * 0.24)
        + Math.min(0.16, contrast / 500),
        0,
        0.99,
    );
    const minimumConfidence = Number(options.minimumConfidence) || 0.62;
    if (confidence < minimumConfidence) return failure('The boundary is uncertain. Adjust the four corners manually.', confidence);

    const scaleX = workWidth > 1 ? (sourceWidth - 1) / (workWidth - 1) : 1;
    const scaleY = workHeight > 1 ? (sourceHeight - 1) / (workHeight - 1) : 1;
    return {
        found: true,
        confidence,
        corners: expanded.map((corner) => ({ x: corner.x * scaleX, y: corner.y * scaleY })),
        reason: 'Document boundary suggested. Check all four corners before applying.',
    };
}

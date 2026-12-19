const stores = new WeakMap();

export function coordinateScale(sourceSize, reducedSize) {
    return sourceSize > 1 ? (reducedSize - 1) / (sourceSize - 1) : 1;
}

function reducedCanvas(source, maximumDimension = 1600) {
    const scale = Math.min(1, maximumDimension / Math.max(source.width, source.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(2, Math.round(source.width * scale));
    canvas.height = Math.max(2, Math.round(source.height * scale));
    const context = canvas.getContext('2d', { alpha: false, willReadFrequently: true });
    context.fillStyle = '#fff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.drawImage(source, 0, 0, canvas.width, canvas.height);
    return {
        canvas,
        scaleX: coordinateScale(source.width, canvas.width),
        scaleY: coordinateScale(source.height, canvas.height),
    };
}

export function createPreviewStore(toRaw = (side) => side) {
    return {
        set(side, source) {
            const reduced = reducedCanvas(source);
            const pixels = reduced.canvas.getContext('2d', { willReadFrequently: true }).getImageData(0, 0, reduced.canvas.width, reduced.canvas.height).data;
            stores.set(toRaw(side), { ...reduced, pixels });
        },

        get(side) {
            return stores.get(toRaw(side)) ?? null;
        },

        clear(side) {
            stores.delete(toRaw(side));
        },
    };
}

export function makeReducedCanvas(source, maximumDimension = 1600) {
    return reducedCanvas(source, maximumDimension);
}

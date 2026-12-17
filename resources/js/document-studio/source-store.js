export function createSourceCanvasStore(toRaw = (side) => side) {
    const canvases = new WeakMap();

    return {
        get(side) {
            return canvases.get(toRaw(side)) ?? null;
        },

        set(side, canvas) {
            canvases.set(toRaw(side), canvas);
            side.loaded = true;
        },

        clear(side) {
            canvases.delete(toRaw(side));
            side.loaded = false;
        },
    };
}

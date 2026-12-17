import { applyPhotoPreset, estimatePrintDpi, packAuto, packMixed, PHOTO_PRESETS, printQuality, swapPhotoDimensions } from './photo-studio/layout.js';

document.addEventListener('alpine:init', () => {
    Alpine.data('photoPrintStudio', () => ({
        photos: [],
        photoPresets: PHOTO_PRESETS,
        mode: 'auto',
        orientation: 'portrait',
        margin: 8,
        horizontalGap: 3,
        verticalGap: 3,
        previewZoom: 0.75,
        nextId: 1,
        notice: '',
        beforeUnloadHandler: null,
        navigateHandler: null,
        auto: {
            photoId: '', preset: 'passport', width: 35, height: 45, copies: 8, fit: 'cover',
            zoom: 1, positionX: 50, positionY: 50, rotation: 0,
        },
        rows: [],

        init() {
            this.addRow();
            this.beforeUnloadHandler = (event) => {
                if (!this.photos.length) return;
                event.preventDefault();
                event.returnValue = '';
            };
            this.navigateHandler = (event) => {
                if (this.photos.length && !window.confirm('Leave Photo Print Studio? Your local photos and sheet will be cleared.')) {
                    event.preventDefault();
                }
            };
            window.addEventListener('beforeunload', this.beforeUnloadHandler);
            document.addEventListener('livewire:navigate', this.navigateHandler);
        },

        destroy() {
            window.removeEventListener('beforeunload', this.beforeUnloadHandler);
            document.removeEventListener('livewire:navigate', this.navigateHandler);
            this.photos.forEach((photo) => URL.revokeObjectURL(photo.url));
        },

        get layout() {
            const common = {
                orientation: this.orientation,
                margin: this.margin,
                horizontalGap: this.horizontalGap,
                verticalGap: this.verticalGap,
            };

            const packed = this.mode === 'auto'
                ? packAuto({ ...common, ...this.auto })
                : packMixed({ ...common, rows: this.rows });
            const missing = this.mode === 'auto'
                ? (this.auto.photoId ? [] : ['Choose a photo for Auto Pack.'])
                : this.rows.flatMap((row, index) => row.photoId ? [] : [`Row ${index + 1}: choose a photo.`]);

            return { ...packed, errors: [...missing, ...packed.errors] };
        },

        get paperStyle() {
            const paper = this.orientation === 'landscape' ? { width: 297, height: 210 } : { width: 210, height: 297 };

            return `width:${paper.width}mm;height:${paper.height}mm;transform:scale(${this.previewZoom});transform-origin:top left;`;
        },

        get previewFrameStyle() {
            const paper = this.orientation === 'landscape' ? { width: 297, height: 210 } : { width: 210, height: 297 };

            return `width:${paper.width * this.previewZoom}mm;height:${paper.height * this.previewZoom}mm;`;
        },

        get pageRule() {
            return `@page { size: A4 ${this.orientation}; margin: 0; }`;
        },

        async addPhotos(event) {
            const files = [...event.target.files];
            event.target.value = '';
            this.notice = '';

            for (const file of files) {
                if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                    this.notice = `${file.name} is not a supported JPG, PNG or WebP photo.`;
                    continue;
                }
                try {
                    const photo = await this.photoFromFile(file);
                    this.photos.push(photo);
                    if (!this.auto.photoId) this.auto.photoId = photo.id;
                    const unassigned = this.rows.find((row) => !row.photoId);
                    if (unassigned) unassigned.photoId = photo.id;
                } catch (error) {
                    this.notice = error.message;
                }
            }
        },

        photoFromFile(file, existingId = null) {
            return new Promise((resolve, reject) => {
                const url = URL.createObjectURL(file);
                const image = new Image();
                image.onload = () => resolve({
                    id: existingId || `photo-${this.nextId++}`,
                    name: file.name,
                    url,
                    width: image.naturalWidth,
                    height: image.naturalHeight,
                });
                image.onerror = () => {
                    URL.revokeObjectURL(url);
                    reject(new Error(`Could not read ${file.name}.`));
                };
                image.src = url;
            });
        },

        async replacePhoto(event, id) {
            const file = event.target.files[0];
            event.target.value = '';
            this.notice = '';
            if (!file) return;
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
                this.notice = `${file.name} is not a supported JPG, PNG or WebP photo.`;
                return;
            }
            const index = this.photos.findIndex((photo) => photo.id === id);
            if (index < 0) return;
            try {
                const replacement = await this.photoFromFile(file, id);
                URL.revokeObjectURL(this.photos[index].url);
                this.photos.splice(index, 1, replacement);
            } catch (error) {
                this.notice = error.message;
            }
        },

        removePhoto(id) {
            const photo = this.photo(id);
            if (photo) URL.revokeObjectURL(photo.url);
            this.photos = this.photos.filter((item) => item.id !== id);
            if (this.auto.photoId === id) this.auto.photoId = this.photos[0]?.id || '';
            this.rows.forEach((row) => {
                if (row.photoId === id) row.photoId = this.photos[0]?.id || '';
            });
        },

        clearPhotos() {
            if (!this.photos.length || window.confirm('Remove all local photos and reset the sheet?')) {
                this.photos.forEach((photo) => URL.revokeObjectURL(photo.url));
                this.photos = [];
                this.auto.photoId = '';
                this.rows.forEach((row) => { row.photoId = ''; });
            }
        },

        photo(id) {
            return this.photos.find((item) => item.id === id);
        },

        qualityFor(target) {
            const source = this.photo(target?.photoId);
            if (!source) return null;

            return printQuality(estimatePrintDpi(source, target));
        },

        get lowQualityCount() {
            const targets = this.mode === 'auto' ? [this.auto] : this.rows;
            return targets.filter((target) => {
                const quality = this.qualityFor(target);
                return quality && quality.dpi < 240;
            }).length;
        },

        makeRow(source = {}) {
            return {
                id: `row-${this.nextId++}`,
                photoId: source.photoId || this.photos[0]?.id || '',
                preset: source.preset ?? 'passport',
                width: Number(source.width ?? 35),
                height: Number(source.height ?? 45),
                copies: Number(source.copies ?? 4),
                horizontalGap: source.horizontalGap ?? '',
                rowGap: source.rowGap ?? '',
                fit: source.fit || 'cover',
                zoom: Number(source.zoom ?? 1),
                positionX: Number(source.positionX ?? 50),
                positionY: Number(source.positionY ?? 50),
                rotation: Number(source.rotation ?? 0),
            };
        },

        addRow() {
            this.rows.push(this.makeRow());
        },

        duplicateRow(index) {
            this.rows.splice(index + 1, 0, this.makeRow(this.rows[index]));
        },

        deleteRow(index) {
            this.rows.splice(index, 1);
            if (!this.rows.length) this.addRow();
        },

        moveRow(index, direction) {
            const target = index + direction;
            if (target < 0 || target >= this.rows.length) return;
            [this.rows[index], this.rows[target]] = [this.rows[target], this.rows[index]];
        },

        applyPreset(target, preset) {
            applyPhotoPreset(target, preset);
        },

        swapDimensions(target) {
            swapPhotoDimensions(target);
        },

        rotate(target) {
            target.rotation = (Number(target.rotation) + 90) % 360;
        },

        resetCrop(target) {
            target.fit = 'cover';
            target.zoom = 1;
            target.positionX = 50;
            target.positionY = 50;
            target.rotation = 0;
        },

        resetSheet() {
            if (this.photos.length && !window.confirm('Reset the sheet settings? Your local photos will remain available.')) return;
            this.orientation = 'portrait';
            this.margin = 8;
            this.horizontalGap = 3;
            this.verticalGap = 3;
            this.auto = {
                photoId: this.photos[0]?.id || '', preset: 'passport', width: 35, height: 45, copies: 8,
                fit: 'cover', zoom: 1, positionX: 50, positionY: 50, rotation: 0,
            };
            this.rows = [this.makeRow()];
        },

        placementStyle(item) {
            return `left:${item.x}mm;top:${item.y}mm;width:${item.width}mm;height:${item.height}mm;`;
        },

        imageStyle(item) {
            const quarterTurn = Math.abs(Number(item.rotation)) % 180 === 90;
            const ratio = item.width / item.height;
            let rotationScale = 1;
            if (quarterTurn) rotationScale = item.fit === 'cover' ? Math.max(ratio, 1 / ratio) : Math.min(ratio, 1 / ratio);
            const scale = Math.max(0.1, Number(item.zoom) || 1) * rotationScale;

            return `object-fit:${item.fit};object-position:${item.positionX}% ${item.positionY}%;transform:rotate(${item.rotation}deg) scale(${scale});`;
        },

        printSheet() {
            if (this.layout.errors.length) {
                window.alert('Fix the sheet errors before printing.');
                return;
            }
            if (this.lowQualityCount > 0 && !window.confirm('One or more photos are below the recommended print resolution and may look soft. Print anyway?')) {
                return;
            }
            window.print();
        },
    }));
});

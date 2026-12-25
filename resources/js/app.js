import { applyPhotoPreset, DAILY_SHEET_SETTINGS, dailyPhotoRows, estimatePrintDpi, fitPreviewScale, packAuto, packMixed, PHOTO_PRESETS, printQuality, swapPhotoDimensions } from './photo-studio/layout.js';
import './document-studio/studio.js';
import './image-toolkit/studio.js';
import './qr-barcode/studio.js';
import './pdf-toolkit/studio.js';
import './pdf-compressor/studio.js';
import './date-tools/studio.js';

document.addEventListener('alpine:init', () => {
    Alpine.data('photoPrintStudio', () => ({
        photos: [],
        photoPresets: PHOTO_PRESETS,
        mode: 'mixed',
        orientation: 'portrait',
        margin: 8,
        horizontalGap: 3,
        verticalGap: 3,
        manualPreviewZoom: null,
        previewWidth: 0,
        previewHeight: 0,
        previewObserver: null,
        nextId: 1,
        notice: '',
        beforeUnloadHandler: null,
        navigateHandler: null,
        printRoot: null,
        printing: false,
        beforePrintHandler: null,
        afterPrintHandler: null,
        auto: {
            photoId: '', preset: 'passport', width: 35, height: 45, copies: 8, fit: 'cover',
            zoom: 1, positionX: 50, positionY: 50, rotation: 0,
        },
        rows: [],

        init() {
            this.loadDailySheet(false);
            this.$nextTick(() => {
                const viewport = this.$refs.previewViewport;
                if (!viewport || !viewport.isConnected) return;
                const measure = () => {
                    // Leave space for the viewport padding and the page-number label.
                    this.previewWidth = viewport.clientWidth - 16;
                    this.previewHeight = viewport.clientHeight - 40;
                };
                this.previewObserver = new ResizeObserver(measure);
                this.previewObserver.observe(viewport);
                measure();
            });
            this.beforePrintHandler = () => {
                if (!this.printRoot) this.preparePrintDocument(this.layout);
            };
            this.afterPrintHandler = () => this.clearPrintDocument();
            window.addEventListener('beforeprint', this.beforePrintHandler);
            window.addEventListener('afterprint', this.afterPrintHandler);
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
            this.previewObserver?.disconnect();
            window.removeEventListener('beforeprint', this.beforePrintHandler);
            window.removeEventListener('afterprint', this.afterPrintHandler);
            this.clearPrintDocument();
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

        get previewZoom() {
            return this.manualPreviewZoom ?? fitPreviewScale(this.orientation, this.previewWidth, this.previewHeight);
        },

        fitPreview() {
            this.manualPreviewZoom = null;
            this.$nextTick(() => {
                const viewport = this.$refs.previewViewport;
                if (viewport) viewport.scrollTo({ top: 0, left: 0 });
            });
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
                    const firstPhoto = !this.photos.length;
                    this.photos.push(photo);
                    if (!this.auto.photoId) this.auto.photoId = photo.id;
                    if (firstPhoto) {
                        this.rows.forEach((row) => { if (!row.photoId) row.photoId = photo.id; });
                    } else {
                        const unassigned = this.rows.find((row) => !row.photoId);
                        if (unassigned) unassigned.photoId = photo.id;
                    }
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

        loadDailySheet(confirmReplace = true) {
            if (confirmReplace && this.photos.length && !window.confirm('Replace the current sheet with the Daily Photo Sheet? Your original photos will remain available.')) return;
            const photoId = (this.mode === 'auto' ? this.auto.photoId : this.rows[0]?.photoId) || this.photos[0]?.id || '';
            Object.assign(this, DAILY_SHEET_SETTINGS);
            this.mode = 'mixed';
            this.rows = dailyPhotoRows(photoId).map((row) => this.makeRow(row));
            if (confirmReplace) this.fitPreview();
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
            this.loadDailySheet(false);
            this.fitPreview();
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

        // Render a fresh, isolated print tree from the current layout instead of
        // relying on a second reactive copy of the preview. Keep original object URLs.
        preparePrintDocument(layout) {
            this.clearPrintDocument();
            const root = document.createElement('div');
            root.className = 'photo-studio-print';
            root.setAttribute('data-photo-studio-print', '');
            root.setAttribute('aria-hidden', 'true');
            if (!layout.errors.length) {
                for (const page of layout.pages) {
                    const sheet = document.createElement('div');
                    sheet.className = 'photo-sheet photo-print-page';
                    sheet.style.cssText = `width:${page.width}mm;height:${page.height}mm;`;
                    for (const item of page.placements) {
                        const placement = document.createElement('div');
                        placement.className = 'photo-placement';
                        placement.style.cssText = this.placementStyle(item);
                        const image = document.createElement('img');
                        image.alt = '';
                        image.src = this.photo(item.photoId)?.url || '';
                        image.style.cssText = this.imageStyle(item);
                        placement.append(image);
                        sheet.append(placement);
                    }
                    root.append(sheet);
                }
            }
            document.body.append(root);
            document.body.classList.add('photo-studio-printing');
            this.printRoot = root;
            return root;
        },

        clearPrintDocument() {
            this.printRoot?.remove();
            this.printRoot = null;
            this.printing = false;
            document.body.classList.remove('photo-studio-printing');
        },

        async printSheet() {
            if (this.printing) return;
            const layout = this.layout;
            if (layout.errors.length) {
                window.alert('Fix the sheet errors before printing.');
                return;
            }
            if (this.lowQualityCount > 0 && !window.confirm('One or more photos are below the recommended print resolution and may look soft. Print anyway?')) return;

            const snapshot = JSON.stringify(layout);
            const root = this.preparePrintDocument(layout);
            this.printing = true;
            try {
                const images = [...root.querySelectorAll('img')];
                const expected = layout.pages.reduce((sum, page) => sum + page.placements.length, 0);
                if (images.length !== expected || expected !== layout.totalCopies) throw new Error('Photo count mismatch. Please retry.');
                await Promise.all(images.map((image) => image.decode()));
                if (snapshot !== JSON.stringify(this.layout) || this.printRoot !== root) throw new Error('The sheet changed. Please print again.');
                const currentUrls = layout.pages.flatMap((page) => page.placements.map((item) => this.photo(item.photoId)?.url));
                if (images.some((image, index) => image.src !== currentUrls[index])) throw new Error('A photo changed. Please print again.');
                window.print();
            } catch (error) {
                this.clearPrintDocument();
                window.alert(error.message || 'Could not prepare the photo sheet.');
            }
        },
    }));
});

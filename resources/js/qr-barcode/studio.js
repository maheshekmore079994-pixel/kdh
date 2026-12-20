import { BARCODE_TYPES, QR_TYPES, buildLabelLayout, buildQrPayload, safeCodeFilename, validateBarcode } from './logic.js';

document.addEventListener('alpine:init', () => {
    let encoderPromise;
    const loadEncoder = () => encoderPromise ??= import('./encoder.js');

    Alpine.data('qrBarcodeStudio', () => ({
        mode: 'qr',
        qrTypes: QR_TYPES,
        barcodeTypes: BARCODE_TYPES,
        qrType: 'text',
        barcodeFormat: 'CODE128',
        barcodeValue: '',
        upiVerified: false,
        qr: {
            text: '', url: '', phone: '', message: '', ssid: '', security: 'WPA', password: '', hidden: false,
            name: '', organization: '', email: '', website: '', vpa: '', payee: '', amount: '', note: '',
        },
        errorCorrection: 'M',
        filename: 'kdh-code',
        orientation: 'portrait',
        labelWidth: 40,
        labelHeight: 40,
        copies: 12,
        margin: 8,
        horizontalGap: 3,
        verticalGap: 3,
        codeSvg: '',
        encodingError: '',
        busy: false,
        version: 0,
        refreshTimer: null,
        previewWidth: 0,
        previewHeight: 0,
        previewObserver: null,
        currentPage: 0,
        printRoot: null,
        beforePrintHandler: null,
        afterPrintHandler: null,

        init() {
            this.$nextTick(() => {
                const viewport = this.$refs.previewViewport;
                const measure = () => {
                    this.previewWidth = Math.max(1, viewport?.clientWidth - 24 || 1);
                    this.previewHeight = Math.max(1, viewport?.clientHeight - 24 || 1);
                };
                this.previewObserver = new ResizeObserver(measure);
                if (viewport) this.previewObserver.observe(viewport);
                measure();
            });
            this.beforePrintHandler = () => { if (!this.printRoot && this.ready) this.preparePrint(); };
            this.afterPrintHandler = () => this.clearPrint();
            window.addEventListener('beforeprint', this.beforePrintHandler);
            window.addEventListener('afterprint', this.afterPrintHandler);
        },

        destroy() {
            clearTimeout(this.refreshTimer);
            this.previewObserver?.disconnect();
            window.removeEventListener('beforeprint', this.beforePrintHandler);
            window.removeEventListener('afterprint', this.afterPrintHandler);
            this.clearPrint();
        },

        get qrResult() {
            return buildQrPayload(this.qrType, this.qr, this.upiVerified);
        },

        get barcodeResult() {
            return validateBarcode(this.barcodeFormat, this.barcodeValue);
        },

        get validationErrors() {
            return this.mode === 'qr' ? this.qrResult.errors : this.barcodeResult.errors;
        },

        get warnings() {
            return [...(this.mode === 'qr' ? this.qrResult.warnings : []), ...this.layout.warnings];
        },

        get payload() {
            return this.mode === 'qr' ? this.qrResult.payload : this.barcodeResult.value;
        },

        get layout() {
            return buildLabelLayout(this, this.mode);
        },

        get previewPage() {
            return this.layout.pages[Math.min(this.currentPage, Math.max(0, this.layout.pages.length - 1))] || null;
        },

        get ready() {
            return Boolean(this.codeSvg) && !this.busy && this.validationErrors.length === 0 && this.layout.errors.length === 0;
        },

        get paperStyle() {
            return `width:${this.layout.paper.width}mm;height:${this.layout.paper.height}mm;transform:scale(${this.previewScale});transform-origin:top left;`;
        },

        get previewFrameStyle() {
            return `width:${this.layout.paper.width * this.previewScale}mm;height:${this.layout.paper.height * this.previewScale}mm;`;
        },

        get previewScale() {
            const mmToPx = 96 / 25.4;
            return Math.min(1, this.previewWidth / (this.layout.paper.width * mmToPx), this.previewHeight / (this.layout.paper.height * mmToPx));
        },

        get pageRule() {
            return `@page { size: A4 ${this.orientation}; margin: 0; }`;
        },

        changeMode(mode) {
            this.mode = mode;
            if (mode === 'qr') {
                this.labelWidth = 40;
                this.labelHeight = 40;
            } else {
                this.labelWidth = 50;
                this.labelHeight = 25;
            }
            this.currentPage = 0;
            this.scheduleRefresh();
        },

        changePage(direction) {
            this.currentPage = Math.max(0, Math.min(this.layout.pages.length - 1, this.currentPage + direction));
        },

        scheduleRefresh() {
            clearTimeout(this.refreshTimer);
            this.refreshTimer = setTimeout(() => this.refresh(), 120);
        },

        async refresh() {
            const currentVersion = ++this.version;
            this.encodingError = '';
            if (this.validationErrors.length) {
                this.codeSvg = '';
                return;
            }
            this.busy = true;
            try {
                const encoder = await loadEncoder();
                const svg = this.mode === 'qr'
                    ? await encoder.encodeQrSvg(this.payload, this.errorCorrection)
                    : encoder.encodeBarcodeSvg(this.payload, this.barcodeFormat);
                if (currentVersion === this.version) this.codeSvg = svg;
            } catch (error) {
                if (currentVersion === this.version) {
                    this.codeSvg = '';
                    this.encodingError = error.message || 'Could not generate this code.';
                }
            } finally {
                if (currentVersion === this.version) this.busy = false;
            }
        },

        placementStyle(item) {
            return `left:${item.x}mm;top:${item.y}mm;width:${item.width}mm;height:${item.height}mm;`;
        },

        safeName(extension) {
            return `${safeCodeFilename(this.filename, this.mode === 'qr' ? 'kdh-qr' : 'kdh-barcode')}.${extension}`;
        },

        downloadBlob(blob, name) {
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = name;
            link.click();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
        },

        downloadSvg() {
            if (!this.ready) return;
            this.downloadBlob(new Blob([this.codeSvg], { type: 'image/svg+xml;charset=utf-8' }), this.safeName('svg'));
        },

        async pngBlob() {
            const svgBlob = new Blob([this.codeSvg], { type: 'image/svg+xml;charset=utf-8' });
            const url = URL.createObjectURL(svgBlob);
            try {
                const image = new Image();
                image.src = url;
                await image.decode();
                const canvas = document.createElement('canvas');
                if (this.mode === 'qr') {
                    canvas.width = 1200;
                    canvas.height = 1200;
                } else {
                    const ratio = Math.max(1.5, image.naturalWidth / Math.max(1, image.naturalHeight));
                    canvas.width = 1800;
                    canvas.height = Math.round(canvas.width / ratio);
                }
                const context = canvas.getContext('2d');
                context.fillStyle = '#ffffff';
                context.fillRect(0, 0, canvas.width, canvas.height);
                context.drawImage(image, 0, 0, canvas.width, canvas.height);
                return await new Promise((resolve, reject) => canvas.toBlob((blob) => blob ? resolve(blob) : reject(new Error('Could not create PNG output.')), 'image/png'));
            } finally {
                URL.revokeObjectURL(url);
            }
        },

        async downloadPng() {
            if (!this.ready) return;
            this.busy = true;
            try {
                this.downloadBlob(await this.pngBlob(), this.safeName('png'));
            } catch (error) {
                this.encodingError = error.message;
            } finally {
                this.busy = false;
            }
        },

        preparePrint() {
            this.clearPrint();
            if (!this.ready) return null;
            const root = document.createElement('div');
            root.className = 'qr-barcode-print';
            root.setAttribute('data-qr-barcode-print', '');
            for (const page of this.layout.pages) {
                const sheet = document.createElement('div');
                sheet.className = 'qr-barcode-print-page';
                sheet.style.cssText = `width:${page.width}mm;height:${page.height}mm;`;
                for (const item of page.placements) {
                    const label = document.createElement('div');
                    label.className = `qr-barcode-label qr-barcode-label-${this.mode}`;
                    label.style.cssText = this.placementStyle(item);
                    label.innerHTML = this.codeSvg;
                    sheet.append(label);
                }
                root.append(sheet);
            }
            document.body.append(root);
            document.body.classList.add('qr-barcode-printing');
            this.printRoot = root;
            return root;
        },

        clearPrint() {
            this.printRoot?.remove();
            this.printRoot = null;
            document.body.classList.remove('qr-barcode-printing');
        },

        printLabels() {
            if (!this.ready) return;
            this.preparePrint();
            window.print();
        },
    }));
});

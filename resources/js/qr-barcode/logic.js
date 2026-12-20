export const QR_TYPES = Object.freeze([
    { key: 'text', label: 'Text' },
    { key: 'url', label: 'URL' },
    { key: 'whatsapp', label: 'WhatsApp' },
    { key: 'wifi', label: 'Wi-Fi' },
    { key: 'vcard', label: 'vCard' },
    { key: 'upi', label: 'UPI payment' },
]);

export const BARCODE_TYPES = Object.freeze([
    { key: 'CODE128', label: 'Code 128' },
    { key: 'CODE39', label: 'Code 39' },
    { key: 'EAN13', label: 'EAN-13' },
    { key: 'EAN8', label: 'EAN-8' },
]);

const utf8Bytes = (value) => new TextEncoder().encode(String(value)).length;
const finite = (value) => Number.isFinite(Number(value));

export function escapeWifi(value) {
    return String(value || '').replace(/([\\;,:"])/g, '\\$1');
}

export function escapeVCard(value) {
    return String(value || '')
        .replace(/\\/g, '\\\\')
        .replace(/\r?\n/g, '\\n')
        .replace(/;/g, '\\;')
        .replace(/,/g, '\\,');
}

export function buildQrPayload(type, fields, upiVerified = false) {
    const errors = [];
    const warnings = [];
    let payload = '';

    if (type === 'text') {
        payload = String(fields.text || '').trim();
        if (!payload) errors.push('Enter text to encode.');
    } else if (type === 'url') {
        payload = String(fields.url || '').trim();
        try {
            const parsed = new URL(payload);
            if (!['http:', 'https:'].includes(parsed.protocol)) throw new Error();
            payload = parsed.toString();
        } catch {
            errors.push('Enter a complete http:// or https:// URL.');
        }
    } else if (type === 'whatsapp') {
        const phone = String(fields.phone || '').replace(/[^0-9]/g, '');
        if (!/^\d{8,15}$/.test(phone)) errors.push('Enter a WhatsApp number with country code (8–15 digits).');
        payload = `https://wa.me/${phone}`;
        if (String(fields.message || '').trim()) payload += `?text=${encodeURIComponent(String(fields.message).trim())}`;
    } else if (type === 'wifi') {
        const ssid = String(fields.ssid || '');
        const security = ['WPA', 'WEP', 'nopass'].includes(fields.security) ? fields.security : 'WPA';
        if (!ssid.trim()) errors.push('Enter the Wi-Fi network name (SSID).');
        if (utf8Bytes(ssid) > 32) errors.push('Wi-Fi SSID cannot exceed 32 bytes.');
        if (security !== 'nopass' && !String(fields.password || '')) errors.push('Enter the Wi-Fi password or choose Open network.');
        payload = `WIFI:T:${security};S:${escapeWifi(ssid)};`;
        if (security !== 'nopass') payload += `P:${escapeWifi(fields.password)};`;
        if (fields.hidden) payload += 'H:true;';
        payload += ';';
    } else if (type === 'vcard') {
        const name = String(fields.name || '').trim();
        const email = String(fields.email || '').trim();
        if (!name) errors.push('Enter the contact name.');
        if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) errors.push('Enter a valid contact email address.');
        const lines = ['BEGIN:VCARD', 'VERSION:3.0', `N:;${escapeVCard(name)};;;`, `FN:${escapeVCard(name)}`];
        if (String(fields.organization || '').trim()) lines.push(`ORG:${escapeVCard(String(fields.organization).trim())}`);
        if (String(fields.phone || '').trim()) lines.push(`TEL;TYPE=CELL:${escapeVCard(String(fields.phone).trim())}`);
        if (email) lines.push(`EMAIL:${escapeVCard(email)}`);
        if (String(fields.website || '').trim()) lines.push(`URL:${escapeVCard(String(fields.website).trim())}`);
        lines.push('END:VCARD');
        payload = lines.join('\r\n');
    } else if (type === 'upi') {
        const vpa = String(fields.vpa || '').trim();
        const payee = String(fields.payee || '').trim();
        const amount = String(fields.amount || '').trim();
        if (!/^[A-Za-z0-9._-]{2,256}@[A-Za-z]{2,64}$/.test(vpa)) errors.push('Enter a valid UPI ID such as name@bank.');
        if (!payee) errors.push('Enter the verified payee name.');
        if (!upiVerified) errors.push('Confirm that the payee name and UPI ID were verified with the customer.');
        if (amount && (!(Number(amount) > 0) || Number(amount) > 100000)) errors.push('UPI amount must be between ₹0.01 and ₹100,000.');
        const params = new URLSearchParams({ pa: vpa, pn: payee, cu: 'INR' });
        if (amount) params.set('am', Number(amount).toFixed(2));
        if (String(fields.note || '').trim()) params.set('tn', String(fields.note).trim());
        payload = `upi://pay?${params.toString()}`;
        warnings.push('This QR only prepares payment details. It does not confirm a payment or verify the recipient.');
    } else {
        errors.push('Choose a supported QR type.');
    }

    if (utf8Bytes(payload) > 2048) errors.push('QR payload exceeds the 2,048-byte reliable scanning limit. Shorten the content.');
    return { payload, errors: [...new Set(errors)], warnings, bytes: utf8Bytes(payload) };
}

export function eanCheckDigit(body) {
    const digits = String(body).split('').map(Number);
    const sum = digits.slice().reverse().reduce((total, digit, index) => total + digit * (index % 2 === 0 ? 3 : 1), 0);
    return String((10 - (sum % 10)) % 10);
}

export function validateBarcode(format, input) {
    const value = String(input || '').trim();
    const errors = [];
    let normalized = value;

    if (format === 'CODE128') {
        if (!/^[\x20-\x7E]+$/.test(value)) errors.push('Code 128 accepts printable ASCII characters only.');
        if (value.length > 80) errors.push('Code 128 is limited to 80 characters for reliable labels.');
    } else if (format === 'CODE39') {
        if (!/^[0-9A-Z\-\. \$\/\+%]+$/.test(value)) errors.push('Code 39 accepts uppercase A–Z, digits, space and - . $ / + % only.');
        if (value.length > 40) errors.push('Code 39 is limited to 40 characters for reliable labels.');
    } else if (format === 'EAN13' || format === 'EAN8') {
        const bodyLength = format === 'EAN13' ? 12 : 7;
        const fullLength = bodyLength + 1;
        if (!/^\d+$/.test(value) || ![bodyLength, fullLength].includes(value.length)) {
            errors.push(`${format === 'EAN13' ? 'EAN-13' : 'EAN-8'} requires ${bodyLength} digits (checksum added) or ${fullLength} digits (checksum validated).`);
        } else if (value.length === bodyLength) {
            normalized = value + eanCheckDigit(value);
        } else if (value.at(-1) !== eanCheckDigit(value.slice(0, -1))) {
            errors.push(`Invalid ${format === 'EAN13' ? 'EAN-13' : 'EAN-8'} checksum. Expected ${eanCheckDigit(value.slice(0, -1))}.`);
        }
    } else {
        errors.push('Choose a supported barcode format.');
    }
    if (!value) errors.unshift('Enter a barcode value.');
    return { value: normalized, errors: [...new Set(errors)] };
}

export function safeCodeFilename(value, fallback = 'kdh-code') {
    const cleaned = String(value || '').trim().replace(/\.[^.]+$/, '').replace(/[^A-Za-z0-9_-]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 80);
    return cleaned || fallback;
}

export function buildLabelLayout(settings, kind = 'qr') {
    const paper = settings.orientation === 'landscape' ? { width: 297, height: 210 } : { width: 210, height: 297 };
    const width = Number(settings.labelWidth);
    const height = Number(settings.labelHeight);
    const margin = Number(settings.margin);
    const horizontalGap = Number(settings.horizontalGap);
    const verticalGap = Number(settings.verticalGap);
    const requestedCopies = Number(settings.copies);
    const copies = Math.floor(requestedCopies);
    const errors = [];
    const warnings = [];
    for (const [label, value] of [['Label width', width], ['Label height', height], ['Margin', margin], ['Horizontal gap', horizontalGap], ['Vertical gap', verticalGap]]) {
        if (!finite(value) || value < 0 || ((label.includes('width') || label.includes('height')) && value <= 0)) errors.push(`${label} must be a valid positive measurement.`);
    }
    if (!Number.isInteger(requestedCopies) || copies < 1 || copies > 200) errors.push('Copies must be a whole number from 1 to 200.');
    if (margin * 2 >= paper.width || margin * 2 >= paper.height) errors.push('Margins leave no printable A4 area.');
    if (kind === 'qr' && (width < 25 || height < 25)) warnings.push('QR labels below 25 × 25 mm may be difficult to scan after printing.');
    if (kind === 'barcode' && (width < 35 || height < 20)) warnings.push('Barcode labels below 35 × 20 mm may be difficult to scan after printing.');
    if (margin < 5) warnings.push('Margins under 5 mm may be clipped by some printers.');
    if (errors.length) return { paper, pages: [], errors, warnings, total: 0 };

    const availableWidth = paper.width - (margin * 2);
    const availableHeight = paper.height - (margin * 2);
    const columns = Math.floor((availableWidth + horizontalGap) / (width + horizontalGap));
    const rows = Math.floor((availableHeight + verticalGap) / (height + verticalGap));
    if (columns < 1 || rows < 1) return { paper, pages: [], errors: ['The label is larger than the printable A4 area.'], warnings, total: 0 };
    const perPage = columns * rows;
    const usedWidth = (columns * width) + ((columns - 1) * horizontalGap);
    const usedHeight = (rows * height) + ((rows - 1) * verticalGap);
    const startX = margin + ((availableWidth - usedWidth) / 2);
    const startY = margin + ((availableHeight - usedHeight) / 2);
    const pages = [];
    for (let index = 0; index < copies; index += 1) {
        const pageIndex = Math.floor(index / perPage);
        const position = index % perPage;
        if (!pages[pageIndex]) pages[pageIndex] = { width: paper.width, height: paper.height, placements: [] };
        pages[pageIndex].placements.push({
            x: startX + ((position % columns) * (width + horizontalGap)),
            y: startY + (Math.floor(position / columns) * (height + verticalGap)),
            width,
            height,
        });
    }
    return { paper, pages, errors, warnings, total: copies, columns, rows, perPage };
}

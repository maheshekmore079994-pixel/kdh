import assert from 'node:assert/strict';
import test from 'node:test';
import { buildLabelLayout, buildQrPayload, eanCheckDigit, escapeVCard, escapeWifi, safeCodeFilename, validateBarcode } from './logic.js';

test('builds escaped Wi-Fi payloads without field injection', () => {
    assert.equal(escapeWifi('Cafe;5G:Staff\\A'), 'Cafe\\;5G\\:Staff\\\\A');
    const result = buildQrPayload('wifi', { ssid: 'Cafe;5G', security: 'WPA', password: 'p:a;ss', hidden: true });
    assert.deepEqual(result.errors, []);
    assert.equal(result.payload, 'WIFI:T:WPA;S:Cafe\\;5G;P:p\\:a\\;ss;H:true;;');
});

test('builds safe vCard content with escaped delimiters and newlines', () => {
    assert.equal(escapeVCard('A;B,C\\D\nE'), 'A\\;B\\,C\\\\D\\nE');
    const result = buildQrPayload('vcard', { name: 'Mahesh; Cafe', phone: '+91 99999 99999', email: 'test@example.com', organization: 'KDH, Khadavli', website: 'https://example.com' });
    assert.deepEqual(result.errors, []);
    assert.match(result.payload, /FN:Mahesh\\; Cafe/);
    assert.match(result.payload, /ORG:KDH\\, Khadavli/);
});

test('validates URL, WhatsApp and UPI payload requirements', () => {
    assert.match(buildQrPayload('url', { url: 'javascript:alert(1)' }).errors[0], /http/);
    assert.equal(buildQrPayload('whatsapp', { phone: '+91 98765 43210', message: 'Hello KDH' }).payload, 'https://wa.me/919876543210?text=Hello%20KDH');
    assert.match(buildQrPayload('upi', { vpa: 'shop@bank', payee: 'KDH', amount: '10' }, false).errors[0], /Confirm/);
    const upi = buildQrPayload('upi', { vpa: 'shop@bank', payee: 'KDH Cafe', amount: '10', note: 'Print job' }, true);
    assert.deepEqual(upi.errors, []);
    assert.match(upi.payload, /^upi:\/\/pay\?/);
    assert.match(upi.warnings[0], /does not confirm/);
});

test('limits QR payload bytes for reliable scanning', () => {
    assert.match(buildQrPayload('text', { text: 'x'.repeat(2049) }).errors[0], /2,048-byte/);
});

test('calculates and validates EAN checksums', () => {
    assert.equal(eanCheckDigit('400638133393'), '1');
    assert.deepEqual(validateBarcode('EAN13', '400638133393'), { value: '4006381333931', errors: [] });
    assert.deepEqual(validateBarcode('EAN8', '5512345'), { value: '55123457', errors: [] });
    assert.match(validateBarcode('EAN13', '4006381333932').errors[0], /checksum/);
});

test('rejects unsupported Code 39 and Code 128 inputs', () => {
    assert.deepEqual(validateBarcode('CODE39', 'KDH-123').errors, []);
    assert.match(validateBarcode('CODE39', 'lowercase').errors[0], /uppercase/);
    assert.match(validateBarcode('CODE128', 'line\nbreak').errors[0], /printable ASCII/);
});

test('packs repeated physical labels onto exact A4 pages without overlap', () => {
    const layout = buildLabelLayout({ orientation: 'portrait', labelWidth: 40, labelHeight: 40, copies: 30, margin: 8, horizontalGap: 3, verticalGap: 3 }, 'qr');
    assert.deepEqual(layout.paper, { width: 210, height: 297 });
    assert.equal(layout.perPage, 24);
    assert.equal(layout.pages.length, 2);
    assert.equal(layout.pages[0].placements.length, 24);
    for (const page of layout.pages) for (const item of page.placements) {
        assert.ok(item.x >= 8 && item.y >= 8 && item.x + item.width <= 202 && item.y + item.height <= 289);
    }

    const landscape = buildLabelLayout({ orientation: 'landscape', labelWidth: 50, labelHeight: 25, copies: 40, margin: 8, horizontalGap: 3, verticalGap: 3 }, 'barcode');
    assert.deepEqual(landscape.paper, { width: 297, height: 210 });
    for (const page of landscape.pages) for (const item of page.placements) {
        assert.ok(item.x >= 8 && item.y >= 8 && item.x + item.width <= 289 && item.y + item.height <= 202);
    }
});

test('validates oversized labels, copy limits and scanner-size warnings', () => {
    assert.match(buildLabelLayout({ orientation: 'portrait', labelWidth: 300, labelHeight: 40, copies: 1, margin: 8, horizontalGap: 3, verticalGap: 3 }, 'qr').errors[0], /larger/);
    assert.match(buildLabelLayout({ orientation: 'portrait', labelWidth: 20, labelHeight: 20, copies: 201, margin: 2, horizontalGap: 2, verticalGap: 2 }, 'qr').errors[0], /1 to 200/);
    assert.match(buildLabelLayout({ orientation: 'portrait', labelWidth: 40, labelHeight: 40, copies: 1.5, margin: 8, horizontalGap: 3, verticalGap: 3 }, 'qr').errors[0], /whole number/);
    const warnings = buildLabelLayout({ orientation: 'portrait', labelWidth: 20, labelHeight: 20, copies: 1, margin: 2, horizontalGap: 2, verticalGap: 2 }, 'qr').warnings.join(' ');
    assert.match(warnings, /25 × 25/);
    assert.match(warnings, /5 mm/);
});

test('sanitizes download filenames', () => {
    assert.equal(safeCodeFilename('../KDH QR! final.svg'), 'KDH-QR-final');
});

import assert from 'node:assert/strict';
import test from 'node:test';
import QRCode from 'qrcode';
import JsBarcode from 'jsbarcode';
import { BarcodeFormat, BinaryBitmap, DecodeHintType, HybridBinarizer, MultiFormatReader, RGBLuminanceSource } from '@zxing/library';

function decodePixels(luminances, width, height, format) {
    const hints = new Map();
    hints.set(DecodeHintType.POSSIBLE_FORMATS, [format]);
    hints.set(DecodeHintType.TRY_HARDER, true);
    return new MultiFormatReader().decode(new BinaryBitmap(new HybridBinarizer(new RGBLuminanceSource(luminances, width, height))), hints).getText();
}

function qrPixels(value) {
    const qr = QRCode.create(value, { errorCorrectionLevel: 'M' });
    const margin = 4;
    const scale = 8;
    const width = (qr.modules.size + margin * 2) * scale;
    const pixels = new Uint8ClampedArray(width * width).fill(255);
    for (let row = 0; row < qr.modules.size; row += 1) for (let column = 0; column < qr.modules.size; column += 1) {
        if (!qr.modules.get(row, column)) continue;
        for (let y = 0; y < scale; y += 1) for (let x = 0; x < scale; x += 1) {
            pixels[((row + margin) * scale + y) * width + ((column + margin) * scale + x)] = 0;
        }
    }
    return { pixels, width, height: width };
}

function barcodePixels(value, format) {
    const target = {};
    JsBarcode(target, value, { format, displayValue: false });
    const bits = target.encodings.map((encoding) => encoding.data).join('');
    const quiet = 20;
    const scale = 4;
    const width = (bits.length + quiet * 2) * scale;
    const height = 180;
    const pixels = new Uint8ClampedArray(width * height).fill(255);
    for (let index = 0; index < bits.length; index += 1) {
        if (bits[index] !== '1') continue;
        const start = (quiet + index) * scale;
        for (let y = 12; y < height - 12; y += 1) for (let x = 0; x < scale; x += 1) pixels[y * width + start + x] = 0;
    }
    return { pixels, width, height };
}

test('independent ZXing decoder reads a generated QR payload', () => {
    const payload = 'WIFI:T:WPA;S:KDH Cafe;P:Secure123;;';
    const image = qrPixels(payload);
    assert.equal(decodePixels(image.pixels, image.width, image.height, BarcodeFormat.QR_CODE), payload);
});

for (const fixture of [
    ['CODE128', 'KDH-COUNTER-2026', BarcodeFormat.CODE_128],
    ['CODE39', 'KDH-123', BarcodeFormat.CODE_39],
    ['EAN13', '4006381333931', BarcodeFormat.EAN_13],
    ['EAN8', '55123457', BarcodeFormat.EAN_8],
]) {
    test(`independent ZXing decoder reads generated ${fixture[0]}`, () => {
        const image = barcodePixels(fixture[1], fixture[0]);
        assert.equal(decodePixels(image.pixels, image.width, image.height, fixture[2]), fixture[1]);
    });
}

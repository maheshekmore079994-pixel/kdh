import QRCode from 'qrcode';
import JsBarcode from 'jsbarcode';

export async function encodeQrSvg(payload, errorCorrectionLevel = 'M') {
    return QRCode.toString(payload, {
        type: 'svg',
        errorCorrectionLevel,
        margin: 4,
        color: { dark: '#000000', light: '#ffffff' },
    });
}

export function encodeBarcodeSvg(value, format) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    JsBarcode(svg, value, {
        format,
        width: 2,
        height: 80,
        margin: 12,
        displayValue: true,
        font: 'Arial, sans-serif',
        fontSize: 18,
        textMargin: 5,
        lineColor: '#000000',
        background: '#ffffff',
        valid(valid) {
            if (!valid) throw new Error('The barcode encoder rejected this value.');
        },
    });
    svg.setAttribute('preserveAspectRatio', 'xMidYMid meet');
    svg.setAttribute('role', 'img');
    svg.setAttribute('aria-label', `${format} barcode`);
    return svg.outerHTML;
}

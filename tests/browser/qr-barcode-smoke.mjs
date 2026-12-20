import assert from 'node:assert/strict';
import { existsSync } from 'node:fs';
import { mkdir, mkdtemp, readdir, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';

const appUrl = (process.env.QR_BARCODE_URL || 'http://127.0.0.1:8123').replace(/\/$/, '');
const email = process.env.QR_BARCODE_EMAIL || 'browser@example.test';
const password = process.env.QR_BARCODE_PASSWORD || 'BrowserSmoke123!';
const screenshotPath = process.env.QR_BARCODE_EVIDENCE_PATH || '';
const viewportWidth = Number(process.env.QR_BARCODE_VIEWPORT_WIDTH || 1366);
const viewportHeight = Number(process.env.QR_BARCODE_VIEWPORT_HEIGHT || 768);
const candidates = [process.env.CHROME_BIN, 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe', '/usr/bin/google-chrome', '/usr/bin/chromium'].filter(Boolean);
const chromePath = candidates.find(existsSync);
assert.ok(chromePath, 'Chrome/Chromium is required for QR & Barcode Studio browser verification.');

const delay = (milliseconds) => new Promise((resolve) => setTimeout(resolve, milliseconds));
const workDirectory = await mkdtemp(path.join(tmpdir(), 'kdh-qr-barcode-'));
const downloadDirectory = path.join(workDirectory, 'downloads');
const profileDirectory = path.join(workDirectory, 'chrome-profile');
await mkdir(downloadDirectory, { recursive: true });
const port = 9900 + Math.floor(Math.random() * 90);
const chrome = spawn(chromePath, ['--headless=new', '--disable-gpu', '--disable-dev-shm-usage', '--no-first-run', '--no-default-browser-check', '--no-sandbox', `--remote-debugging-port=${port}`, `--user-data-dir=${profileDirectory}`, 'about:blank'], { stdio: 'ignore' });

let socket;
let messageId = 0;
const pending = new Map();
const exceptions = [];
const requests = [];

async function target() {
    for (let attempt = 0; attempt < 300; attempt += 1) {
        try {
            const targets = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
            const page = targets.find((item) => item.type === 'page');
            if (page?.webSocketDebuggerUrl) return page;
        } catch { /* Browser is starting. */ }
        await delay(100);
    }
    throw new Error('Timed out starting Chrome.');
}

async function connect() {
    socket = new WebSocket((await target()).webSocketDebuggerUrl);
    await new Promise((resolve, reject) => {
        socket.addEventListener('open', resolve, { once: true });
        socket.addEventListener('error', reject, { once: true });
    });
    socket.addEventListener('message', (event) => {
        const message = JSON.parse(String(event.data));
        if (message.id && pending.has(message.id)) {
            const request = pending.get(message.id);
            pending.delete(message.id);
            message.error ? request.reject(new Error(message.error.message)) : request.resolve(message.result);
        }
        if (message.method === 'Runtime.exceptionThrown') exceptions.push(message.params.exceptionDetails.exception?.description || message.params.exceptionDetails.text);
        if (message.method === 'Network.requestWillBeSent') requests.push(message.params.request.url);
    });
}

function send(method, params = {}) {
    const id = ++messageId;
    socket.send(JSON.stringify({ id, method, params }));
    return new Promise((resolve, reject) => pending.set(id, { resolve, reject }));
}

async function evaluate(expression) {
    const result = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description || result.exceptionDetails.text);
    return result.result.value;
}

async function waitFor(expression, label, timeout = 20_000) {
    const deadline = Date.now() + timeout;
    while (Date.now() < deadline) {
        if (await evaluate(expression)) return;
        await delay(100);
    }
    throw new Error(`Timed out: ${label}`);
}

async function navigate(url) {
    await send('Page.navigate', { url });
    await waitFor("document.readyState === 'complete'", `loading ${url}`);
}

async function setViewport(width, height) {
    await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: width < 768 });
    await waitFor(`innerWidth === ${width} && innerHeight === ${height}`, 'viewport');
}

async function setValue(selector, value, eventName = 'input') {
    await evaluate(`(() => { const input=document.querySelector(${JSON.stringify(selector)}); input.value=${JSON.stringify(String(value))}; input.dispatchEvent(new Event(${JSON.stringify(eventName)}, { bubbles:true })); })()`);
}

async function click(selector) {
    await evaluate(`document.querySelector(${JSON.stringify(selector)}).click()`);
}

async function screenshot(file) {
    if (!file) return;
    const image = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
    await mkdir(path.dirname(file), { recursive: true });
    await writeFile(file, Buffer.from(image.data, 'base64'));
}

async function waitForDownload(extension) {
    for (let attempt = 0; attempt < 100; attempt += 1) {
        const names = (await readdir(downloadDirectory)).filter((name) => name.endsWith(extension));
        if (names.length) return names[0];
        await delay(100);
    }
    throw new Error(`Timed out downloading ${extension}`);
}

try {
    await connect();
    await send('Page.enable');
    await send('Runtime.enable');
    await send('Network.enable');
    await send('Browser.setDownloadBehavior', { behavior: 'allow', downloadPath: downloadDirectory, eventsEnabled: true });
    await setViewport(viewportWidth, viewportHeight);
    await navigate(`${appUrl}/login`);
    await waitFor("Boolean(document.querySelector('input[name=email]'))", 'login form');
    await evaluate(`(() => { const set=(selector,value)=>{const input=document.querySelector(selector);input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));input.dispatchEvent(new Event('change',{bubbles:true}));};set('input[name=email]',${JSON.stringify(email)});set('input[name=password]',${JSON.stringify(password)});document.querySelector('form').requestSubmit();})()`);
    await waitFor("location.pathname.startsWith('/app/')", 'operator login');
    await navigate(`${appUrl}/app/tools/qr-barcode-studio`);
    await waitFor("Boolean(window.Alpine && document.querySelector('[x-data=qrBarcodeStudio]') && !document.querySelector('.qr-barcode-screen').hasAttribute('x-cloak'))", 'studio initialization');

    const layout = await evaluate(`(() => { const rect=(selector)=>document.querySelector(selector).getBoundingClientRect(); const left=rect('[data-code-input-panel]'); const center=rect('[data-code-preview-panel]'); const right=rect('[data-code-settings-panel]'); const footer=rect('[data-code-output-toolbar]'); return { sameRow:Math.max(left.top,center.top,right.top)-Math.min(left.top,center.top,right.top)<2, centerDominant:center.width>left.width&&center.width>right.width, footerVisible:footer.bottom<=innerHeight+1, pageScroll:document.documentElement.scrollHeight-innerHeight, sidebar:document.body.textContent.includes('New bill (POS)') }; })()`);
    assert.equal(layout.sameRow, true, 'desktop workspace columns must share one row');
    assert.equal(layout.centerDominant, true, 'A4 canvas must remain the dominant workspace');
    assert.equal(layout.footerVisible, true, 'output toolbar must remain visible');
    assert.ok(layout.pageScroll <= 1, `desktop workspace should not page-scroll (${layout.pageScroll}px)`);
    assert.equal(layout.sidebar, false, 'admin sidebar must not appear inside the tool');
    const themes = await evaluate(`(() => { const panel=document.querySelector('[data-code-input-panel]'); const wasDark=document.documentElement.classList.contains('dark'); document.documentElement.classList.remove('dark'); const light=getComputedStyle(panel).backgroundColor; document.documentElement.classList.add('dark'); const dark=getComputedStyle(panel).backgroundColor; document.documentElement.classList.toggle('dark',wasDark); return{light,dark}; })()`);
    assert.notEqual(themes.light, themes.dark, 'workspace must render distinct light and dark themes');

    await setValue('[data-qr-type]', 'wifi', 'change');
    await setValue('[data-qr-ssid]', 'KDH;Cafe:5G');
    await setValue('[data-qr-password]', 's:afe;pass');
    await waitFor("document.querySelector('[data-code-live-preview] svg') && document.querySelectorAll('[data-code-preview-label]').length === 12", 'live Wi-Fi QR and repeated A4 preview');
    const wifi = await evaluate(`(() => { const data=Alpine.$data(document.querySelector('[x-data=qrBarcodeStudio]')); return {payload:data.payload, svg:data.codeSvg, errors:[...data.validationErrors]}; })()`);
    assert.equal(wifi.payload, 'WIFI:T:WPA;S:KDH\\;Cafe\\:5G;P:s\\:afe\\;pass;;');
    assert.deepEqual(wifi.errors, []);
    assert.match(wifi.svg, /<svg/);
    await screenshot(screenshotPath);

    await setValue('[data-code-filename]', '../Cafe QR! final.svg');
    await click('[data-code-download-svg]');
    const svgName = await waitForDownload('.svg');
    assert.equal(svgName, 'Cafe-QR-final.svg', 'download filename must be sanitized');
    assert.match(await readFile(path.join(downloadDirectory, svgName), 'utf8'), /<svg/);
    await click('[data-code-download-png]');
    const pngName = await waitForDownload('.png');
    assert.equal(pngName, 'Cafe-QR-final.png');
    assert.deepEqual([...await readFile(path.join(downloadDirectory, pngName))].slice(0, 8), [137, 80, 78, 71, 13, 10, 26, 10]);

    await setValue('[data-qr-type]', 'url', 'change');
    await setValue('[data-qr-url]', 'javascript:alert(1)');
    await waitFor("document.querySelector('[data-code-validation-error]')?.textContent.includes('http') && document.querySelector('[data-code-print]').disabled", 'visible invalid URL error');

    await setValue('[data-qr-type]', 'upi', 'change');
    await setValue('[data-qr-upi-vpa]', 'cafe@upi');
    await setValue('[data-qr-upi-payee]', 'KDH Cafe');
    await waitFor("document.querySelector('[data-code-validation-error]')?.textContent.includes('Confirm')", 'UPI payee verification gate');
    await click('[data-qr-upi-verified]');
    await waitFor("document.querySelector('[data-code-live-preview] svg') && Alpine.$data(document.querySelector('[x-data=qrBarcodeStudio]')).payload.startsWith('upi://pay?')", 'verified UPI QR');
    assert.match(await evaluate("Alpine.$data(document.querySelector('[x-data=qrBarcodeStudio]')).warnings.join(' ')"), /does not confirm (?:a )?payment/);

    await click('[data-code-mode=barcode]');
    await setValue('[data-barcode-format]', 'EAN13', 'change');
    await setValue('[data-barcode-value]', '400638133393');
    await waitFor("document.querySelector('[data-code-live-preview] svg') && Alpine.$data(document.querySelector('[x-data=qrBarcodeStudio]')).payload === '4006381333931'", 'EAN-13 checksum generation');
    await setValue('[data-barcode-value]', '4006381333932');
    await waitFor("document.querySelector('[data-code-validation-error]')?.textContent.includes('checksum')", 'EAN checksum rejection');
    await setValue('[data-barcode-value]', '400638133393');
    await waitFor("Alpine.$data(document.querySelector('[x-data=qrBarcodeStudio]')).ready", 'valid barcode output');

    await setValue('[data-code-copies]', 31);
    await waitFor("Alpine.$data(document.querySelector('[x-data=qrBarcodeStudio]')).layout.pages.length > 1", 'overflow pagination');
    await evaluate("window.print=()=>{window.__qrPrintCalled=true}");
    await click('[data-code-print]');
    await waitFor("window.__qrPrintCalled === true && Boolean(document.querySelector('[data-qr-barcode-print]'))", 'print invocation');
    const sourceGeometry = await evaluate(`(() => { const data=Alpine.$data(document.querySelector('[x-data=qrBarcodeStudio]')); const pages=[...document.querySelectorAll('[data-qr-barcode-print] .qr-barcode-print-page')]; const labels=[...document.querySelectorAll('[data-qr-barcode-print] .qr-barcode-label')]; return { pages:pages.length, pageStyle:[pages[0].style.width,pages[0].style.height], labelStyle:[labels[0].style.width,labels[0].style.height], expectedPages:data.layout.pages.length, labels:labels.length, expectedLabels:data.layout.total }; })()`);
    assert.equal(sourceGeometry.pages, sourceGeometry.expectedPages);
    assert.equal(sourceGeometry.labels, sourceGeometry.expectedLabels);
    assert.deepEqual(sourceGeometry.pageStyle, ['210mm', '297mm']);
    assert.deepEqual(sourceGeometry.labelStyle, ['50mm', '25mm']);

    await send('Emulation.setEmulatedMedia', { media: 'print' });
    const printGeometry = await evaluate(`(() => { const page=document.querySelector('.qr-barcode-print-page').getBoundingClientRect(); const labels=[...document.querySelectorAll('.qr-barcode-print-page:first-child .qr-barcode-label')].map(node=>{const rect=node.getBoundingClientRect();return{x:rect.x-page.x,y:rect.y-page.y,width:rect.width,height:rect.height,right:rect.right-page.x,bottom:rect.bottom-page.y}}); const overlap=labels.some((a,i)=>labels.some((b,j)=>j>i&&a.x<b.right&&a.right>b.x&&a.y<b.bottom&&a.bottom>b.y)); const visible=[...document.body.children].filter(node=>getComputedStyle(node).display!=='none').map(node=>node.className||node.tagName); return{page:{width:page.width,height:page.height},labels,overlap,visible};})()`);
    const pxToMm = (pixels) => pixels * 25.4 / 96;
    assert.ok(Math.abs(pxToMm(printGeometry.page.width) - 210) < .1);
    assert.ok(Math.abs(pxToMm(printGeometry.page.height) - 297) < .1);
    assert.ok(printGeometry.labels.every((label) => Math.abs(pxToMm(label.width) - 50) < .1 && Math.abs(pxToMm(label.height) - 25) < .1));
    assert.ok(printGeometry.labels.every((label) => label.x >= 0 && label.y >= 0 && label.right <= printGeometry.page.width + .1 && label.bottom <= printGeometry.page.height + .1));
    assert.equal(printGeometry.overlap, false, 'printed labels must never overlap');
    assert.deepEqual(printGeometry.visible, ['qr-barcode-print'], 'only exact print output may remain visible in print media');
    await send('Emulation.setEmulatedMedia', { media: 'screen' });
    await evaluate("window.dispatchEvent(new Event('afterprint'))");
    await waitFor("!document.querySelector('[data-qr-barcode-print]')", 'print cleanup');

    await setValue('[data-code-orientation]', 'landscape', 'change');
    await waitFor("Alpine.$data(document.querySelector('[x-data=qrBarcodeStudio]')).layout.paper.width === 297", 'landscape A4 layout');
    await click('[data-code-print]');
    await waitFor("Boolean(document.querySelector('[data-qr-barcode-print]'))", 'landscape print tree');
    assert.deepEqual(await evaluate(`(() => { const page=document.querySelector('.qr-barcode-print-page'); return [page.style.width,page.style.height]; })()`), ['297mm', '210mm']);
    await send('Emulation.setEmulatedMedia', { media: 'print' });
    const landscapePage = await evaluate(`(() => { const rect=document.querySelector('.qr-barcode-print-page').getBoundingClientRect(); return{width:rect.width,height:rect.height}; })()`);
    assert.ok(Math.abs(pxToMm(landscapePage.width) - 297) < .1);
    assert.ok(Math.abs(pxToMm(landscapePage.height) - 210) < .1);
    await send('Emulation.setEmulatedMedia', { media: 'screen' });
    await evaluate("window.dispatchEvent(new Event('afterprint'))");
    await waitFor("!document.querySelector('[data-qr-barcode-print]')", 'landscape print cleanup');

    await setViewport(900, 900);
    const responsive = await evaluate(`(() => { const left=document.querySelector('[data-code-input-panel]').getBoundingClientRect(); const center=document.querySelector('[data-code-preview-panel]').getBoundingClientRect(); return{stacked:center.top>left.top,horizontalOverflow:document.documentElement.scrollWidth-innerWidth}; })()`);
    assert.equal(responsive.stacked, true, 'narrow workspace must stack panels');
    assert.ok(responsive.horizontalOverflow <= 1, `responsive workspace overflowed by ${responsive.horizontalOverflow}px`);
    await setViewport(viewportWidth, viewportHeight);

    assert.deepEqual(exceptions, [], `browser JavaScript exceptions: ${exceptions.join('; ')}`);
    const remoteRequests = requests.filter((url) => /^https?:/.test(url) && !url.startsWith(appUrl));
    assert.deepEqual(remoteRequests, [], `payload workflow made external requests: ${remoteRequests.join(', ')}`);
    console.log(`QR & Barcode Studio browser smoke passed at ${viewportWidth}x${viewportHeight}: layout, QR/UPI, EAN validation, downloads, pagination and exact A4 print geometry.`);
} finally {
    try { if (socket?.readyState === WebSocket.OPEN) await send('Browser.close'); } catch { chrome.kill(); }
    socket?.close();
    await Promise.race([new Promise((resolve) => chrome.once('exit', resolve)), delay(3_000)]);
    for (let attempt = 0; attempt < 10; attempt += 1) {
        try {
            await rm(workDirectory, { recursive: true, force: true });
            break;
        } catch (error) {
            if (error.code !== 'EBUSY' || attempt === 9) console.warn(`Browser-smoke temporary cleanup warning: ${error.message}`);
            else await delay(250);
        }
    }
}

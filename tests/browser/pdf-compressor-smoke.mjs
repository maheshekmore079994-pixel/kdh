import assert from 'node:assert/strict';
import { mkdir, mkdtemp, readdir, readFile, rm, writeFile } from 'node:fs/promises';
import { existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';
import { PDFDocument, rgb } from 'pdf-lib';

// End-to-end check that pdf.js + pdf-lib compression works in a real Chromium against a running app.
const appUrl = (process.env.PDF_COMPRESSOR_URL || process.env.SCREENSHOT_URL || 'http://127.0.0.1:8123').replace(/\/$/, '');
const email = process.env.PDF_COMPRESSOR_EMAIL || process.env.SCREENSHOT_EMAIL || 'browser@example.test';
const password = process.env.PDF_COMPRESSOR_PASSWORD || process.env.SCREENSHOT_PASSWORD || 'BrowserSmoke123!';
const screenshotPath = process.env.PDF_COMPRESSOR_EVIDENCE_PATH || '';
const chromeCandidates = [process.env.CHROME_BIN, 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe', '/usr/bin/google-chrome', '/usr/bin/chromium'].filter(Boolean);
const chromePath = chromeCandidates.find(existsSync);
assert.ok(chromePath, 'Chrome/Chromium is required for the PDF Compressor browser check.');

const delay = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
const workDirectory = await mkdtemp(path.join(tmpdir(), 'kdh-pdf-compressor-'));
const downloadDirectory = path.join(workDirectory, 'downloads');
const profileDirectory = path.join(workDirectory, 'chrome-profile');
await mkdir(downloadDirectory, { recursive: true });
const port = 9700 + Math.floor(Math.random() * 200);
const chrome = spawn(chromePath, ['--headless=new', '--disable-gpu', '--disable-dev-shm-usage', '--no-first-run', '--no-default-browser-check', '--no-sandbox', `--remote-debugging-port=${port}`, `--user-data-dir=${profileDirectory}`, 'about:blank'], { stdio: 'ignore' });

let socket;
let messageId = 0;
const pending = new Map();
const exceptions = [];

async function target() {
    for (let attempt = 0; attempt < 300; attempt += 1) {
        try {
            const targets = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
            const page = targets.find((item) => item.type === 'page');
            if (page?.webSocketDebuggerUrl) return page;
        } catch { /* starting */ }
        await delay(100);
    }
    throw new Error('Timed out starting Chrome.');
}
async function connect() {
    socket = new WebSocket((await target()).webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { socket.addEventListener('open', resolve, { once: true }); socket.addEventListener('error', reject, { once: true }); });
    socket.addEventListener('message', (event) => {
        const message = JSON.parse(String(event.data));
        if (message.id && pending.has(message.id)) { const r = pending.get(message.id); pending.delete(message.id); message.error ? r.reject(new Error(message.error.message)) : r.resolve(message.result); }
        if (message.method === 'Runtime.exceptionThrown') exceptions.push(message.params.exceptionDetails.exception?.description || message.params.exceptionDetails.text);
    });
}
function send(method, params = {}) { const id = ++messageId; socket.send(JSON.stringify({ id, method, params })); return new Promise((resolve, reject) => pending.set(id, { resolve, reject })); }
async function evaluate(expression) {
    const result = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description || result.exceptionDetails.text);
    return result.result.value;
}
async function waitFor(expression, label, timeout = 20_000) {
    const deadline = Date.now() + timeout;
    while (Date.now() < deadline) { if (await evaluate(expression)) return; await delay(100); }
    throw new Error(`Timed out: ${label}`);
}
async function navigate(url) { await send('Page.navigate', { url }); await waitFor("document.readyState === 'complete'", `loading ${url}`); }
async function setFiles(selector, files) {
    const { root } = await send('DOM.getDocument', { depth: -1, pierce: true });
    const { nodeId } = await send('DOM.querySelector', { nodeId: root.nodeId, selector });
    assert.ok(nodeId, `${selector} must exist.`);
    await send('DOM.setFileInputFiles', { nodeId, files });
}
async function screenshot(file) {
    if (!file) return;
    const image = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
    await mkdir(path.dirname(file), { recursive: true });
    await writeFile(file, Buffer.from(image.data, 'base64'));
}

/** A 3-page A4 "scan": a photo-like JPEG per page so the file is heavy enough to need compression. */
async function sampleScan(file) {
    const base64 = await evaluate(`(() => { const c=document.createElement('canvas'); c.width=1654; c.height=2339; const x=c.getContext('2d'); const g=x.createLinearGradient(0,0,c.width,c.height); g.addColorStop(0,'#fde68a'); g.addColorStop(1,'#1e3a8a'); x.fillStyle=g; x.fillRect(0,0,c.width,c.height); x.fillStyle='#fffdf7'; x.fillRect(60,60,c.width-120,c.height-120); for(let i=0;i<250;i++){x.fillStyle='hsl('+(i*7%360)+' 60% '+(40+i%40)+'%)'; x.fillRect(100+(i*137)%(c.width-300),700+(i*53)%(c.height-900),60,24);} x.fillStyle='#222'; x.font='28px serif'; for(let l=0;l<30;l++){x.fillText('Applicant details line '+(l+1)+' — name, address, mobile, Aadhaar, date of birth',120,560+l*44);} x.fillStyle='#111'; x.font='bold 90px sans-serif'; x.fillText('KDH PDF COMPRESSOR TEST',120,400); return c.toDataURL('image/jpeg',.95).split(',')[1]; })()`);
    const jpeg = Buffer.from(base64, 'base64');
    const doc = await PDFDocument.create();
    const image = await doc.embedJpg(jpeg);
    for (let i = 0; i < 3; i++) {
        const page = doc.addPage([595.28, 841.89]);
        page.drawImage(image, { x: 0, y: 0, width: 595.28, height: 841.89 });
        page.drawText(`Page ${i + 1}`, { x: 40, y: 40, size: 24, color: rgb(1, 1, 1) });
    }
    const bytes = await doc.save();
    await writeFile(file, bytes);
    return bytes.length;
}

try {
    await connect();
    await send('Page.enable');
    await send('Runtime.enable');
    await send('DOM.enable');
    await send('Browser.setDownloadBehavior', { behavior: 'allow', downloadPath: downloadDirectory, eventsEnabled: true });
    await send('Emulation.setDeviceMetricsOverride', { width: 1366, height: 800, deviceScaleFactor: 1, mobile: false });
    await navigate(`${appUrl}/login`);
    await waitFor("Boolean(document.querySelector('input[name=email]'))", 'login form');
    await evaluate(`(() => { const set=(s,v)=>{const i=document.querySelector(s);i.value=v;i.dispatchEvent(new Event('input',{bubbles:true}));i.dispatchEvent(new Event('change',{bubbles:true}));};set('input[name=email]',${JSON.stringify(email)});set('input[name=password]',${JSON.stringify(password)});document.querySelector('form').requestSubmit();})()`);
    await waitFor("location.pathname.startsWith('/app/')", 'operator login');

    const scan = path.join(workDirectory, 'scan.pdf');
    const inputBytes = await sampleScan(scan);
    assert.ok(inputBytes > 60 * 1024, `sample should be heavy, got ${inputBytes}`);

    await navigate(`${appUrl}/app/tools/pdf-compressor`);
    await waitFor("Boolean(window.Alpine && document.querySelector('[data-pdf-compress-input]'))", 'compressor init');
    await setFiles('[data-pdf-compress-input]', [scan]);
    await waitFor("(() => { const d=Alpine.$data(document.querySelector('[x-data=pdfCompressor]')); return !d.busy && (d.pages === 3 || d.error); })()", 'pdf.js page count', 30_000);
    const loadError = await evaluate("Alpine.$data(document.querySelector('[x-data=pdfCompressor]')).error");
    assert.equal(loadError, '', `load error: ${loadError}`);

    await evaluate("(() => { const d=Alpine.$data(document.querySelector('[x-data=pdfCompressor]')); d.useCustom=false; d.targetKb=200; d.maxDpi=150; d.grayscale=false; })()");
    await evaluate("document.querySelector('[data-pdf-compress-run]').click()");
    await waitFor("(() => { const d=Alpine.$data(document.querySelector('[x-data=pdfCompressor]')); return !d.busy && (d.result || d.error); })()", 'compression run', 90_000);
    const outcome = await evaluate("(() => { const d=Alpine.$data(document.querySelector('[x-data=pdfCompressor]')); return { error: d.error, bytes: d.result?.bytes, reached: d.result?.reached, dpi: d.result?.dpi, quality: d.result?.quality, name: d.result?.name }; })()");
    assert.equal(outcome.error, '', `compress error: ${outcome.error}`);
    assert.ok(outcome.reached, `target not reached: ${JSON.stringify(outcome)}`);
    assert.ok(outcome.bytes <= 200 * 1024 && outcome.bytes > 5 * 1024, `unexpected size ${outcome.bytes}`);
    assert.equal(outcome.name, 'scan-compressed.pdf');
    await screenshot(screenshotPath);

    await evaluate("document.querySelector('[data-pdf-compress-download]').click()");
    for (let attempt = 0; attempt < 100 && !(await readdir(downloadDirectory)).some((n) => n.endsWith('.pdf')); attempt += 1) await delay(100);
    const downloads = (await readdir(downloadDirectory)).filter((n) => n.endsWith('.pdf'));
    assert.equal(downloads.length, 1, 'one PDF download');
    const output = await readFile(path.join(downloadDirectory, downloads[0]));
    assert.equal(output.subarray(0, 5).toString('latin1'), '%PDF-');
    assert.equal(output.length, outcome.bytes);
    const reloaded = await PDFDocument.load(output);
    assert.equal(reloaded.getPageCount(), 3);
    const { width, height } = reloaded.getPage(0).getSize();
    assert.ok(Math.abs(width - 595.28) < 0.1 && Math.abs(height - 841.89) < 0.1, 'A4 page size preserved');

    // Grayscale run must also succeed and be no larger.
    await evaluate("(() => { const d=Alpine.$data(document.querySelector('[x-data=pdfCompressor]')); d.grayscale=true; })()");
    await evaluate("document.querySelector('[data-pdf-compress-run]').click()");
    await waitFor("(() => { const d=Alpine.$data(document.querySelector('[x-data=pdfCompressor]')); return !d.busy && (d.result || d.error); })()", 'grayscale run', 90_000);
    const grey = await evaluate("(() => { const d=Alpine.$data(document.querySelector('[x-data=pdfCompressor]')); return { error: d.error, bytes: d.result?.bytes, reached: d.result?.reached }; })()");
    assert.equal(grey.error, '');
    assert.ok(grey.reached && grey.bytes <= 200 * 1024, JSON.stringify(grey));

    assert.deepEqual(exceptions, [], `browser exceptions: ${exceptions.join('; ')}`);
    console.log(`PDF Compressor browser smoke passed: ${inputBytes} → ${outcome.bytes} bytes (${outcome.dpi} DPI, q${outcome.quality}), grayscale ${grey.bytes} bytes, 3 A4 pages preserved.`);
} finally {
    try { if (socket?.readyState === WebSocket.OPEN) await send('Browser.close'); } catch { chrome.kill(); }
    socket?.close();
    await Promise.race([new Promise((resolve) => chrome.once('exit', resolve)), delay(3000)]);
    await rm(workDirectory, { recursive: true, force: true });
}

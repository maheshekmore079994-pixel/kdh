import assert from 'node:assert/strict';
import { mkdir, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises';
import { existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';

const appUrl = (process.env.SCAN_PRINT_URL || 'http://127.0.0.1:8124').replace(/\/$/, '');
assert.match(appUrl, /^http:\/\/(127\.0\.0\.1|localhost):\d+$/, 'Run only against a local test application');
const email = process.env.SCAN_PRINT_EMAIL || 'scan-print-browser@example.test';
const password = process.env.SCAN_PRINT_PASSWORD || 'BrowserSmoke123!';
const chromeCandidates = [process.env.CHROME_BIN, 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe', '/usr/bin/google-chrome', '/usr/bin/chromium'].filter(Boolean);
const chromePath = chromeCandidates.find(existsSync);
assert.ok(chromePath, 'Chrome/Chromium is required for Scan & Print browser verification.');

const delay = (milliseconds) => new Promise((resolve) => setTimeout(resolve, milliseconds));
const workDirectory = await mkdtemp(path.join(tmpdir(), 'kdh-scan-print-'));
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
        } catch { /* Chrome is starting. */ }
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
    throw new Error(`Timed out: ${label}; page=${await evaluate('location.pathname')}; visible=${(await evaluate('document.body?.innerText || ""')).slice(0, 700)}`);
}

async function navigate(url) {
    await send('Page.navigate', { url });
    await waitFor(`location.href === ${JSON.stringify(url)} && document.readyState === 'complete'`, `loading ${url}`);
}

async function setViewport(width, height) {
    await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: width < 768 });
    await waitFor(`innerWidth === ${width} && innerHeight === ${height}`, 'viewport');
}

async function setValue(selector, value, eventName = 'change') {
    await evaluate(`(() => { const input = document.querySelector(${JSON.stringify(selector)}); input.value = ${JSON.stringify(String(value))}; input.dispatchEvent(new Event(${JSON.stringify(eventName)}, { bubbles: true })); })()`);
}

async function setFiles(file) {
    const bytes = (await readFile(file)).toString('base64');
    const name = path.basename(file);
    const mime = name.endsWith('.pdf') ? 'application/pdf' : 'image/png';
    await evaluate(`(() => {
        const data = new DataTransfer();
        const bytes = Uint8Array.from(atob(${JSON.stringify(bytes)}), c => c.charCodeAt(0));
        data.items.add(new File([bytes], ${JSON.stringify(name)}, {type: ${JSON.stringify(mime)}}));
        const input = document.querySelector('input[name=document]');
        input.files = data.files;
        input.dispatchEvent(new Event('change', {bubbles:true}));
    })()`);
}

function twoPagePdf() {
    let pdf = '%PDF-1.4\n';
    const stream = '0 0 0 rg 0 0 595 842 re f\n';
    const objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 5 0 R >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] >>',
        '<< /Length '+Buffer.byteLength(stream)+' >>\nstream\n'+stream+'endstream',
    ];
    const offsets = [];
    for (const [index, object] of objects.entries()) {
        offsets.push(Buffer.byteLength(pdf));
        pdf += (index + 1) + ' 0 obj\n' + object + '\nendobj\n';
    }
    const xref = Buffer.byteLength(pdf);
    pdf += 'xref\n0 6\n0000000000 65535 f \n';
    for (const offset of offsets) pdf += String(offset).padStart(10, '0') + ' 00000 n \n';
    return pdf + 'trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n' + xref + '\n%%EOF\n';
}

async function submitOrder(file, colour, copies, payment) {
    await waitFor("Boolean(document.querySelector('input[name=document]'))", 'upload form');
    // The colour/payment radios are driven by Alpine (x-model); a click before Alpine initialises would be reset.
    await waitFor("Boolean(document.querySelector('[x-data]')?._x_dataStack)", 'upload form scripts');
    await setFiles(file);
    await setValue('input[name=pickup_name]', 'Smoke Guest');
    await evaluate(`document.querySelector('input[name=colour][value=${colour}]').click()`);
    await setValue('input[name=copies]', copies);
    await evaluate(`document.querySelector('input[name=payment_method][value=${payment}]').click()`);
    assert.equal(await evaluate(`document.querySelector('input[name=colour][value=${colour}]').checked && document.querySelector('input[name=payment_method][value=${payment}]').checked`), true, 'colour and payment choices must stick');
    await evaluate("document.querySelector('input[name=consent]').click();document.querySelector('form[enctype]').requestSubmit()");
    await waitFor("location.pathname.includes('/scan-print/status/') && document.querySelector('h1')?.textContent.includes('Print order #')", 'order confirmation');
    return await evaluate("({url:location.href,id:document.querySelector('h1').textContent.match(/#(\\d+)/)[1],body:document.body.innerText,guest:document.querySelector('[data-guest-reference]')?.textContent,upi:document.querySelector('a[href^=\"upi:\"]')?.href})");
}

async function orderText(id) {
    return await evaluate(`document.getElementById('order-${id}')?.innerText || ''`);
}

async function action(id, code, state, reference = '') {
    // Livewire queue: buttons are found by their visible label. Cash confirmation uses wire:confirm (window.confirm);
    // UPI confirmation opens the "scan-print-pay" modal and needs the transaction reference.
    const match = {
        pay: (text) => text.startsWith('Received'),
        start: (text) => text === 'Print now' || text === 'Retry print',
        complete: (text) => text === 'Printed OK',
        fail: (text) => text === 'Failed',
        cancel: (text) => text === 'Cancel',
    };
    await evaluate(`(() => {
        window.confirm = () => true;
        const article = document.getElementById('order-${id}');
        const button = [...article.querySelectorAll('button')].find(b => (${match[code].toString()})(b.textContent.trim()));
        if (!button) throw new Error('No ${code} button for order ${id}');
        button.click();
    })()`);
    if (reference) {
        const referenceInput = "document.querySelector('input[wire\\\\:model=reference]')";
        await waitFor(`(() => { const input = ${referenceInput}; return Boolean(input) && Boolean(input.closest('dialog')?.open); })()`, 'UPI reference modal');
        await evaluate(`(() => { const input = ${referenceInput}; input.value = ${JSON.stringify(reference)}; input.dispatchEvent(new Event('input', { bubbles: true })); })()`);
        await evaluate(`${referenceInput}.form.requestSubmit()`);
    }
    try {
        await waitFor(`document.getElementById('order-${id}')?.innerText.includes(${JSON.stringify(state)})`, state);
    } catch (error) {
        throw new Error(error.message + ': ' + await orderText(id) + ' | ' + JSON.stringify(exceptions));
    }
}

try {
    await connect();
    await send('Page.enable');
    await send('Runtime.enable');
    await send('DOM.enable');
    const png = path.join(workDirectory, 'sample.png');
    const pdf = path.join(workDirectory, 'two-pages.pdf');
    await writeFile(png, Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=', 'base64'));
    await writeFile(pdf, twoPagePdf());

    await navigate(appUrl + '/scan-print');
    await waitFor("Boolean(document.querySelector('input[name=document]'))", 'guest upload');
    await setViewport(390, 844);
    assert.equal(await evaluate("document.documentElement.scrollWidth <= innerWidth + 1"), true, 'Mobile upload must fit width');
    await navigate(appUrl + '/scan-print/editor');
    await waitFor("Boolean(document.querySelector('[data-files]'))", 'multi-file editor');
    const editorFiles = await Promise.all([pdf, png].map(async file => ({name:path.basename(file),bytes:(await readFile(file)).toString('base64'),mime:file.endsWith('.pdf')?'application/pdf':'image/png'})));
    await evaluate(`(async () => {const data=new DataTransfer(); for(const f of ${JSON.stringify(editorFiles)}) {
        if (f.mime==='image/png') {
            const canvas=document.createElement('canvas');canvas.width=200;canvas.height=120;const ctx=canvas.getContext('2d');
            ctx.fillStyle='#ff0000';ctx.fillRect(0,0,100,120);ctx.fillStyle='#0000ff';ctx.fillRect(100,0,100,120);
            const blob=await new Promise(resolve=>canvas.toBlob(resolve,'image/png'));data.items.add(new File([blob],f.name,{type:f.mime}));
        } else data.items.add(new File([Uint8Array.from(atob(f.bytes),c=>c.charCodeAt(0))],f.name,{type:f.mime}));
    } const input=document.querySelector('[data-files]'); input.files=data.files;input.dispatchEvent(new Event('change',{bubbles:true}));})()`);
    await waitFor("document.querySelectorAll('[data-document]').length===2", 'two selected documents');
    await setValue('[data-page-range]', '1', 'input');
    await waitFor("document.querySelector('[data-crop-canvas]')?.width===200", 'local image crop preview');
    await evaluate("document.querySelector('[data-crop-canvas]').scrollIntoView({block:'center'})");
    const rect = await evaluate("(()=>{const r=document.querySelector('[data-crop-canvas]').getBoundingClientRect();return {x:r.x,y:r.y,w:r.width,h:r.height}})()");
    const from = {x:rect.x+rect.w*.2,y:rect.y+rect.h*.15};
    const to = {x:rect.x+rect.w*.8,y:rect.y+rect.h*.85};
    await send('Input.dispatchMouseEvent',{type:'mousePressed',button:'left',clickCount:1,...from});
    await send('Input.dispatchMouseEvent',{type:'mouseMoved',button:'left',buttons:1,...to});
    await send('Input.dispatchMouseEvent',{type:'mouseReleased',button:'left',clickCount:1,...to});
    assert.ok(Number(await evaluate("document.querySelectorAll('[data-document]')[1].querySelector('[data-crop=left]').value")) >= 15,'Image crop drag sets a nonzero left edge');
    await evaluate("const second=document.querySelectorAll('[data-document]')[1];second.querySelector('[data-item-colour]').value='colour';second.querySelector('[data-item-colour]').dispatchEvent(new Event('change'));second.querySelector('[data-item-copies]').value='2';second.querySelector('[data-item-copies]').dispatchEvent(new Event('input'));");
    await evaluate("document.querySelectorAll('[data-rotate]')[1].click(); document.querySelector('[data-consent]').click(); document.querySelector('[data-prepare-button]').click()");
    await waitFor("document.querySelector('[data-customer-preview]').open && !document.querySelector('[data-preview-image]').hidden", 'prepared preview');
    assert.match(await evaluate("document.querySelector('[data-quote]').textContent"), /₹25\.00/);
    const centerPixel = await evaluate("(()=>{const img=document.querySelector('[data-preview-image]');const canvas=document.createElement('canvas');canvas.width=img.naturalWidth;canvas.height=img.naturalHeight;const ctx=canvas.getContext('2d');ctx.drawImage(img,0,0);return [...ctx.getImageData(Math.floor(canvas.width/2),Math.floor(canvas.height/2),1,1).data]})()");
    assert.ok(centerPixel.slice(0,3).every(v=>v<32),'Prepared PDF preview contains the actual source page, not a blank shell');
    await evaluate("document.querySelector('[data-preview-next]').click()");
    await waitFor("document.querySelector('[data-preview-position]').textContent==='2 / 2' && !document.querySelector('[data-preview-image]').hidden", 'second edited page');
    await evaluate("document.querySelector('[data-approved]').click(); document.querySelector('[data-confirm-button]').click()");
    await waitFor("location.pathname.includes('/scan-print/status/') && document.body.innerText.includes('₹25.00')", 'prepared order confirmation');
    await evaluate("document.querySelector('form[action$=\"/scan-print/new\"]').requestSubmit()");
    await waitFor("location.pathname === '/scan-print' && Boolean(document.querySelector('input[name=document]'))", 'new order after editor');
    const cash = await submitOrder(png, 'bw', 2, 'cash');
    assert.match(cash.body, /₹10\.00/);
    assert.match(cash.body, /Pay ₹10\.00/);
    assert.match(cash.body, /Pay cash at the counter/);
    assert.match(cash.body, /We print it/);
    assert.equal(cash.upi, undefined);
    await evaluate("document.querySelector('form[action$=\"/scan-print/new\"]').requestSubmit()");
    await waitFor("location.pathname === '/scan-print' && Boolean(document.querySelector('input[name=document]'))", 'new independent order');
    const upi = await submitOrder(pdf, 'colour', 2, 'upi');
    assert.notEqual(upi.id, cash.id);
    assert.match(cash.guest, /^[A-F0-9]{12}$/);
    assert.equal(upi.guest, cash.guest);
    assert.match(cash.body, /Smoke Guest/);
    assert.match(upi.body, /₹40\.00/);
    assert.match(upi.body, /2 pages × 2 copies/);
    const intent = new URL(upi.upi);
    assert.equal(intent.searchParams.get('pa'), 'smoke@example');
    assert.equal(intent.searchParams.get('am'), '40.00');
    // Never open the UPI intent or send money.

    await setViewport(1366, 768);
    await navigate(appUrl + '/login');
    await waitFor("Boolean(document.querySelector('input[name=email]'))", 'operator login form');
    await setValue('input[name=email]', email, 'input');
    await setValue('input[name=password]', password, 'input');
    await evaluate("document.querySelector('form').requestSubmit()");
    await waitFor("location.pathname.startsWith('/app/')", 'operator login');
    await navigate(appUrl + '/app/scan-print');
    await waitFor("document.querySelector('h1')?.textContent.includes('Scan & Print')", 'operator dashboard');
    assert.ok(await evaluate("[...document.querySelectorAll('a')].some(a=>a.href.endsWith('/app/scan-print/qr'))"), 'Separate shop QR link');
    await navigate(appUrl + '/app/scan-print/qr');
    assert.ok(await evaluate("Boolean(document.querySelector('main svg')) && document.querySelector('main').innerText.includes('/scan-print')"), 'Shop QR and upload URL');
    await navigate(appUrl + '/app/scan-print');
    // Completed orders leave the default "Waiting" tab, so drive the whole flow from the "All" tab.
    await waitFor(`Boolean(document.getElementById('order-${cash.id}'))`, 'queue cards');
    await evaluate("[...document.querySelectorAll('button')].find(b => b.textContent.trim().startsWith('All')).click()");
    await waitFor("[...document.querySelectorAll('button')].some(b => b.textContent.trim().startsWith('All') && b.className.includes('bg-ink'))", 'All tab');
    await waitFor(`Boolean(document.getElementById('order-${cash.id}'))`, 'queue cards on All tab');
    assert.match(await orderText(cash.id), /Smoke Guest/);
    assert.ok((await orderText(cash.id)).includes(cash.guest));
    assert.match(await orderText(cash.id), /Collect ₹10\.00 CASH/);
    assert.match(await orderText(upi.id), /Collect ₹40\.00 UPI/);
    const preview = await evaluate(`(async()=>{const url=${JSON.stringify(appUrl + '/app/scan-print/' + upi.id + '/document?page=1')};const r=await fetch(url);const b=new Uint8Array(await r.arrayBuffer());return {status:r.status,mime:r.headers.get('content-type'),signature:[...b.slice(0,4)],cache:r.headers.get('cache-control')};})()`);
    assert.equal(preview.status, 200);
    assert.match(preview.mime, /image\/png/);
    assert.deepEqual(preview.signature, [137,80,78,71]);
    assert.match(preview.cache, /no-store/);

    await evaluate(`[...document.getElementById('order-${upi.id}').querySelectorAll('button')].find(b => b.textContent.trim() === 'Preview').click()`);
    await waitFor("(() => { const img = document.querySelector('img[alt=\"Document page preview\"]'); return Boolean(img) && img.complete && img.naturalWidth > 0; })()", 'modal page preview');
    await evaluate("Flux.modal('scan-print-preview').close(); window.kdhPageIdentity = 'same-page';");
    await action(cash.id, 'pay', 'Paid · print now');
    assert.equal(await evaluate('window.kdhPageIdentity'), 'same-page', 'Payment must not reload the order page');
    await action(cash.id, 'start', 'You are printing');
    await action(cash.id, 'fail', 'Paid · retry print');
    await action(cash.id, 'start', 'You are printing');
    await action(cash.id, 'complete', 'Hand over against order');
    await action(upi.id, 'pay', 'Paid · print now', 'SMOKE-'+Date.now());
    await action(upi.id, 'start', 'You are printing');
    const printFile = await evaluate(`(async()=>{const a=document.getElementById('order-${upi.id}');const link=[...a.querySelectorAll('a')].find(a=>a.textContent.trim()==='Open print file');const r=await fetch(link.href);return {status:r.status,body:await r.text(),disposition:r.headers.get('content-disposition')};})()`);
    assert.equal(printFile.status, 200);
    assert.equal(printFile.body, twoPagePdf());
    assert.match(printFile.disposition, /attachment/);
    await action(upi.id, 'complete', 'Hand over against order');

    await navigate(cash.url);
    await waitFor("document.body.innerText.includes('Ready! Show your order number')", 'cash customer completion');
    await navigate(upi.url);
    await waitFor("document.body.innerText.includes('Ready! Show your order number')", 'UPI customer completion');
    assert.match(await evaluate('document.body.innerText'), /Received, thank you/);
    assert.deepEqual(exceptions, [], `browser exceptions: ${exceptions.join('; ')}`);
    console.log('Scan & Print browser acceptance passed: mobile guest upload, cash PNG, UPI PDF intent, QR poster, raster preview, Livewire queue confirmations, retry, exact file download and customer completion.');
} finally {
    try { if (socket?.readyState === WebSocket.OPEN) await send('Browser.close'); } catch { chrome.kill(); }
    socket?.close();
    await Promise.race([new Promise((resolve) => chrome.once('exit', resolve)), delay(3000)]);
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

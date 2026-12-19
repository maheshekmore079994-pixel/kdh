import assert from 'node:assert/strict';
import { mkdir, mkdtemp, readdir, readFile, rm, writeFile } from 'node:fs/promises';
import { existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';

const appUrl = (process.env.IMAGE_TOOLKIT_URL || 'http://127.0.0.1:8123').replace(/\/$/, '');
const email = process.env.IMAGE_TOOLKIT_EMAIL || 'browser@example.test';
const password = process.env.IMAGE_TOOLKIT_PASSWORD || 'BrowserSmoke123!';
const screenshotPath = process.env.IMAGE_TOOLKIT_EVIDENCE_PATH || '';
const viewportWidth = Number(process.env.IMAGE_TOOLKIT_VIEWPORT_WIDTH || 1366);
const viewportHeight = Number(process.env.IMAGE_TOOLKIT_VIEWPORT_HEIGHT || 768);
const chromeCandidates = [process.env.CHROME_BIN, 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe', '/usr/bin/google-chrome', '/usr/bin/chromium'].filter(Boolean);
const chromePath = chromeCandidates.find(existsSync);
assert.ok(chromePath, 'Chrome/Chromium is required for Image Toolkit browser verification.');

const delay = (milliseconds) => new Promise((resolve) => setTimeout(resolve, milliseconds));
const workDirectory = await mkdtemp(path.join(tmpdir(), 'kdh-image-toolkit-'));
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

async function setValue(selector, value, eventName = 'change') {
    await evaluate(`(() => { const input = document.querySelector(${JSON.stringify(selector)}); input.value = ${JSON.stringify(String(value))}; input.dispatchEvent(new Event(${JSON.stringify(eventName)}, { bubbles: true })); })()`);
}

async function setFiles(files) {
    const { root } = await send('DOM.getDocument', { depth: -1, pierce: true });
    const { nodeId } = await send('DOM.querySelector', { nodeId: root.nodeId, selector: '[data-image-input]' });
    assert.ok(nodeId, 'Image input must exist.');
    await send('DOM.setFileInputFiles', { nodeId, files });
}

async function canvasFile(file, type, width, height, transparent = false) {
    const base64 = await evaluate(`(() => { const canvas = document.createElement('canvas'); canvas.width=${width}; canvas.height=${height}; const context=canvas.getContext('2d'); ${transparent ? "context.clearRect(0,0,canvas.width,canvas.height);" : "context.fillStyle='#e2e8f0';context.fillRect(0,0,canvas.width,canvas.height);"} context.fillStyle='#0f766e';context.fillRect(canvas.width*.12,canvas.height*.18,canvas.width*.76,canvas.height*.64);context.fillStyle='white';context.font='bold '+Math.round(canvas.width*.07)+'px sans-serif';context.fillText('KDH IMAGE TEST',canvas.width*.2,canvas.height*.52);return canvas.toDataURL(${JSON.stringify(type)},.92).split(',')[1];})()`);
    await writeFile(file, Buffer.from(base64, 'base64'));
}

async function addExifOrientation6(file) {
    const jpeg = await readFile(file);
    const payload = Buffer.from([0x45,0x78,0x69,0x66,0,0,0x49,0x49,0x2a,0,8,0,0,0,1,0,0x12,1,3,0,1,0,0,0,6,0,0,0,0,0,0,0]);
    const marker = Buffer.from([0xff,0xe1,0,0x22]);
    await writeFile(file, Buffer.concat([jpeg.subarray(0, 2), marker, payload, jpeg.subarray(2)]));
}

async function screenshot(file) {
    if (!file) return;
    const image = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
    await mkdir(path.dirname(file), { recursive: true });
    await writeFile(file, Buffer.from(image.data, 'base64'));
}

try {
    await connect();
    await send('Page.enable');
    await send('Runtime.enable');
    await send('DOM.enable');
    await send('Browser.setDownloadBehavior', { behavior: 'allow', downloadPath: downloadDirectory, eventsEnabled: true });
    await setViewport(viewportWidth, viewportHeight);
    await navigate(`${appUrl}/login`);
    await waitFor("Boolean(document.querySelector('input[name=email]'))", 'login form');
    await evaluate(`(() => { const set=(selector,value)=>{const input=document.querySelector(selector);input.value=value;input.dispatchEvent(new Event('input',{bubbles:true}));input.dispatchEvent(new Event('change',{bubbles:true}));};set('input[name=email]',${JSON.stringify(email)});set('input[name=password]',${JSON.stringify(password)});document.querySelector('form').requestSubmit();})()`);
    await waitFor("location.pathname.startsWith('/app/')", 'operator login');

    const orientedJpeg = path.join(workDirectory, 'oriented-photo.jpg');
    const transparentPng = path.join(workDirectory, 'transparent-signature.png');
    await canvasFile(orientedJpeg, 'image/jpeg', 1400, 900);
    await addExifOrientation6(orientedJpeg);
    await canvasFile(transparentPng, 'image/png', 900, 300, true);

    await navigate(`${appUrl}/app/tools/image-toolkit`);
    await waitFor("Boolean(window.Alpine && document.querySelector('[data-image-input]') && !document.querySelector('.image-toolkit-screen').hasAttribute('x-cloak'))", 'Image Toolkit initialization');
    await setFiles([orientedJpeg, transparentPng]);
    await waitFor("document.querySelectorAll('[data-image-item]').length === 2 && Alpine.$data(document.querySelector('[x-data=imageToolkit]')).items.every(item => item.loaded || item.error)", 'batch image load');

    const loadState = await evaluate(`(() => { const data=Alpine.$data(document.querySelector('[x-data=imageToolkit]')); return data.items.map(item=>({name:item.name,width:item.width,height:item.height,error:item.error})); })()`);
    assert.deepEqual(loadState.map((item) => item.name), ['oriented-photo.jpg', 'transparent-signature.png']);
    assert.deepEqual([loadState[0].width, loadState[0].height], [900, 1400], 'EXIF orientation 6 must be normalized on load');
    assert.deepEqual([loadState[1].width, loadState[1].height], [900, 300]);
    assert.equal(await evaluate("[...document.querySelectorAll('[data-image-item]')].every(item => !item.textContent.includes('Reading image'))"), true, 'loaded dimensions must update reactively in the file rail');

    const layout = await evaluate(`(() => { const rect=(selector)=>document.querySelector(selector).getBoundingClientRect(); const left=rect('[data-image-files-panel]');const center=rect('[data-image-editor-panel]');const right=rect('[data-image-settings-panel]');const toolbar=rect('[data-image-output-toolbar]');return{sameRow:Math.max(left.top,center.top,right.top)-Math.min(left.top,center.top,right.top)<2,dominant:center.width>left.width&&center.width>right.width,toolbarVisible:toolbar.bottom<=innerHeight+1,pageScroll:document.documentElement.scrollHeight-innerHeight,sidebar:document.body.textContent.includes('New bill (POS)')};})()`);
    assert.equal(layout.sameRow, true);
    assert.equal(layout.dominant, true);
    assert.equal(layout.toolbarVisible, true);
    assert.ok(layout.pageScroll <= 1);
    assert.equal(layout.sidebar, false);

    await setValue('[data-image-preset]', 'signature-200');
    await waitFor("Alpine.$data(document.querySelector('[x-data=imageToolkit]')).settings.width === 200", 'signature preset');
    await evaluate("document.querySelector('[data-image-lock-aspect]').click()");
    await setValue('[data-image-width]', 300);
    await waitFor("Alpine.$data(document.querySelector('[x-data=imageToolkit]')).settings.height === 120", 'locked aspect resize');
    await evaluate("document.querySelector('[data-image-unit=mm]').click()");
    await waitFor("Alpine.$data(document.querySelector('[x-data=imageToolkit]')).settings.unit === 'mm'", 'millimetre mode');
    await evaluate(`(() => { const data=Alpine.$data(document.querySelector('[x-data=imageToolkit]')); data.settings.lockAspect=false; data.settings.width=35; data.settings.height=45; data.settings.dpi=300; data.schedulePreview(); })()`);
    await waitFor("document.querySelector('[data-image-output-dimensions]').textContent.includes('413 × 531')", 'mm and DPI output dimensions');

    const cropBefore = await evaluate("({...Alpine.$data(document.querySelector('[x-data=imageToolkit]')).active.crop})");
    const handle = await evaluate(`(() => { const handle=document.querySelector('.image-toolkit-handle.-bottom-2.-right-2').getBoundingClientRect(); return{x:handle.left+handle.width/2,y:handle.top+handle.height/2};})()`);
    await send('Input.dispatchMouseEvent', { type: 'mousePressed', x: handle.x, y: handle.y, button: 'left', clickCount: 1 });
    await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: handle.x - 70, y: handle.y - 50, button: 'left', buttons: 1 });
    await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: handle.x - 70, y: handle.y - 50, button: 'left', clickCount: 1 });
    await waitFor(`Alpine.$data(document.querySelector('[x-data=imageToolkit]')).active.crop.width < ${cropBefore.width - 10}`, 'real crop-handle resize');
    await evaluate("document.querySelector('[data-image-rotate-right]').click(); document.querySelectorAll('[data-image-editor-panel] button')[2].click()");
    await waitFor("(() => { const settings=Alpine.$data(document.querySelector('[x-data=imageToolkit]')).settings; return settings.rotation === 90 && settings.flipX; })()", 'rotate and flip');

    await setValue('[data-image-preset]', 'application-photo');
    await setValue('[data-image-format]', 'jpeg');
    await setValue('[data-image-target-kb]', 50);
    await evaluate("document.querySelector('[data-image-process]').click()");
    await waitFor("Alpine.$data(document.querySelector('[x-data=imageToolkit]')).items.every(item => item.result && !item.busy)", 'target-size batch processing', 30_000);
    const compressed = await evaluate("Alpine.$data(document.querySelector('[x-data=imageToolkit]')).items.map(item => ({bytes:item.result.bytes,width:item.result.width,height:item.result.height,targetMet:item.result.targetMet}))");
    assert.ok(compressed.every((item) => item.width === 200 && item.height === 230 && item.bytes <= 50 * 1024 && item.targetMet), JSON.stringify(compressed));

    await evaluate(`(() => { const data=Alpine.$data(document.querySelector('[x-data=imageToolkit]')); data.selectItem(data.items[1]); data.settings.format='png'; data.settings.fit='contain'; data.settings.unit='px'; data.settings.width=300; data.settings.height=300; data.settings.targetEnabled=false; data.schedulePreview(); })()`);
    await evaluate("document.querySelector('[data-image-process]').click()");
    await waitFor("(() => { const data=Alpine.$data(document.querySelector('[x-data=imageToolkit]')); return !data.processing && data.items[1].result?.name.endsWith('.png'); })()", 'PNG transparency output');
    const alpha = await evaluate(`(async()=>{const data=Alpine.$data(document.querySelector('[x-data=imageToolkit]'));const image=new Image();image.src=data.items[1].result.url;await image.decode();const canvas=document.createElement('canvas');canvas.width=image.width;canvas.height=image.height;canvas.getContext('2d').drawImage(image,0,0);return canvas.getContext('2d').getImageData(0,0,1,1).data[3];})()`);
    assert.equal(alpha, 0, 'PNG transparent padding must remain transparent');

    await evaluate(`(() => { const data=Alpine.$data(document.querySelector('[x-data=imageToolkit]')); data.settings.format='jpeg';data.settings.fit='cover';data.settings.width=2000;data.settings.height=2000;data.settings.targetEnabled=true;data.settings.targetKb=1;data.schedulePreview(); })()`);
    await waitFor("Alpine.$data(document.querySelector('[x-data=imageToolkit]')).qualityWarning.includes('Low-resolution warning')", 'low-resolution enlargement warning');
    await evaluate("document.querySelector('[data-image-process]').click()");
    await waitFor("(() => { const data=Alpine.$data(document.querySelector('[x-data=imageToolkit]')); return !data.processing && data.items.every(item => item.result); })()", 'impossible target result', 30_000);
    const impossible = await evaluate("Alpine.$data(document.querySelector('[x-data=imageToolkit]')).items.map(item => ({targetMet:item.result.targetMet,warning:item.result.warning,width:item.result.width,height:item.result.height}))");
    assert.ok(impossible.every((item) => !item.targetMet && item.warning.includes('not possible') && item.width === 2000 && item.height === 2000), JSON.stringify(impossible));

    await evaluate(`(() => { const data=Alpine.$data(document.querySelector('[x-data=imageToolkit]')); data.settings.preset='application-photo';data.settings.unit='px';data.settings.width=200;data.settings.height=230;data.settings.format='jpeg';data.settings.fit='cover';data.settings.targetEnabled=true;data.settings.targetKb=50;data.settings.rotation=0;data.settings.flipX=false;data.settings.flipY=false;data.items.forEach(item=>item.crop={x:0,y:0,width:item.width,height:item.height});data.schedulePreview(); })()`);
    await evaluate("document.querySelector('[data-image-process]').click()");
    await waitFor("(() => { const data=Alpine.$data(document.querySelector('[x-data=imageToolkit]')); return !data.processing && data.items.every(item => item.result?.targetMet && !item.result.warning); })()", 'clean final screenshot state');
    await screenshot(screenshotPath);
    await evaluate("document.querySelector('[data-image-process-download]').click()");
    for (let attempt = 0; attempt < 100 && !(await readdir(downloadDirectory)).some((name) => name.endsWith('.zip')); attempt += 1) await delay(100);
    const downloads = (await readdir(downloadDirectory)).filter((name) => name.endsWith('.zip'));
    assert.equal(downloads.length, 1, 'batch action must provide one reliable direct ZIP download');
    const zipText = (await readFile(path.join(downloadDirectory, downloads[0]))).toString('latin1');
    assert.match(zipText, /oriented-photo-kdh\.jpg/);
    assert.match(zipText, /transparent-signature-kdh\.jpg/);

    await evaluate("document.querySelector('[data-image-reset-edits]').click()");
    await waitFor("(() => { const data=Alpine.$data(document.querySelector('[x-data=imageToolkit]')); return data.settings.rotation === 0 && !data.settings.flipX && data.active.crop.x === 0; })()", 'edit reset');
    await evaluate("window.confirm=()=>true; document.querySelector('[data-image-clear-all]').click()");
    await waitFor("Alpine.$data(document.querySelector('[x-data=imageToolkit]')).items.length === 0 && document.querySelector('[data-image-process]').disabled", 'clear all');
    assert.deepEqual(exceptions, [], `browser exceptions: ${exceptions.join('; ')}`);
    console.log('Image Toolkit browser smoke passed: EXIF, crop, resize, mm/DPI, target KB, conversion, transparency, batch download, reset and privacy layout.');
} finally {
    try { if (socket?.readyState === WebSocket.OPEN) await send('Browser.close'); } catch { chrome.kill(); }
    socket?.close();
    await Promise.race([new Promise((resolve) => chrome.once('exit', resolve)), delay(3000)]);
    await rm(workDirectory, { recursive: true, force: true });
}

import assert from 'node:assert/strict';
import { mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises';
import { existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';

const appUrl = (process.env.DOCUMENT_STUDIO_URL || 'http://127.0.0.1:8123').replace(/\/$/, '');
const email = process.env.DOCUMENT_STUDIO_EMAIL || 'browser@example.test';
const password = process.env.DOCUMENT_STUDIO_PASSWORD || 'BrowserSmoke123!';
const viewportWidth = Number(process.env.DOCUMENT_STUDIO_VIEWPORT_WIDTH || 1366);
const viewportHeight = Number(process.env.DOCUMENT_STUDIO_VIEWPORT_HEIGHT || 768);
const evidencePath = process.env.DOCUMENT_STUDIO_EVIDENCE_PATH || '';
const cropEvidencePath = process.env.DOCUMENT_STUDIO_CROP_EVIDENCE_PATH || '';
const chromeCandidates = [
    process.env.CHROME_BIN,
    'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
    '/usr/bin/google-chrome',
    '/usr/bin/google-chrome-stable',
    '/usr/bin/chromium',
    '/usr/bin/chromium-browser',
].filter(Boolean);
const chromePath = chromeCandidates.find(existsSync);

assert.ok(chromePath, `Chrome/Chromium not found. Checked: ${chromeCandidates.join(', ')}`);

const delay = (milliseconds) => new Promise((resolve) => setTimeout(resolve, milliseconds));
const port = 9333 + Math.floor(Math.random() * 500);
const workDirectory = await mkdtemp(path.join(tmpdir(), 'kdh-document-studio-'));
const profileDirectory = path.join(workDirectory, 'chrome-profile');
const chrome = spawn(chromePath, [
    '--headless=new',
    '--disable-gpu',
    '--no-first-run',
    '--no-default-browser-check',
    '--no-sandbox',
    `--remote-debugging-port=${port}`,
    `--user-data-dir=${profileDirectory}`,
    'about:blank',
], { stdio: 'ignore' });

let socket;
const pending = new Map();
const exceptions = [];
let messageId = 0;

async function debuggingTarget() {
    const deadline = Date.now() + 15_000;
    while (Date.now() < deadline) {
        try {
            const response = await fetch(`http://127.0.0.1:${port}/json/list`);
            const targets = await response.json();
            const target = targets.find((candidate) => candidate.type === 'page');
            if (target?.webSocketDebuggerUrl) return target;
        } catch {
            // Chrome may still be starting.
        }
        await delay(100);
    }
    throw new Error('Timed out while starting headless Chrome.');
}

async function waitForServer() {
    const deadline = Date.now() + 15_000;
    while (Date.now() < deadline) {
        try {
            const response = await fetch(`${appUrl}/login`, { redirect: 'manual' });
            if (response.status > 0 && response.status < 500) return;
        } catch {
            // The local PHP server may still be starting.
        }
        await delay(100);
    }
    throw new Error(`Timed out waiting for ${appUrl}.`);
}

async function connect() {
    const target = await debuggingTarget();
    socket = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => {
        socket.addEventListener('open', resolve, { once: true });
        socket.addEventListener('error', reject, { once: true });
    });
    socket.addEventListener('message', (event) => {
        const message = JSON.parse(String(event.data));
        if (message.id && pending.has(message.id)) {
            const { resolve, reject } = pending.get(message.id);
            pending.delete(message.id);
            if (message.error) reject(new Error(`${message.error.message}: ${JSON.stringify(message.error.data || {})}`));
            else resolve(message.result);
        }
        if (message.method === 'Runtime.exceptionThrown') {
            const details = message.params.exceptionDetails;
            exceptions.push(details.exception?.description || details.exception?.value || details.text);
        }
    });
}

function send(method, params = {}) {
    const id = ++messageId;
    socket.send(JSON.stringify({ id, method, params }));
    return new Promise((resolve, reject) => pending.set(id, { resolve, reject }));
}

async function evaluate(expression) {
    const result = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
    if (result.exceptionDetails) throw new Error(result.exceptionDetails.text);
    return result.result.value;
}

async function waitFor(expression, message, timeout = 15_000) {
    const deadline = Date.now() + timeout;
    while (Date.now() < deadline) {
        if (await evaluate(expression)) return;
        await delay(100);
    }
    throw new Error(`Timed out: ${message}`);
}

async function navigate(url) {
    await send('Page.navigate', { url });
    await waitFor("document.readyState === 'complete'", `loading ${url}`);
}

async function setInputFile(side, file) {
    const { root } = await send('DOM.getDocument', { depth: -1, pierce: true });
    const { nodeId } = await send('DOM.querySelector', { nodeId: root.nodeId, selector: `[data-document-side=${side}] [data-document-input]` });
    assert.ok(nodeId, `${side} file input must exist`);
    await send('DOM.setFileInputFiles', { nodeId, files: [file] });
}

async function syntheticJpeg(file, width, height, color, label) {
    const base64 = await evaluate(`(() => {
        const canvas = document.createElement('canvas');
        canvas.width = ${width}; canvas.height = ${height};
        const context = canvas.getContext('2d');
        context.fillStyle = ${JSON.stringify(color)}; context.fillRect(0, 0, canvas.width, canvas.height);
        context.fillStyle = '#ffffff'; context.fillRect(24, 24, canvas.width - 48, canvas.height - 48);
        context.fillStyle = '#111827'; context.font = 'bold 42px sans-serif'; context.fillText(${JSON.stringify(label)}, 52, 90);
        return canvas.toDataURL('image/jpeg', 0.92).split(',')[1];
    })()`);
    await writeFile(file, Buffer.from(base64, 'base64'));
}

async function captureScreenshot(file) {
    if (!file) return;
    const screenshot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
    await mkdir(path.dirname(file), { recursive: true });
    await writeFile(file, Buffer.from(screenshot.data, 'base64'));
}

async function setViewport(width, height) {
    await send('Emulation.setDeviceMetricsOverride', {
        width,
        height,
        deviceScaleFactor: 1,
        mobile: width < 768,
    });
    await waitFor(`window.innerWidth === ${width} && window.innerHeight === ${height}`, `${width}x${height} viewport`);
}

async function setFormValue(selector, value, eventName = 'change') {
    await evaluate(`(() => { const input = document.querySelector(${JSON.stringify(selector)}); input.value = ${JSON.stringify(String(value))}; input.dispatchEvent(new Event(${JSON.stringify(eventName)}, { bubbles: true })); })()`);
}

try {
    await waitForServer();
    await connect();
    await send('Page.enable');
    await send('Runtime.enable');
    await send('DOM.enable');
    await setViewport(viewportWidth, viewportHeight);

    await navigate(`${appUrl}/login`);
    await waitFor("Boolean(document.querySelector('input[name=email]'))", 'login form');
    await evaluate(`(() => {
        const set = (selector, value) => {
            const input = document.querySelector(selector);
            input.value = value;
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.dispatchEvent(new Event('change', { bubbles: true }));
        };
        set('input[name=email]', ${JSON.stringify(email)});
        set('input[name=password]', ${JSON.stringify(password)});
        document.querySelector('form').requestSubmit();
    })()`);
    await waitFor("location.pathname.startsWith('/app/')", 'operator login', 20_000);

    await navigate(`${appUrl}/app/tools/document-studio`);
    await waitFor("document.querySelectorAll('[data-document-side]').length === 2 && !document.querySelector('.document-studio-screen').hasAttribute('x-cloak')", 'Document Studio Alpine initialization', 20_000);
    await evaluate(`(() => {
        window.confirm = () => true;
        window.print = () => { window.__documentStudioPrintCalled = true; };
        window.__documentLongTasks = [];
        if ('PerformanceObserver' in window && PerformanceObserver.supportedEntryTypes?.includes('longtask')) {
            window.__documentLongTaskObserver = new PerformanceObserver(list => window.__documentLongTasks.push(...list.getEntries().map(entry => entry.duration)));
            window.__documentLongTaskObserver.observe({ type: 'longtask', buffered: true });
        }
    })()`);

    const frontFile = path.join(workDirectory, 'front.jpg');
    const backFile = path.join(workDirectory, 'back.jpg');
    const replacementFile = path.join(workDirectory, 'replacement.jpg');
    const unsupportedFile = path.join(workDirectory, 'unsupported.txt');
    await syntheticJpeg(frontFile, 2400, 1600, '#1d4ed8', 'FRONT');
    await syntheticJpeg(backFile, 1800, 1200, '#047857', 'BACK');
    await syntheticJpeg(replacementFile, 1200, 1800, '#7c3aed', 'REPLACEMENT');
    await writeFile(unsupportedFile, 'not an image');

    await setInputFile('front', unsupportedFile);
    await waitFor("(() => { const error = document.querySelector('[data-document-side=front] [data-document-error]'); return getComputedStyle(error).display !== 'none' && error.textContent.includes('not a supported'); })()", 'visible unsupported-file error');

    const loadStarted = Date.now();
    await setInputFile('front', frontFile);
    try {
        await waitFor("(() => { const side = document.querySelector('[data-document-side=front]'); return side.querySelector('img[src^=\"blob:\"]') && getComputedStyle(document.querySelector('[data-document-editor]')).display !== 'none'; })()", 'front corrected preview', 20_000);
    } catch (error) {
        const state = await evaluate(`(() => {
            const data = Alpine.$data(document.querySelector('[x-data=documentStudio]'));
            const side = data.side('front');
            return { loaded: side.loaded, busy: side.busy, error: side.error, preview: Boolean(side.previewUrl), dimensions: [side.sourceWidth, side.sourceHeight], active: data.activeSideKey, exceptions: ${JSON.stringify(exceptions)} };
        })()`);
        throw new Error(`${error.message}. State: ${JSON.stringify(state)}`);
    }
    assert.equal(await evaluate("document.querySelector('[data-document-side=front] [data-document-dimensions]').textContent"), '2400 × 1600 px');

    await setInputFile('back', backFile);
    await waitFor("(() => [...document.querySelectorAll('[data-document-side]')].every(side => side.querySelector('img[src^=\"blob:\"]')) && document.querySelectorAll('[data-document-preview-placement]').length === 2 && document.querySelector('[data-document-layout-summary]').textContent.trim().startsWith('2'))()", 'front/back cards and two-side A4 preview', 20_000);
    const sourceLoadMs = Date.now() - loadStarted;
    const loadedState = await evaluate(`(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return { dom: document.querySelector('[data-document-layout-summary]').textContent.trim(), available: data.availableSides, layoutItems: data.layout.totalItems, sides: data.sides.map(side => ({ key: side.key, loaded: side.loaded, preview: Boolean(side.previewUrl), error: side.error })) }; })()`);
    assert.match(loadedState.dom, /^2\s+sides\s*·\s*1 page$/);
    assert.equal(await evaluate("document.querySelector('[data-document-print]').disabled"), false, 'Print / Save PDF must be enabled');
    assert.equal(await evaluate("document.documentElement.scrollHeight <= window.innerHeight + 1"), true, 'desktop workspace must not create page scroll');
    await captureScreenshot(evidencePath);

    for (const [width, height] of [[1280, 720], [1024, 768]]) {
        await setViewport(width, height);
        const responsiveState = await evaluate(`(() => {
            const editor = document.querySelector('[data-document-editor]').closest('section').getBoundingClientRect();
            const preview = document.querySelector('[data-document-preview-page]').closest('section').getBoundingClientRect();
            return { horizontalOverflow: document.documentElement.scrollWidth - window.innerWidth, verticalOverflow: document.documentElement.scrollHeight - window.innerHeight, sameRow: Math.abs(editor.top - preview.top) < 80 };
        })()`);
        assert.ok(responsiveState.horizontalOverflow <= 1, `${width}px desktop layout must not overflow horizontally`);
        assert.ok(responsiveState.verticalOverflow <= 1, `${width}px desktop layout must not create page scroll`);
        assert.equal(responsiveState.sameRow, true, `${width}px desktop layout must keep editing and preview workspaces together`);
    }

    await setViewport(390, 844);
    const mobileState = await evaluate(`(() => {
        const editor = document.querySelector('[data-document-editor]').getBoundingClientRect();
        const preview = document.querySelector('[data-document-preview-page]').closest('section').getBoundingClientRect();
        return { horizontalOverflow: document.documentElement.scrollWidth - window.innerWidth, stacked: preview.top > editor.top + 100 };
    })()`);
    assert.ok(mobileState.horizontalOverflow <= 1, 'mobile fallback must not overflow horizontally');
    assert.equal(mobileState.stacked, true, 'mobile fallback must stack preview after the editor');

    await setViewport(viewportWidth, viewportHeight);
    const themeColors = await evaluate(`(() => {
        const root = document.documentElement;
        const hadDark = root.classList.contains('dark');
        root.classList.add('dark');
        const dark = getComputedStyle(document.querySelector('[data-document-editor]').closest('section')).backgroundColor;
        root.classList.remove('dark');
        const light = getComputedStyle(document.querySelector('[data-document-editor]').closest('section')).backgroundColor;
        root.classList.toggle('dark', hadDark);
        return { dark, light };
    })()`);
    assert.notEqual(themeColors.dark, themeColors.light, 'Document Studio must remain legible in both light and dark themes');

    await evaluate("document.querySelector('[data-document-side=front]').click(); document.querySelector('[data-document-open-crop]').click()");
    await waitFor("(() => { const overlay = document.querySelector('[data-crop-overlay]'); const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return getComputedStyle(overlay).display !== 'none' && document.querySelector('[data-crop-apply]') && document.querySelector('[data-crop-image]').width > 0 && Boolean(data.cropPreviewUrl) && !data.cropPreviewBusy && !data.cropError; })()", 'crop workspace and result preview', 20_000);
    const cropBefore = await evaluate(`(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return { committed: data.side('front').corners.map(point => ({...point})), draft: data.cropDraft.map(point => ({...point})), scale: data.cropTransform.scale, transformX: data.cropTransform.x, transformY: data.cropTransform.y, canvasResizes: data.performanceMetrics.canvasResizes }; })()`);
    assert.ok(cropBefore.transformX > 0 || cropBefore.transformY > 0, 'contained source must expose an exact letterbox offset');
    const handle = await evaluate(`(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); const rect = document.querySelector('[data-crop-overlay]').getBoundingClientRect(); const point = data.cropScreenCorners[0]; return { x: rect.left + (point.x * rect.width / data.cropViewportWidth), y: rect.top + (point.y * rect.height / data.cropViewportHeight) }; })()`);
    await evaluate("new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(() => { window.__documentLongTasks = []; resolve(); })))");
    const dragLongTaskStart = 0;
    await send('Input.dispatchMouseEvent', { type: 'mousePressed', x: handle.x, y: handle.y, button: 'left', clickCount: 1 });
    for (let step = 1; step <= 12; step += 1) await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: handle.x + (48 * step / 12), y: handle.y + (30 * step / 12), button: 'left', buttons: 1 });
    await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: handle.x + 48, y: handle.y + 30, button: 'left', clickCount: 1 });
    await waitFor(`Alpine.$data(document.querySelector('[x-data=documentStudio]')).cropDraft[0].x > ${cropBefore.draft[0].x + 1}`, 'real pointer crop movement');
    const cropAfter = await evaluate(`(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return { draft: data.cropDraft.map(point => ({...point})), metrics: {...data.performanceMetrics}, longTasks: window.__documentLongTasks.slice(${dragLongTaskStart}) }; })()`);
    assert.ok(Math.abs((cropAfter.draft[0].x - cropBefore.draft[0].x) - (48 / cropBefore.scale)) < 2, 'pointer X must map accurately through the letterboxed transform');
    assert.ok(Math.abs((cropAfter.draft[0].y - cropBefore.draft[0].y) - (30 / cropBefore.scale)) < 2, 'pointer Y must map accurately through the letterboxed transform');
    assert.ok(cropAfter.metrics.maximumDragFrameMs < 50, `overlay drag frame exceeded 50ms: ${cropAfter.metrics.maximumDragFrameMs}`);
    assert.equal(cropAfter.metrics.canvasResizes, cropBefore.canvasResizes, 'pointer movement must not resize a canvas');
    assert.equal(cropAfter.longTasks.some(duration => duration > 50), false, `active drag produced a >50ms long task: ${cropAfter.longTasks}`);
    await waitFor("(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return Boolean(data.cropPreviewUrl) && !data.cropPreviewBusy && !data.cropError; })()", 'live crop result refresh', 20_000);
    await captureScreenshot(cropEvidencePath);

    await evaluate("document.querySelector('[data-crop-cancel]').click()");
    await waitFor("Alpine.$data(document.querySelector('[x-data=documentStudio]')).cropOpen === false", 'crop cancel');
    assert.deepEqual(await evaluate("Alpine.$data(document.querySelector('[x-data=documentStudio]')).side('front').corners.map(point => ({...point}))"), cropBefore.committed, 'Cancel must preserve committed crop');

    await evaluate("document.querySelector('[data-document-open-crop]').click()");
    await waitFor("Alpine.$data(document.querySelector('[x-data=documentStudio]')).cropOpen === true", 'reopen crop');
    await setFormValue('[data-crop-zoom]', 2, 'input');
    await evaluate("document.querySelector('[data-crop-pan]').click()");
    const panStart = await evaluate(`(() => { const rect = document.querySelector('[data-crop-overlay]').getBoundingClientRect(); return { x: rect.left + rect.width / 2, y: rect.top + rect.height / 2 }; })()`);
    await send('Input.dispatchMouseEvent', { type: 'mousePressed', x: panStart.x, y: panStart.y, button: 'left', clickCount: 1 });
    await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: panStart.x + 35, y: panStart.y + 20, button: 'left', buttons: 1 });
    await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: panStart.x + 35, y: panStart.y + 20, button: 'left', clickCount: 1 });
    await waitFor("Alpine.$data(document.querySelector('[x-data=documentStudio]')).cropPanX > 20", 'crop pan at zoom');
    await evaluate("document.querySelector('[data-crop-rotate-right]').click()");
    await waitFor("(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return data.cropWidth === 1600 && !data.cropPreviewBusy && !document.querySelector('[data-crop-apply]').disabled; })()", 'temporary crop rotation', 20_000);
    await evaluate("document.querySelector('[data-crop-apply]').click()");
    await waitFor("Alpine.$data(document.querySelector('[x-data=documentStudio]')).cropOpen === false && Alpine.$data(document.querySelector('[x-data=documentStudio]')).side('front').sourceWidth === 1600", 'crop apply and rotation', 20_000);

    await evaluate("document.querySelector('[data-document-side=front]').click()");
    await setFormValue('[data-document-brightness]', 35, 'input');
    await waitFor("document.querySelector('[data-document-brightness]').value === '35'", 'brightness edit');
    await evaluate("document.querySelector('[data-document-reset-appearance]').click()");
    await waitFor("document.querySelector('[data-document-brightness]').value === '0'", 'enhancement reset');

    await setInputFile('front', replacementFile);
    await waitFor("(() => { const side = document.querySelector('[data-document-side=front]'); return side.textContent.includes('replacement.jpg') && side.querySelector('[data-document-dimensions]').textContent === '1200 × 1800 px' && document.querySelectorAll('[data-document-preview-placement]').length === 2; })()", 'front image replacement', 20_000);

    await evaluate("document.querySelector('[data-arrangement-stacked]').click()");
    await waitFor("Alpine.$data(document.querySelector('[x-data=documentStudio]')).arrangement === 'stacked'", 'stacked arrangement');
    const stacked = await evaluate("[...document.querySelectorAll('[data-document-preview-placement]')].map(item => ({left:item.style.left,top:item.style.top}))");
    assert.equal(stacked[0].left, stacked[1].left, 'stacked front/back must share X position');
    assert.notEqual(stacked[0].top, stacked[1].top, 'stacked front/back must use different Y positions');
    await evaluate("document.querySelector('[data-arrangement-side-by-side]').click()");

    await setFormValue('[data-document-paper]', 'landscape');
    await waitFor("Alpine.$data(document.querySelector('[x-data=documentStudio]')).orientation === 'landscape'", 'landscape preview');
    await setFormValue('[data-document-copies]', 20, 'input');
    await waitFor("Alpine.$data(document.querySelector('[x-data=documentStudio]')).layout.pages.length > 1", 'multi-page overflow');
    await setFormValue('[data-document-copies]', 1, 'input');
    await setFormValue('[data-document-paper]', 'portrait');

    await evaluate("document.querySelector('[data-document-print]').click()");
    await waitFor("window.__documentStudioPrintCalled === true", 'Print / Save PDF browser print invocation', 30_000);
    assert.equal(await evaluate("document.querySelectorAll('[data-document-studio-print] .document-print-page').length"), 1, 'print output must contain one A4 page');
    assert.equal(await evaluate("document.querySelectorAll('[data-document-studio-print] .document-placement').length"), 2, 'print output must contain front and back');
    assert.equal(await evaluate("document.querySelector('[data-document-studio-print] .document-print-page').style.width"), '210mm', 'print page must preserve physical A4 width');
    assert.equal(await evaluate("document.querySelector('[data-document-studio-print] .document-placement').style.width"), '85.6mm', 'print placement must preserve physical ID-1 width');
    await evaluate("window.dispatchEvent(new Event('afterprint'))");
    await waitFor("!document.querySelector('[data-document-studio-print]')", 'print cleanup');

    await evaluate("document.querySelector('[data-document-side=front] [data-document-clear]').click()");
    await waitFor("(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return !data.side('front').loaded && data.side('back').loaded && document.querySelectorAll('[data-document-preview-placement]').length === 1; })()", 'front clear with back preserved');

    await evaluate("document.querySelector('[data-document-reset-all]').click()");
    try {
        await waitFor("(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); const summary = document.querySelector('[data-document-layout-summary]').textContent.trim(); return data.sides.every(side => !side.loaded) && document.querySelector('[data-document-print]').disabled && summary.startsWith('0') && document.querySelector('[data-document-layout-errors]').textContent.includes('Add a front or back image'); })()", 'full reset and empty-state count');
    } catch (error) {
        const state = await evaluate(`(() => ({
            loaded: Alpine.$data(document.querySelector('[x-data=documentStudio]')).sides.map(side => side.loaded),
            printDisabled: document.querySelector('[data-document-print]').disabled,
            summary: document.querySelector('[data-document-layout-summary]').textContent.trim(),
            errors: document.querySelector('[data-document-layout-errors]').textContent.trim(),
        }))()`);
        throw new Error(`${error.message}. State: ${JSON.stringify(state)}`);
    }

    const finalMetrics = await evaluate(`(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return { sourceLoadMs: ${sourceLoadMs}, ...data.performanceMetrics, longTasks: window.__documentLongTasks }; })()`);
    console.log(`Document Studio performance: ${JSON.stringify(finalMetrics)}`);

    assert.deepEqual(exceptions, [], `browser JavaScript exceptions: ${exceptions.join('; ')}`);
    console.log('Document Studio browser smoke passed: errors, front/back load, crop/enhancements, A4 preview, rotation, replacement, print, clear and reset.');
} finally {
    try {
        if (socket?.readyState === WebSocket.OPEN) await send('Browser.close');
    } catch {
        chrome.kill();
    }
    socket?.close();
    await Promise.race([
        new Promise((resolve) => chrome.once('exit', resolve)),
        delay(3_000),
    ]);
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

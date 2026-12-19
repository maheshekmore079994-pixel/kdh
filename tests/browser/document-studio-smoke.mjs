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
const adjustmentsEvidencePath = process.env.DOCUMENT_STUDIO_ADJUSTMENTS_EVIDENCE_PATH || '';
const pdfEvidencePath = process.env.DOCUMENT_STUDIO_PDF_PATH || '';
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
const generatedPdfPath = pdfEvidencePath || path.join(workDirectory, 'document-id-card-print-a4.pdf');
const chrome = spawn(chromePath, [
    '--headless=new',
    '--disable-gpu',
    '--disable-dev-shm-usage',
    '--no-first-run',
    '--no-default-browser-check',
    '--no-sandbox',
    '--remote-debugging-address=127.0.0.1',
    `--remote-debugging-port=${port}`,
    `--user-data-dir=${profileDirectory}`,
    'about:blank',
], { stdio: 'ignore' });

let socket;
const pending = new Map();
const exceptions = [];
let messageId = 0;

async function debuggingTarget() {
    const deadline = Date.now() + 30_000;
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
        const unit = Math.max(1, Math.min(canvas.width, canvas.height) / 900);
        context.fillStyle = '#f8fafc'; context.fillRect(0, 0, canvas.width, canvas.height);
        context.fillStyle = ${JSON.stringify(color)}; context.fillRect(0, 0, canvas.width, canvas.height * .23);
        context.fillStyle = ${JSON.stringify(color)}; context.fillRect(0, canvas.height - (18 * unit), canvas.width, 18 * unit);
        context.strokeStyle = ${JSON.stringify(color)}; context.lineWidth = 12 * unit; context.strokeRect(6 * unit, 6 * unit, canvas.width - (12 * unit), canvas.height - (12 * unit));
        context.fillStyle = '#ffffff'; context.font = 'bold ' + Math.round(48 * unit) + 'px sans-serif'; context.fillText('KDH SAMPLE', 42 * unit, 70 * unit);
        context.font = Math.round(25 * unit) + 'px sans-serif'; context.fillText(${JSON.stringify(label)}, 42 * unit, 112 * unit);
        const photoX = 48 * unit; const photoY = canvas.height * .31; const photoW = Math.min(canvas.width * .24, 260 * unit); const photoH = canvas.height * .46;
        context.fillStyle = '#dbeafe'; context.fillRect(photoX, photoY, photoW, photoH);
        context.fillStyle = '#64748b'; context.beginPath(); context.arc(photoX + photoW / 2, photoY + photoH * .31, photoW * .18, 0, Math.PI * 2); context.fill();
        context.beginPath(); context.ellipse(photoX + photoW / 2, photoY + photoH * .76, photoW * .3, photoH * .22, 0, 0, Math.PI * 2); context.fill();
        const fieldX = photoX + photoW + (42 * unit); const fieldWidth = canvas.width - fieldX - (52 * unit);
        context.fillStyle = '#0f172a'; context.font = 'bold ' + Math.round(36 * unit) + 'px sans-serif'; context.fillText('MAHESH SAMPLE', fieldX, photoY + 40 * unit);
        context.font = Math.round(22 * unit) + 'px sans-serif'; context.fillStyle = '#475569';
        ['ID: KDH-2026-001', 'DOB: 01 JAN 1990', 'VALID: 31 DEC 2030', 'KHADAVLI, MAHARASHTRA'].forEach((text, index) => {
            const y = photoY + ((92 + index * 55) * unit);
            context.fillText(text, fieldX, y);
            context.strokeStyle = '#cbd5e1'; context.lineWidth = 2 * unit; context.beginPath(); context.moveTo(fieldX, y + 12 * unit); context.lineTo(fieldX + fieldWidth, y + 12 * unit); context.stroke();
        });
        const qr = 112 * unit; const qx = canvas.width - qr - (52 * unit); const qy = canvas.height - qr - (42 * unit);
        context.fillStyle = '#0f172a';
        for (let row = 0; row < 7; row += 1) for (let column = 0; column < 7; column += 1) if ((row * 3 + column * 5 + row * column) % 4 < 2) context.fillRect(qx + column * qr / 7, qy + row * qr / 7, qr / 8, qr / 8);
        return canvas.toDataURL('image/jpeg', 0.92).split(',')[1];
    })()`);
    await writeFile(file, Buffer.from(base64, 'base64'));
}

async function syntheticPhotographedDocumentJpeg(file, width, height, color, label) {
    const base64 = await evaluate(`(() => {
        const canvas = document.createElement('canvas');
        canvas.width = ${width}; canvas.height = ${height};
        const context = canvas.getContext('2d');
        const width = canvas.width; const height = canvas.height;
        const corners = width >= height
            ? [{x: width * .11, y: height * .14}, {x: width * .91, y: height * .08}, {x: width * .94, y: height * .88}, {x: width * .07, y: height * .93}]
            : [{x: width * .13, y: height * .07}, {x: width * .91, y: height * .12}, {x: width * .86, y: height * .93}, {x: width * .08, y: height * .88}];
        const polygon = (points) => { context.beginPath(); context.moveTo(points[0].x, points[0].y); points.slice(1).forEach(point => context.lineTo(point.x, point.y)); context.closePath(); };
        const desk = context.createLinearGradient(0, 0, width, height);
        desk.addColorStop(0, '#273444'); desk.addColorStop(.55, '#475569'); desk.addColorStop(1, '#1f2937');
        context.fillStyle = desk; context.fillRect(0, 0, width, height);
        context.globalAlpha = .12; context.strokeStyle = '#cbd5e1'; context.lineWidth = Math.max(2, width / 900);
        for (let line = -height; line < width; line += Math.max(22, width / 48)) { context.beginPath(); context.moveTo(line, 0); context.lineTo(line + height, height); context.stroke(); }
        context.globalAlpha = 1;
        const shadow = corners.map(point => ({ x: point.x + width * .018, y: point.y + height * .025 }));
        context.save(); context.shadowColor = 'rgba(0,0,0,.65)'; context.shadowBlur = Math.max(18, width / 45); context.fillStyle = 'rgba(0,0,0,.55)'; polygon(shadow); context.fill(); context.restore();
        context.fillStyle = '#f8fafc'; polygon(corners); context.fill();
        context.save(); polygon(corners); context.clip();
        const left = Math.min(...corners.map(point => point.x)); const right = Math.max(...corners.map(point => point.x));
        const top = Math.min(...corners.map(point => point.y)); const bottom = Math.max(...corners.map(point => point.y));
        const docWidth = right - left; const docHeight = bottom - top; const unit = Math.min(docWidth, docHeight) / 700;
        context.fillStyle = ${JSON.stringify(color)}; context.fillRect(left, top, docWidth, docHeight * .22);
        context.fillStyle = '#fff'; context.font = 'bold ' + Math.round(42 * unit) + 'px sans-serif'; context.fillText('IDENTITY DOCUMENT', left + 34 * unit, top + 60 * unit);
        context.font = Math.round(22 * unit) + 'px sans-serif'; context.fillText(${JSON.stringify(label)}, left + 34 * unit, top + 100 * unit);
        const photoX = left + docWidth * .08; const photoY = top + docHeight * .34; const photoW = docWidth * .2; const photoH = docHeight * .39;
        context.fillStyle = '#dbeafe'; context.fillRect(photoX, photoY, photoW, photoH);
        context.fillStyle = '#64748b'; context.beginPath(); context.arc(photoX + photoW / 2, photoY + photoH * .3, photoW * .17, 0, Math.PI * 2); context.fill();
        context.beginPath(); context.ellipse(photoX + photoW / 2, photoY + photoH * .73, photoW * .29, photoH * .21, 0, 0, Math.PI * 2); context.fill();
        const fieldX = left + docWidth * .36; const fieldWidth = docWidth * .52;
        context.fillStyle = '#0f172a'; context.font = 'bold ' + Math.round(30 * unit) + 'px sans-serif'; context.fillText('MAHESH SAMPLE', fieldX, photoY + 28 * unit);
        context.font = Math.round(18 * unit) + 'px sans-serif'; context.fillStyle = '#475569';
        ['ID: KDH-2026-001', 'DOB: 01 JAN 1990', 'VALID: 31 DEC 2030', 'KHADAVLI, MAHARASHTRA'].forEach((text, index) => {
            const y = photoY + ((68 + index * 45) * unit); context.fillText(text, fieldX, y);
            context.strokeStyle = '#cbd5e1'; context.lineWidth = Math.max(1, unit); context.beginPath(); context.moveTo(fieldX, y + 9 * unit); context.lineTo(fieldX + fieldWidth, y + 9 * unit); context.stroke();
        });
        const glare = context.createLinearGradient(left, top, right, bottom); glare.addColorStop(.1, 'rgba(255,255,255,0)'); glare.addColorStop(.48, 'rgba(255,255,255,.18)'); glare.addColorStop(.65, 'rgba(255,255,255,0)');
        context.fillStyle = glare; context.fillRect(left, top, docWidth, docHeight);
        context.restore();
        return canvas.toDataURL('image/jpeg', 0.9).split(',')[1];
    })()`);
    await writeFile(file, Buffer.from(base64, 'base64'));
}

async function syntheticUncertainJpeg(file, width, height) {
    const base64 = await evaluate(`(() => { const canvas = document.createElement('canvas'); canvas.width = ${width}; canvas.height = ${height}; const context = canvas.getContext('2d'); const gradient = context.createLinearGradient(0, 0, canvas.width, canvas.height); gradient.addColorStop(0, '#747b84'); gradient.addColorStop(1, '#858b92'); context.fillStyle = gradient; context.fillRect(0, 0, canvas.width, canvas.height); return canvas.toDataURL('image/jpeg', .9).split(',')[1]; })()`);
    await writeFile(file, Buffer.from(base64, 'base64'));
}

function inspectPdf(buffer) {
    const text = buffer.toString('latin1');
    const pages = [...text.matchAll(/\/Type\s*\/Page(?!s)\b/g)].length;
    const mediaBoxes = [...text.matchAll(/\/MediaBox\s*\[\s*0\s+0\s+([\d.]+)\s+([\d.]+)\s*\]/g)]
        .map((match) => ({ width: Number(match[1]), height: Number(match[2]) }));
    const imageCount = [...text.matchAll(/\/Subtype\s*\/Image\b/g)].length;
    return { pages, mediaBoxes, imageCount, bytes: buffer.length };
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
    const pdfFrontFile = path.join(workDirectory, 'pdf-front.jpg');
    const pdfBackFile = path.join(workDirectory, 'pdf-back.jpg');
    const uncertainFile = path.join(workDirectory, 'uncertain.jpg');
    const unsupportedFile = path.join(workDirectory, 'unsupported.txt');
    await syntheticPhotographedDocumentJpeg(frontFile, 2400, 1500, '#1d4ed8', 'FRONT - PHONE PHOTO');
    await syntheticPhotographedDocumentJpeg(backFile, 1800, 1200, '#047857', 'BACK - PHONE PHOTO');
    await syntheticPhotographedDocumentJpeg(replacementFile, 1200, 1800, '#7c3aed', 'PORTRAIT PHONE PHOTO');
    await syntheticJpeg(pdfFrontFile, 1712, 1080, '#1d4ed8', 'FRONT - PRINT PROOF');
    await syntheticJpeg(pdfBackFile, 1712, 1080, '#047857', 'BACK - PRINT PROOF');
    await syntheticUncertainJpeg(uncertainFile, 1400, 900);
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
    assert.equal(await evaluate("document.querySelector('[data-document-side=front] [data-document-dimensions]').textContent"), '2400 × 1500 px');

    await setInputFile('back', backFile);
    await waitFor("(() => [...document.querySelectorAll('[data-document-side]')].every(side => side.querySelector('img[src^=\"blob:\"]')) && document.querySelectorAll('[data-document-preview-placement]').length === 2 && document.querySelector('[data-document-layout-summary]').textContent.trim().startsWith('2'))()", 'front/back cards and two-side A4 preview', 20_000);
    const sourceLoadMs = Date.now() - loadStarted;
    const loadedState = await evaluate(`(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return { dom: document.querySelector('[data-document-layout-summary]').textContent.trim(), available: data.availableSides, layoutItems: data.layout.totalItems, sides: data.sides.map(side => ({ key: side.key, loaded: side.loaded, preview: Boolean(side.previewUrl), error: side.error })) }; })()`);
    assert.match(loadedState.dom, /^2\s+sides\s*·\s*1 page$/);
    assert.equal(await evaluate("document.querySelector('.document-studio-screen').textContent.includes('Document & ID Card Print')"), true, 'visible tool name must match the approved owner wording');
    assert.equal(await evaluate("document.querySelector('[data-document-print]').disabled"), false, 'Print / Save PDF must be enabled');
    assert.equal(await evaluate("document.documentElement.scrollHeight <= window.innerHeight + 1"), true, 'desktop workspace must not create page scroll');
    const workspaceComposition = await evaluate(`(() => {
        const editor = document.querySelector('[data-document-editor-panel]').getBoundingClientRect();
        const canvas = document.querySelector('[data-document-canvas-panel]').getBoundingClientRect();
        const settings = document.querySelector('[data-document-print-settings]').getBoundingClientRect();
        const toolbar = document.querySelector('[data-document-output-toolbar]').getBoundingClientRect();
        const back = [...document.querySelectorAll('a')].find(link => link.textContent.includes('Back to Operator Tools'))?.getBoundingClientRect();
        const modes = [...document.querySelectorAll('[data-document-mode]')].map(button => ({ display: getComputedStyle(button).display, label: button.textContent.trim() }));
        return {
            sameRow: Math.max(editor.top, canvas.top, settings.top) - Math.min(editor.top, canvas.top, settings.top) < 2,
            widths: { editor: editor.width, canvas: canvas.width, settings: settings.width },
            toolbarVisible: toolbar.top >= 0 && toolbar.bottom <= window.innerHeight + 1,
            backVisible: Boolean(back && back.width > 0 && back.height > 0),
            modes,
            hasAdminSidebar: Boolean(document.querySelector('[data-flux-sidebar]')) || document.body.textContent.includes('New bill (POS)'),
        };
    })()`);
    assert.equal(workspaceComposition.sameRow, true, 'editor, A4 canvas and print settings must share one desktop row');
    assert.ok(workspaceComposition.widths.canvas > workspaceComposition.widths.editor && workspaceComposition.widths.canvas > workspaceComposition.widths.settings, 'central A4 canvas must be the dominant workspace');
    assert.equal(workspaceComposition.toolbarVisible, true, 'output toolbar must remain visible at 1366 × 768');
    assert.equal(workspaceComposition.backVisible, true, 'Back to Operator Tools must remain visible');
    assert.deepEqual(workspaceComposition.modes.map(mode => mode.label), ['ID Card', 'Full Page', 'Custom'], 'explicit output modes must remain visible');
    assert.equal(workspaceComposition.modes.every(mode => mode.display !== 'none'), true, 'all output modes must be directly accessible');
    assert.equal(workspaceComposition.hasAdminSidebar, false, 'the dedicated tool workspace must not render the admin sidebar');
    const visibleActions = await evaluate(`(() => [...document.querySelectorAll('[data-document-side]')].map(side => ({ replace: side.textContent.includes('Replace image'), remove: getComputedStyle(side.querySelector('[data-document-clear]')).display !== 'none', opacity: getComputedStyle(side.querySelector('[data-document-clear]')).opacity })))()`);
    assert.ok(visibleActions.every(action => action.replace && action.remove && action.opacity === '1'), 'Replace image and Remove actions must remain obvious without hover');

    const adjustmentAccess = await evaluate(`(() => {
        const scroller = document.querySelector('[data-document-editor-scroll]');
        const panel = document.querySelector('[data-document-adjustments]');
        scroller.scrollTop = scroller.scrollHeight;
        const scrollRect = scroller.getBoundingClientRect();
        const panelRect = panel.getBoundingClientRect();
        return { overflowY: getComputedStyle(scroller).overflowY, scrollTop: scroller.scrollTop, visibleBottom: panelRect.bottom <= scrollRect.bottom + 1 };
    })()`);
    assert.equal(adjustmentAccess.overflowY, 'auto', 'the editing panel must provide accessible internal scrolling');
    assert.ok(adjustmentAccess.scrollTop > 0, 'the compact editor rail must scroll independently');
    assert.equal(adjustmentAccess.visibleBottom, true, 'all adjustment controls must be reachable at desktop height');
    await captureScreenshot(adjustmentsEvidencePath);
    await evaluate("document.querySelector('[data-document-editor-scroll]').scrollTo({ top: 0 })");

    await evaluate(`(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); data.notice = 'This realistic long browser-memory warning must remain completely visible instead of being truncated or hidden from the operator.'; data.margin = 4; })()`);
    await waitFor("document.querySelector('[data-document-notice]').textContent.includes('completely visible') && document.querySelector('[data-document-layout-warnings]').textContent.includes('Margins under 5 mm')", 'complete memory and layout warnings');
    const warningStyles = await evaluate(`(() => { const notice = document.querySelector('[data-document-notice]'); return { whiteSpace: getComputedStyle(notice).whiteSpace, overflow: getComputedStyle(notice).textOverflow, title: document.querySelector('[data-document-quality]').title }; })()`);
    assert.notEqual(warningStyles.whiteSpace, 'nowrap', 'memory warning must wrap');
    assert.notEqual(warningStyles.overflow, 'ellipsis', 'memory warning must not be ellipsized');
    assert.ok(warningStyles.title.length > 20, 'quality status must expose its complete guidance');
    await evaluate(`(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); data.notice = ''; data.margin = 8; })()`);

    await setFormValue('[data-document-preset]', 'custom');
    await waitFor("(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return data.preset === 'custom' && data.lockAspect && Math.abs((data.width / data.height) - 1.5) < .01; })()", 'custom dimensions preserving the active mismatched source ratio');
    const aspectState = await evaluate(`(() => ({ objectFits: [...document.querySelectorAll('[data-document-preview-placement] img')].map(image => getComputedStyle(image).objectFit), ratios: [...document.querySelectorAll('[data-document-side] img[src^="blob:"]')].map(image => image.naturalWidth / image.naturalHeight) }))()`);
    assert.ok(aspectState.objectFits.every(value => value === 'contain'), 'fixed-size preview images must use contain rather than stretch');
    assert.ok(Math.abs(aspectState.ratios[0] - aspectState.ratios[1]) > .05, 'browser fixture must exercise mismatched source aspect ratios');
    await setFormValue('[data-document-preset]', 'id1');
    await waitFor("(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return data.preset === 'id1' && data.width === 85.6 && data.height === 54; })()", 'fixed ID-1 preset restoration');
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
    await waitFor("(() => { const overlay = document.querySelector('[data-crop-overlay]'); const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return getComputedStyle(overlay).display !== 'none' && data.cropDetectionStatus === 'suggested' && !data.cropDetectBusy && document.querySelector('[data-crop-image]').width > 0 && !data.cropError; })()", 'automatic document boundary suggestion', 20_000);
    const detectedCrop = await evaluate(`(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); const footer = document.querySelector('[data-crop-footer]').getBoundingClientRect(); const timings = data.performanceMetrics.boundaryDetectionMs; return { corners: data.cropDraft.map(point => ({...point})), message: data.cropDetectionMessage, detectionMs: timings[timings.length - 1], autoButton: Boolean(document.querySelector('[data-crop-auto-detect]')), permanentPanels: document.body.textContent.includes('Precision tips') || document.body.textContent.includes('Crop result'), footerVisible: footer.top >= 0 && footer.bottom <= window.innerHeight + 1 }; })()`);
    const expectedPhotoCorners = [{x:264,y:210},{x:2184,y:120},{x:2256,y:1320},{x:168,y:1395}];
    detectedCrop.corners.forEach((corner, index) => {
        assert.ok(Math.abs(corner.x - expectedPhotoCorners[index].x) < 145, `automatic corner ${index} X must follow the photographed document boundary`);
        assert.ok(Math.abs(corner.y - expectedPhotoCorners[index].y) < 95, `automatic corner ${index} Y must follow the photographed document boundary`);
    });
    assert.match(detectedCrop.message, /Boundary suggested/);
    assert.ok(detectedCrop.detectionMs < 1000, `automatic boundary suggestion took too long: ${detectedCrop.detectionMs}ms`);
    assert.equal(detectedCrop.autoButton, true, 'manual Auto detect retry must remain available');
    assert.equal(detectedCrop.permanentPanels, false, 'crop result and tips must not occupy permanent panels');
    assert.equal(detectedCrop.footerVisible, true, 'Cancel and Apply must remain visible at the real desktop viewport');
    await captureScreenshot(cropEvidencePath);

    await evaluate("document.querySelector('[data-crop-whole-image]').click()");
    await waitFor("(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return data.cropDetectionStatus === 'manual' && data.cropDraft[0].x === 0 && data.cropDraft[0].y === 0; })()", 'explicit whole-image manual fallback');
    const wideClearance = await evaluate(`(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return Math.min(...data.cropScreenCorners.flatMap(point => [point.x, point.y, data.cropViewportWidth - point.x, data.cropViewportHeight - point.y])); })()`);
    assert.ok(wideClearance >= 19.5, `whole-image wide crop handles need safe Fit clearance, received ${wideClearance}px`);
    await evaluate("document.querySelector('[data-crop-auto-detect]').click()");
    await waitFor("(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return data.cropDetectionStatus === 'suggested' && !data.cropDetectBusy; })()", 'manual automatic-boundary retry', 20_000);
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
    await waitFor("(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return data.cropDetectionStatus === 'manual' && !data.cropDrag && !data.cropError; })()", 'live manual crop state');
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
    await waitFor("(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return data.cropWidth === 1500 && !document.querySelector('[data-crop-apply]').disabled; })()", 'temporary crop rotation', 20_000);
    await evaluate("document.querySelector('[data-crop-apply]').click()");
    await waitFor("Alpine.$data(document.querySelector('[x-data=documentStudio]')).cropOpen === false && Alpine.$data(document.querySelector('[x-data=documentStudio]')).side('front').sourceWidth === 1500", 'crop apply and rotation', 20_000);

    await evaluate("document.querySelector('[data-document-side=front]').click()");
    await setFormValue('[data-document-brightness]', 35, 'input');
    await waitFor("document.querySelector('[data-document-brightness]').value === '35'", 'brightness edit');
    await evaluate("document.querySelector('[data-document-reset-appearance]').click()");
    await waitFor("document.querySelector('[data-document-brightness]').value === '0'", 'enhancement reset');

    await setInputFile('front', uncertainFile);
    await waitFor("document.querySelector('[data-document-side=front]').textContent.includes('uncertain.jpg')", 'uncertain photo replacement', 20_000);
    await evaluate("document.querySelector('[data-document-side=front]').click(); document.querySelector('[data-document-open-crop]').click()");
    await waitFor("(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return data.cropOpen && data.cropDetectionStatus === 'manual' && !data.cropDetectBusy; })()", 'automatic detection manual fallback', 20_000);
    const fallbackState = await evaluate(`(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return { message: data.cropDetectionMessage, corners: data.cropDraft.map(point => ({...point})), applyDisabled: document.querySelector('[data-crop-apply]').disabled }; })()`);
    assert.match(fallbackState.message, /manually|Manual/);
    assert.deepEqual(fallbackState.corners, [{x:0,y:0},{x:1399,y:0},{x:1399,y:899},{x:0,y:899}], 'uncertain detection must retain the whole image without silent clipping');
    assert.equal(fallbackState.applyDisabled, false, 'manual fallback must remain immediately usable');
    await evaluate("document.querySelector('[data-crop-cancel]').click()");
    await waitFor("Alpine.$data(document.querySelector('[x-data=documentStudio]')).cropOpen === false", 'manual fallback cancel');

    await setInputFile('front', replacementFile);
    await waitFor("(() => { const side = document.querySelector('[data-document-side=front]'); return side.textContent.includes('replacement.jpg') && side.querySelector('[data-document-dimensions]').textContent === '1200 × 1800 px' && document.querySelectorAll('[data-document-preview-placement]').length === 2; })()", 'front image replacement', 20_000);
    await evaluate("document.querySelector('[data-document-side=front]').click(); document.querySelector('[data-document-open-crop]').click()");
    await waitFor("(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return data.cropOpen && data.cropDetectionStatus === 'suggested' && !data.cropDetectBusy; })()", 'tall crop workspace', 20_000);
    const tallClearance = await evaluate(`(() => { const data = Alpine.$data(document.querySelector('[x-data=documentStudio]')); return Math.min(...data.cropScreenCorners.flatMap(point => [point.x, point.y, data.cropViewportWidth - point.x, data.cropViewportHeight - point.y])); })()`);
    assert.ok(tallClearance >= 19.5, `suggested tall crop handles need safe Fit clearance, received ${tallClearance}px`);
    await evaluate("document.querySelector('[data-crop-cancel]').click()");
    await waitFor("Alpine.$data(document.querySelector('[x-data=documentStudio]')).cropOpen === false", 'tall crop cancel');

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

    await setInputFile('front', pdfFrontFile);
    await setInputFile('back', pdfBackFile);
    await waitFor("(() => [...document.querySelectorAll('[data-document-side]')].every(side => side.querySelector('[data-document-dimensions]').textContent === '1712 × 1080 px') && document.querySelectorAll('[data-document-preview-placement]').length === 2)()", 'exact-ratio PDF proof sources', 20_000);
    await evaluate("document.querySelector('[data-document-print]').click()");
    await waitFor("window.__documentStudioPrintCalled === true", 'Print / Save PDF browser print invocation', 30_000);
    assert.equal(await evaluate("document.querySelectorAll('[data-document-studio-print] .document-print-page').length"), 1, 'print output must contain one A4 page');
    assert.equal(await evaluate("document.querySelectorAll('[data-document-studio-print] .document-placement').length"), 2, 'print output must contain front and back');
    assert.equal(await evaluate("document.querySelector('[data-document-studio-print] .document-print-page').style.width"), '210mm', 'print page must preserve physical A4 width');
    assert.equal(await evaluate("document.querySelector('[data-document-studio-print] .document-placement').style.width"), '85.6mm', 'print placement must preserve physical ID-1 width');
    await send('Emulation.setEmulatedMedia', { media: 'print' });
    const printGeometry = await evaluate(`(() => {
        const page = document.querySelector('[data-document-studio-print] .document-print-page').getBoundingClientRect();
        const placements = [...document.querySelectorAll('[data-document-studio-print] .document-placement')].map(placement => {
            const bounds = placement.getBoundingClientRect();
            const image = placement.querySelector('img');
            return { side: placement.dataset.side, width: bounds.width, height: bounds.height, naturalWidth: image.naturalWidth, naturalHeight: image.naturalHeight, objectFit: getComputedStyle(image).objectFit };
        });
        const visibleBodyChildren = [...document.body.children].filter(element => getComputedStyle(element).display !== 'none').map(element => element.className || element.tagName);
        return { page: { width: page.width, height: page.height }, placements, visibleBodyChildren };
    })()`);
    const pxToMm = (pixels) => pixels * 25.4 / 96;
    assert.ok(Math.abs(pxToMm(printGeometry.page.width) - 210) < .1, `print-media A4 width drifted: ${pxToMm(printGeometry.page.width)}mm`);
    assert.ok(Math.abs(pxToMm(printGeometry.page.height) - 297) < .1, `print-media A4 height drifted: ${pxToMm(printGeometry.page.height)}mm`);
    assert.ok(printGeometry.placements.every(item => Math.abs(pxToMm(item.width) - 85.6) < .1 && Math.abs(pxToMm(item.height) - 54) < .1), 'print-media placements must remain exactly 85.6 × 54 mm');
    assert.ok(printGeometry.placements.every(item => item.objectFit === 'contain' && item.naturalWidth >= 1000 && item.naturalHeight >= 600), 'print assets must preserve ratio at high output resolution');
    assert.deepEqual(printGeometry.visibleBodyChildren, ['document-studio-print'], 'admin application chrome must be absent from print media');

    const printed = await send('Page.printToPDF', {
        printBackground: true,
        displayHeaderFooter: false,
        preferCSSPageSize: true,
        marginTop: 0,
        marginBottom: 0,
        marginLeft: 0,
        marginRight: 0,
        scale: 1,
    });
    const pdfBuffer = Buffer.from(printed.data, 'base64');
    await mkdir(path.dirname(generatedPdfPath), { recursive: true });
    await writeFile(generatedPdfPath, pdfBuffer);
    const pdf = inspectPdf(pdfBuffer);
    assert.equal(pdf.pages, 1, `Chrome PDF must contain one page, found ${pdf.pages}`);
    assert.ok(pdf.mediaBoxes.some(box => Math.abs(box.width - 595.28) < 1 && Math.abs(box.height - 841.89) < 1), `Chrome PDF MediaBox must be A4: ${JSON.stringify(pdf.mediaBoxes)}`);
    assert.ok(pdf.imageCount >= 2, `Chrome PDF must contain both high-resolution proof images, found ${pdf.imageCount}`);
    assert.ok(pdf.bytes > 25_000, `Chrome PDF output is unexpectedly small: ${pdf.bytes} bytes`);
    console.log(`Document Studio PDF: ${JSON.stringify({ path: generatedPdfPath, ...pdf, placementMm: printGeometry.placements.map(item => ({ side: item.side, width: pxToMm(item.width), height: pxToMm(item.height), pixels: [item.naturalWidth, item.naturalHeight] })) })}`);
    await send('Emulation.setEmulatedMedia', { media: 'screen' });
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

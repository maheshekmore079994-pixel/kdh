import assert from 'node:assert/strict';
import { mkdtemp, rm, writeFile } from 'node:fs/promises';
import { existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';

const appUrl = (process.env.DOCUMENT_STUDIO_URL || 'http://127.0.0.1:8123').replace(/\/$/, '');
const email = process.env.DOCUMENT_STUDIO_EMAIL || 'browser@example.test';
const password = process.env.DOCUMENT_STUDIO_PASSWORD || 'BrowserSmoke123!';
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
        if (message.method === 'Runtime.exceptionThrown') exceptions.push(message.params.exceptionDetails.text);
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

async function setInputFile(index, file) {
    const { root } = await send('DOM.getDocument', { depth: -1, pierce: true });
    const { nodeIds } = await send('DOM.querySelectorAll', { nodeId: root.nodeId, selector: '[data-document-input]' });
    assert.equal(nodeIds.length, 2, 'front and back file inputs must exist');
    await send('DOM.setFileInputFiles', { nodeId: nodeIds[index], files: [file] });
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

try {
    await waitForServer();
    await connect();
    await send('Page.enable');
    await send('Runtime.enable');
    await send('DOM.enable');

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
    await waitFor("document.querySelectorAll('[data-document-input]').length === 2 && !document.querySelector('.document-studio-screen').hasAttribute('x-cloak')", 'Document Studio Alpine initialization', 20_000);
    await evaluate("window.confirm = () => true; window.print = () => { window.__documentStudioPrintCalled = true; }");

    const frontFile = path.join(workDirectory, 'front.jpg');
    const backFile = path.join(workDirectory, 'back.jpg');
    const replacementFile = path.join(workDirectory, 'replacement.jpg');
    const unsupportedFile = path.join(workDirectory, 'unsupported.txt');
    await syntheticJpeg(frontFile, 640, 400, '#1d4ed8', 'FRONT');
    await syntheticJpeg(backFile, 600, 360, '#047857', 'BACK');
    await syntheticJpeg(replacementFile, 480, 720, '#7c3aed', 'REPLACEMENT');
    await writeFile(unsupportedFile, 'not an image');

    await setInputFile(0, unsupportedFile);
    await waitFor("(() => { const error = document.querySelector('[data-document-side=front] [data-document-error]'); return getComputedStyle(error).display !== 'none' && error.textContent.includes('not a supported'); })()", 'visible unsupported-file error');

    await setInputFile(0, frontFile);
    await waitFor("(() => { const side = document.querySelector('[data-document-side=front]'); return getComputedStyle(side.querySelector('[data-document-editor]')).display !== 'none' && !side.querySelector('[data-document-clear]').disabled && side.querySelector('img[src^=\"blob:\"]'); })()", 'front crop editor and corrected preview', 20_000);
    assert.equal(await evaluate("document.querySelector('[data-document-side=front] [data-document-dimensions]').textContent"), '640 × 400 px');

    await setInputFile(1, backFile);
    await waitFor("(() => { const sides = [...document.querySelectorAll('[data-document-side]')]; return sides.every(side => getComputedStyle(side.querySelector('[data-document-editor]')).display !== 'none' && !side.querySelector('[data-document-clear]').disabled && side.querySelector('img[src^=\"blob:\"]')) && document.querySelectorAll('[data-document-preview-placement]').length === 2; })()", 'front/back editors and two-side A4 preview', 20_000);
    assert.match(await evaluate("document.querySelector('[data-document-layout-summary]').textContent.trim()"), /^2 printed sides\s*·\s*1 page$/);
    assert.equal(await evaluate("document.querySelector('[data-document-print]').disabled"), false, 'Print / Save PDF must be enabled');

    await evaluate("document.querySelector('[data-document-side=front] [data-document-rotate]').click()");
    await waitFor("document.querySelector('[data-document-side=front] [data-document-dimensions]').textContent === '400 × 640 px'", 'rotation and preview refresh', 20_000);
    await evaluate("document.querySelector('[data-document-side=front] [data-document-reset-crop]').click()");
    await waitFor("Boolean(document.querySelector('[data-document-side=front] img[src^=\"blob:\"]'))", 'corner reset preview');

    await evaluate(`(() => { const input = document.querySelector('[data-document-side=front] [data-document-brightness]'); input.value = '35'; input.dispatchEvent(new Event('input', { bubbles: true })); })()`);
    await waitFor("document.querySelector('[data-document-side=front] [data-document-brightness]').value === '35'", 'brightness edit');
    await evaluate("document.querySelector('[data-document-side=front] [data-document-reset-appearance]').click()");
    await waitFor("document.querySelector('[data-document-side=front] [data-document-brightness]').value === '0'", 'enhancement reset');

    await setInputFile(0, replacementFile);
    await waitFor("(() => { const side = document.querySelector('[data-document-side=front]'); return side.textContent.includes('replacement.jpg') && side.querySelector('[data-document-dimensions]').textContent === '480 × 720 px' && document.querySelectorAll('[data-document-preview-placement]').length === 2; })()", 'front image replacement', 20_000);

    await evaluate("document.querySelector('[data-document-print]').click()");
    await waitFor("window.__documentStudioPrintCalled === true", 'Print / Save PDF browser print invocation', 30_000);
    assert.equal(await evaluate("document.querySelectorAll('[data-document-studio-print] .document-print-page').length"), 1, 'print output must contain one A4 page');
    assert.equal(await evaluate("document.querySelectorAll('[data-document-studio-print] .document-placement').length"), 2, 'print output must contain front and back');
    await evaluate("window.dispatchEvent(new Event('afterprint'))");
    await waitFor("!document.querySelector('[data-document-studio-print]')", 'print cleanup');

    await evaluate("document.querySelector('[data-document-side=front] [data-document-clear]').click()");
    await waitFor("(() => { const front = document.querySelector('[data-document-side=front]'); return getComputedStyle(front.querySelector('[data-document-editor]')).display === 'none' && front.querySelector('[data-document-clear]').disabled && document.querySelectorAll('[data-document-preview-placement]').length === 1; })()", 'front clear with back preserved');

    await evaluate("document.querySelector('[data-document-reset-all]').click()");
    try {
        await waitFor("(() => { const summary = document.querySelector('[data-document-layout-summary]').textContent.trim(); return [...document.querySelectorAll('[data-document-editor]')].every(editor => getComputedStyle(editor).display === 'none') && document.querySelector('[data-document-print]').disabled && summary.startsWith('0 printed sides') && document.querySelector('[data-document-layout-errors]').textContent.includes('Add a front or back image'); })()", 'full reset and empty-state count');
    } catch (error) {
        const state = await evaluate(`(() => ({
            editors: [...document.querySelectorAll('[data-document-editor]')].map(editor => getComputedStyle(editor).display),
            clearDisabled: [...document.querySelectorAll('[data-document-clear]')].map(button => button.disabled),
            printDisabled: document.querySelector('[data-document-print]').disabled,
            summary: document.querySelector('[data-document-layout-summary]').textContent.trim(),
            errors: document.querySelector('[data-document-layout-errors]').textContent.trim(),
        }))()`);
        throw new Error(`${error.message}. State: ${JSON.stringify(state)}`);
    }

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

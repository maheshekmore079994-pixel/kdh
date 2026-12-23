// Captures the app shell at desktop and mobile widths for visual QA.
// Usage: SCREENSHOT_URL=http://127.0.0.1:8123 node tests/browser/screenshots.mjs [outDir] [path ...]
import { mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises';
import { existsSync } from 'node:fs';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { spawn } from 'node:child_process';

const appUrl = (process.env.SCREENSHOT_URL || 'http://127.0.0.1:8123').replace(/\/$/, '');
const email = process.env.SCREENSHOT_EMAIL || 'screenshots@example.test';
const password = process.env.SCREENSHOT_PASSWORD || 'ScreenshotAdmin123!';
const outDir = process.argv[2] || path.join(process.cwd(), 'storage', 'app', 'screenshots');
const pages = process.argv.slice(3).length ? process.argv.slice(3) : [
    '/login', '/app/dashboard', '/app/pos', '/app/jobs', '/app/customers', '/app/invoices', '/app/payments',
    '/app/expenses', '/app/products', '/app/reports', '/app/scan-print', '/app/tools', '/app/service-help',
    '/app/configuration/catalogue', '/app/configuration/business', '/app/users',
];
const viewports = [
    { name: 'desktop', width: 1440, height: 900 },
    { name: 'mobile', width: 390, height: 844, mobile: true },
];
const chromeCandidates = [
    process.env.CHROME_BIN,
    'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
    '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser',
].filter(Boolean);
const chromePath = chromeCandidates.find(existsSync);
if (!chromePath) throw new Error('Chrome/Chromium not found.');

const delay = (ms) => new Promise((r) => setTimeout(r, ms));
const port = 9333 + Math.floor(Math.random() * 500);
const workDirectory = await mkdtemp(path.join(tmpdir(), 'kdh-shots-'));
const chrome = spawn(chromePath, [
    '--headless=new', '--disable-gpu', '--disable-dev-shm-usage', '--no-first-run', '--no-default-browser-check',
    '--no-sandbox', '--hide-scrollbars', '--remote-debugging-address=127.0.0.1', `--remote-debugging-port=${port}`,
    `--user-data-dir=${path.join(workDirectory, 'profile')}`, 'about:blank',
], { stdio: 'ignore' });

let socket; const pending = new Map(); let messageId = 0; const consoleErrors = [];

async function target() {
    const deadline = Date.now() + 30_000;
    while (Date.now() < deadline) {
        try {
            const list = await (await fetch(`http://127.0.0.1:${port}/json/list`)).json();
            const t = list.find((c) => c.type === 'page');
            if (t?.webSocketDebuggerUrl) return t;
        } catch {}
        await delay(100);
    }
    throw new Error('Chrome did not start.');
}
async function connect() {
    const t = await target();
    socket = new WebSocket(t.webSocketDebuggerUrl);
    await new Promise((res, rej) => { socket.addEventListener('open', res, { once: true }); socket.addEventListener('error', rej, { once: true }); });
    socket.addEventListener('message', (event) => {
        const m = JSON.parse(String(event.data));
        if (m.id && pending.has(m.id)) { const { resolve, reject } = pending.get(m.id); pending.delete(m.id); m.error ? reject(new Error(m.error.message)) : resolve(m.result); }
        if (m.method === 'Runtime.exceptionThrown') consoleErrors.push(m.params.exceptionDetails.exception?.description || m.params.exceptionDetails.text);
        if (m.method === 'Log.entryAdded' && m.params.entry.level === 'error') consoleErrors.push(m.params.entry.text);
    });
}
const send = (method, params = {}) => { const id = ++messageId; socket.send(JSON.stringify({ id, method, params })); return new Promise((resolve, reject) => pending.set(id, { resolve, reject })); };
async function evaluate(expression) { const r = await send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true }); if (r.exceptionDetails) throw new Error(r.exceptionDetails.text); return r.result.value; }
async function waitFor(expr, timeout = 15_000) { const deadline = Date.now() + timeout; while (Date.now() < deadline) { if (await evaluate(expr)) return; await delay(100); } throw new Error(`Timed out waiting for ${expr}`); }
async function navigate(url) { await send('Page.navigate', { url }); await waitFor("document.readyState === 'complete'"); await delay(400); }
async function viewport(v) { await send('Emulation.setDeviceMetricsOverride', { width: v.width, height: v.height, deviceScaleFactor: 1, mobile: !!v.mobile }); await send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-color-scheme', value: process.env.SCREENSHOT_SCHEME || 'light' }] }); }
async function shot(file) { const { data } = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false }); await writeFile(file, Buffer.from(data, 'base64')); }

try {
    await connect();
    await send('Page.enable'); await send('Runtime.enable'); await send('Log.enable');
    await mkdir(outDir, { recursive: true });
    for (const v of viewports) {
        await viewport(v);
        await navigate(`${appUrl}/login`);
        const authed = await evaluate("!!document.querySelector('[data-flux-sidebar]')");
        if (!authed) {
            await evaluate(`(() => { const e = document.querySelector('input[name=email], input[type=email]'); const p = document.querySelector('input[type=password]'); e.value = ${JSON.stringify(email)}; p.value = ${JSON.stringify(password)}; e.dispatchEvent(new Event('input', {bubbles:true})); p.dispatchEvent(new Event('input', {bubbles:true})); })()`);
            await shot(path.join(outDir, `${v.name}-login.png`));
            await evaluate("document.querySelector('form button[type=submit]').click()");
            await waitFor("location.pathname.startsWith('/app')", 20_000);
            await delay(500);
        }
        for (const p of pages) {
            if (p === '/login') continue;
            await navigate(`${appUrl}${p}`);
            const name = (p.replace(/^\/app\/?/, '').replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '') || 'dashboard');
            await shot(path.join(outDir, `${v.name}-${name}.png`));
            console.log(`${v.name} ${p}`);
        }
        if (v.name === 'desktop') {
            await navigate(`${appUrl}/app/dashboard`);
            await evaluate("window.dispatchEvent(new CustomEvent('kdh-palette-open'))");
            await delay(400);
            await shot(path.join(outDir, 'desktop-palette.png'));
            await evaluate("(() => { const i = document.querySelector('[x-ref=input]'); i.value = 'bill'; i.dispatchEvent(new Event('input', {bubbles:true})); })()");
            await delay(900);
            await shot(path.join(outDir, 'desktop-palette-search.png'));
        }
    }
    if (consoleErrors.length) { console.log('\nBrowser errors:'); for (const e of [...new Set(consoleErrors)]) console.log(' - ' + e.split('\n')[0]); }
    console.log(`\nSaved to ${outDir}`);
} finally {
    socket?.close(); chrome.kill(); await rm(workDirectory, { recursive: true, force: true }).catch(() => {});
}

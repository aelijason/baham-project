// Isolated Notifications browser smoke test. All accounts and records live in an ignored temporary SQLite file.
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { request } from 'node:http';
import { randomBytes, randomUUID } from 'node:crypto';
import { mkdirSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';

const directory = resolve('.tools', `notifications-qa-${randomUUID()}`);
mkdirSync(directory, { recursive: true });
const database = resolve(directory, 'test.sqlite');
writeFileSync(database, '');
const edgePath = process.env.BAHAM_BROWSER_PATH || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const port = await freePort();
const debugPort = await freePort();
const environment = {
    ...process.env,
    APP_ENV: 'testing', APP_DEBUG: 'false', APP_KEY: `base64:${randomBytes(32).toString('base64')}`,
    APP_URL: `http://127.0.0.1:${port}`, DB_CONNECTION: 'sqlite', DB_DATABASE: database, DB_URL: '',
    SESSION_DRIVER: 'file', CACHE_STORE: 'database', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'array',
    IDENTITY_ACCOUNTS_ENABLED: 'true', IDENTITY_PREVIEW_ENABLED: 'false',
};

function freePort() {
    return new Promise((done, fail) => {
        const server = createServer();
        server.once('error', fail);
        server.listen(0, '127.0.0.1', () => { const port = server.address().port; server.close(() => done(port)); });
    });
}
function php(args) {
    const result = spawnSync('cmd.exe', ['/d', '/c', 'scripts\\php.cmd', ...args], { env: environment, encoding: 'utf8', windowsHide: true });
    if (result.status !== 0) throw new Error(`PHP command failed: ${result.stderr || result.stdout}`);
}
async function waitFor(check, label, attempts = 150) {
    for (let i = 0; i < attempts; i++) {
        try { if (await check()) return; } catch { /* Startup or navigation is still in progress. */ }
        await new Promise(done => setTimeout(done, 200));
    }
    throw new Error(`Timed out: ${label}`);
}
async function getJson(url, method = 'GET') {
    return new Promise((done, fail) => {
        const req = request(url, { method }, res => {
            let body = '';
            res.setEncoding('utf8');
            res.on('data', chunk => { body += chunk; });
            res.on('end', () => { try { done(JSON.parse(body)); } catch (error) { fail(error); } });
        });
        req.on('error', fail);
        req.end();
    });
}

php(['artisan', 'migrate', '--force', '--no-interaction']);
const seed = resolve(directory, 'seed.php');
writeFileSync(seed, `<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
$user = App\\Models\\User::factory()->create(['email'=>'notifications-browser@example.test', 'password'=>'isolated-browser-password', 'email_verified_at'=>now()]);
for ($i = 1; $i <= 12; $i++) app(App\\Modules\\Notifications\\MemberNotifier::class)->record($user, 'password_changed', 'browser:'.$i);
`);
php([seed]);

const server = spawn('cmd.exe', ['/d', '/c', 'scripts\\php.cmd', 'artisan', 'serve', '--host=127.0.0.1', `--port=${port}`, '--no-reload'], { env: environment, stdio: 'ignore', windowsHide: true });
const browser = spawn(edgePath, ['--headless=new', '--disable-gpu', '--no-first-run', `--user-data-dir=${resolve(directory, 'edge')}`, `--remote-debugging-port=${debugPort}`, 'about:blank'], { stdio: 'ignore', windowsHide: true });
let socket;
try {
    await waitFor(async () => (await getJson(`http://127.0.0.1:${debugPort}/json/version`)).Browser, 'Edge');
    await waitFor(() => new Promise(done => {
        request(`http://127.0.0.1:${port}/login`, res => { res.resume(); done(res.statusCode === 200); }).on('error', () => done(false)).end();
    }), 'Laravel server');
    const page = await getJson(`http://127.0.0.1:${debugPort}/json/new?about:blank`, 'PUT');
    socket = new WebSocket(page.webSocketDebuggerUrl);
    await new Promise((done, fail) => { socket.onopen = done; socket.onerror = fail; });
    let next = 0;
    const pending = new Map();
    const errors = [];
    socket.onmessage = ({ data }) => {
        const message = JSON.parse(data);
        if (message.method === 'Runtime.exceptionThrown') errors.push(message.params.exceptionDetails.text);
        if (message.method === 'Runtime.consoleAPICalled' && message.params.type === 'error') errors.push('Console error');
        if (pending.has(message.id)) {
            const reply = pending.get(message.id); pending.delete(message.id);
            message.error ? reply.reject(new Error(message.error.message)) : reply.done(message.result);
        }
    };
    const send = (method, params = {}) => new Promise((done, reject) => {
        const id = ++next;
        pending.set(id, { done, reject });
        socket.send(JSON.stringify({ id, method, params }));
    });
    const evaluate = async expression => {
        const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
        if (result.exceptionDetails) throw new Error(result.exceptionDetails.text);
        return result.result.value;
    };
    const navigate = async path => {
        await send('Page.navigate', { url: `http://127.0.0.1:${port}${path}` });
        await waitFor(() => evaluate(`document.readyState === 'complete' && !!document.querySelector('h1')`), path);
    };
    await send('Page.enable');
    await send('Runtime.enable');
    await navigate('/login');
    await evaluate(`(() => { const form=document.querySelector('.login-form'); form.elements.email.value='notifications-browser@example.test'; form.elements.password.value='isolated-browser-password'; form.requestSubmit(); })()`);
    await waitFor(() => evaluate(`location.pathname === '/member'`), 'member login');
    await navigate('/member/notifications');
    if (!await evaluate(`document.querySelectorAll('[data-notification-select]').length === 12 && document.querySelector('[data-notification-count]').textContent.trim() === '12'`)) throw new Error('Notification list or unread badge did not render');
    if (!await evaluate(`[...document.querySelectorAll('.member-notification-tabs a')].some(link => link.textContent.includes('Account & system') && link.textContent.includes('(12)'))`)) throw new Error('Account category count did not render');
    if (!await evaluate(`document.querySelector('[data-notification-apply]').disabled`)) throw new Error('Bulk Apply is enabled with no selection');
    await evaluate(`document.querySelector('[data-notification-select]').click()`);
    if (!await evaluate(`!document.querySelector('[data-notification-apply]').disabled && document.querySelector('[data-notification-selected]').textContent.includes('1')`)) throw new Error('Bulk selection did not update');
    for (const width of [1920, 1440, 1024, 768, 430, 390, 360]) {
        await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width < 600 });
        if (!await evaluate(`document.documentElement.scrollWidth <= innerWidth`)) throw new Error(`Horizontal overflow at ${width}px`);
    }
    await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 900, deviceScaleFactor: 1, mobile: false });
    const desktopScreenshot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
    writeFileSync(resolve(directory, 'notifications-1440.png'), Buffer.from(desktopScreenshot.data, 'base64'));
    await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 900, deviceScaleFactor: 1, mobile: true });
    const screenshot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
    writeFileSync(resolve(directory, 'notifications-390.png'), Buffer.from(screenshot.data, 'base64'));
    await evaluate(`document.querySelector('[data-notification-feed] summary').click()`);
    if (!await evaluate(`document.querySelector('[data-notification-feed]').open && document.querySelector('[data-notification-count]').textContent.trim() === '12'`)) throw new Error('Opening bell changed unread state');
    await evaluate(`document.querySelector('[data-notification-feed] summary').dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}))`);
    if (!await evaluate(`!document.querySelector('[data-notification-feed]').open`)) throw new Error('Escape did not close notification dropdown');
    await navigate('/member/notifications?tab=archived');
    if (!await evaluate(`document.querySelector('.member-notification-list .settings-empty') !== null`)) throw new Error('Empty archive state missing');
    await navigate('/member/notifications?per_page=10&q=password');
    if (!await evaluate(`document.querySelectorAll('[data-notification-select]').length === 10 && document.querySelector('.member-notification-toolbar').textContent.includes('12 results')`)) throw new Error('Search or page size failed');
    await navigate('/member/notifications?per_page=10&q=password&page=2');
    if (!await evaluate(`document.querySelectorAll('[data-notification-select]').length === 2 && document.querySelector('[name=q]').value === 'password'`)) throw new Error('Search filter was not preserved on page 2');
    await navigate('/member/notifications');
    await evaluate(`document.querySelector('[data-notification-select-all]').click();document.querySelector('#notification-bulk-action').value='archive';document.querySelector('#notification-bulk').requestSubmit();`);
    await waitFor(() => evaluate(`document.querySelector('.member-notification-list .settings-empty') !== null`), 'bulk archive');
    await navigate('/member/notifications?tab=archived');
    if (!await evaluate(`document.querySelectorAll('[data-notification-select]').length === 12`)) throw new Error('Archived tab did not show selected records');
    await evaluate(`document.querySelector('[data-notification-select-all]').click();document.querySelector('#notification-bulk-action').value='restore';document.querySelector('#notification-bulk').requestSubmit();`);
    await waitFor(() => evaluate(`document.querySelector('.member-notification-list .settings-empty') !== null`), 'bulk restore');
    await navigate('/member/notifications');
    await evaluate(`document.querySelector('.member-notification-row-heading a').click()`);
    await waitFor(() => evaluate(`location.pathname.startsWith('/member/notifications/') && !!document.querySelector('.member-notification-detail')`), 'detail');
    if (!await evaluate(`document.querySelector('[data-notification-count]').textContent.trim() === '11'`)) throw new Error('Opening detail did not update unread count');
    await evaluate(`document.querySelector('.member-notification-detail-actions form [value=unread]').closest('form').requestSubmit()`);
    await waitFor(() => evaluate(`location.pathname === '/member/notifications' && document.querySelector('[data-notification-count]').textContent.trim() === '12'`), 'mark unread');
    const newNotice = resolve(directory, 'new-notice.php');
    writeFileSync(newNotice, `<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
$user = App\\Models\\User::where('email', 'notifications-browser@example.test')->firstOrFail();
app(App\\Modules\\Notifications\\MemberNotifier::class)->record($user, 'password_changed', 'browser:13');
`);
    php([newNotice]);
    await evaluate(`window.dispatchEvent(new Event('focus'))`);
    await waitFor(() => evaluate(`document.querySelector('[data-notification-count]').textContent.trim() === '13' && document.querySelector('[data-notification-stat=unread]').textContent.trim() === '13' && !document.querySelector('[data-notification-list-refresh]').hidden`), 'cross-process notification refresh');
    await evaluate(`document.querySelector('.dashboard-sidebar .language-form [value=ur]').closest('form').requestSubmit(document.querySelector('.dashboard-sidebar .language-form [value=ur]'))`);
    await waitFor(() => evaluate(`document.documentElement.dir === 'rtl' && location.pathname === '/member/notifications'`), 'Urdu RTL');
    for (const width of [390, 360]) {
        await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: true });
        if (!await evaluate(`document.documentElement.scrollWidth <= innerWidth`)) throw new Error(`Urdu horizontal overflow at ${width}px`);
    }
    const rtlScreenshot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
    writeFileSync(resolve(directory, 'notifications-urdu-360.png'), Buffer.from(rtlScreenshot.data, 'base64'));
    if (errors.length) throw new Error(`Browser errors: ${errors.join(', ')}`);
    console.log(`Notifications browser smoke passed: seven English widths, 2 Urdu widths, filters, bulk archive/restore, detail, unread state and cross-process count refresh. Screenshots: ${directory}`);
} finally {
    socket?.close();
    browser.kill();
    spawnSync('taskkill.exe', ['/PID', String(server.pid), '/T', '/F'], { stdio: 'ignore', windowsHide: true });
}

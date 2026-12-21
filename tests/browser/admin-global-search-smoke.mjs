// Isolated authenticated smoke test. It creates only synthetic records in a new SQLite database.
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { request as httpRequest } from 'node:http';
import { randomBytes, randomUUID } from 'node:crypto';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { resolve } from 'node:path';

const dir = resolve('.tools', `admin-search-qa-${randomUUID()}`);
const db = resolve(dir, 'test.sqlite');
const storage = resolve(dir, 'storage');
for (const path of ['', 'framework/views', 'framework/sessions', 'framework/cache/data', 'logs', 'app/private']) mkdirSync(resolve(storage, path), { recursive: true });
writeFileSync(db, '');
const freePort = () => new Promise((ok, fail) => { const server = createServer(); server.once('error', fail); server.listen(0, '127.0.0.1', () => { const port = server.address().port; server.close(() => ok(port)); }); });
const port = await freePort(), debugPort = await freePort();
const env = { ...process.env, LARAVEL_STORAGE_PATH: storage, APP_ENV: 'testing', APP_DEBUG: 'false', APP_KEY: `base64:${randomBytes(32).toString('base64')}`, APP_URL: `http://127.0.0.1:${port}`, DB_CONNECTION: 'sqlite', DB_DATABASE: db, DB_URL: '', IDENTITY_ACCOUNTS_ENABLED: 'true', IDENTITY_REAL_VERIFICATION_ENABLED: 'true', IDENTITY_DATA_LIFECYCLE_READY: 'true', MAIL_MAILER: 'smtp', MAIL_HOST: '127.0.0.1', MAIL_PORT: '1', MAIL_URL: '', SESSION_DRIVER: 'file', CACHE_STORE: 'database', QUEUE_CONNECTION: 'sync' };
const run = (args, input) => { const result = spawnSync('cmd.exe', ['/d', '/c', 'scripts\\php.cmd', ...args], { env, input, encoding: 'utf8', windowsHide: true }); if (result.status !== 0) throw new Error(`Isolated PHP setup failed: ${result.stderr || result.stdout}`); return result.stdout; };
run(['artisan', 'migrate', '--force', '--no-interaction']);
const fixture = JSON.parse(run([], `<?php require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); $admin=App\\Models\\User::factory()->create(['email'=>'qa-admin@example.test','password'=>'Synthetic-admin-password-123','role'=>'admin','email_verified_at'=>now()]); $member=App\\Models\\User::factory()->create(['email'=>'find-qa@example.test']); App\\Modules\\Profiles\\Models\\Profile::unguarded(fn()=>App\\Modules\\Profiles\\Models\\Profile::create(['user_id'=>$member->id,'display_name'=>'Synthetic Search Member'])); for($i=0;$i<24;$i++){ App\\Models\\User::factory()->create(['email'=>'matching'.$i.'@example.test']); } $identity=Illuminate\\Support\\Facades\\DB::table('identity_verifications')->insertGetId(['user_id'=>$member->id,'method'=>'face','status'=>'pending','consented_at'=>now(),'consent_version'=>'test','submitted_at'=>now(),'created_at'=>now(),'updated_at'=>now()]); $photo=(string)Illuminate\\Support\\Str::uuid(); Illuminate\\Support\\Facades\\DB::table('member_profile_photos')->insert(['id'=>$photo,'user_id'=>$member->id,'storage_key'=>'synthetic-only','status'=>'pending','created_at'=>now(),'updated_at'=>now()]); $target=App\\Models\\User::factory()->create(); $report=Illuminate\\Support\\Facades\\DB::table('synthetic_member_reports')->insertGetId(['reporter_id'=>$member->id,'target_id'=>$target->id,'reason'=>'other','status'=>'pending','created_at'=>now(),'updated_at'=>now()]); echo json_encode(['member'=>$member->id,'identity'=>$identity,'photo'=>$photo,'report'=>$report]);`));
const edge = process.env.BAHAM_BROWSER_PATH || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const server = spawn('cmd.exe', ['/d', '/c', 'scripts\\php.cmd', 'artisan', 'serve', '--host=127.0.0.1', `--port=${port}`, '--no-reload'], { env, stdio: 'ignore', windowsHide: true });
const browser = spawn(edge, ['--headless=new', '--disable-gpu', '--no-first-run', `--user-data-dir=${resolve(dir, 'edge')}`, `--remote-debugging-port=${debugPort}`, 'about:blank'], { stdio: 'ignore', windowsHide: true });
let socket;
try {
    const wait = async (fn, label, attempts = 75) => { for (let i = 0; i < attempts; i++) { try { const value = await fn(); if (value) return value; } catch {} await new Promise(r => setTimeout(r, 200)); } throw new Error(`Timed out: ${label}`); };
    const getLocal = (url, method = 'GET') => new Promise((ok, fail) => { const req = httpRequest(url, { method }, response => { let body = ''; response.setEncoding('utf8'); response.on('data', chunk => { body += chunk; }); response.on('end', () => ok({ status: response.statusCode, body })); }); req.setTimeout(2000, () => req.destroy(new Error('Local request timeout'))); req.on('error', fail); req.end(); });
    await wait(async () => (await getLocal(`http://127.0.0.1:${port}/login`)).status === 200, 'isolated server');
    const target = await wait(async () => { const response = await getLocal(`http://127.0.0.1:${debugPort}/json/new?about:blank`, 'PUT'); return response.status === 200 && JSON.parse(response.body); }, 'browser debugging');
    socket = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((ok, fail) => { socket.onopen = ok; socket.onerror = fail; });
    let next = 0; const pending = new Map(); const errors = [];
    socket.onmessage = ({ data }) => { const msg = JSON.parse(data); if (msg.method === 'Runtime.exceptionThrown') errors.push(msg.params.exceptionDetails.text); if (pending.has(msg.id)) { const p = pending.get(msg.id); pending.delete(msg.id); msg.error ? p.reject(new Error(msg.error.message)) : p.resolve(msg.result); } };
    const send = (method, params = {}) => new Promise((ok, fail) => { const id = ++next; const timeout = setTimeout(() => { pending.delete(id); fail(new Error(`Browser command timed out: ${method}`)); }, 10000); pending.set(id, { resolve: value => { clearTimeout(timeout); ok(value); }, reject: error => { clearTimeout(timeout); fail(error); } }); socket.send(JSON.stringify({ id, method, params })); });
    const evaluate = async expression => { const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true }); if (result.exceptionDetails) throw new Error(result.exceptionDetails.text); return result.result.value; };
    const manifest = JSON.parse(readFileSync(resolve('public/build/manifest.json'), 'utf8'));
    const builtJs = `/build/${manifest['resources/js/app.js'].file}`;
    const builtCss = `/build/${manifest['resources/css/app.css'].file}`;
    const useBuiltAssets = async () => evaluate(`new Promise((resolve,reject) => {const c=document.createElement('link');c.rel='stylesheet';c.href=${JSON.stringify(builtCss)};document.head.append(c);const s=document.createElement('script');s.type='module';s.src=${JSON.stringify(builtJs)};s.onload=()=>resolve(true);s.onerror=()=>reject(new Error('Built assets unavailable'));document.head.append(s);})`);
    const navigate = async path => { await send('Page.navigate', { url: `http://127.0.0.1:${port}${path}` }); await wait(() => evaluate('document.readyState === "complete" && !!document.querySelector("h1")'), path); if (path.startsWith('/admin')) await useBuiltAssets(); };
    const query = async value => { await evaluate(`(() => {const i=document.querySelector('[data-global-input]');i.focus();i.value=${JSON.stringify(value)};i.dispatchEvent(new Event('input',{bubbles:true}));})()`); };
    await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable'); await send('Network.setBlockedURLs', { urls: ['*://*5173/*'] });
    await navigate('/login');
    await evaluate(`(() => {const f=document.querySelector('.login-form');f.elements.email.value='qa-admin@example.test';f.elements.password.value='Synthetic-admin-password-123';f.requestSubmit();})()`);
    await wait(() => evaluate(`location.pathname==='/admin' && !!document.querySelector('[data-global-input]')`), 'administrator login');
    await useBuiltAssets();
    await query(''); await wait(() => evaluate(`document.querySelector('[data-global-status]').textContent==='Page shortcuts'`), 'page shortcuts');
    if (await evaluate(`!!document.querySelector('[data-global-more] form')`)) throw new Error('Admin page shortcuts should not offer a separate results page');
    await query('Synthetic Search'); await wait(() => evaluate(`document.querySelector('[data-global-groups]').textContent.includes('Synthetic Search Member')`), 'member search');
    if (!await evaluate(`getComputedStyle(document.querySelector('[data-global-input]')).outlineStyle==='none' && getComputedStyle(document.querySelector('.admin-global-search-form')).outlineStyle!=='none'`)) throw new Error('Search focus outline is missing or duplicated');
    await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'ArrowDown', code: 'ArrowDown', windowsVirtualKeyCode: 40 });
    if (!await evaluate(`document.querySelector('[data-global-input]').getAttribute('aria-activedescendant')`)) throw new Error('Arrow navigation failed');
    await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Enter', code: 'Enter', windowsVirtualKeyCode: 13 });
    await wait(() => evaluate(`location.pathname==='/admin/members/${fixture.member}'`), 'keyboard result navigation');
    await navigate('/admin');
    for (const [term, label] of [[String(fixture.member).padStart(2,'0'), 'Members'], [String(fixture.identity).padStart(2,'0'), 'Identity reviews'], [fixture.photo, 'Photo reviews'], ['other', 'Member reports'], ['find-qa@', 'Members']]) {
        await query(term); await wait(() => evaluate(`document.querySelector('[data-global-groups]').textContent.includes(${JSON.stringify(label)})`), label);
    }
    for (const [term, path] of [[fixture.photo, '/admin/profile-photos'], [String(fixture.identity).padStart(2,'0'), '/admin/identity-verifications/'], ['other', '/admin/member-reports/']]) {
        await query(term); await wait(() => evaluate(`!![...document.querySelectorAll('[data-global-groups] a')].find(a=>a.pathname.startsWith(${JSON.stringify(path)}))`), `direct result ${path}`);
        await evaluate(`[...document.querySelectorAll('[data-global-groups] a')].find(a=>a.pathname.startsWith(${JSON.stringify(path)})).click()`);
        await wait(() => evaluate(`location.pathname.startsWith(${JSON.stringify(path)})`), `direct destination ${path}`);
        await navigate('/admin');
    }
    await query('matching'); await wait(() => evaluate(`!!document.querySelector('.admin-global-more')`), 'view all results');
    await evaluate(`document.querySelector('.admin-global-more').click()`); await wait(() => evaluate(`location.pathname==='/admin/global-search/results' && document.body.textContent.includes('Next')`), 'paginated results');
    await navigate('/admin'); await query('not-a-real-result'); await wait(() => evaluate(`document.querySelector('[data-global-status]').dataset.state==='empty'`), 'empty results');
    await evaluate(`document.querySelector('[data-global-clear]').click()`); await wait(() => evaluate(`document.querySelector('[data-global-input]').value===''`), 'clear search');
    await send('Network.setBlockedURLs', { urls: ['*://*5173/*', '*admin/global-search'] });
    await query('blocked'); await wait(() => evaluate(`document.querySelector('[data-global-status]').dataset.state==='error' && !document.querySelector('[data-global-retry]').hidden`), 'error state');
    await send('Network.setBlockedURLs', { urls: ['*://*5173/*'] });
    await evaluate(`document.querySelector('[data-global-retry]').click()`); await wait(() => evaluate(`document.querySelector('[data-global-status]').dataset.state==='empty'`), 'retry state');
    await evaluate(`(() => {const real=window.fetch; window.fetch=(url, options)=>JSON.parse(options.body).q==='old-stale' ? new Promise(resolve=>setTimeout(()=>resolve(new Response(JSON.stringify({groups:[{key:'pages',label:'Stale result',items:[{title:'STALE',detail:'',url:'/admin',icon:'page'}],more:false}]}),{status:200,headers:{'Content-Type':'application/json'}})),1000)) : real(url,options);})()`);
    await query('old-stale'); await new Promise(r => setTimeout(r, 500)); await query('Synthetic');
    await wait(() => evaluate(`document.querySelector('[data-global-groups]').textContent.includes('Synthetic Search Member')`), 'newer results');
    await new Promise(r => setTimeout(r, 1000));
    if (await evaluate(`document.querySelector('[data-global-groups]').textContent.includes('STALE')`)) throw new Error('Outdated response replaced newer results');
    await evaluate(`document.querySelector('h1').click()`);
    if (!await evaluate(`document.querySelector('[data-global-dropdown]').hidden`)) throw new Error('Outside-click dismissal failed');
    await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'k', code: 'KeyK', modifiers: 2, windowsVirtualKeyCode: 75 });
    if (!await evaluate(`document.activeElement===document.querySelector('[data-global-input]') && !document.querySelector('[data-global-dropdown]').hidden`)) throw new Error('Ctrl+K shortcut failed');
    if (!await evaluate(`document.querySelector('[data-global-input]').matches(':focus-visible') && getComputedStyle(document.querySelector('[data-global-input]')).outlineStyle==='none' && getComputedStyle(document.querySelector('.admin-global-search-form')).outlineStyle!=='none'`)) throw new Error('Keyboard focus has duplicate or missing outline');
    await evaluate(`document.querySelector('h1').click();document.dispatchEvent(new KeyboardEvent('keydown',{key:'k',metaKey:true,bubbles:true}));`);
    if (!await evaluate(`document.activeElement===document.querySelector('[data-global-input]') && !document.querySelector('[data-global-dropdown]').hidden`)) throw new Error('Command+K shortcut failed');
    for (const width of [320, 768, 1440]) {
        await send('Emulation.setDeviceMetricsOverride', { width, height: 800, deviceScaleFactor: 1, mobile: width < 600 }); await query('Synthetic');
        if (!await evaluate(`document.querySelector('[data-global-status]').dataset.state==='loading'`)) throw new Error('Loading state missing');
        await wait(() => evaluate(`document.querySelector('[data-global-groups]').textContent.includes('Synthetic Search Member')`), `results at ${width}`);
        const dimensions = await evaluate(`(() => {const d=document.querySelector('[data-global-dropdown]').getBoundingClientRect();return {left:d.left,right:d.right,bottom:d.bottom,width:innerWidth,height:innerHeight,scrollWidth:document.documentElement.scrollWidth};})()`);
        if (dimensions.left < 0 || dimensions.right > dimensions.width || dimensions.bottom > dimensions.height || dimensions.scrollWidth > dimensions.width) throw new Error(`Search overflow at ${width}px: ${JSON.stringify(dimensions)}`);
    }
    await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
    if (!await evaluate(`document.querySelector('[data-global-dropdown]').hidden`)) throw new Error('Escape dismissal failed');
    await send('Emulation.setDeviceMetricsOverride', { width: 320, height: 400, deviceScaleFactor: 1, mobile: true });
    await evaluate(`(() => {const real=window.fetch;window.fetch=(url,options)=>JSON.parse(options.body).q==='overflowtest'?Promise.resolve(new Response(JSON.stringify({groups:[{key:'members',label:'Members',items:Array.from({length:20},(_,i)=>({title:'Test '+i,detail:'',url:'/admin',icon:'person'})),more:true}]}),{status:200,headers:{'Content-Type':'application/json'}})):real(url,options);})()`);
    await query('overflowtest'); await wait(() => evaluate(`document.querySelectorAll('[data-global-groups] [role=option]').length===20`), 'scroll fixture');
    if (!await evaluate(`(() => {const d=document.querySelector('[data-global-dropdown]');const r=d.getBoundingClientRect();return d.scrollHeight>d.clientHeight && r.left>=0 && r.right<=innerWidth && r.bottom<=innerHeight;})()`)) throw new Error('Dropdown does not scroll within the mobile viewport');
    if (errors.length) throw new Error(`Browser exceptions: ${errors.join(', ')}`);
    console.log('PASS: isolated admin login, shortcuts, live member/email/ID/review/report searches, direct destinations, keyboard shortcuts, pagination, loading/empty/error/retry/clear states, stale responses, dismissal, viewport layouts and mobile scrolling.');
} finally {
    socket?.close();
    for (const child of [browser, server]) if (child.pid && child.exitCode === null) spawnSync('taskkill', ['/pid', String(child.pid), '/t', '/f'], { stdio: 'ignore', windowsHide: true });
}

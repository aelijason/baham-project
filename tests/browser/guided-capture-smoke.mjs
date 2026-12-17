// Isolated browser smoke test. Edge's built-in fake camera produces synthetic frames only.
import { spawn, spawnSync } from 'node:child_process';
import { createServer } from 'node:net';
import { createServer as createHttpServer, request as httpRequest } from 'node:http';
import { randomBytes, randomUUID } from 'node:crypto';
import { mkdirSync, writeFileSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';

const dir = resolve('.tools', `guided-qa-${randomUUID()}`);
const navigationMode = process.argv.includes('--role-navigation');
const profileEditorMode = process.argv.includes('--complete-profile');
mkdirSync(dir, { recursive: true });
const db = resolve(dir, 'test.sqlite'); writeFileSync(db, '');
const profileStorage=resolve(dir,'storage');
if(profileEditorMode)for(const child of ['framework/views','framework/sessions','framework/cache/data','logs','app/private'])mkdirSync(resolve(profileStorage,child),{recursive:true});
const php = resolve('.tools/php84/php.exe');
const edge = process.env.BAHAM_BROWSER_PATH || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const freePort = () => new Promise((resolve, reject) => { const s = createServer(); s.once('error', reject); s.listen(0, '127.0.0.1', () => { const port = s.address().port; s.close(() => resolve(port)); }); });
const port = await freePort(), debugPort = await freePort();
const faceMode = process.argv.includes('--face');
const fixtureServer = faceMode ? createHttpServer((req, res) => { res.writeHead(200, { 'Content-Type': 'image/png', 'Access-Control-Allow-Origin': '*' }); res.end(readFileSync(resolve('tests/browser/fixtures/synthetic-three-angles.png'))); }) : null;
if (fixtureServer) await new Promise(resolve => fixtureServer.listen(0, '127.0.0.1', resolve));
const memberMode = process.argv.includes('--member-dashboard');
const adminMode = process.argv.includes('--admin-workspace');
const env = { ...process.env, ...(profileEditorMode ? { LARAVEL_STORAGE_PATH: profileStorage } : {}), APP_ENV: 'testing', APP_DEBUG: 'false', APP_KEY: `base64:${randomBytes(32).toString('base64')}`, APP_URL: `http://127.0.0.1:${port}`, DB_CONNECTION: 'sqlite', DB_DATABASE: db, DB_URL: '', IDENTITY_ACCOUNTS_ENABLED: memberMode || adminMode || navigationMode || profileEditorMode ? 'true' : 'false', IDENTITY_PREVIEW_ENABLED: 'true', SYNTHETIC_VERIFICATION_ENABLED: 'true', MAIL_MAILER: memberMode || adminMode || navigationMode || profileEditorMode ? 'smtp' : 'array', MAIL_HOST: '127.0.0.1', MAIL_PORT: '1', MAIL_USERNAME: '', MAIL_PASSWORD: '', MAIL_URL: '', SESSION_DRIVER: 'file', CACHE_STORE: 'database', QUEUE_CONNECTION: 'sync' };
const run = (args, input) => { const result = spawnSync(php, args, { env, input, encoding: 'utf8' }); if (result.status !== 0) throw new Error(`PHP setup failed: ${result.stderr || result.stdout}`); return result.stdout; };
run(['artisan', 'migrate', '--force', '--no-interaction']);
run([], `<?php require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); \\App\\Models\\User::factory()->create(['email'=>'browser@example.test','password'=>'synthetic-browser-password','email_verified_at'=>now(), 'role'=>'${process.argv.includes('--regional') || adminMode ? 'admin' : 'member'}']);`);
const server = spawn(php, ['artisan', 'serve', '--host=127.0.0.1', `--port=${port}`, '--no-reload'], { env, stdio: 'ignore', windowsHide: true });
const browser = spawn(edge, ['--headless=new', '--disable-gpu', '--no-first-run', '--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', `--user-data-dir=${resolve(dir, 'edge')}`, `--remote-debugging-port=${debugPort}`, 'about:blank'], { stdio: ['ignore', 'ignore', 'pipe'], windowsHide: true });
let browserLog = ''; browser.stderr.on('data', chunk => { browserLog += chunk.toString(); });
let socket;
try {
    const wait = async (fn, label, attempts = 150) => { for (let i = 0; i < attempts; i++) { try { const value = await fn(); if (value) return value; } catch {} await new Promise(r => setTimeout(r, 200)); } throw new Error(`Timed out: ${label}`); };
    await wait(() => new Promise((resolve, reject) => {
        const req = httpRequest(`http://127.0.0.1:${port}/login`, response => { response.resume(); response.on('end', () => resolve(response.statusCode === 200)); });
        req.setTimeout(2000, () => req.destroy(new Error('Local server startup timeout')));
        req.on('error', reject); req.end();
    }), 'server');
    console.log('Synthetic test server: ready');
    const target = await wait(() => new Promise((resolve, reject) => {
        const req = httpRequest(`http://127.0.0.1:${debugPort}/json/new?about:blank`, { method: 'PUT' }, response => {
            let body = ''; response.setEncoding('utf8'); response.on('data', chunk => { body += chunk; });
            response.on('end', () => { try { resolve(JSON.parse(body)); } catch (error) { reject(error); } });
        });
        req.setTimeout(2000, () => req.destroy(new Error('Browser startup timeout')));
        req.on('error', reject); req.end();
    }), 'browser');
    console.log('Headless browser: connected');
    socket = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
    let next = 0; const pending = new Map(); const exceptions = []; const browserErrors = [];
    socket.onmessage = ({ data }) => { const msg = JSON.parse(data); if (msg.method === 'Runtime.exceptionThrown') exceptions.push(msg.params.exceptionDetails.text); if (msg.method === 'Runtime.consoleAPICalled' && msg.params.type === 'error') browserErrors.push(msg.params.args.map(a => a.description ?? a.value).join(' ')); if (pending.has(msg.id)) { const { resolve, reject } = pending.get(msg.id); pending.delete(msg.id); msg.error ? reject(new Error(msg.error.message)) : resolve(msg.result); } };
    socket.onclose = event => { for (const { reject } of pending.values()) reject(new Error(`Browser connection closed (${event.code}: ${event.reason}); browser exit ${browser.exitCode}; log: ${browserLog.slice(-1500)}`)); pending.clear(); };
    const send = (method, params = {}) => new Promise((resolve, reject) => { const id = ++next; const timer = setTimeout(() => { pending.delete(id); reject(new Error(`Browser command timed out: ${method}`)); }, 10000); pending.set(id, { resolve: value => { clearTimeout(timer); resolve(value); }, reject: error => { clearTimeout(timer); reject(error); } }); socket.send(JSON.stringify({ id, method, params })); });
    const evaljs = async expression => { const r = await send('Runtime.evaluate', { expression: profileEditorMode ? `(() => { return eval(${JSON.stringify(expression)}); })()` : expression, returnByValue: true, awaitPromise: true }); if (r.exceptionDetails) throw new Error(r.exceptionDetails.text); return r.result.value; };
    const navigate = async path => { await send('Page.navigate', { url: `http://127.0.0.1:${port}${path}` }); await wait(() => evaljs('document.readyState === "complete" && !!document.querySelector("h1")'), path); };
    await send('Page.enable'); await send('Runtime.enable');
    if (profileEditorMode) {
        run([], `<?php require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); App\\Models\\User::where('email','browser@example.test')->firstOrFail()->forceFill(['name'=>'Synthetic Candidate','birth_date'=>'2000-01-02','adult_declared_at'=>now(),'profile_created_for'=>'daughter','candidate_role'=>'bride','contact_phone'=>'+923001234567'])->save();`);
        await navigate('/login');
        await evaljs(`(() => { const form=document.querySelector('.login-form'); form.elements.email.value='browser@example.test'; form.elements.password.value='synthetic-browser-password'; form.requestSubmit(); })()`);
        await wait(()=>evaljs(`location.pathname==='/member'`),'profile member login');
        const ready=()=>wait(()=>evaljs(`document.querySelector('[data-profile-editor]')?.dataset.profileReady==='true'`),'profile editor enhancement');
        await navigate('/member/profile');await ready();await evaljs('document.fonts.ready');
        if(!(await evaljs(`getComputedStyle(document.querySelector('[data-profile-editor]')).maxWidth==='none' && parseFloat(getComputedStyle(document.querySelector('#pf-basic-full_name')).fontSize)>=16`)))throw new Error('Profile editor width or readable input size failed');
        if(!(await evaljs(`!document.querySelector('.profile-compact-editor') && document.querySelectorAll('h1').length===1 && !!document.querySelector('.profile-editor-sidebar')`)))throw new Error('Duplicate profile editor or missing guidance');
        await evaljs(`document.querySelector('#pf-basic-headline').value='Sample headline';document.querySelector('#pf-basic-headline').dispatchEvent(new Event('input',{bubbles:true}));`);
        if(!(await evaljs(`document.querySelector('[data-length-for="pf-basic-headline"]').textContent==='15 / 100'`)))throw new Error('Headline character counter failed');
        if(!(await evaljs(`document.querySelector('#pf-basic-full_name').value==='Synthetic Candidate' && document.querySelector('#pf-basic-birth_date').value==='2000-01-02' && document.querySelector('[name=gender][value=female]').checked && document.querySelector('#pf-contact-contact_phone').value==='+923001234567' && !document.querySelector('#pf-contact-email')`)))throw new Error('Registration prefill or email de-duplication failed');
        await navigate('/member/settings');
        if(!(await evaljs(`!!document.querySelector('#account-details') && !!document.querySelector('#privacy-settings') && !!document.querySelector('#notification-settings') && !!document.querySelector('#account-security') && document.querySelector('#account-details').textContent.includes('browser@example.test')`)))throw new Error('Account settings sections or unique account email missing');
        await navigate('/member/profile');await ready();
        for(const section of ['basic','location','career','family','contact','culture','lifestyle']){
            await evaljs(`location.hash='profile-section-${section}'`);
            await wait(()=>evaljs(`!document.querySelector('[data-profile-panel="${section}"]').hidden`),'section '+section);
            if(!(await evaljs(`document.querySelector('[data-profile-sidebar-step="${section}"]').getAttribute('aria-current')==='step' && !document.querySelector('[data-section-tip="${section}"]').hidden`)))throw new Error('Contextual guidance did not follow '+section);
            for(const width of [320,390,768,1024,1440]){
                await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});
                if(!(await evaljs(`document.documentElement.scrollWidth<=innerWidth`)))throw new Error(`Profile ${section} overflow at ${width}`);
                if(['basic','contact'].includes(section)&&[390,1440].includes(width)){const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});writeFileSync(resolve(dir,`profile-editor-${section}-${width}.png`),Buffer.from(shot.data,'base64'));}
            }
        }
        if(!(await evaljs(`(() => { const ids=[...document.querySelectorAll('[id]')].map(node=>node.id);return ids.length===new Set(ids).size;})()`)))throw new Error('Duplicate profile control IDs');
        if(!(await evaljs(`!document.querySelector('[data-option-search]') && !document.querySelector('#pf-location-native_country,#pf-location-hometown,#pf-location-raised_overseas') && document.querySelector('#pf-location-country').required && document.querySelector('#pf-location-city').required && document.querySelector('#pf-location-state').required && document.querySelector('#pf-location-nationality').required && document.querySelector('#pf-location-residency_status').closest('details')`)))throw new Error('Simplified location fields or required state failed');
        await evaljs(`location.hash='profile-section-location';document.querySelector('.profile-additional-details summary').click();`);
        if(!(await evaljs(`document.querySelector('.profile-additional-details').open && document.querySelector('#pf-location-residency_status').getBoundingClientRect().height>0`)))throw new Error('Additional location details did not open');
        await evaljs(`document.querySelector('.profile-additional-details summary').click()`);
        await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
        await evaljs(`location.hash='profile-section-basic'; const form=document.querySelector('[data-profile-section-form=basic]'); form.elements.display_name.value='Example display'; form.elements.marital_status.value='Never married'; form.elements.have_children.value='no'; form.elements.headline.value='Synthetic profile headline'; form.querySelector('[value=continue]').click();`);
        await wait(()=>evaljs(`location.hash==='#profile-section-location' && document.querySelector('#pf-basic-display_name')?.value==='Example display'`),'save basic and continue');await ready();
        await evaljs(`const country=document.querySelector('#pf-location-country');country.value='PK';country.dispatchEvent(new Event('change',{bubbles:true}));`);
        await wait(()=>evaljs(`document.querySelector('#pf-location-state').options.length>1`),'dependent states');
        await evaljs(`const state=document.querySelector('#pf-location-state');state.value='Balochistan';state.dispatchEvent(new Event('change',{bubbles:true}));`);
        await wait(()=>evaljs(`document.querySelector('#pf-location-city').tagName==='SELECT' && !document.querySelector('#pf-location-city').disabled && [...document.querySelector('#pf-location-city').options].some(option=>option.value==='Quetta')`),'province city dropdown');
        await evaljs(`const city=document.querySelector('#pf-location-city');city.value='__other__';city.dispatchEvent(new Event('change',{bubbles:true}));`);
        if(!(await evaljs(`!document.querySelector('[data-other-city]').hidden && document.querySelector('#pf-location-city-other').required`)))throw new Error('Other city entry failed');
        await evaljs(`const city=document.querySelector('#pf-location-city');city.value='Quetta';city.dispatchEvent(new Event('change',{bubbles:true}));`);
        if(!(await evaljs(`document.querySelector('[data-other-city]').hidden && document.querySelector('#pf-location-city-other').disabled`)))throw new Error('Other city did not close after selecting a listed city');
        for(const width of [390,1440]){await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});writeFileSync(resolve(dir,`profile-editor-location-${width}.png`),Buffer.from(shot.data,'base64'));}
        await evaljs(`const form=document.querySelector('[data-profile-section-form=location]');form.elements.city.value='Quetta';form.elements.nationality.value='PK';form.querySelector('[value=continue]').click();`);
        await wait(()=>evaljs(`location.hash==='#profile-section-culture' && document.querySelector('#pf-location-city')?.value==='Quetta'`),'save country and city');await ready();
        if(!(await evaljs(`!document.querySelector('[name=sensitive_consent]').checked && document.querySelector('#pf-culture-other_languages').hidden && document.querySelector('#pf-culture-other_languages-combobox').getAttribute('role')==='combobox'`)))throw new Error('Cultural choice enhancement or first-entry consent failed');
        await evaljs(`window.chooseCulture=(field,query,label)=>{const input=document.querySelector('#pf-culture-'+field+'-combobox');input.focus();input.value=query;input.dispatchEvent(new Event('input',{bubbles:true}));const list=document.getElementById(input.getAttribute('aria-controls'));const button=[...list.querySelectorAll('[role=option]')].find(button=>button.textContent.replace(/^âœ“ /,'')===label);if(!button)throw new Error('Missing culture option '+label);button.click();};chooseCulture('religion','Isl','Islam');`);
        if(!(await evaljs(`!document.querySelector('#pf-culture-sect').closest('[data-field-condition]').hidden`)))throw new Error('Conditional sect did not show');
        await evaljs(`chooseCulture('sect','Sun','Sunni');chooseCulture('religious_traditions','Hana','Hanafi');chooseCulture('religious_traditions','Bare','Barelvi');chooseCulture('ethnicity','Haz','Hazara');chooseCulture('ethnicity','Punj','Punjabi');chooseCulture('caste','Synthetic community','Use this entry: Synthetic community');chooseCulture('mother_tongue','Hazar','Hazaragi');chooseCulture('other_languages','Urdu','Urdu');chooseCulture('other_languages','Eng','English');chooseCulture('other_languages','French','French');`);
        if(!(await evaljs(`document.querySelector('[data-choice-for=pf-culture-other_languages] .profile-choice-tags').children.length===3 && document.querySelector('#pf-culture-caste').value==='Synthetic community' && document.querySelector('#pf-culture-religious_traditions').selectedOptions.length===2`)))throw new Error('Culture tags/custom/multiple traditions failed');
        await evaljs(`document.querySelector('[data-choice-for=pf-culture-other_languages] button[aria-label="Remove: Urdu"]').click();const input=document.querySelector('#pf-culture-ethnicity-combobox');input.focus();input.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}));`);
        await evaljs(`const input=document.querySelector('#pf-culture-other_languages-combobox');input.focus();input.value='German';input.dispatchEvent(new Event('input',{bubbles:true}));input.dispatchEvent(new KeyboardEvent('keydown',{key:'ArrowDown',bubbles:true}));input.dispatchEvent(new KeyboardEvent('keydown',{key:'Enter',bubbles:true}));`);
        if(!(await evaljs(`[...document.querySelector('#pf-culture-other_languages').selectedOptions].some(option=>option.value==='German')`)))throw new Error('Arrow/Enter selection failed');
        await evaljs(`document.querySelector('[data-choice-for=pf-culture-other_languages] button[aria-label="Remove: German"]').click();document.querySelector('#pf-culture-other_languages-combobox').dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}));`);
        const choiceState=await evaljs(`({tags:document.querySelector('#pf-culture-other_languages').selectedOptions.length,open:[...document.querySelectorAll('.profile-choice-list:not([hidden])')].map(list=>list.id),border:getComputedStyle(document.querySelector('#pf-culture-religion-combobox')).borderTopWidth})`);
        if(choiceState.tags!==2 || choiceState.open.length || choiceState.border!=='0px')throw new Error('Removable tags, Escape or integrated choice styling failed: '+JSON.stringify(choiceState));
        await evaljs(`document.activeElement.blur()`);
        for(const width of [320,390,768,1440]){await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});await evaljs(`new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)))`);if(!(await evaljs(`document.documentElement.scrollWidth<=innerWidth`)))throw new Error('Culture choices overflow at '+width);if([390,1440].includes(width)){const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});writeFileSync(resolve(dir,`profile-editor-culture-${width}.png`),Buffer.from(shot.data,'base64'));}}
        await evaljs(`const form=document.querySelector('[data-profile-section-form=culture]');form.elements.religion.value='Islam';form.elements.religion.dispatchEvent(new Event('change',{bubbles:true}));form.elements.sect.value='Sunni';form.elements.mother_tongue.value='Hazaragi';form.elements.sensitive_consent.checked=true;form.querySelector('[value=continue]').click();`);
        await wait(()=>evaljs(`location.hash==='#profile-section-career' && document.querySelector('#pf-culture-religion')?.value==='Islam'`),'save optional culture with consent');await ready();
        await evaljs(`const form=document.querySelector('[data-profile-section-form=career]');form.elements.education.value="Bachelor's";form.elements.occupation.value='Developer';form.querySelector('[value=continue]').click();`);
        await wait(()=>evaljs(`location.hash==='#profile-section-family'`),'career save');await ready();
        await evaljs(`location.hash='profile-section-contact';const form=document.querySelector('[data-profile-section-form=contact]');form.elements.same_mobile.checked=true;form.elements.same_mobile.dispatchEvent(new Event('change',{bubbles:true}));`);
        if(!(await evaljs(`document.querySelector('#pf-contact-whatsapp').value==='+923001234567' && document.querySelector('#pf-contact-whatsapp').readOnly`)))throw new Error('WhatsApp same-as-mobile failed');
        await evaljs(`document.querySelector('[data-profile-section-form=contact] [value=save]').click()`);
        await wait(()=>evaljs(`location.hash==='#profile-section-contact' && document.querySelector('.notice')?.textContent.includes('saved')`),'contact save');await ready();
        await navigate('/member/identity-verification');await ready();
        await evaljs(`document.querySelector('[data-identity-choice][value=face]').click();`);
        if(!(await evaljs(`[...document.querySelectorAll('[data-identity-method=document]')].every(node=>node.hidden) && [...document.querySelectorAll('[data-identity-method=face] input')].every(node=>node.disabled===false && node.closest('fieldset').disabled)`)))throw new Error('Either/or identity preview or closed submission failed');
        await navigate('/member/identity-verification');await ready();
        const synthetic=await evaljs(`(() => {const c=document.createElement('canvas');c.width=400;c.height=300;const ctx=c.getContext('2d');ctx.fillStyle='#ddc98a';ctx.fillRect(0,0,400,300);ctx.fillStyle='#0b5137';ctx.fillRect(80,40,180,200);return c.toDataURL('image/png').split(',')[1];})()`);
        const fixture=resolve(dir,'synthetic-profile.png');writeFileSync(fixture,Buffer.from(synthetic,'base64'));
        const document=await send('DOM.getDocument');const input=await send('DOM.querySelector',{nodeId:document.root.nodeId,selector:'[data-photo-files]'});
        await send('DOM.setFileInputFiles',{nodeId:input.nodeId,files:[fixture]});
        await wait(()=>evaljs(`document.querySelector('[data-photo-crop]').open`),'synthetic crop dialog');
        await evaljs(`document.querySelector('[data-apply-crop]').click()`);
        await wait(()=>evaljs(`document.querySelector('[data-crop-status]').textContent.includes('ready')`),'crop applied');
        await evaljs(`document.querySelector('[data-profile-photo-form]').requestSubmit()`);
        try { await wait(()=>evaljs(`!!document.querySelector('.profile-photo-gallery [data-saved-photo]')`),'private photo saved',30); }
        catch(error) { console.log(await evaljs(`JSON.stringify({path:location.pathname,hash:location.hash,body:document.body.innerText.slice(0,1800),errors:[...document.querySelectorAll('.field-error,.notice')].map(node=>node.textContent.trim()).filter(Boolean),formsDirty:[...document.querySelectorAll('[data-dirty=true]')].map(form=>form.dataset.profileSectionForm)})`));throw error; } await ready();
        if(!(await evaljs(`document.querySelector('.profile-photo-gallery').textContent.includes('Pending review')`)))throw new Error('Photo approval state invented');
        await navigate('/member');if(!(await evaljs(`document.body.textContent.includes('100%') && document.body.textContent.includes('Example display')`)))throw new Error('Wizard changes not reflected in dashboard');
        await navigate('/member/profile');await ready();
        await evaljs(`document.querySelector('.dashboard-sidebar .language-switch').click()`);
        await wait(()=>evaljs(`document.documentElement.lang==='ur' && !!document.querySelector('[data-profile-editor]')`),'Urdu profile');await ready();
        await send('Emulation.setDeviceMetricsOverride',{width:390,height:1000,deviceScaleFactor:1,mobile:true});
        if(!(await evaljs(`document.documentElement.scrollWidth<=innerWidth && document.documentElement.dir==='rtl'`)))throw new Error('Urdu profile overflow');
        await navigate('/member/security');
        await evaljs(`const form=document.querySelector('form[action$="/security/setup"]');form.elements.current_password.value='synthetic-browser-password';form.requestSubmit();`);
        await wait(()=>evaljs(`!!document.querySelector('#mfa-setup-code')`),'authenticator QR setup');
        const setupCode=run([],`<?php require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); echo (new PragmaRX\\Google2FA\\Google2FA)->getCurrentOtp(App\\Modules\\Identity\\Models\\MemberSecurity::firstOrFail()->pending_secret);`).trim();
        await evaljs(`const form=document.querySelector('form[action$="/security/confirm"]');form.elements.mfa_code.value=${JSON.stringify(setupCode)};form.requestSubmit();`);
        await wait(()=>evaljs(`document.querySelectorAll('.mfa-recovery-codes li').length===10`),'recovery codes displayed once');
        const recovery=await evaljs(`document.querySelector('.mfa-recovery-codes code').textContent`);
        for(const width of [320,390,768,1440]){await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});if(!(await evaljs(`document.documentElement.scrollWidth<=innerWidth`)))throw new Error('MFA settings overflow '+width);}
        await evaljs(`document.querySelector('form[action$="/logout"]').requestSubmit()`);await wait(()=>evaljs(`location.pathname==='/'`),'logout with MFA');
        await navigate('/login');await evaljs(`const form=document.querySelector('.login-form');form.elements.email.value='browser@example.test';form.elements.password.value='synthetic-browser-password';form.requestSubmit();`);
        await wait(()=>evaljs(`location.pathname==='/login/authenticator'`),'second factor required');
        await evaljs(`const form=document.querySelector('form[action$="/login/authenticator"]');form.elements.mfa_code.value=${JSON.stringify(recovery)};form.requestSubmit();`);await wait(()=>evaljs(`location.pathname==='/member'`),'recovery sign-in');
        await navigate('/member/settings#account-security');
        await evaljs(`const form=document.querySelector('form[action$="/member/deactivate"]');form.elements.current_password.value='synthetic-browser-password';form.elements.confirm.checked=true;form.requestSubmit();`);await wait(()=>evaljs(`location.pathname==='/login'`),'deactivation signs out');
        await evaljs(`const form=document.querySelector('.login-form');form.elements.email.value='browser@example.test';form.elements.password.value='synthetic-browser-password';form.requestSubmit();`);await wait(()=>evaljs(`location.pathname==='/login/authenticator'`),'deactivated account retains MFA');
        const nextRecovery=run([],`<?php require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); $security=App\\Modules\\Identity\\Models\\MemberSecurity::firstOrFail(); $codes=app(App\\Modules\\Identity\\Support\\MemberSecurityService::class)->recoveryCodes($security);echo $codes[0];`).trim();
        await evaljs(`const form=document.querySelector('form[action$="/login/authenticator"]');form.elements.mfa_code.value=${JSON.stringify(nextRecovery)};form.requestSubmit();`);await wait(()=>evaljs(`location.pathname==='/member/reactivate'`),'explicit reactivation screen');
        await evaljs(`const form=document.querySelector('form[action$="/member/reactivate"]');form.elements.confirm.checked=true;form.requestSubmit();`);await wait(()=>evaljs(`location.pathname==='/member'`),'account restored');
        if(exceptions.length)throw new Error(`Profile browser exceptions: ${exceptions.join(', ')}`);
        console.log(`Profile and settings sections 320-1440px, prefill, unique account email, independent saves, country/province/city suggestions, consent, phone autofill, closed either/or identity, crop/private upload, dashboard progress, Urdu, authenticator enrollment/recovery login and explicit deactivate/reactivate PASS; screenshots: ${dir}`);
    } else if (navigationMode) {
        for (const role of ['member', 'agent', 'admin']) {
            run([], `<?php require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); App\\Models\\User::factory()->create(['name'=>'Example ${role}','email'=>'navigation-${role}@example.test','password'=>'Synthetic-navigation-123','role'=>'${role}','email_verified_at'=>now()]);`);
            await navigate('/login');
            await evaljs(`(() => { const form=document.querySelector('.login-form'); form.elements.email.value='navigation-${role}@example.test'; form.elements.password.value='Synthetic-navigation-123'; form.requestSubmit(); })()`);
            await wait(() => evaljs(`location.pathname==='/${role}' && !!document.querySelector('.dashboard-topbar') && !document.querySelector('[data-sidebar-collapse]').hidden`), `${role} redirect`);
            await evaljs('document.fonts.ready');
            for (const width of [320,360,390,600,768,900,1024,1440,1920]) {
                await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});
                if (!(await evaljs(`document.documentElement.scrollWidth<=innerWidth && !document.querySelector('.site-header') && !document.querySelector('.site-footer')`))) throw new Error(`${role} dashboard overflow at ${width}`);
                if ([390,1440].includes(width)) { const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}); writeFileSync(resolve(dir,`navigation-${role}-${width}.png`),Buffer.from(shot.data,'base64')); }
            }
            await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
            await evaljs(`document.querySelector('[data-sidebar-collapse]').click()`);
            if (!(await evaljs(`document.body.classList.contains('sidebar-collapsed') && document.querySelector('[data-sidebar-collapse]').getAttribute('aria-expanded')==='false'`))) throw new Error(`${role} collapse failed`);
            await navigate('/'+role);
            if (!(await evaljs(`document.body.classList.contains('sidebar-collapsed')`))) throw new Error('Sidebar state not retained');
            await evaljs(`document.querySelector('[data-sidebar-collapse]').click(); document.querySelector('.dashboard-search summary').click(); document.querySelector('[data-workspace-search]').value='no-such-page'; document.querySelector('[data-workspace-search]').dispatchEvent(new Event('input',{bubbles:true}));`);
            if (!(await evaljs(`!document.querySelector('[data-workspace-empty]').hidden`))) throw new Error('Workspace search empty state failed');
            await evaljs(`document.querySelector('[data-workspace-search]').value='Overview'; document.querySelector('[data-workspace-search]').dispatchEvent(new Event('input',{bubbles:true}));`);
            if (!(await evaljs(`document.querySelectorAll('[data-workspace-results] a:not([hidden])').length===1`))) throw new Error('Workspace search results failed');
            await send('Emulation.setDeviceMetricsOverride',{width:390,height:1000,deviceScaleFactor:1,mobile:true});
            await evaljs(`document.querySelector('[data-sidebar-open]').click()`);
            if (!(await evaljs(`document.querySelector('.dashboard-drawer').open && document.querySelector('.dashboard-drawer').contains(document.activeElement)`))) throw new Error('Mobile drawer/focus failed');
            await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
            await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
            await wait(() => evaljs(`!document.querySelector('.dashboard-drawer').open && document.activeElement===document.querySelector('[data-sidebar-open]')`), 'Drawer Escape/focus return');
            await evaljs(`document.querySelector('[data-sidebar-open]').click(); document.querySelector('.dashboard-drawer .language-switch').click()`);
            await wait(() => evaljs(`document.documentElement.lang==='ur' && location.pathname==='/${role}'`), 'Urdu role navigation');
            if (!(await evaljs(`document.documentElement.scrollWidth<=innerWidth && document.documentElement.dir==='rtl'`))) throw new Error('RTL dashboard overflow');
            await navigate('/about');
            await evaljs(`document.querySelector('.header-quick-actions .quick-language-button').click()`);
            await wait(() => evaljs(`document.documentElement.lang==='en'`), 'English public page');
            for (const width of [320,390,768,1024,1440]) {
                await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});
                if (!(await evaljs(`document.documentElement.scrollWidth<=innerWidth && !!document.querySelector('.site-header') && !document.querySelector('.site-header a[href$="/login"]') && !document.querySelector('.site-header a[href$="/register"]')`))) throw new Error(`${role} authenticated public header at ${width}`);
            }
            const menuPoint = await evaljs(`(() => { const r=document.querySelector('.nav-actions .account-menu summary').getBoundingClientRect(); return {x:r.x+r.width/2,y:r.y+r.height/2}; })()`);
            await send('Input.dispatchMouseEvent',{type:'mouseMoved',...menuPoint});
            await wait(() => evaljs(`document.querySelector('.nav-actions .account-menu').open`), 'profile hover opening');
            const panelPoint = await evaljs(`(() => { const menu=document.querySelector('.nav-actions .account-menu'); const r=menu.querySelector('.account-popover').getBoundingClientRect(); const icon=menu.querySelector('.account-chevron').getBoundingClientRect(); return {x:r.x+r.width/2,y:r.y+30,width:r.width,iconWidth:icon.width}; })()`);
            if (panelPoint.width>242 || panelPoint.iconWidth<14) throw new Error('Account dropdown or chevron sizing failed');
            await send('Input.dispatchMouseEvent',{type:'mouseMoved',x:panelPoint.x,y:panelPoint.y});
            if (!(await evaljs(`document.querySelector('.nav-actions .account-menu').open`))) throw new Error('Hover panel is unreachable');
            const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}); writeFileSync(resolve(dir,`account-menu-${role}.png`),Buffer.from(shot.data,'base64'));
            await send('Input.dispatchMouseEvent',{type:'mouseMoved',x:400,y:500});
            await wait(() => evaljs(`!document.querySelector('.nav-actions .account-menu').open`), 'profile hover dismissal');
            await send('Emulation.setScriptExecutionDisabled',{value:true});
            await navigate('/'+role);
            if (!(await evaljs(`document.querySelector('.dashboard-sidebar').getBoundingClientRect().height>0`))) throw new Error('No-JavaScript navigation unavailable');
            await send('Emulation.setScriptExecutionDisabled',{value:false});
            await navigate('/'+role);
            await evaljs(`document.querySelector('.dashboard-topbar .account-menu form').requestSubmit()`);
            await wait(() => evaljs(`location.pathname==='/' && !!document.querySelector('a[href$="/login"]')`), 'logout');
            console.log(`${role}: redirect, 320-1920px, collapse persistence, workspace search, mobile focus/Escape, Urdu, public header and no-JavaScript fallback PASS`);
        }
        if (exceptions.length) throw new Error(`Navigation browser exceptions: ${exceptions.join(', ')}`);
        console.log(`Role navigation screenshots: ${dir}`);
    } else if (adminMode) {
        const memberId = Number(run([], `<?php require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); $user=App\\Models\\User::factory()->create(['email'=>'admin-member@example.test','password'=>'Synthetic-member-password-123','birth_date'=>'2000-01-01','adult_declared_at'=>now()]); Illuminate\\Support\\Facades\\DB::table('profiles')->insert(['user_id'=>$user->id,'display_name'=>'Synthetic member','gender'=>'Example','country'=>'Example','city'=>'Example City','marital_status'=>'Example','education'=>'Example','occupation'=>'Example','languages'=>'Example','completed_at'=>now(),'created_at'=>now(),'updated_at'=>now()]); Illuminate\\Support\\Facades\\DB::table('deletion_requests')->insert(['user_id'=>$user->id,'requested_at'=>now(),'created_at'=>now(),'updated_at'=>now()]); echo $user->id;`).trim());
        await navigate('/login');
        await evaljs(`(() => { const form=document.querySelector('.login-form'); form.elements.email.value='browser@example.test'; form.elements.password.value='synthetic-browser-password'; form.requestSubmit(); })()`);
        await wait(() => evaljs(`location.pathname==='/admin' && !!document.querySelector('.admin-shell')`), 'admin dashboard');
        for (const [name,path] of [['overview','/admin'],['members','/admin/members'],['detail','/admin/members/'+memberId],['deletions','/admin/deletion-requests'],['audit','/admin/audit']]) {
            await navigate(path); await evaljs('document.fonts.ready');
            for (const width of [320,390,600,768,1024,1440,1920]) {
                await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width<600});
                if (!(await evaljs(`document.documentElement.scrollWidth<=innerWidth && !!document.querySelector('.admin-shell') && !document.querySelector('a[href*="test-finance"]')`))) throw new Error(`Admin ${name} overflow at ${width}`);
                if ([390,1440].includes(width)) { const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}); writeFileSync(resolve(dir,`admin-${name}-${width}.png`),Buffer.from(shot.data,'base64')); }
            }
            console.log(`Admin ${name} 320-1920px: PASS`);
        }
        await navigate('/admin/members');
        await evaljs(`(() => { const form=document.querySelector('.admin-filters'); form.elements.q.value='nothing-matches'; form.requestSubmit(); })()`);
        await wait(() => evaljs(`document.body.textContent.includes('No members match these filters.')`), 'empty admin search');
        await navigate('/admin/members?q=Synthetic&email_status=verified&profile_status=complete');
        if (!(await evaljs(`document.querySelector('.admin-table').textContent.includes('admin-member@example.test')`))) throw new Error('Admin filters failed');
        await navigate('/admin/members/'+memberId);
        await evaljs(`document.querySelector('.language-switch').click()`);
        await wait(() => evaljs(`document.documentElement.lang==='ur' && location.pathname==='/admin/members/${memberId}'`), 'Urdu member detail');
        await send('Emulation.setDeviceMetricsOverride',{width:390,height:1000,deviceScaleFactor:1,mobile:true});
        if (!(await evaljs(`document.documentElement.dir==='rtl' && document.documentElement.scrollWidth<=innerWidth`))) throw new Error('Urdu admin overflow');
        if (exceptions.length) throw new Error(`Admin browser exceptions: ${exceptions.join(', ')}`);
        console.log(`Admin search, filters, empty state and Urdu detail route: PASS; screenshots: ${dir}`);
    } else if (memberMode) {
        run([], `<?php require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); App\\Models\\User::where('email','browser@example.test')->firstOrFail()->forceFill(['birth_date'=>'2000-01-01','adult_declared_at'=>now()])->save();`);
        await navigate('/login');
        await evaljs(`(() => { const form=document.querySelector('.login-form'); form.elements.email.value='browser@example.test'; form.elements.password.value='synthetic-browser-password'; form.requestSubmit(); })()`);
        await wait(() => evaljs(`location.pathname === '/member' && !!document.querySelector('.member-shell')`), 'real member dashboard');
        for (const [name, path] of [['dashboard', '/member'], ['profile', '/member/profile'], ['settings', '/member/settings']]) {
            await navigate(path); await evaljs('document.fonts.ready');
            const profileColumns = new Set();
            for (const width of [320, 360, 390, 600, 768, 900, 1024, 1250, 1440, 1920]) {
                await send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: width < 600 });
                if (!(await evaljs(`document.documentElement.scrollWidth <= innerWidth && !!document.querySelector('.member-sidebar') && !document.querySelector('a[href*="discovery-preview"]')`))) throw new Error(`${name} member layout failed at ${width}`);
                if(name==='dashboard' && !(await evaljs(`(() => {const image=document.querySelector('.completion-welcome-frame img');return image?.complete && image.naturalWidth>0 && image.getBoundingClientRect().width>0 && getComputedStyle(image).display!=='none' && getComputedStyle(document.querySelector('.member-content')).maxWidth==='none';})()`)))throw new Error(`Welcome artwork or full-width content failed at ${width}`);
                if (name === 'profile') {
                    const grid = await evaljs(`(() => {const panel=document.querySelector('[data-profile-panel=basic]');const grid=panel.querySelector('.profile-editor-grid');const size=grid.getBoundingClientRect().width;const rem=parseFloat(getComputedStyle(document.documentElement).fontSize);const columns=getComputedStyle(grid).gridTemplateColumns.split(' ').length;const wide=grid.querySelector('.profile-field-wide');return {columns,expected:size>=66*rem?4:size>=49*rem?3:size>=32*rem?2:1,wideFits:!wide || Math.abs(wide.getBoundingClientRect().width-grid.getBoundingClientRect().width)<2};})()`);
                    if (grid.columns !== grid.expected || !grid.wideFits) throw new Error(`Profile field columns/full-width span failed at ${width}: ${JSON.stringify(grid)}`);
                    profileColumns.add(grid.columns);
                }
                if ([390, 1440].includes(width)) { const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true}); writeFileSync(resolve(dir, `member-${name}-${width}.png`),Buffer.from(shot.data,'base64')); }
            }
            if (name === 'profile' && profileColumns.size !== 4) throw new Error(`Profile grid did not exercise all four responsive column counts: ${[...profileColumns]}`);
            const uniqueIds = await evaljs(`(() => { const ids=[...document.querySelectorAll('main [id]')].map(node=>node.id); return ids.length===new Set(ids).size; })()`);
            if (!uniqueIds) throw new Error(`${name} has duplicate control IDs`);
            console.log(`Member ${name} 320-1920px and unique control IDs: PASS`);
        }
        await send('Emulation.setScriptExecutionDisabled',{value:true});
        await navigate('/member/profile');
        if(!(await evaljs(`!document.querySelector('.profile-compact-editor') && document.querySelectorAll('[data-profile-section-form]').length===7 && [...document.querySelectorAll('[data-profile-panel]')].every(panel=>!panel.hidden)`)))throw new Error('Single profile editor no-JavaScript fallback failed');
        if(!(await evaljs(`!document.querySelector('.profile-choice') && !document.querySelector('#pf-culture-other_languages').hidden && !document.querySelector('#pf-culture-caste-custom').disabled && document.querySelector('#pf-culture-ethnicity').multiple`)))throw new Error('Cultural choices no-JavaScript fallback failed');
        await send('Emulation.setScriptExecutionDisabled',{value:false});
        await navigate('/member');
        const nextProfileUrl = await evaljs(`document.querySelector('[data-continue-profile]').getAttribute('href')`);
        if (!nextProfileUrl.endsWith('/member/profile#display_name')) throw new Error('Continue Profile did not select first missing field');
        await evaljs(`document.querySelector('[data-continue-profile]').click()`);
        await wait(() => evaljs(`location.hash==='#display_name' && document.activeElement?.id==='pf-basic-display_name'`), 'Continue Profile destination');
        await wait(()=>evaljs(`document.querySelector('[data-profile-editor]')?.dataset.profileReady==='true'`),'focused profile editor');
        const readyProfile=()=>wait(()=>evaljs(`document.querySelector('[data-profile-editor]')?.dataset.profileReady==='true'`),'profile form ready after save');
        await evaljs(`(() => {const form=document.querySelector('[data-profile-section-form=basic]');form.elements.display_name.value='Synthetic example';form.querySelector('[name=gender][value=male]').checked=true;form.elements.marital_status.value='Never married';form.querySelector('[value=continue]').click();})()`);
        await wait(()=>evaljs(`location.hash==='#profile-section-location'`),'basic profile saved');
        await readyProfile();
        await evaljs(`const country=document.querySelector('#pf-location-country');country.value='PK';country.dispatchEvent(new Event('change',{bubbles:true}));`);
        await wait(()=>evaljs(`!document.querySelector('#pf-location-city').disabled && [...document.querySelector('#pf-location-state').options].some(option=>option.value==='Balochistan') && [...document.querySelector('#pf-location-city').options].some(option=>option.value==='Quetta')`),'location city options');
        await evaljs(`(() => {const form=document.querySelector('[data-profile-section-form=location]');form.elements.nationality.value='PK';form.elements.state.value='Balochistan';form.elements.city.value='Quetta';form.querySelector('[value=continue]').click();})()`);
        await wait(()=>evaljs(`location.hash==='#profile-section-culture'`),'location saved');
        await readyProfile();
        await evaljs(`(() => {const form=document.querySelector('[data-profile-section-form=culture]');form.elements.mother_tongue.value='Urdu';form.elements.sensitive_consent.checked=true;form.querySelector('[value=continue]').click();})()`);
        await wait(()=>evaljs(`location.hash==='#profile-section-career'`),'language saved with consent');
        await readyProfile();
        await evaljs(`(() => {const form=document.querySelector('[data-profile-section-form=career]');form.elements.education.value="Bachelor's";form.elements.occupation.value='Developer';form.querySelector('[value=continue]').click();})()`);
        await wait(()=>evaljs(`location.hash==='#profile-section-family'`),'career saved');
        await readyProfile();
        await evaljs(`location.hash='profile-section-partner'`);
        await wait(()=>evaljs(`!document.querySelector('[data-profile-panel=partner]').hidden`),'partner form visible');
        await evaljs(`(() => {document.querySelectorAll('.notice[role=status]').forEach(notice=>notice.remove());const form=document.querySelector('[data-profile-section-form=partner]');form.elements.age_min.value='22';form.elements.age_max.value='35';form.querySelector('[value=save]').click();})()`);
        await wait(()=>evaljs(`document.querySelector('[role=status]')?.textContent.includes('saved') || document.querySelector('.notice')?.textContent.includes('saved')`),'preferences saved');
        await navigate('/member');
        if (!(await evaljs(`document.querySelector('.member-progress-card').textContent.includes('100%') && document.body.textContent.includes('22â€“35')`))) throw new Error('Saved profile/preferences not reflected in dashboard');
        if (!(await evaljs(`document.querySelectorAll('[data-section-status="complete"]').length===3 && document.querySelector('[data-continue-profile]').textContent.includes('Review Profile')`))) throw new Error('Profile checklist did not update after save');
        await navigate('/member/settings');
        await wait(() => evaljs(`!document.querySelector('[data-password-toggle="deletion-password"]').hidden`), 'settings controls');
        await evaljs(`document.querySelector('[data-password-toggle="deletion-password"]').click()`);
        if (!(await evaljs(`document.querySelector('#deletion-password').type==='text' && document.querySelector('#password').type==='password'`))) throw new Error('Password visibility controls overlap');
        await evaljs(`(() => { const form=document.querySelector('.member-password-form'); form.elements.current_password.value='synthetic-browser-password'; form.elements.password.value='Synthetic-updated-password-123'; form.elements.password_confirmation.value='Synthetic-updated-password-123'; form.requestSubmit(); })()`);
        await wait(() => evaljs(`document.querySelector('.notice')?.textContent.includes('password has been updated')`), 'member password change');
        await navigate('/member');
        if (!(await evaljs(`!!document.querySelector('.member-shell')`))) throw new Error('Password change lost the current session');
        await evaljs(`document.querySelector('.language-switch').click()`);
        await wait(() => evaljs(`document.documentElement.lang==='ur'`), 'Urdu member dashboard');
        await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 1000, deviceScaleFactor: 1, mobile: true });
        if (!(await evaljs(`document.documentElement.dir==='rtl' && document.documentElement.scrollWidth <= innerWidth`))) throw new Error('Urdu member dashboard overflow');
        console.log(`Member profile/preferences save, completion, password change/current session and Urdu: PASS; screenshots: ${dir}`);
    } else if (process.argv.includes('--otp')) {
        const code = run([], `<?php require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); Illuminate\\Support\\Facades\\Notification::fake(); $user=App\\Models\\User::factory()->unverified()->create(['email'=>'otp@example.test','password'=>'Synthetic-otp-password-123']); app(App\\Modules\\Identity\\Support\\EmailVerificationCodes::class)->send($user); echo Illuminate\\Support\\Facades\\Notification::sent($user,App\\Modules\\Identity\\Notifications\\EmailVerificationCode::class)->sole()->code;`).trim();
        if (!/^[0-9]{6}$/.test(code)) throw new Error('Synthetic OTP fixture failed');
        await navigate('/login');
        await evaljs(`(() => { const form=document.querySelector('.login-form'); form.elements.email.value='otp@example.test'; form.elements.password.value='Synthetic-otp-password-123'; form.requestSubmit(); })()`);
        await wait(() => evaljs(`location.pathname === '/email/verify' && !!document.querySelector('[data-otp-form]')`), 'OTP verification page');
        await evaljs('document.fonts.ready');
        for (const width of [320, 360, 390, 600, 768, 1023, 1024, 1440, 1920]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: width < 600 });
            if (!(await evaljs(`document.documentElement.scrollWidth <= innerWidth && [...document.querySelectorAll('[data-otp-digit]')].every(input => input.getBoundingClientRect().width >= 30) && document.querySelector('[data-otp-resend]').disabled`))) throw new Error(`OTP layout/cooldown issue at ${width}px`);
            if ([390, 1440].includes(width)) { const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true }); writeFileSync(resolve(dir, `otp-${width}.png`), Buffer.from(shot.data, 'base64')); }
            console.log(`OTP ${width}px: PASS`);
        }
        await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 1000, deviceScaleFactor: 1, mobile: true });
        await evaljs(`document.querySelector('.otp-change summary').click()`);
        if (!(await evaljs(`document.querySelector('.otp-change').open && document.querySelector('#current_password').getBoundingClientRect().width > 0 && document.documentElement.scrollWidth <= innerWidth`))) throw new Error('OTP change-email disclosure failed');
        await evaljs(`document.querySelector('.otp-change summary').click()`);
        await send('Emulation.setScriptExecutionDisabled', { value: true });
        await navigate('/email/verify');
        if (!(await evaljs(`!document.querySelector('#verification-code').hidden && document.querySelector('#verification-code').required && document.querySelector('[data-otp-digits]').hidden`))) throw new Error('No-JavaScript OTP fallback unavailable');
        await send('Emulation.setScriptExecutionDisabled', { value: false });
        await navigate('/email/verify');
        await evaljs(`document.querySelector('.language-switch').click()`);
        await wait(() => evaljs(`document.documentElement.lang === 'ur'`), 'Urdu OTP');
        await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 1000, deviceScaleFactor: 1, mobile: true });
        if (!(await evaljs(`document.documentElement.scrollWidth <= innerWidth && getComputedStyle(document.querySelector('[data-otp-digits]')).direction === 'ltr'`))) throw new Error('Urdu OTP layout invalid');
        await evaljs(`document.querySelector('.language-switch').click()`);
        await wait(() => evaljs(`document.documentElement.lang === 'en'`), 'English OTP');
        await wait(() => evaljs(`document.readyState === 'complete' && !document.querySelector('[data-otp-digits]').hidden`), 'OTP input enhancement after language change');
        await evaljs(`(() => { const input=document.querySelector('[data-otp-digit]'); const paste=new DataTransfer(); paste.setData('text/plain', ${JSON.stringify(code)}.replace(/[0-9]/g,digit=>String.fromCharCode(0x660+Number(digit)))); input.dispatchEvent(new ClipboardEvent('paste',{clipboardData:paste,bubbles:true,cancelable:true})); })()`);
        if (!(await evaljs(`document.querySelector('[name=code]').value === ${JSON.stringify(code)} && [...document.querySelectorAll('[data-otp-digit]')].every(input => input.value.length===1)`))) throw new Error('OTP paste/Arabic-digit normalization failed');
        await evaljs(`document.querySelector('[data-otp-form]').requestSubmit()`);
        await wait(() => evaljs(`location.pathname === '/member'`), 'OTP verified workspace');
        console.log(`OTP no-JavaScript fallback, Urdu, paste/autofill normalization and successful verification: PASS; screenshots: ${dir}`);
    } else if (process.argv.includes('--recovery-design')) {
        const token = run([], `<?php require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); echo Illuminate\\Support\\Facades\\Password::createToken(App\\Models\\User::where('email','browser@example.test')->firstOrFail());`).trim();
        for (const [name, path] of [['forgot', '/forgot-password'], ['reset', '/reset-password/' + token + '?email=browser%40example.test']]) {
            await navigate(path);
            await evaljs('document.fonts.ready');
            for (const width of [320, 390, 768, 1024, 1440]) {
                await send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: width < 600 });
                if (!(await evaljs(`document.documentElement.scrollWidth <= innerWidth && !!document.querySelector('.login-benefits') && !document.querySelector('.login-brand-divider')`))) throw new Error(`${name} layout failed at ${width}`);
                if ([390, 1440].includes(width)) { const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true }); writeFileSync(resolve(dir, `${name}-${width}.png`), Buffer.from(shot.data, 'base64')); }
            }
            console.log(`${name} 320-1440px: PASS`);
        }
        await evaljs(`document.querySelector('[data-password-toggle]').click()`);
        if (!(await evaljs(`document.querySelector('#password').type === 'text' && document.querySelector('#email').value === 'browser@example.test'`))) throw new Error('Reset controls or email prefill failed');
        await evaljs(`(() => { const form = document.querySelector('.recovery-form'); form.elements.password.value = 'Synthetic-updated-password-123'; form.elements.password_confirmation.value = 'Synthetic-updated-password-123'; form.requestSubmit(); })()`);
        await wait(() => evaljs(`location.pathname === '/login' && document.querySelector('h1').textContent.includes('Password Reset Successfully')`), 'password reset success');
        for (const width of [390, 1440]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: width < 600 });
            if (!(await evaljs('document.documentElement.scrollWidth <= innerWidth'))) throw new Error('Reset success overflow');
            const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true }); writeFileSync(resolve(dir, `reset-success-${width}.png`), Buffer.from(shot.data, 'base64'));
        }
        await evaljs(`document.querySelector('.recovery-primary').click()`);
        await wait(() => evaljs(`!!document.querySelector('.login-form')`), 'return to login');
        await evaljs(`document.querySelector('.language-switch').click()`);
        await wait(() => evaljs(`document.documentElement.lang === 'ur'`), 'Urdu recovery');
        await navigate('/forgot-password');
        if (!(await evaljs(`document.documentElement.dir === 'rtl' && document.documentElement.scrollWidth <= innerWidth`))) throw new Error('Urdu recovery overflow');
        console.log(`Reset, success, login return and Urdu: PASS; screenshots: ${dir}`);
    } else if (process.argv.includes('--login-design')) {
        await navigate('/login');
        await evaljs('document.fonts.ready');
        for (const width of [320, 390, 600, 768, 1023, 1024, 1440, 1920]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: width < 600 });
            const valid = await evaljs(`(() => { const aside = document.querySelector('.registration-aside'), form = document.querySelector('.login-form'); return document.documentElement.scrollWidth <= innerWidth && getComputedStyle(aside).display === (innerWidth <= 1023 ? 'none' : 'block') && form.getBoundingClientRect().width > 0 && aside.querySelectorAll('.registration-benefits li').length === 3; })()`);
            if (!valid) throw new Error(`Login layout failed at ${width}px`);
            if ([390, 1440].includes(width)) { const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true }); writeFileSync(resolve(dir, `login-${width}.png`), Buffer.from(shot.data, 'base64')); }
            console.log(`Login ${width}px: PASS`);
        }
        await evaljs(`document.querySelector('[data-password-toggle]').click()`);
        if (!(await evaljs(`document.querySelector('#password').type === 'text' && !document.querySelector('#password').hasAttribute('minlength')`))) throw new Error('Login password control changed password acceptance');
        await evaljs(`document.querySelector('.language-switch').click()`);
        await wait(() => evaljs(`document.documentElement.lang === 'ur'`), 'Urdu login');
        if (!(await evaljs(`document.documentElement.dir === 'rtl' && document.documentElement.scrollWidth <= innerWidth`))) throw new Error('Urdu login layout failed');
        await evaljs(`document.querySelector('.language-switch').click()`);
        await wait(() => evaljs(`document.documentElement.lang === 'en'`), 'English login');
        await evaljs(`(() => { const form = document.querySelector('.login-form'); form.elements.email.value = 'browser@example.test'; form.elements.password.value = 'synthetic-browser-password'; form.elements.remember.checked = true; form.requestSubmit(); })()`);
        await wait(() => evaljs(`location.pathname === '/member'`), 'login submission');
        console.log(`Login password control, Urdu and authenticated submission: PASS; screenshots: ${dir}`);
    } else if (process.argv.includes('--registration')) {
        await navigate('/register');
        await evaljs('document.fonts.ready');
        await wait(() => evaljs('document.querySelector("[data-registration-phone]").dataset.phoneReady === "true"'), 'registration phone controls');
        if (!(await evaljs('document.querySelectorAll("[name=profile_created_for]").length === 6 && document.querySelectorAll("[name=candidate_role]").length === 2 && document.querySelector("#phone_country").value === "PK"'))) throw new Error('Registration choices or default phone country missing');
        await wait(() => evaljs('document.querySelector(".registration-portrait img").complete'), 'registration portrait');
        for (const width of [320, 360, 390, 600, 768, 900, 1023, 1024, 1280, 1440, 1920]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: width < 600 });
            const layout = await evaljs(`(() => { const aside = document.querySelector('.registration-aside'), image = aside.querySelector('img'), card = aside.querySelector('.registration-welcome-card'), form = document.querySelector('.auth-panel'); const a = aside.getBoundingClientRect(), c = card.getBoundingClientRect(), f = form.getBoundingClientRect(); return { overflow: document.documentElement.scrollWidth > innerWidth, hidden: getComputedStyle(aside).display === 'none', imageLoaded: image.naturalWidth > 0, overlapForm: c.right > f.left && c.left < f.right && a.width > 0, cardInside: c.left >= a.left && c.right <= a.right, formVisible: f.width > 0, benefits: aside.querySelectorAll('.registration-benefits li').length }; })()`);
            if (layout.overflow || !layout.imageLoaded || !layout.formVisible || layout.benefits !== 3 || layout.hidden !== (width <= 1023) || (width > 1023 && (layout.overlapForm || !layout.cardInside))) throw new Error(`Registration layout issue at ${width}: ${JSON.stringify(layout)}`);
            console.log(`Registration ${width}px: PASS`);
            if (width === 390) {
                await evaljs(`document.querySelector('.iti__selected-country').click()`);
                const picker = await evaljs(`(() => { const search = document.querySelector('.iti__search-input'); return search && search.getBoundingClientRect().width > 0 && document.documentElement.scrollWidth <= innerWidth; })()`);
                if (!picker) throw new Error('Mobile phone country picker overflow or missing search');
                await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape' });
                await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape' });
                if (!(await evaljs('document.querySelector(".iti__selected-country").getAttribute("aria-expanded") === "false"'))) throw new Error('Mobile country picker did not close');
                await evaljs('document.activeElement.blur(); window.scrollTo(0, 0)');
                console.log('Mobile phone country picker and keyboard dismissal: PASS');
            }
            if ([390, 768, 1024, 1440].includes(width)) {
                const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
                writeFileSync(resolve(dir, `registration-${width}.png`), Buffer.from(shot.data, 'base64'));
            }
        }
        await send('Emulation.setDeviceMetricsOverride', { width: 1440, height: 1000, deviceScaleFactor: 1, mobile: false });
        await evaljs('document.querySelector(".language-switch").click()');
        await wait(() => evaljs('document.documentElement.lang === "ur"'), 'Urdu registration');
        await evaljs('document.fonts.ready');
        if (!(await evaljs('document.documentElement.scrollWidth <= innerWidth && getComputedStyle(document.querySelector(".registration-aside")).display !== "none"'))) throw new Error('Urdu registration layout issue');
        console.log('Urdu registration: PASS');
        await evaljs('document.querySelector(".language-switch").click()');
        await wait(() => evaljs('document.documentElement.lang === "en"'), 'English registration');
        await wait(() => evaljs('document.querySelector("[data-registration-phone]").dataset.phoneReady === "true"'), 'English phone controls');
        const controls = await evaljs(`(() => { const form = document.querySelector('[data-registration-form]'); form.querySelector('[name=profile_created_for][value=daughter]').click(); form.querySelector('[name=candidate_role][value=bride]').click(); const password = form.querySelector('#password'), toggle = form.querySelector('[data-password-toggle=password]'); toggle.click(); const shown = password.type === 'text' && !!toggle.querySelector('svg'); toggle.click(); const phone = form.querySelector('#contact_phone'); phone.value = '123'; phone.dispatchEvent(new Event('blur')); const invalid = phone.validationMessage !== '' && !form.querySelector('.registration-submit').disabled; phone.value = ''; phone.dispatchEvent(new Event('input', { bubbles: true })); return shown && password.type === 'password' && invalid && phone.validationMessage === '' && form.querySelector('[name=profile_created_for]:checked').value === 'daughter'; })()`);
        if (!controls) throw new Error('Registration password, choice or phone validation controls failed');
        console.log('Relationship, candidate choice, password controls and optional-phone validation: PASS');
        await evaljs(`document.querySelector('.iti__selected-country').click()`);
        await wait(() => evaljs('!!document.querySelector(".iti__search-input")'), 'phone country search');
        await evaljs(`(() => { const search = document.querySelector('.iti__search-input'); search.value = 'United Kingdom'; search.dispatchEvent(new Event('input', { bubbles: true })); })()`);
        await wait(() => evaljs(`!![...document.querySelectorAll('.iti__country')].find(country => country.textContent.includes('United Kingdom') && country.offsetHeight > 0)`), 'country search results');
        await evaljs(`[...document.querySelectorAll('.iti__country')].find(country => country.textContent.includes('United Kingdom') && country.offsetHeight > 0).click()`);
        if (!(await evaljs('document.querySelector("#phone_country").value === "GB"'))) throw new Error('Country selection did not update server input');
        console.log('Phone country search and selection: PASS');
        await evaljs(`(() => { const form = document.querySelector('[data-registration-form]'); form.elements.name.value = 'Synthetic family candidate'; form.elements.email.value = 'family@example.test'; form.elements.birth_date.value = '2000-01-01'; form.elements.contact_phone.value = '07400 123456'; form.elements.contact_phone.dispatchEvent(new Event('input', { bubbles: true })); form.elements.password.value = 'Synthetic-password-123'; form.elements.password_confirmation.value = 'Synthetic-password-123'; form.elements.adult_declaration.checked = true; form.elements.registration_notices.checked = true; form.requestSubmit(); })()`);
        await wait(() => evaljs('location.pathname === "/email/verify"'), 'family registration submission');
        console.log('Family registration through the complete form: PASS');
        for (const state of ['registration-success', 'verify-email']) {
            if (state === 'verify-email') await navigate('/email/verify');
            if (!(await evaljs(`document.querySelector('h1').textContent.includes(${JSON.stringify(state === 'registration-success' ? 'Registration Successful' : 'Verify your email address')})`))) throw new Error(`${state} heading missing`);
            for (const width of [320, 390, 768, 1024, 1440]) {
                await send('Emulation.setDeviceMetricsOverride', { width, height: 1000, deviceScaleFactor: 1, mobile: width < 600 });
                if (!(await evaljs(`document.documentElement.scrollWidth <= innerWidth && !!document.querySelector('.login-benefits')`))) throw new Error(`${state} overflow at ${width}`);
                if ([390, 1440].includes(width)) { const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true }); writeFileSync(resolve(dir, `${state}-${width}.png`), Buffer.from(shot.data, 'base64')); }
            }
            console.log(`${state} 320-1440px: PASS`);
        }
        await evaljs(`document.querySelector('form[action$="/logout"]').requestSubmit()`);
        await wait(() => evaljs('location.pathname === "/"'), 'new account logout');
        await navigate('/login');
        if (!(await evaljs('!!document.querySelector(".registration-aside") && !!document.querySelector(".login-form")'))) throw new Error('Shared login introduction or login form missing');
        if (exceptions.length) throw new Error(`Browser exceptions: ${exceptions.join(', ')}`);
        console.log(`Registration screenshots: ${dir}`);
    } else {
    if (process.argv.includes('--homepage')) {
        await navigate('/');
        await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 900, deviceScaleFactor: 1, mobile: true });
        const dialogWorks = await evaljs(`(async () => { const trigger = document.querySelector('[data-search-dialog-open]'), dialog = document.querySelector('.search-dialog'); trigger.click(); const opened = dialog.open && !!dialog.querySelector('input[name="email"]'); dialog.querySelector('[data-search-dialog-close]').click(); await new Promise(resolve => setTimeout(resolve, 50)); return opened && !dialog.open && document.activeElement === trigger && document.documentElement.scrollWidth <= innerWidth; })()`);
        if (!dialogWorks) throw new Error('Search account dialog failed to open, close or restore focus');
        console.log('Guest search dialog: PASS');
        await send('Emulation.setDeviceMetricsOverride', { width: 800, height: 900, deviceScaleFactor: 1, mobile: false });
        const tablet = await evaljs(`(() => { const el = document.querySelector('.header-quick-actions'); return [...el.querySelectorAll('.header-login,.header-join')].every(a => getComputedStyle(a).display !== 'none') && getComputedStyle(document.querySelector('[data-menu-toggle]')).display !== 'none'; })()`);
        if (!tablet) throw new Error('Guest tablet account actions or menu unavailable');
        await send('Emulation.setDeviceMetricsOverride', { width: 390, height: 900, deviceScaleFactor: 1, mobile: true });
        const mobile = await evaljs(`(() => { const language = document.querySelector('.quick-language'); const login = document.querySelector('.header-login'); return getComputedStyle(language).display !== 'none' && getComputedStyle(login).display === 'none'; })()`);
        if (!mobile) throw new Error('Guest mobile quick language or account visibility incorrect');
        await send('Emulation.setScriptExecutionDisabled', { value: true });
        await navigate('/');
        const fallback = await evaljs(`getComputedStyle(document.querySelector('#site-navigation')).display !== 'none' && document.documentElement.scrollWidth <= innerWidth`);
        if (!fallback) throw new Error('Mobile navigation without JavaScript is inaccessible or overflows');
        await send('Emulation.setScriptExecutionDisabled', { value: false });
        await send('Emulation.clearDeviceMetricsOverride');
    }
    await navigate('/login');
    console.log('Login page: loaded');
    const passwordToggleWorks = await evaljs(`(() => { const field = document.querySelector('#password'), toggle = document.querySelector('[data-password-toggle="password"]'); if (!field || !toggle || toggle.hidden) return false; toggle.click(); const shown = field.type === 'text' && toggle.getAttribute('aria-pressed') === 'true'; toggle.click(); return shown && field.type === 'password' && toggle.getAttribute('aria-pressed') === 'false'; })()`);
    if (!passwordToggleWorks) throw new Error('Password visibility control failed');
    console.log('Password visibility control: PASS');
    await evaljs(`(() => { const f = document.querySelector('form[data-account-form]'); f.elements.email.value = 'browser@example.test'; f.elements.password.value = 'synthetic-browser-password'; f.requestSubmit(); })()`);
    await wait(() => evaljs(`location.pathname === "${process.argv.includes('--regional') ? '/admin' : '/member'}"`), 'synthetic login');
    console.log('Synthetic login: PASS');
    if (process.argv.includes('--homepage')) {
        await evaljs('document.fonts.ready');
        const dashboardFont = await evaljs(`getComputedStyle(document.querySelector('main h1')).fontFamily`);
        if (!dashboardFont.includes('Inter Variable')) throw new Error(`Dashboard heading font incorrect: ${dashboardFont}`);
        await evaljs(`document.querySelector('.language-switch').click()`);
        await wait(() => evaljs(`document.documentElement.lang === 'ur'`), 'Urdu workspace');
        await evaljs('document.fonts.ready');
        const urduFonts = await evaljs(`({heading: getComputedStyle(document.querySelector('main h1')).fontFamily, body: getComputedStyle(document.querySelector('main p:not(.eyebrow)')).fontFamily, button: getComputedStyle(document.querySelector('.language-switch')).fontFamily})`);
        if (!urduFonts.heading.includes('Noto Sans Arabic') || !urduFonts.body.includes('Noto Nastaliq Urdu') || !urduFonts.button.includes('Noto Sans Arabic')) throw new Error(`Urdu typography incorrect: ${JSON.stringify(urduFonts)}`);
        await evaljs(`document.querySelector('.language-switch').click()`);
        await wait(() => evaljs(`document.documentElement.lang === 'en'`), 'English workspace');
        await navigate('/');
        await evaljs('document.fonts.ready');
        const headingFont = await evaljs(`getComputedStyle(document.querySelector('main h1')).fontFamily`);
        if (!headingFont.includes('Playfair Display')) throw new Error(`Public heading font incorrect: ${headingFont}`);
        console.log('Public, dashboard and Urdu typography: PASS');
        await evaljs(`(async () => { for (let y = 0; y < document.body.scrollHeight; y += 600) { window.scrollTo(0, y); await new Promise(r => setTimeout(r, 40)); } window.scrollTo(0, 0); })()`);
        await wait(() => evaljs('[...document.images].every(image => image.complete)'), 'homepage images');
        for (const width of [360, 390, 480, 600, 601, 721, 722, 767, 768, 991, 992, 1024, 1092, 1093, 1199, 1200, 1280, 1440, 1920]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width < 600 });
            const layout = await evaljs(`({overflow: document.documentElement.scrollWidth > innerWidth, broken: [...document.images].some(image => image.complete && image.naturalWidth === 0), h1: document.querySelectorAll('h1').length})`);
            if (layout.overflow || layout.broken || layout.h1 !== 1) throw new Error(`Homepage issue at ${width}px: ${JSON.stringify(layout)}`);
            if (width === 1092 || width === 1093) {
                const header = await evaljs(`(() => ({ toggle: getComputedStyle(document.querySelector('[data-menu-toggle]')).display, nav: getComputedStyle(document.querySelector('#site-navigation')).display }))()`);
                if ((width === 1092 && (header.toggle === 'none' || header.nav !== 'none')) || (width === 1093 && (header.toggle !== 'none' || header.nav === 'none'))) throw new Error(`Header breakpoint issue at ${width}: ${JSON.stringify(header)}`);
            }
            if ([600, 601, 721, 722].includes(width)) {
                const bar = await evaljs(`(() => { const el = document.querySelector('.brand-bar'); return { hidden: getComputedStyle(el).display === 'none', wrap: getComputedStyle(el.querySelector('.brand-bar-inner')).flexWrap }; })()`);
                if (bar.hidden !== (width === 600) || ([601, 721].includes(width) && bar.wrap !== 'wrap')) throw new Error(`Top bar breakpoint issue at ${width}: ${JSON.stringify(bar)}`);
            }
            if (width === 360 || width === 1440) {
                const sizes = await evaljs(`({hero: parseFloat(getComputedStyle(document.querySelector('.new-hero h1')).fontSize), section: parseFloat(getComputedStyle(document.querySelector('#journey-heading')).fontSize), body: parseFloat(getComputedStyle(document.body).fontSize)})`);
                const expected = width === 360 ? {hero: 36, section: 28} : {hero: 64, section: 40};
                if (Math.abs(sizes.hero - expected.hero) > 2 || Math.abs(sizes.section - expected.section) > 2 || sizes.body !== 16) throw new Error(`Typography scale incorrect at ${width}px: ${JSON.stringify(sizes)}`);
            }
            if (width === 1440) {
                const active = await evaljs(`(() => { const link = document.querySelector('.nav-links a[aria-current="page"]'); return { decoration: getComputedStyle(link).textDecorationLine, underline: getComputedStyle(link, '::after').height }; })()`);
                if (active.decoration !== 'none' || active.underline === '0px') throw new Error(`Active navigation underline issue: ${JSON.stringify(active)}`);
                console.log('Active navigation has one underline: PASS');
            }
            if (width === 390) {
                const closed = await evaljs(`(() => { const b=document.querySelector('[data-menu-toggle]'), n=document.querySelector('#site-navigation'); return b.getAttribute('aria-expanded') === 'false' && getComputedStyle(n).display === 'none'; })()`);
                if (!closed) throw new Error('Mobile menu did not begin closed');
                await evaljs(`document.querySelector('[data-menu-toggle]').click()`);
                const opened = await evaljs(`(() => { const b=document.querySelector('[data-menu-toggle]'), n=document.querySelector('#site-navigation'); return b.getAttribute('aria-expanded') === 'true' && getComputedStyle(n).display !== 'none' && document.documentElement.scrollWidth <= innerWidth; })()`);
                if (!opened) throw new Error('Mobile menu did not open correctly');
                const menuShot = await send('Page.captureScreenshot', { format: 'png' });
                writeFileSync(resolve(dir, 'homepage-menu-390.png'), Buffer.from(menuShot.data, 'base64'));
                await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
                const escaped = await evaljs(`document.querySelector('[data-menu-toggle]').getAttribute('aria-expanded') === 'false' && document.activeElement === document.querySelector('[data-menu-toggle]')`);
                if (!escaped) throw new Error('Escape did not close menu and restore focus');
                console.log('Mobile navigation open, close and focus: PASS');
            }
            if ([390, 768, 1440].includes(width)) {
                const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
                writeFileSync(resolve(dir, `homepage-${width}.png`), Buffer.from(shot.data, 'base64'));
            }
            console.log(`Homepage ${width}px layout and images: PASS`);
        }
        console.log(`Homepage screenshots: ${dir}`);
    } else if (process.argv.includes('--regional')) {
        await evaljs('document.fonts.ready');
        if (!(await evaljs(`getComputedStyle(document.querySelector('main h1')).fontFamily`)).includes('Inter Variable')) throw new Error('Admin dashboard heading font incorrect');
        await navigate('/admin/test-regional-prices');
        await evaljs('document.fonts.ready');
        if (!(await evaljs(`getComputedStyle(document.querySelector('main h1')).fontFamily`)).includes('Inter Variable')) throw new Error('Admin page heading font incorrect');
        for (const width of [360, 768, 1440]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width === 360 });
            if (await evaljs('document.documentElement.scrollWidth > innerWidth')) throw new Error(`Regional pricing overflows at ${width}px`);
        }
        await evaljs(`document.querySelector('#amount-example_a').value = 1000; document.querySelector('#amount-example_a').form.requestSubmit()`);
        await wait(() => evaljs(`document.body.textContent.includes('1000 XTS') && !!document.querySelector('#value-example_a')`), 'test regional price');
        await evaljs(`document.querySelector('#value-example_a').value = 20; document.querySelector('#enabled-example_a').value = '1'; document.querySelector('#value-example_a').form.requestSubmit()`);
        await wait(() => evaljs(`document.body.textContent.includes('800 XTS')`), 'test percentage discount');
        await evaljs(`document.querySelector('#kind-example_a').value = 'fixed'; document.querySelector('#value-example_a').value = 300; document.querySelector('#value-example_a').form.requestSubmit()`);
        await wait(() => evaljs(`document.body.textContent.includes('700 XTS')`), 'test fixed discount');
        await evaljs(`document.querySelector('#currency-example_a').value = 'ZZZ'; document.querySelector('#amount-example_a').form.requestSubmit()`);
        await wait(() => evaljs(`document.body.textContent.includes('fixed test discount is not applied')`), 'stale currency warning');
        if (exceptions.length) throw new Error(`Browser exceptions: ${exceptions.join(', ')}`);
        console.log('Regional price, percentage and fixed discount, currency warning and layouts: PASS');
    } else if (process.argv.includes('--discovery')) {
        await navigate('/member/discovery-preview');
        for (const width of [360, 768, 1440]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width === 360 });
            const state = await evaljs(`({ overflow: document.documentElement.scrollWidth > innerWidth, cards: document.querySelectorAll('.discovery-card').length, labels: [...document.querySelectorAll('.discovery-filters input')].every(input => !!document.querySelector('label[for="' + input.id + '"]')) })`);
            if (state.overflow || state.cards !== 4 || !state.labels) throw new Error(`Discovery layout failed at ${width}px: ${JSON.stringify(state)}`);
            console.log(`Discovery ${width}px layout and labels: PASS`);
        }
        await evaljs(`document.querySelector('#discovery-name').value = 'Ayla'; document.querySelector('.discovery-filters').requestSubmit()`);
        await wait(() => evaljs(`location.search.includes('Ayla') && document.querySelectorAll('.discovery-card').length === 1`), 'filter results');
        console.log('Discovery example-name filter: PASS');
        await evaljs(`document.querySelector('.discovery-card form').requestSubmit()`);
        await wait(() => evaljs(`document.querySelector('h1')?.textContent.includes('Example Ayla') && !!document.querySelector('button[type=submit]')`), 'example opened');
        await evaljs(`document.querySelector('form[action$="/like"]').requestSubmit()`);
        await wait(() => evaljs(`document.querySelector('[role=status]')?.textContent.includes('You liked this example.')`), 'example liked');
        console.log('Explicit example view and like flow: PASS');
        await evaljs(`document.querySelector('form[action$="/request"]').requestSubmit()`);
        await wait(() => evaljs(`!!document.querySelector('button[value=accepted]')`), 'test request pending');
        await evaljs(`document.querySelector('button[value=accepted]').click()`);
        await wait(() => evaljs(`document.body.textContent.includes('Simulated match created')`), 'simulated acceptance');
        console.log('Test request and simulated acceptance flow: PASS');
        if (process.argv.includes('--payments')) {
            const examplePath = await evaljs('location.pathname');
            await evaljs(`document.querySelector('a[href*="/test-consent/"]').click()`);
            await wait(() => evaljs(`location.pathname.startsWith('/member/test-consent/')`), 'test consent page');
            await evaljs(`document.querySelector('form input[name=kind][value=contact]').form.requestSubmit()`);
            await wait(() => evaljs(`document.body.textContent.includes('Allowed in this test')`), 'test contact consent');
            await evaljs(`document.querySelector('form input[name=kind][value=contact]').form.requestSubmit()`);
            await wait(() => evaljs(`!document.body.textContent.includes('Allowed in this test')`), 'test contact revocation');
            console.log('Test consent grant and withdrawal: PASS');
            await navigate(examplePath);
            await evaljs(`document.querySelector('a[href*="/test-bank/"]').click()`);
            await wait(() => evaljs(`!!document.querySelector('form[action*="/test-bank/"]')`), 'test bank page');
            await evaljs(`document.querySelector('form[action*="/test-bank/"]').requestSubmit()`);
            await wait(() => evaljs(`document.body.textContent.includes('Test reference:')`), 'test bank reference');
            for (const width of [360, 768, 1440]) {
                await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width === 360 });
                if (await evaljs('document.documentElement.scrollWidth > innerWidth')) throw new Error(`Test bank page overflows at ${width}px`);
            }
            await evaljs(`document.querySelector('form input[name=person][value=viewer]').form.requestSubmit()`);
            await wait(() => evaljs(`document.querySelector('form input[name=person][value=viewer]').form.querySelector('input[name=value]').value === '0' && document.body.textContent.includes('Simulated messaging is locked')`), 'one simulated payment');
            await evaljs(`document.querySelector('form input[name=person][value=example]').form.requestSubmit()`);
            await wait(() => evaljs(`document.body.textContent.includes('Both simulated payments are present')`), 'both simulated payments');
            await evaljs(`document.querySelector('form input[name=person][value=viewer]').form.requestSubmit()`);
            await wait(() => evaljs(`document.body.textContent.includes('Simulated messaging is locked')`), 'simulation reset');
            console.log('Test bank reference, simulated payments and mobile layouts: PASS');
            await navigate(examplePath);
        }
        if (!process.argv.includes('--payments') || process.argv.includes('--combined')) {
        if (process.argv.includes('--conversation')) {
            const examplePath = await evaljs('location.pathname');
            run([], `<?php require 'vendor/autoload.php'; $app=require 'bootstrap/app.php'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); $id=\\Illuminate\\Support\\Facades\\DB::table('synthetic_matches')->value('id'); \\Illuminate\\Support\\Facades\\DB::table('synthetic_chat_payment_fixtures')->insert(['match_id'=>$id,'test_viewer_confirmed'=>true,'test_example_confirmed'=>true]);`);
            await navigate(examplePath);
            await evaljs(`document.querySelector('a[href*="/test-conversations/"]').click()`);
            await wait(() => evaljs(`!!document.querySelector('[data-synthetic-chat]')`), 'test conversation');
            await evaljs(`document.querySelector('#test-message').value = '<img src=x onerror=alert(1)> synthetic'; document.querySelector('form[action$="/messages"]').requestSubmit()`);
            await wait(() => evaljs(`document.querySelector('[data-chat-messages]')?.textContent.includes('<img')`), 'test message');
            await new Promise(resolve => setTimeout(resolve, 11000));
            if (await evaljs(`!!document.querySelector('[data-chat-messages] img')`)) throw new Error('Synthetic chat rendered unsafe markup');
            console.log('Test conversation, polling and escaped message: PASS');
            await navigate(examplePath);
        }
        await evaljs(`document.querySelector('form[action$="/report"]').requestSubmit()`);
        try { await wait(() => evaljs(`document.body.textContent.includes('Test report saved locally.')`), 'test report'); }
        catch (error) { throw new Error(`${error.message}; page: ${await evaljs('document.title + " | " + document.body.innerText.slice(0, 300)')}`); }
        await evaljs(`document.querySelector('form[action$="/block"]').requestSubmit()`);
        await wait(() => evaljs(`location.pathname === '/member/discovery-blocked' && document.body.textContent.includes('Example Ayla')`), 'block example');
        await evaljs(`document.querySelector('form[action$="/unblock"]').requestSubmit()`);
        await wait(() => evaljs(`document.body.textContent.includes('You have not blocked any examples.')`), 'unblock example');
        await navigate('/member/discovery-notifications');
        if (!(await evaljs(`document.body.textContent.includes('A fictional acceptance was simulated.')`))) throw new Error('Test notification missing');
        console.log('Test report, block, unblock and notification flow: PASS');
        await evaljs(`document.querySelector('form[action$="/read"]').requestSubmit()`);
        await wait(() => evaljs(`document.querySelectorAll('form[action$="/read"]').length === 1`), 'mark test notification read');
        console.log('Mark test notification read: PASS');
        await navigate('/member');
        for (const width of [360, 768, 1440]) {
            await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width === 360 });
            const info = await evaljs(`({ overflow: document.documentElement.scrollWidth > innerWidth, counts: [...document.querySelectorAll('.synthetic-dashboard-card strong')].map(e => e.textContent.trim()), unread: document.querySelector('.synthetic-dashboard-card:last-child').textContent.includes('1 unread') })`);
            if (info.overflow || !info.unread || JSON.stringify(info.counts) !== JSON.stringify(['1', '0', '1', '2'])) throw new Error(`Dashboard failed at ${width}px: ${JSON.stringify(info)}`);
            console.log(`Test dashboard ${width}px and activity counts: PASS`);
        }
        }
    } else {
    await navigate('/member/identity-verification');
    await wait(() => evaljs('!!document.querySelector("[data-identity-capture]")'), 'normal identity page');
    for (const width of [360, 1440]) {
        await send('Emulation.setDeviceMetricsOverride', { width, height: 900, deviceScaleFactor: 1, mobile: width === 360 });
        if (await evaljs('document.documentElement.scrollWidth > innerWidth')) throw new Error(`Horizontal overflow at ${width}px`);
        console.log(`Normal identity layout ${width}px: PASS`);
    }
    if (!await evaljs('!!document.querySelector("[data-capture-start]")')) throw new Error('Normal identity camera control unavailable');
    console.log('Normal identity camera control: PASS; camera capture and retakes require separate acceptance.');
    }
    }
} finally {
    socket?.close();
    fixtureServer?.close();
    for (const child of [browser, server]) {
        if (child.pid && child.exitCode === null) spawnSync('taskkill', ['/pid', String(child.pid), '/t', '/f'], { stdio: 'ignore', windowsHide: true });
    }
}

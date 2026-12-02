// Run with Playwright available, or set CAREPULSE_PLAYWRIGHT_MODULE to its module URL.
// PLAYWRIGHT_CHROMIUM_EXECUTABLE optionally selects an existing Chromium installation.
const { chromium } = await import(process.env.CAREPULSE_PLAYWRIGHT_MODULE || 'playwright');
import { createServer } from 'node:http';
import { readFile, writeFile, mkdtemp } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { tmpdir } from 'node:os';
import path from 'node:path';
import assert from 'node:assert/strict';

const root = fileURLToPath(new URL('../../', import.meta.url));
const artifacts = await mkdtemp(path.join(tmpdir(), 'carepulse-time-wheel-'));
const manifest = JSON.parse(await readFile(path.join(root, 'public/build/manifest.json'), 'utf8'));
const markup = (id, value, step = 5, type = 'time', extra = '') => `<div class="cp-time-picker" id="${id}-picker" data-time-picker data-time-label="${id === 'health' ? 'Measurement time' : id === 'schedule' ? 'Publish time' : 'Notification time'}" data-minute-step="${step}"><input id="${id}" name="${id}" type="${type}" value="${value}" step="60" ${extra}></div>`;
const html = `<!doctype html><html data-theme="light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/public/build/${manifest['resources/css/app.css'].file}"></head><body style="padding:1rem"><main style="max-width:48rem;margin:auto"><h1>Time picker check</h1><form id="form"><div class="health-update-form-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,18rem),1fr));gap:1rem"><div><label for="health">Time measured</label>${markup('health','10:32',1,'time','required')}<input type="date" id="health-date" value="2026-12-02"></div><div><label for="schedule">Publication date and time</label>${markup('schedule','2026-12-03T10:32',5,'datetime-local','min="2026-12-02T09:00" max="2026-12-31T23:59"')}</div><div><label for="reminder">Daily reminder time</label>${markup('reminder','10:32')}</div><div><label for="seconds">Precise time</label>${markup('seconds','10:32:43',5,'time','step="1"')}</div></div><button type="submit" id="submit">Save form</button><button type="reset" id="reset">Reset</button></form><button id="outside">Outside</button><dialog id="parent"><form method="dialog"><p>Parent modal</p>${markup('modal','12:32',5)}<button id="parent-close">Close parent</button></form></dialog><button id="open-parent">Open parent modal</button><div style="height:1100px"></div></main><script type="module">import { initializeTimePickers } from '/resources/js/time-wheel.js'; window.initializeTimePickers=initializeTimePickers; window.changes=[]; window.submissions=[]; document.addEventListener('input',e=>{if(e.target.matches('.cp-time-picker__native')) changes.push(e.target.id)}); document.querySelector('#form').addEventListener('submit',e=>{e.preventDefault();submissions.push(Object.fromEntries(new FormData(e.target)))}); document.querySelector('#open-parent').onclick=()=>document.querySelector('#parent').showModal();</script></body></html>`;
const server = createServer(async (req, res) => {
    try {
        if (req.url === '/') { res.setHeader('Content-Type', 'text/html'); res.end(html); return; }
        if (!req.url.startsWith('/resources/js/') && !req.url.startsWith('/public/build/')) { res.writeHead(404).end(); return; }
        const file = path.resolve(root, '.' + decodeURIComponent(req.url));
        if (!file.startsWith(path.resolve(root))) { res.writeHead(403).end(); return; }
        res.setHeader('Content-Type', file.endsWith('.js') ? 'text/javascript' : file.endsWith('.css') ? 'text/css' : 'text/plain');
        res.end(await readFile(file));
    } catch { res.writeHead(404).end(); }
});
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
server.unref();
const url = `http://127.0.0.1:${server.address().port}`;
const browser = await chromium.launch({ headless: true, ...(process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE ? { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE } : {}) });
const page = await browser.newPage({ viewport: { width: 1000, height: 900 } });
const errors = [];
page.on('pageerror', error => errors.push(error.message));
const checks = [];
const wrapper = id => page.locator(`#${id}-picker`);
const open = async id => { await wrapper(id).locator('.cp-time-picker__trigger').click(); };
const wheel = (id, index) => wrapper(id).locator('.cp-time-picker__wheel').nth(index);
const value = id => page.locator(`#${id}`).inputValue();
const key = async (id, index, key) => { await wheel(id,index).focus(); await wheel(id,index).press(key); };
const apply = async id => wrapper(id).locator('.cp-time-picker__apply').click();
const cancel = async id => wrapper(id).locator('.cp-time-picker__cancel').click();
const check = async (name, fn) => { await fn(); checks.push(name); console.log('PASS', name); };
try {
    await page.goto(url);
    await page.waitForSelector('.cp-time-picker__trigger');
    await check('initialization and idle preserve every field without input events', async () => {
        assert.equal(await value('health'), '10:32'); assert.equal(await value('schedule'), '2026-12-03T10:32');
        assert.equal(await value('reminder'), '10:32'); assert.equal(await value('seconds'), '10:32:43');
        await page.waitForTimeout(650);
        assert.deepEqual(await page.evaluate(() => window.changes), []);
    });
    await check('off-step values remain selected on open and unchanged Apply', async () => {
        await open('reminder'); assert.equal(await wrapper('reminder').locator('.cp-time-picker__preview').innerText(), '10:32 AM');
        assert.equal(await wheel('reminder',1).getAttribute('aria-valuetext'), '32');
        await apply('reminder'); assert.equal(await value('reminder'), '10:32');
        assert.deepEqual(await page.evaluate(() => window.changes), []);
    });
    await check('health uses one-minute precision and Apply settles animation synchronously', async () => {
        await open('health'); await key('health',1,'ArrowDown'); await apply('health');
        assert.equal(await value('health'),'10:33'); assert.equal(await page.locator('#health-date').inputValue(),'2026-12-02');
    });
    await check('Cancel and Escape discard drafts and restore focus', async () => {
        await open('health'); await key('health',0,'ArrowDown'); await cancel('health'); assert.equal(await value('health'),'10:33');
        assert.equal(await wrapper('health').locator('.cp-time-picker__trigger').evaluate(n=>n===document.activeElement),true);
        await open('health'); await key('health',1,'ArrowDown'); await wheel('health',1).press('Escape'); assert.equal(await value('health'),'10:33');
    });
    await check('outside dismissal discards drafts', async () => {
        await open('reminder'); await key('reminder',1,'ArrowDown'); await page.locator('#outside').click();
        assert.equal(await value('reminder'),'10:32'); assert.equal(await wrapper('reminder').locator('.cp-time-picker__panel').isVisible(),false);
    });
    await check('5-minute replacement and publication date survive snap', async () => {
        await open('schedule'); await key('schedule',1,'ArrowDown'); await apply('schedule');
        assert.equal(await value('schedule'),'2026-12-03T10:35');
        await wrapper('schedule').locator('.cp-time-picker__date').fill('2026-12-04');
        assert.equal(await value('schedule'),'2026-12-04T10:35');
    });
    await check('editing publication date during a wheel draft keeps the date edit and discards the time draft', async () => {
        await open('schedule'); await key('schedule',1,'ArrowDown');
        await wrapper('schedule').locator('.cp-time-picker__date').fill('2026-12-05');
        assert.equal(await value('schedule'),'2026-12-05T10:35');
        await open('schedule'); await wrapper('schedule').locator('.cp-time-picker__clear').click();
        assert.equal(await value('schedule'),'');
        assert.equal(await wrapper('schedule').locator('.cp-time-picker__date').inputValue(),'2026-12-05');
    });
    await check('midnight and noon commit correctly', async () => {
        await open('reminder'); await key('reminder',0,'End'); await key('reminder',2,'Home'); await apply('reminder'); assert.equal(await value('reminder'),'00:32');
        await open('reminder'); await key('reminder',2,'End'); await apply('reminder'); assert.equal(await value('reminder'),'12:32');
    });
    await check('seconds survive unchanged opening and intentional minute replacement', async () => {
        await open('seconds'); await apply('seconds'); assert.equal(await value('seconds'),'10:32:43');
        await open('seconds'); await key('seconds',1,'ArrowDown'); await apply('seconds'); assert.equal(await value('seconds'),'10:35:43');
    });
    await check('clicking visible option rotates it into selection', async () => {
        await open('health'); await wrapper('health').locator('.cp-time-picker__wheel').nth(1).locator('.cp-time-picker__option').filter({ hasText: /^34$/ }).click();
        await apply('health'); assert.equal(await value('health'),'10:34');
    });
    await check('mouse dragging follows pointer, decelerates, and remains still after settling', async () => {
        await open('health'); const box = await wheel('health',1).boundingBox(); const x=box.x+box.width/2, y=box.y+box.height/2;
        await page.mouse.move(x,y); await page.mouse.down(); await page.mouse.move(x,y-70,{steps:6});
        const during=await wrapper('health').locator('.cp-time-picker__preview').innerText(); assert.notEqual(during,'10:34 AM');
        await page.mouse.up(); await page.waitForTimeout(500); const after=await wrapper('health').locator('.cp-time-picker__preview').innerText();
        await page.waitForTimeout(600); assert.equal(await wrapper('health').locator('.cp-time-picker__preview').innerText(),after);
        await apply('health'); assert.notEqual(await value('health'),'10:34');
    });
    await check('unfocused hover permits page scroll; focused wheel changes selection', async () => {
        await open('reminder'); const box=await wheel('reminder',1).boundingBox();
        await wrapper('reminder').locator('.cp-time-picker__cancel').focus(); await page.mouse.move(box.x+box.width/2,box.y+box.height/2);
        await page.mouse.wheel(0,160); await page.waitForTimeout(180); assert.ok(await page.evaluate(()=>scrollY)>0);
        await wheel('reminder',1).focus(); const box2=await wheel('reminder',1).boundingBox(); await page.mouse.move(box2.x+box2.width/2,box2.y+box2.height/2);
        await page.mouse.wheel(0,44); await apply('reminder'); assert.equal(await value('reminder'),'12:35');
    });
    await check('form submission discards active draft and uses last committed value', async () => {
        const before=await value('health'); await open('health'); await key('health',1,'ArrowDown');
        await page.evaluate(()=>document.querySelector('#form').requestSubmit(document.querySelector('#submit')));
        assert.equal(await page.evaluate(()=>submissions.at(-1).health),before);
        assert.equal(await wrapper('health').locator('.cp-time-picker__trigger').innerText(), await page.evaluate(v=>{const [h,m]=v.split(':').map(Number); return `${h%12||12}:${String(m).padStart(2,'0')} ${h<12?'AM':'PM'}`},before));
    });
    await check('form reset restores source and displayed selection', async () => {
        await page.locator('#reset').click(); assert.equal(await value('health'),'10:32'); assert.equal(await value('schedule'),'2026-12-03T10:32');
        await page.waitForFunction(()=>document.querySelector('#health-picker .cp-time-picker__trigger').textContent==='10:32 AM');
        assert.equal(await wrapper('health').locator('.cp-time-picker__trigger').innerText(),'10:32 AM');
    });
    await check('disabled and read-only controls track source and containing fieldsets', async () => {
        await page.locator('#health').evaluate(n=>n.readOnly=true); await page.waitForTimeout(30); assert.equal(await wrapper('health').locator('button').first().isDisabled(),true);
        await page.locator('#health').evaluate(n=>n.readOnly=false); await page.waitForTimeout(30);
        await page.evaluate(()=>{const fs=document.createElement('fieldset'); const n=document.querySelector('#health-picker');n.before(fs);fs.append(n);fs.disabled=true;});
        await page.waitForTimeout(30); assert.equal(await wrapper('health').locator('button').first().isDisabled(),true);
        await page.evaluate(()=>document.querySelector('fieldset').disabled=false);
    });
    await check('dynamic insertion, duplicate initialization, removal, and reinsertion work', async () => {
        await page.evaluate(html=>document.querySelector('#form').insertAdjacentHTML('beforeend',html),markup('dynamic','08:32'));
        await page.waitForSelector('#dynamic-picker .cp-time-picker__trigger');
        await page.evaluate(()=>{initializeTimePickers();initializeTimePickers();}); assert.equal(await wrapper('dynamic').locator('.cp-time-picker__trigger').count(),1);
        await page.evaluate(()=>{window.saved=document.querySelector('#dynamic-picker');saved.remove();}); await page.waitForTimeout(30);
        await page.evaluate(()=>document.querySelector('#form').append(saved)); await page.waitForSelector('#dynamic-picker .cp-time-picker__trigger');
        await open('dynamic'); await key('dynamic',1,'ArrowDown'); await apply('dynamic'); assert.equal(await value('dynamic'),'08:35');
    });
    await check('required validation focuses a usable picker', async () => {
        await page.locator('#health').evaluate(n=>{n.value='';n.dispatchEvent(new Event('change',{bubbles:true}))});
        await page.evaluate(()=>document.querySelector('#form').requestSubmit()); assert.equal(await wrapper('health').locator('.cp-time-picker__panel').isVisible(),true);
        await apply('health'); assert.equal(await value('health'),'00:00');
    });
    await check('nested modal Escape closes picker without closing parent', async () => {
        await page.locator('#open-parent').click(); await open('modal'); await wheel('modal',1).press('Escape');
        assert.equal(await page.locator('#parent').evaluate(n=>n.open),true); assert.equal(await value('modal'),'12:32');
        await page.locator('#parent-close').click();
    });
    await check('reduced motion removes 3D and momentum', async () => {
        await page.emulateMedia({reducedMotion:'reduce'}); await open('health'); await key('health',1,'ArrowDown');
        assert.equal(await wheel('health',1).getAttribute('aria-valuetext'),'01');
        assert.ok(!(await wheel('health',1).locator('.cp-time-picker__option').nth(5).getAttribute('style')).includes('rotateX'));
        await apply('health'); assert.equal(await value('health'),'00:01');
    });
    await check('320/390/768px layouts fit and dark theme retains light card', async () => {
        await page.emulateMedia({reducedMotion:'no-preference'});
        for(const width of [320,390,768]) { await page.setViewportSize({width,height:900}); await open('health');
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
            if(width===390) await page.screenshot({path:path.join(artifacts,'mobile.png'),fullPage:false});
            await cancel('health'); }
        await page.evaluate(()=>document.documentElement.dataset.theme='dark'); await open('health');
        assert.equal(await wrapper('health').locator('.cp-time-picker__panel').evaluate(n=>getComputedStyle(n).backgroundColor),'rgb(255, 255, 255)'); await cancel('health');
    });
    await check('mobile touch drag works', async () => {
        const context=await browser.newContext({viewport:{width:390,height:844},isMobile:true,hasTouch:true}); const mobile=await context.newPage(); await mobile.goto(url);
        await mobile.locator('#health-picker .cp-time-picker__trigger').tap();
        const box=await mobile.locator('#health-picker .cp-time-picker__wheel').nth(1).boundingBox();const x=box.x+box.width/2,y=box.y+box.height/2;
        const cdp=await context.newCDPSession(mobile); await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x,y}]});
        for(let i=1;i<=6;i++) { await mobile.waitForTimeout(20); await cdp.send('Input.dispatchTouchEvent',{type:'touchMove',touchPoints:[{x,y:y-i*10}]}); }
        await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});
        await mobile.waitForTimeout(150);
        const applyBox=await mobile.locator('#health-picker .cp-time-picker__apply').boundingBox();
        await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x:applyBox.x+applyBox.width/2,y:applyBox.y+applyBox.height/2}]});
        await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});
        await mobile.waitForTimeout(400);
        assert.notEqual(await mobile.locator('#health').inputValue(),'10:32'); await context.close();
    });
    await check('native inputs work when JavaScript is unavailable', async () => {
        const context=await browser.newContext({javaScriptEnabled:false}); const native=await context.newPage(); await native.goto(url);
        assert.equal(await native.locator('#health').isVisible(),true); assert.equal(await native.locator('#schedule').getAttribute('type'),'datetime-local');
        assert.equal(await native.locator('.cp-time-picker__trigger').count(),0); await context.close();
    });
    await check('failed enhancement retains native input fallback', async () => {
        const fallback=await browser.newPage(); await fallback.addInitScript(()=>{window.PointerEvent=undefined}); await fallback.goto(url);
        assert.equal(await fallback.locator('#health').isVisible(),true); assert.equal(await fallback.locator('.cp-time-picker__trigger').count(),0); await fallback.close();
    });
    await check('replacing a source inside an existing wrapper initializes once', async () => {
        await page.locator('#dynamic').evaluate(n=>{const replacement=n.cloneNode();replacement.value='07:32';n.replaceWith(replacement)});
        await page.waitForFunction(()=>document.querySelector('#dynamic').classList.contains('cp-time-picker__native'));
        assert.equal(await wrapper('dynamic').locator('.cp-time-picker__trigger').count(),1);
        await open('dynamic'); await key('dynamic',1,'ArrowDown'); await apply('dynamic'); assert.equal(await value('dynamic'),'07:35');
    });
    assert.deepEqual(errors,[]); console.log(`Completed ${checks.length} browser checks with no console errors. Artifacts: ${artifacts}`);
} finally { await browser.close(); server.close(); await writeFile(path.join(artifacts,'results.json'), JSON.stringify({checks,errors},null,2)); }

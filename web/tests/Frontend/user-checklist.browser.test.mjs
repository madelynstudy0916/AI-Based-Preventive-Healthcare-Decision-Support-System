// Build assets, then render UserChecklistTest and ArticleReadingActivityTest with CHECKLIST_BROWSER_FIXTURES.
import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

test('checklist interaction, responsive layout and active article sections', async () => {
    const directory = process.env.CHECKLIST_BROWSER_FIXTURES;
    assert.ok(directory, 'Set CHECKLIST_BROWSER_FIXTURES to isolated PHPUnit fixtures.');
    const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright');
    const publicDir = fileURLToPath(new URL('../../public/', import.meta.url));
    let state = JSON.parse(await readFile(path.join(directory, 'status.json'), 'utf8'));
    let statusError = false;
    let statusRequests = 0;
    const events = [];
    let readingComplete = false;
    let origin;
    const server = createServer(async (request, response) => {
        try {
            const url = new URL(request.url, origin);
            if (url.pathname === '/my/checklist') {
                statusRequests++;
                response.writeHead(statusError ? 503 : 200, { 'Content-Type': 'application/json' });
                response.end(JSON.stringify(statusError ? { message: 'Unavailable' } : state));
            } else if (url.pathname.endsWith('/reading-activity')) {
                let body = '';
                for await (const chunk of request) body += chunk;
                events.push(JSON.parse(body));
                response.writeHead(200, { 'Content-Type': 'application/json' });
                response.end(JSON.stringify({ completed: readingComplete, token: '0a4b197d-b6b0-4091-993c-edcaf97ac301' }));
            } else if (/^\/(checklist|article)\.html$/.test(url.pathname)) {
                response.setHeader('Content-Type', 'text/html; charset=utf-8');
                const html = await readFile(path.join(directory, url.pathname.slice(1)), 'utf8');
                response.end(html.replace(/https?:\/\/(?:localhost|127\.0\.0\.1)(?::\d+)?/g, origin));
            } else {
                const target = path.resolve(publicDir, '.' + url.pathname);
                if (!target.startsWith(path.resolve(publicDir) + path.sep)) throw new Error('Outside fixture root');
                response.setHeader('Content-Type', target.endsWith('.js') ? 'application/javascript' : target.endsWith('.css') ? 'text/css' : 'application/octet-stream');
                response.end(await readFile(target));
            }
        } catch { response.writeHead(404).end(); }
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    origin = `http://127.0.0.1:${server.address().port}`;
    const browser = await chromium.launch({ channel: process.env.ARTICLE_BROWSER_CHANNEL || 'chrome', headless: true });
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
    await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const waitUntil = async predicate => {
        for (let i = 0; i < 200; i++) {
            if (await predicate()) return;
            await new Promise(resolve => setTimeout(resolve, 15));
        }
        assert.fail('Timed out waiting for browser activity');
    };
    const panel = page.locator('.cp-checklist-panel');
    const toggle = page.locator('[data-checklist-toggle]');
    const refresh = async () => {
        const before = statusRequests;
        await page.evaluate(() => document.dispatchEvent(new CustomEvent('carepulse:records-updated')));
        await waitUntil(() => statusRequests > before);
        await page.waitForFunction(() => !document.querySelector('.cp-checklist-panel').hasAttribute('aria-busy'));
    };
    const open = async () => {
        await toggle.click();
        await page.waitForFunction(() => !document.querySelector('.cp-checklist-panel').hasAttribute('aria-busy'));
    };
    try {
        await page.goto(`${origin}/checklist.html`);
        await toggle.hover();
        await toggle.focus();
        assert.equal(await panel.isVisible(), false, 'Hover and focus keep the panel closed');
        assert.equal(await toggle.evaluate(el => getComputedStyle(el).outlineStyle), 'solid');
        assert.equal(await page.locator('[data-user-checklist] input, [data-user-checklist] [role="checkbox"]').count(), 0);
        await page.keyboard.press('Enter');
        await page.waitForFunction(() => !document.querySelector('.cp-checklist-panel').hasAttribute('aria-busy'));
        assert.equal(await panel.isVisible(), true);
        assert.equal(await page.locator('[data-checklist-close]').evaluate(el => el === document.activeElement), true);
        const titles = await page.locator('[data-checklist-item] strong').allTextContents();
        assert.equal(titles.length, 6);
        await page.locator('[data-checklist-item="glucose"] .cp-checklist-indicator').click();
        assert.equal(await page.locator('[data-checklist-item="glucose"]').getAttribute('data-completed'), 'false');
        state.groups[0].items[0].completed = true;
        state.groups[0].items[0].status = 'Completed 25 Nov 2026, 12:00 PM MYT';
        state.groups[0].summary = 'Today: 1 of 4 completed.';
        await refresh();
        assert.equal(await page.locator('[data-checklist-item="glucose"] strong').textContent(), titles[0]);
        assert.equal(await page.locator('[data-checklist-item="glucose"] a').count(), 0);
        assert.match(await page.locator('[data-checklist-item="glucose"]').getAttribute('class'), /cp-checklist-new-completion/);
        await page.keyboard.press('Escape');
        assert.equal(await panel.isVisible(), false);
        assert.equal(await toggle.evaluate(el => el === document.activeElement), true);
        await open();
        assert.equal(await page.locator('.cp-checklist-new-completion').count(), 0, 'Opening never replays the completion animation');
        statusError = true;
        await refresh();
        assert.match(await page.locator('[data-checklist-message]').textContent(), /last known checklist/);
        assert.match(await panel.innerText(), /Today: 1 of 4 completed/);
        statusError = false;
        await page.locator('[data-checklist-close]').click();
        await refresh();
        assert.equal(await panel.isVisible(), false, 'Successful refresh never opens the checklist');
        await open();
        await page.locator('h1').click();
        assert.equal(await panel.isVisible(), false, 'Outside click closes');
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await page.evaluate(() => window.scrollTo({ top: document.body.scrollHeight, behavior: 'instant' }));
        await page.getByRole('button', { name: 'Back to top', exact: true }).click();
        assert.equal(await page.evaluate(() => scrollY), 0);
        assert.equal(await panel.isVisible(), false);
        state.period_key = '2026-11-26|2026-11-23';
        state.groups[0].items[0].completed = false;
        state.groups[0].items[0].status = 'No qualifying measurement for today.';
        state.groups[0].dates = 'Thursday, 26 Nov 2026 (MYT)';
        state.groups[0].summary = 'Today: 0 of 4 completed.';
        await page.evaluate(() => document.dispatchEvent(new Event('visibilitychange')));
        await page.waitForFunction(() => !document.querySelector('.cp-checklist-panel').hasAttribute('aria-busy'));
        await open();
        assert.equal(await page.locator('[data-checklist-item="glucose"]').getAttribute('data-completed'), 'false');
        assert.equal(await page.locator('.cp-checklist-indicator').first().evaluate(el => getComputedStyle(el).animationName), 'none');
        for (const width of [1440, 390, 320]) {
            await page.setViewportSize({ width, height: 800 });
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, `No overflow at ${width}px`);
            const bounds = await panel.boundingBox();
            assert.ok(bounds.x >= 0 && bounds.x + bounds.width <= width && bounds.y >= 64 && bounds.y + bounds.height <= 800);
            assert.equal(await panel.evaluate(el => el.scrollHeight > el.clientHeight), true, 'Panel scrolls internally');
            const circle = await toggle.boundingBox();
            assert.equal(circle.width, 50);
            assert.equal(circle.height, 50);
            if (width !== 320) await page.screenshot({ path: path.join(directory, `checklist-${width}.png`) });
        }
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, 'Text enlargement keeps the panel within the screen');
        await page.evaluate(() => document.documentElement.style.fontSize = '');
        await page.emulateMedia({ media: 'print' });
        assert.equal(await page.locator('[data-user-checklist]').isVisible(), false);
        await page.emulateMedia({ media: 'screen' });
        await page.locator('[data-checklist-close]').click();
        await page.evaluate(() => {
            const form = document.createElement('form');
            form.id = 'collision-fixture';
            form.innerHTML = '<button style="position:fixed;bottom:20px;right:20px;width:140px;height:44px">Save reading</button><input aria-label="Value" style="position:fixed;bottom:80px;right:20px;width:140px;height:44px">';
            document.querySelector('main').append(form);
            form.querySelector('input').focus();
        });
        await page.waitForFunction(() => {
            const controls = document.querySelector('.cp-checklist-controls').getBoundingClientRect();
            return [...document.querySelectorAll('#collision-fixture button, #collision-fixture input')].every(el => {
                const field = el.getBoundingClientRect();
                return controls.bottom <= field.top || controls.top >= field.bottom;
            });
        });
        await page.evaluate(() => document.querySelector('#collision-fixture').remove());

        await page.setViewportSize({ width: 1440, height: 1000 });
        await page.clock.install();
        await page.goto(`${origin}/article.html`);
        await page.waitForSelector('[role="tablist"]');
        await page.locator('[data-article-reader]').scrollIntoViewIfNeeded();
        await waitUntil(() => events.some(event => event.event === 'visit' && event.section === 'body'));
        assert.equal(events.some(event => event.section === 'references'), false, 'Hidden panels do not count as visits');
        for (let i = 0; i < 7; i++) {
            await page.clock.runFor(5000);
            await waitUntil(() => events.filter(event => event.event === 'pulse').length >= i + 1);
        }
        assert.equal(events.some(event => event.event === 'final'), false, 'Time alone cannot reach the final section');
        await page.evaluate(() => {
            Object.defineProperty(document, 'hidden', { configurable: true, get: () => true });
            document.dispatchEvent(new Event('visibilitychange'));
        });
        await waitUntil(() => events.at(-1)?.event === 'pause');
        const pulsesBefore = events.filter(event => event.event === 'pulse').length;
        await page.clock.runFor(60000);
        assert.equal(events.filter(event => event.event === 'pulse').length, pulsesBefore, 'Hidden-page time is paused');
        await page.evaluate(() => {
            Object.defineProperty(document, 'hidden', { configurable: true, get: () => false });
            document.dispatchEvent(new Event('visibilitychange'));
        });
        await waitUntil(() => events.at(-1)?.event === 'resume');
        for (const key of ['takeaways', 'example', 'videos', 'references']) {
            await page.locator(`#article-tab-${key}`).click();
            await page.clock.runFor(100);
            await waitUntil(() => events.some(event => event.event === 'visit' && event.section === key));
        }
        await page.locator('#article-panel-references [data-reading-end]').scrollIntoViewIfNeeded();
        await page.clock.runFor(100);
        await waitUntil(() => events.some(event => event.event === 'final' && event.section === 'references'));
        readingComplete = true;
        const requestsBefore = statusRequests;
        await page.clock.runFor(5000);
        await waitUntil(() => statusRequests > requestsBefore);
        assert.equal(await panel.isVisible(), false);
        const startsBefore = events.filter(event => event.event === 'start').length;
        readingComplete = false; // Simulate the server starting a new week on return.
        await page.evaluate(() => window.dispatchEvent(new Event('focus')));
        await waitUntil(() => events.filter(event => event.event === 'start').length > startsBefore);
        assert.equal(await panel.isVisible(), false, 'New reading activity also stays closed');
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
        await new Promise(resolve => server.close(resolve));
    }
});

// Build assets, then render HomePageTest and DashboardTest with HOME_DASHBOARD_FIXTURES.
import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

test('Home and Detailed Dashboard preserve their layouts and distinguish record sources', async () => {
    assert.ok(process.env.HOME_DASHBOARD_FIXTURES, 'Set HOME_DASHBOARD_FIXTURES to isolated PHPUnit fixtures.');
    const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright');
    const publicDir = fileURLToPath(new URL('../../public/', import.meta.url));
    let origin;
    const server = createServer(async (request, response) => {
        try {
            const url = new URL(request.url, origin);
            let fixture = /^\/(home|dashboard)-[a-z-]+\.html$/.test(url.pathname) ? url.pathname.slice(1) : null;
            if (url.pathname === '/dashboard') fixture = url.searchParams.has('start_date') ? 'dashboard-filtered-separated.html' : 'dashboard-separated.html';
            if (fixture) {
                response.setHeader('Content-Type', 'text/html; charset=utf-8');
                const html = await readFile(path.join(process.env.HOME_DASHBOARD_FIXTURES, fixture), 'utf8');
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
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, reducedMotion: 'reduce' });
    const page = await context.newPage();
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
    const noOverflow = async name => assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, name);
    try {
        await page.goto(`${origin}/home-populated.html`);
        assert.equal(await page.locator('.health-snapshot .snapshot-card').count(), 3);
        assert.equal(await page.locator('.snapshot-missing').count(), 2);
        assert.match(await page.locator('.snapshot-blue').innerText(), /28\.9/);
        assert.match(await page.locator('.snapshot-lavender').innerText(), /Diastolic blood pressure/);
        assert.deepEqual(await page.locator('.recent-record h3').allTextContents(), [
            'Lifestyle assessment completed', 'Glucose recorded', 'Glucose, BMI, diastolic blood pressure, skin thickness and insulin recorded',
        ]);
        assert.equal(await page.locator('.home-next-grid a').count(), 3);
        assert.match(await page.locator('.next-action-primary').innerText(), /Answer lifestyle questions/);
        assert.equal(await page.locator('.home-history > a').getAttribute('href'), `${origin}/my-health`);
        assert.equal(await page.locator('.home-hero .button').getAttribute('href'), `${origin}/my-health?add=1#add-update`);
        assert.equal(await page.locator('.home-interests').isVisible(), true);
        const notifications = page.locator('button[data-cp-panel="cp-notifications"]');
        await notifications.focus();
        await page.keyboard.press('Enter');
        assert.equal(await notifications.getAttribute('aria-expanded'), 'true');
        await page.keyboard.press('Escape');
        assert.equal(await notifications.getAttribute('aria-expanded'), 'false');

        for (const width of [1440, 1024, 768, 390, 320]) {
            await page.setViewportSize({ width, height: 1000 });
            await noOverflow(`Home at ${width}px`);
            assert.equal(await page.locator('.recent-record h3').evaluateAll(elements => elements.every(el => el.scrollWidth <= el.clientWidth + 1)), true, 'Record descriptions wrap');
            if ([1440, 390].includes(width)) await page.screenshot({ path: path.join(process.env.HOME_DASHBOARD_FIXTURES, `home-${width}.png`), fullPage: true });
        }
        await page.setViewportSize({ width: 1440, height: 1000 });
        await page.goto(`${origin}/dashboard`);
        assert.equal(await page.locator('.dashboard-measurements').count(), 0);
        assert.equal(await page.locator('.dashboard-education').isVisible(), true);
        assert.match(await page.locator('.dashboard-inputs').innerText(), /28\.9/);
        const education = await page.locator('.dashboard-education').innerText();
        const assessment = await page.locator('#latest-assessment-result').innerText();
        await page.fill('#dashboard-start-date', '2026-11-19');
        await page.fill('#dashboard-end-date', '2026-11-19');
        await page.getByRole('button', { name: 'Filter assessment history', exact: true }).click();
        await page.waitForURL('**/dashboard?start_date=2026-11-19&end_date=2026-11-19#assessment-history');
        assert.match(await page.locator('.dashboard-history-empty').innerText(), /No assessments in this period/);
        assert.equal(await page.locator('.dashboard-education').innerText(), education);
        assert.equal(await page.locator('#latest-assessment-result').innerText(), assessment);
        await page.locator('.dashboard-filter-actions a').click();
        await page.waitForURL(`${origin}/dashboard#assessment-history`);
        assert.equal(await page.locator('.dashboard-table tbody tr').count(), 1);
        for (const width of [1440, 1024, 768, 390, 320]) {
            await page.setViewportSize({ width, height: 1000 });
            await noOverflow(`Dashboard at ${width}px`);
            await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
            if ([1440, 390].includes(width)) await page.screenshot({ path: path.join(process.env.HOME_DASHBOARD_FIXTURES, `dashboard-${width}.png`), fullPage: true });
        }
        await page.setViewportSize({ width: 768, height: 1000 });
        await page.goto(`${origin}/home-populated.html`);
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await noOverflow('Home with enlarged text');
        await page.goto(`${origin}/dashboard-separated.html`);
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await noOverflow('Dashboard with enlarged text');
        await page.goto(`${origin}/home-empty.html`);
        assert.match(await page.locator('.home-empty').innerText(), /No saved health records yet/);
        await page.goto(`${origin}/dashboard-empty.html`);
        assert.match(await page.locator('.dashboard-empty-assessment').innerText(), /No saved assessments yet/);
        assert.equal(await page.locator('.dashboard-education-empty a').getAttribute('href'), `${origin}/profile/preferences`);
        await page.setViewportSize({ width: 1440, height: 1000 });
        await page.goto(`${origin}/dashboard-articles.html`);
        assert.equal(await page.locator('.dashboard-education-card').count(), 3);
        assert.equal(await page.locator('.dashboard-measurements').count(), 0);
        assert.equal(await page.locator('.dashboard-education-card a a').count(), 0);
        assert.equal(await page.locator('.dashboard-education-card').evaluateAll(cards => cards.every(card => card.querySelectorAll('a').length === 1)), true);
        const sectionOrder = await page.locator('.user-dashboard').evaluate(el => [...el.children].map(child => child.className));
        assert.deepEqual(sectionOrder.slice(0, 3), ['dashboard-welcome', 'dashboard-education', 'dashboard-assessment-grid']);
        await page.locator('.dashboard-education .dashboard-section-heading a').focus();
        await page.keyboard.press('Tab');
        assert.equal(await page.locator('.dashboard-education-card a').first().evaluate(el => el === document.activeElement), true);
        assert.equal(await page.locator('.dashboard-education-card a').first().evaluate(el => getComputedStyle(el).outlineStyle), 'solid');
        for (const width of [1440, 1024, 768, 390, 320]) {
            await page.setViewportSize({ width, height: 1000 });
            await noOverflow(`Education preview at ${width}px`);
            const columns = await page.locator('.dashboard-education-card').evaluateAll(cards => new Set(cards.map(card => Math.round(card.getBoundingClientRect().x))).size);
            assert.equal(columns, width >= 1100 ? 3 : width >= 768 ? 2 : 1);
            assert.equal(await page.locator('.dashboard-education-card h3').evaluateAll(titles => titles.every(el => el.scrollWidth <= el.clientWidth + 1)), true);
            if ([1440, 390].includes(width)) await page.screenshot({ path: path.join(process.env.HOME_DASHBOARD_FIXTURES, `dashboard-education-${width}.png`), fullPage: true });
        }
        await page.setViewportSize({ width: 768, height: 1000 });
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await noOverflow('Article cards with enlarged text');
        await page.goto(`${origin}/dashboard-articles-empty.html`);
        assert.match(await page.locator('.dashboard-education-empty').innerText(), /No matching articles are available yet/);
        assert.equal(await page.locator('.dashboard-education-card').count(), 0);
        assert.equal(await page.locator('.dashboard-education-empty a').getAttribute('href'), `${origin}/health-education`);
        assert.deepEqual(errors, []);
    } finally {
        await context.close();
        await browser.close();
        await new Promise(resolve => server.close(resolve));
    }
});

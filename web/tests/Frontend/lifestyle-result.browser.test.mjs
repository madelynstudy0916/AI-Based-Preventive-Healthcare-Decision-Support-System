// Generate synthetic rendered pages first:
// CAREPULSE_UI_PREVIEW=1 php artisan test --filter=CdcLifestyleAssessmentTest
// npm run build
import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';
import path from 'node:path';

test('saved result supports small screens, keyboard evidence, long labels and reduced motion', async (t) => {
    let chromium;
    try {
        ({ chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright'));
    } catch (error) {
        if (error.code !== 'ERR_MODULE_NOT_FOUND') throw error;
        return t.skip('Playwright is required for browser verification.');
    }
    const root = fileURLToPath(new URL('../../', import.meta.url));
    const fixtureRoot = path.join(root, 'storage/framework/testing/lifestyle-ui');
    let html;
    try {
        html = await readFile(path.join(fixtureRoot, 'comparison.html'), 'utf8');
    } catch (error) {
        if (error.code !== 'ENOENT') throw error;
        return t.skip('Generate synthetic result fixtures with CAREPULSE_UI_PREVIEW=1 first.');
    }
    const manifest = JSON.parse(await readFile(path.join(root, 'public/build/manifest.json'), 'utf8'));
    let origin;
    const server = createServer(async (request, response) => {
        const url = new URL(request.url, origin);
        if (url.pathname === '/') {
            const page = html.replaceAll('http://127.0.0.1:8766', origin)
                .replace(/\/build\/assets\/app-[^" ]+\.css/g, `/build/${manifest['resources/css/app.css'].file}`)
                .replace(/\/build\/assets\/app-[^" ]+\.js/g, `/build/${manifest['resources/js/app.js'].file}`);
            response.setHeader('Content-Type', 'text/html; charset=utf-8');
            response.end(page);
            return;
        }
        if (! /^\/(build\/assets|images)\/[\w./-]+$/.test(url.pathname) || url.pathname.includes('..')) {
            response.writeHead(404).end();
            return;
        }
        try {
            const content = await readFile(path.join(root, 'public', url.pathname));
            const type = url.pathname.endsWith('.css') ? 'text/css' : url.pathname.endsWith('.js') ? 'application/javascript' : 'image/png';
            response.setHeader('Content-Type', type);
            response.end(content);
        } catch {
            response.writeHead(404).end();
        }
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    origin = `http://127.0.0.1:${server.address().port}`;
    let browser;
    try {
        browser = await chromium.launch({ channel: process.env.LIFESTYLE_BROWSER_CHANNEL || 'chrome', headless: true });
        const page = await browser.newPage();
        await page.goto(origin);
        assert.equal(await page.locator('a[href$="#assessment-history"]').count(), 1);
        assert.equal(await page.locator('.lifestyle-review-card').count(), 4);
        await page.locator('.lifestyle-review-card h3').first().evaluate(node => {
            node.append(' - additional saved measurement context with a deliberately long indicator label');
        });
        for (const width of [320, 390, 768, 1024, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await page.waitForTimeout(220);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true, `Page overflow at ${width}px`);
            const chart = await page.locator('.lifestyle-radar-panel').boundingBox();
            const cards = await page.locator('.lifestyle-review-cards').boundingBox();
            if (width >= 1024) assert.ok(cards.x >= chart.x + chart.width, 'Desktop radar sits beside cards');
            else assert.ok(cards.y >= chart.y + chart.height, 'Narrow layout stacks radar and cards');
        }
        await page.locator('.lifestyle-review-card h3').first().evaluate(node => {
            node.lastChild.textContent = node.lastChild.textContent.replace(' - additional saved measurement context with a deliberately long indicator label', '');
        });
        const grid = page.locator('[data-lifestyle-review-cards]');
        await grid.waitFor({ state: 'visible' });
        const originalOrder = ['bmi', 'activity', 'fruit', 'vegetables'];
        const order = () => grid.locator('.lifestyle-review-card').evaluateAll(nodes => nodes.map(node => node.dataset.reviewState));
        const settled = () => page.waitForFunction(() => !document.querySelector('[data-lifestyle-review-cards]').dataset.reviewAnimating);
        const activate = async (key, keyboard = 'Enter') => {
            const control = page.locator(`#review-toggle-${key}`);
            await control.focus();
            await page.keyboard.press(keyboard);
            await settled();
            assert.equal(await control.evaluate(node => document.activeElement === node), true, 'Focus stays on the same control after a DOM move');
            assert.notEqual(await control.evaluate(node => getComputedStyle(node).outlineStyle), 'none');
        };
        const originals = await grid.locator('.lifestyle-review-card').evaluateAll(nodes => nodes.map(node => ({
            key: node.dataset.reviewState,
            title: node.querySelector('h3').textContent,
            value: node.querySelector('.lifestyle-saved-value').textContent,
            status: node.querySelector('.lifestyle-review-status').textContent,
            next: [...node.querySelectorAll('p')].find(node => node.textContent.startsWith('Next step:')).textContent,
            evidence: node.querySelector('[role="region"]').textContent,
        })));
        const backgrounds = await grid.locator('.lifestyle-review-card').evaluateAll(nodes => nodes.map(node => getComputedStyle(node).backgroundColor));
        assert.equal(new Set(backgrounds).size, 1, 'Every status uses the same white surface');
        assert.equal(backgrounds[0], 'rgb(255, 255, 255)');
        for (const width of [1440, 390, 320]) {
            await page.setViewportSize({ width, height: 1000 });
            for (const key of originalOrder) {
                await activate(key);
                assert.equal(await grid.locator('details[open]').count(), 1);
                assert.equal(await grid.locator('.is-expanded').count(), 1);
                const selected = page.locator(`#review-${key}`);
                assert.equal(await selected.locator('summary').getAttribute('aria-expanded'), 'true');
                assert.match(await selected.locator('summary').innerText(), /Hide explanation/);
                const regionId = await selected.locator('summary').getAttribute('aria-controls');
                assert.equal(await page.locator(`#${regionId}`).isVisible(), true);
                const actual = await order();
                const index = originalOrder.indexOf(key);
                const expected = [...originalOrder];
                if (width >= 1200 && index % 2 === 0) [expected[index], expected[index + 1]] = [expected[index + 1], expected[index]];
                assert.deepEqual(actual, expected, 'Visual order follows DOM order; other cards keep their relative order');
                const box = await selected.boundingBox();
                const area = await grid.boundingBox();
                assert.ok(Math.abs(box.width - area.width) < 1, 'Expanded card spans only the cards area');
                if (width >= 1200) {
                    const mate = await page.locator(`#review-${originalOrder[index % 2 === 0 ? index + 1 : index - 1]}`).boundingBox();
                    assert.ok(box.y >= mate.y + mate.height, 'Expanded card follows its original row');
                    const radar = await page.locator('.lifestyle-radar-panel').boundingBox();
                    assert.ok(box.x >= radar.x + radar.width, 'Expanded card never extends beneath the radar');
                }
                if (key === 'bmi' && width !== 320) {
                    await grid.screenshot({ path: path.join(fixtureRoot, `cards-expanded-${width}.png`) });
                }
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
                await activate(key, 'Space');
                assert.deepEqual(await order(), originalOrder, 'Collapse restores the original positions');
                assert.equal(await grid.locator('details[open]').count(), 0);
                assert.match(await selected.locator('summary').innerText(), /Why this is shown/);
            }
            await activate('bmi');
            await activate('fruit');
            assert.equal(await grid.locator('details[open]').count(), 1);
            assert.equal(await page.locator('#review-toggle-bmi').getAttribute('aria-expanded'), 'false');
            assert.equal(await page.locator('#review-toggle-fruit').getAttribute('aria-expanded'), 'true');
            await activate('fruit');
        }
        // Interrupt an in-flight width/position transition; no clones or stale styles remain.
        await page.setViewportSize({ width: 1440, height: 1000 });
        await page.locator('#review-toggle-bmi').evaluate(node => node.click());
        const transforms = await grid.locator('.lifestyle-review-card').evaluateAll(nodes => nodes.flatMap(node => node.getAnimations().flatMap(animation => animation.effect.getKeyframes().map(frame => frame.transform || ''))));
        assert.ok(transforms.length > 0);
        assert.equal(transforms.some(transform => transform.includes('scale')), false, 'Animation does not distort text');
        await page.locator('#review-toggle-vegetables').evaluate(node => node.click());
        await settled();
        assert.equal(await grid.locator('.lifestyle-review-card').count(), 4);
        assert.equal(await grid.locator('details[open]').count(), 1);
        await page.setViewportSize({ width: 390, height: 844 });
        await settled();
        assert.deepEqual(await order(), originalOrder, 'Resizing an open card restores single-column reading order');
        await activate('vegetables');
        await page.setViewportSize({ width: 1440, height: 4000 });
        await page.evaluate(() => window.scrollTo(0, 0));
        await activate('bmi');
        assert.equal(await page.evaluate(() => window.scrollY), 0, 'Opening an explanation already in view does not force scrolling');
        await activate('bmi');
        await page.emulateMedia({ reducedMotion: 'reduce' });
        assert.equal(await page.locator('.lifestyle-review-card').first().evaluate(node => getComputedStyle(node).animationName), 'none');
        assert.equal(await page.locator('.lifestyle-evidence').first().evaluate(node => getComputedStyle(node, '::details-content').transitionDuration), '0s');
        await activate('bmi');
        assert.equal(await grid.getAttribute('data-review-animating'), null);
        await activate('bmi');
        const unchanged = await grid.locator('.lifestyle-review-card').evaluateAll(nodes => nodes.map(node => ({
            key: node.dataset.reviewState,
            title: node.querySelector('h3').textContent,
            value: node.querySelector('.lifestyle-saved-value').textContent,
            status: node.querySelector('.lifestyle-review-status').textContent,
            next: [...node.querySelectorAll('p')].find(node => node.textContent.startsWith('Next step:')).textContent,
            evidence: node.querySelector('[role="region"]').textContent,
        })));
        assert.deepEqual(unchanged, originals, 'Saved content survives opening, switching, collapsing and resizing');
        await page.setViewportSize({ width: 390, height: 844 });
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({ path: path.join(fixtureRoot, 'result-mobile.png'), fullPage: true });
        // 200% text enlargement must also wrap without page overflow.
        await page.evaluate(() => { document.documentElement.style.fontSize = '200%'; });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), true);
        await page.evaluate(() => { document.documentElement.style.fontSize = ''; });
        await page.setViewportSize({ width: 1440, height: 1000 });
        await page.evaluate(() => window.scrollTo(0, 0));
        await page.screenshot({ path: path.join(fixtureRoot, 'result-desktop.png'), fullPage: true });
    } finally {
        await browser?.close();
        await new Promise(resolve => server.close(resolve));
    }
});

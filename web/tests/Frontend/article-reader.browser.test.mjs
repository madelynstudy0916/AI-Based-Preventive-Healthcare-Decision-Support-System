// Render isolated fixtures with ARTICLE_READER_FIXTURES and ArticleReaderTest after npm run build.
import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

test('article reader tabs, sticky positioning, feedback retention and reading fallback', async () => {
    assert.ok(process.env.ARTICLE_READER_FIXTURES, 'Set ARTICLE_READER_FIXTURES to isolated PHPUnit HTML fixtures.');
    const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright');
    const publicDir = fileURLToPath(new URL('../../public/', import.meta.url));
    let origin;
    const server = createServer(async (request, response) => {
        try {
            const pathname = new URL(request.url, origin).pathname;
            if (/^\/(reader|missing|empty)\.html$/.test(pathname)) {
                const html = await readFile(path.join(process.env.ARTICLE_READER_FIXTURES, pathname.slice(1)), 'utf8');
                response.setHeader('Content-Type', 'text/html; charset=utf-8');
                response.end(html.replace(/https?:\/\/(?:localhost|127\.0\.0\.1)(?::\d+)?/g, origin));
            } else {
                const target = path.resolve(publicDir, '.' + pathname);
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
    const select = async key => page.locator(`#article-tab-${key}`).click();
    const active = async key => {
        assert.equal(await page.locator('[role="tab"][aria-selected="true"]').getAttribute('id'), `article-tab-${key}`);
        assert.equal(await page.locator('[role="tabpanel"]:visible').count(), 1);
        assert.equal(await page.locator(`#article-panel-${key}`).isVisible(), true);
    };
    try {
        await page.goto(`${origin}/reader.html`);
        await page.waitForSelector('[role="tablist"]');
        await active('body');
        assert.equal(await page.locator('[data-reader-panel] .cp-article-section-heading:visible').count(), 0, 'Tab labels must not repeat as visible panel headings');
        assert.equal(await page.locator('h1').isVisible(), true);
        const order = await page.evaluate(() => [...document.querySelector('main').children].map(el => el.className));
        assert.ok(order.indexOf('cp-article-download') < order.indexOf('cp-article-feedback'));
        assert.ok(order.indexOf('cp-article-feedback') < order.indexOf('cp-related-articles'));
        assert.match(await page.locator('.cp-article-download a').getAttribute('href'), /\/pdf$/);
        await page.screenshot({ path: path.join(process.env.ARTICLE_READER_FIXTURES, 'reader-body-desktop.png'), fullPage: false });
        const initialY = await page.evaluate(() => window.scrollY);
        await select('takeaways');
        await active('takeaways');
        await page.screenshot({ path: path.join(process.env.ARTICLE_READER_FIXTURES, 'reader-takeaways.png'), fullPage: false });
        assert.equal(await page.evaluate(() => window.scrollY), initialY, 'An already visible panel should not cause scrolling');
        await page.keyboard.press('ArrowRight');
        await active('example');
        await page.keyboard.press('End');
        await active('references');
        assert.equal(await page.locator('.article-references a').getAttribute('rel'), 'noopener noreferrer');
        await page.keyboard.press('ArrowRight');
        await active('body');
        await page.keyboard.press('ArrowLeft');
        await active('references');
        await page.keyboard.press('Home');
        await active('body');
        await page.keyboard.press('Tab');
        assert.equal(await page.locator('#article-panel-body').evaluate(el => el === document.activeElement), true);

        await page.fill('#feedback_text', 'Keep my unsent feedback');
        await page.locator('[data-rating-option="4"]').click();
        await select('videos');
        await page.locator('[data-video-url]').click();
        assert.equal(await page.locator('#video-dialog').evaluate(el => el.open), true);
        assert.match(await page.locator('#video-frame').getAttribute('src'), /youtube-nocookie/);
        await page.keyboard.press('Escape');
        await page.waitForFunction(() => document.querySelector('#video-frame').getAttribute('src') === '');
        assert.equal(await page.locator('#video-frame').getAttribute('src'), '');
        await select('references');
        await select('body');
        assert.equal(await page.locator('#feedback_text').inputValue(), 'Keep my unsent feedback');
        assert.equal(await page.locator('input[name="rating"][value="4"]').isChecked(), true);
        assert.equal(await page.locator('#article-panel-videos button').evaluate(el => { el.focus(); return el === document.activeElement; }), false, 'Hidden panels must not receive focus');

        await page.locator('.cp-article-paper').evaluate(el => window.scrollTo(0, el.getBoundingClientRect().top + window.scrollY + 800));
        const sticky = await page.evaluate(() => ({ tabs: document.querySelector('[role="tablist"]').getBoundingClientRect().top, header: document.querySelector('.cp-header').getBoundingClientRect().bottom }));
        assert.ok(Math.abs(sticky.tabs - sticky.header) < 2, JSON.stringify(sticky));
        await select('takeaways');
        const heading = await page.locator('#article-panel-takeaways .cp-article-prose').boundingBox();
        const tabs = await page.locator('[role="tablist"]').boundingBox();
        assert.ok(heading.y >= tabs.y + tabs.height && heading.y < 1000, 'Selected section starts below sticky tabs');

        for (const width of [1440, 1024, 768, 390, 320]) {
            await page.setViewportSize({ width, height: 900 });
            await select('body');
            const spacing = await page.evaluate(() => {
                const paper = document.querySelector('.cp-article-paper').getBoundingClientRect();
                const panel = document.querySelector('#article-panel-body').getBoundingClientRect();
                const paragraph = document.querySelector('#article-panel-body p').getBoundingClientRect();
                return { left: panel.left - paper.left, right: paper.right - panel.right, paragraphGap: panel.width - paragraph.width };
            });
            assert.ok(spacing.left <= 26 && spacing.right <= 26 && Math.abs(spacing.paragraphGap) < 2, `Full panel width with modest padding at ${width}px: ${JSON.stringify(spacing)}`);
            await page.locator('.cp-article-paper').evaluate(el => window.scrollTo({ top: el.getBoundingClientRect().top + window.scrollY + 800, behavior: 'instant' }));
            const separation = await page.evaluate(() => document.querySelector('[role="tablist"]').getBoundingClientRect().top - document.querySelector('.cp-header').getBoundingClientRect().bottom);
            assert.ok(Math.abs(separation) < 2, `Sticky tabs below header at ${width}px`);
            await select('references');
            const dimensions = await page.evaluate(() => {
                const tab = document.querySelector('[role="tab"][aria-selected="true"]').getBoundingClientRect();
                const row = document.querySelector('[role="tablist"]').getBoundingClientRect();
                const bottoms = [...document.querySelectorAll('[role="tab"]')].map(el => el.getBoundingClientRect().bottom);
                return { overflow: document.documentElement.scrollWidth > innerWidth, left: tab.left >= row.left - 1, right: tab.right <= row.right + 1, singleRow: Math.max(...bottoms) - Math.min(...bottoms) < 1 };
            });
            assert.deepEqual(dimensions, { overflow: false, left: true, right: true, singleRow: true }, `Layout at ${width}px`);
            await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
            await page.screenshot({ path: path.join(process.env.ARTICLE_READER_FIXTURES, `reader-${width}.png`), fullPage: true });
        }
        // Related cards keep the saved labels and normal article navigation.
        await page.setViewportSize({ width: 1440, height: 1000 });
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        const cards = page.locator('.related-article-card');
        const firstCard = cards.first();
        const titles = [
            'Building balanced vegetarian meals around familiar foods, busy days and the flavours you already enjoy',
            'Plant-forward choices: A Practical Guide', 'Small swaps',
        ];
        const firstLink = firstCard.getByRole('link', { name: new RegExp(`^Read Article\\s*:\\s*${titles[0]}$`) });
        assert.deepEqual(await cards.locator('h3').allTextContents(), titles);
        assert.deepEqual(await cards.locator('.cp-education-category').allTextContents(), [
            'Activity you prefer most: Walking', 'Main food pattern: Vegetarian',
            'Main food pattern: Plant-forward', 'Main food pattern: Vegetarian',
        ]);
        assert.equal(await cards.locator('input, form, button').count(), 0);
        assert.equal(await firstLink.locator('[aria-hidden="true"]').last().textContent(), 'Open Article →');
        await firstCard.scrollIntoViewIfNeeded();
        await page.mouse.move(0, 0);
        await page.evaluate(() => document.activeElement.blur());
        const beforeHover = await firstCard.boundingBox();
        await firstCard.hover();
        await page.waitForFunction(() => {
            const card = document.querySelector('.related-article-card');
            const movement = new DOMMatrixReadOnly(getComputedStyle(card).transform);
            const underline = new DOMMatrixReadOnly(getComputedStyle(card.querySelector('h3'), '::after').transform);
            return movement.m41 === -5 && movement.m42 === -5 && underline.m41 === 0;
        });
        const afterHover = await firstCard.boundingBox();
        assert.ok(Math.abs(afterHover.x - beforeHover.x + 5) < 1 && Math.abs(afterHover.y - beforeHover.y + 5) < 1);
        assert.match(await firstCard.evaluate(el => getComputedStyle(el).boxShadow), /11px 11px/);
        await firstLink.hover();
        await page.waitForFunction(() => new DOMMatrixReadOnly(getComputedStyle(document.querySelector('.related-article-card__link-overlay')).transform).m42 === 0);
        await firstCard.screenshot({ path: path.join(process.env.ARTICLE_READER_FIXTURES, 'related-card-hover.png') });
        await firstLink.evaluate(el => el.addEventListener('click', event => event.preventDefault(), { once: true }));
        await page.mouse.down();
        await page.waitForFunction(() => new DOMMatrixReadOnly(getComputedStyle(document.querySelector('.related-article-card__link')).transform).m42 === 3);
        await page.mouse.up();
        await page.mouse.move(0, 0);
        await firstLink.focus();
        await page.keyboard.press('Tab');
        await page.keyboard.press('Shift+Tab');
        assert.equal(await firstLink.evaluate(el => el === document.activeElement), true);
        assert.equal(await firstLink.evaluate(el => getComputedStyle(el).outlineStyle), 'solid');
        await page.waitForFunction(() => {
            const card = document.querySelector('.related-article-card');
            return new DOMMatrixReadOnly(getComputedStyle(card).transform).m41 === -5
                && new DOMMatrixReadOnly(getComputedStyle(card.querySelector('h3'), '::after').transform).m41 === 0;
        });
        await page.evaluate(() => document.activeElement.blur());
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await firstCard.hover();
        assert.equal(await firstCard.evaluate(el => getComputedStyle(el).transform), 'none');
        assert.ok(await firstCard.locator('h3').evaluate(el => parseFloat(getComputedStyle(el, '::after').transitionDuration) <= .00001));
        await page.mouse.move(0, 0);
        for (const [width, columns] of [[1440, 3], [1024, 2], [768, 2], [640, 1], [390, 1], [320, 1]]) {
            await page.setViewportSize({ width, height: 1000 });
            assert.equal(await page.locator('.cp-related-grid').evaluate(el => getComputedStyle(el).gridTemplateColumns.split(' ').length), columns);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, `Related cards fit ${width}px`);
            assert.equal(await cards.locator('h3').evaluateAll(elements => elements.every(el => el.scrollHeight <= el.clientHeight + 1 && el.scrollWidth <= el.clientWidth + 1)), true, 'Titles wrap without clipping');
            const rows = await cards.evaluateAll(elements => elements.map(el => ({ top: el.getBoundingClientRect().top, bottom: el.getBoundingClientRect().bottom, actionBottom: el.querySelector('a').getBoundingClientRect().bottom })));
            const firstRow = rows.filter(row => Math.abs(row.top - rows[0].top) < 1);
            assert.ok(firstRow.every(row => Math.abs(row.bottom - rows[0].bottom) < 1 && Math.abs(row.actionBottom - rows[0].actionBottom) < 1), 'Cards and actions align within each row');
            if ([1440, 390].includes(width)) await page.locator('.cp-related-articles').screenshot({ path: path.join(process.env.ARTICLE_READER_FIXTURES, `related-cards-${width}.png`) });
        }
        const destination = await firstLink.getAttribute('href');
        await page.route(destination, route => route.fulfill({ contentType: 'text/html', body: '<h1>Related article destination</h1>' }));
        await firstLink.focus();
        await page.keyboard.press('Enter');
        await page.waitForURL(destination);
        assert.equal(await page.getByRole('heading', { name: 'Related article destination' }).isVisible(), true, 'Link navigates without a confirmation');
        await page.goto(`${origin}/reader.html`);
        await page.waitForSelector('[role="tablist"]');
        await page.setViewportSize({ width: 768, height: 1000 });
        await page.evaluate(() => document.documentElement.style.fontSize = '200%');
        await select('example');
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, 'Enlarged text must stay within the page');
        await page.evaluate(() => { document.documentElement.style.fontSize = ''; document.documentElement.dataset.theme = 'dark'; });
        await page.screenshot({ path: path.join(process.env.ARTICLE_READER_FIXTURES, 'reader-dark.png'), fullPage: true });
        await page.emulateMedia({ media: 'print' });
        await page.waitForFunction(() => [...document.querySelectorAll('[data-reader-panel]')].every(panel => getComputedStyle(panel).display !== 'none'));
        assert.equal(await page.locator('[data-reader-panel]:visible').count(), 5, 'Printing includes every section');
        await page.emulateMedia({ media: 'screen' });
        await page.goto(`${origin}/missing.html`);
        await page.waitForSelector('[role="tablist"]');
        await active('takeaways');
        assert.equal(await page.locator('[role="tab"]').count(), 1);
        await page.keyboard.press('End');
        await page.goto(`${origin}/empty.html`);
        assert.equal(await page.locator('[data-reader-tabs]').isVisible(), false);
        assert.deepEqual(errors, []);

        const touch = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true, reducedMotion: 'reduce' });
        await touch.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const touchPage = await touch.newPage();
        await touchPage.goto(`${origin}/reader.html`);
        assert.equal(await touchPage.evaluate(() => matchMedia('(hover: none)').matches), true);
        const touchLink = touchPage.locator('.related-article-card').first().getByRole('link');
        assert.match(await touchLink.innerText(), /Read Article/);
        const touchDestination = await touchLink.getAttribute('href');
        await touchPage.route(touchDestination, route => route.fulfill({ contentType: 'text/html', body: '<h1>Touch article destination</h1>' }));
        await touchLink.tap();
        await touchPage.waitForURL(touchDestination);
        assert.equal(await touchPage.getByRole('heading', { name: 'Touch article destination' }).isVisible(), true);
        await touch.close();

        const fallback = await browser.newContext({ javaScriptEnabled: false });
        const fallbackPage = await fallback.newPage();
        await fallbackPage.goto(`${origin}/reader.html`);
        assert.equal(await fallbackPage.locator('[data-reader-panel]:visible').count(), 5);
        assert.equal(await fallbackPage.locator('.cp-article-section-heading:visible').count(), 5, 'Sequential fallback retains section labels');
        assert.equal(await fallbackPage.locator('.article-references a').isVisible(), true);
        assert.equal(await fallbackPage.locator('[data-reader-tabs]').isVisible(), false);
        await fallback.close();
    } finally {
        await context.close();
        await browser.close();
        await new Promise(resolve => server.close(resolve));
    }
});

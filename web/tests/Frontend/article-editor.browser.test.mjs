// Run npm run build, then render fixtures with EducationalArticleTest and ARTICLE_BROWSER_FIXTURES.
// Uses an externally installed Playwright via PLAYWRIGHT_MODULE; no application server or database.
import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

test('article editor keyboard, responsive layout, references, validation and submission', async () => {
    assert.ok(process.env.ARTICLE_BROWSER_FIXTURES, 'Set ARTICLE_BROWSER_FIXTURES to isolated PHPUnit HTML fixtures.');
    const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright');
    const publicDir = fileURLToPath(new URL('../../public/', import.meta.url));
    let origin;
    const server = createServer(async (request, response) => {
        try {
            const pathname = new URL(request.url, origin).pathname;
            if (/^\/(create|edit|invalid|detail)\.html$/.test(pathname)) {
                const html = await readFile(path.join(process.env.ARTICLE_BROWSER_FIXTURES, pathname.slice(1)), 'utf8');
                response.setHeader('Content-Type', 'text/html; charset=utf-8');
                // Route every rendered local application URL to this static fixture server.
                response.end(html.replace(/https?:\/\/(?:localhost|127\.0\.0\.1)(?::\d+)?/g, origin));
            } else {
                const target = path.resolve(publicDir, '.' + pathname);
                if (!target.startsWith(path.resolve(publicDir) + path.sep)) throw new Error('Outside fixture root');
                const content = await readFile(target);
                response.setHeader('Content-Type', target.endsWith('.js') ? 'application/javascript' : target.endsWith('.css') ? 'text/css' : target.endsWith('.svg') ? 'image/svg+xml' : 'application/octet-stream');
                response.end(content);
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
    page.on('dialog', dialog => dialog.accept());
    await page.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
    const load = async name => {
        await page.goto(`${origin}/${name}.html`);
        if (name !== 'detail') await page.waitForSelector('.ae-enhanced');
    };
    const section = async index => {
        if (await page.locator('[data-section-menu]').isVisible()) await page.selectOption('[data-section-menu]', String(index));
        else await page.locator(`[data-go-section="${index}"]`).click();
        await assert.doesNotReject(() => page.locator(`[data-editor-section="${index}"]`).waitFor({ state: 'visible' }));
    };
    try {
        await load('create');
        assert.equal(await page.locator('[data-editor-section]:visible').count(), 1);
        assert.equal(await page.locator('[data-reference-row]').count(), 1);
        assert.equal(await page.locator('#article-progress').evaluate(el => String(el.value)), '0');
        await page.fill('#title', 'Retain my title');
        await page.fill('#body', 'A paragraph.\n\nAnother paragraph.');
        await section(1);
        await page.locator('#category-food_pattern').focus();
        await page.keyboard.press('Space');
        assert.equal(await page.locator('#category-food_pattern').isChecked(), true);
        const food = page.locator('[data-preference-group="food_pattern"]');
        const order = await food.locator('.ae-chips label').allTextContents();
        for (const value of ['plant_forward', 'vegetarian', 'vegan']) {
            await page.locator(`#option-food_pattern-${value}`).focus();
            await page.keyboard.press('Space');
        }
        await page.locator('#option-food_pattern-pescatarian').focus();
        await page.keyboard.press('Space');
        assert.equal(await page.locator('#option-food_pattern-pescatarian').isChecked(), false);
        assert.match(await food.locator('[data-selection-limit]').textContent(), /cannot be selected/);
        assert.equal(await food.locator('input:checked').count(), 4); // main category plus three options
        assert.deepEqual(await food.locator('.ae-chips label').allTextContents(), order);
        await page.locator('#option-food_pattern-vegan').uncheck();
        await page.locator('#option-food_pattern-pescatarian').check();
        await page.locator('#category-food_pattern').uncheck();
        assert.equal(await food.locator('[data-group-options] input:checked').count(), 0);
        assert.equal(await food.locator('[data-group-options]').isVisible(), false);
        await page.locator('#category-food_pattern').check();
        await page.locator('#option-food_pattern-vegan').check();
        await section(2);
        await page.fill('#reference-url-0', 'https://example.org/one');
        await page.locator('[data-add-reference]').focus();
        await page.keyboard.press('Enter');
        assert.equal(await page.locator('#reference-url-1').evaluate(el => el === document.activeElement), true);
        await page.fill('#reference-url-1', 'https://example.org/two');
        // Rapid clicks remain synchronous, bounded and one row per click.
        await page.locator('[data-add-reference]').evaluate(button => { for (let i = 0; i < 20; i++) button.click(); });
        assert.equal(await page.locator('[data-reference-row]').count(), 10);
        assert.equal(await page.locator('[data-add-reference]').isDisabled(), true);
        await page.locator('[data-reference-row]').nth(1).locator('[data-remove-reference]').focus();
        await page.keyboard.press('Enter');
        assert.equal(await page.locator('[data-reference-row]').count(), 9);
        assert.equal(await page.locator('#reference-url-0').inputValue(), 'https://example.org/one');
        assert.equal(await page.locator('#reference-url-1').evaluate(el => el === document.activeElement), true);
        await page.locator('[data-reference-rows]').evaluate(container => {
            for (let i = 0; i < 20; i++) container.querySelectorAll('[data-remove-reference]')[1]?.click();
        });
        assert.equal(await page.locator('[data-reference-row]').count(), 1);
        await section(0);
        assert.equal(await page.locator('#title').inputValue(), 'Retain my title');
        assert.equal(await page.locator('#body').inputValue(), 'A paragraph.\n\nAnother paragraph.');
        await section(3);
        assert.match(await page.locator('[data-preview]').textContent(), /Vegan/);
        assert.match(await page.locator('[data-readiness]').textContent(), /summary/);
        assert.equal(await page.locator('[data-save-status]').isVisible(), false);
        await section(0);
        await page.fill('#summary', 'A complete summary.');
        await section(3);
        assert.match(await page.locator('[data-readiness]').textContent(), /Ready for publication checks/);
        assert.equal(await page.locator('#article-progress').evaluate(el => String(el.value)), '3');

        for (const width of [320, 390, 768, 1024, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            await section(3);
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, `No horizontal overflow at ${width}px`);
            const layout = await page.evaluate(() => {
                const main = document.querySelector('main').getBoundingClientRect();
                const footer = document.querySelector('footer').getBoundingClientRect();
                const action = document.querySelector('.ae-actions').getBoundingClientRect();
                return { footerAfterContent: footer.top >= main.bottom - 1, actionAboveFooter: action.bottom <= footer.top, focusBelowHeader: document.activeElement.getBoundingClientRect().top >= document.querySelector('.cp-header').getBoundingClientRect().bottom };
            });
            assert.equal(layout.footerAfterContent, true, `Footer follows content at ${width}px`);
            assert.equal(layout.actionAboveFooter, true, `Actions clear footer at ${width}px`);
            assert.equal(layout.focusBelowHeader, true, `Focused heading clears header at ${width}px`);
            await page.evaluate(() => scrollTo(0, 0));
            await page.screenshot({ path: path.join(process.env.ARTICLE_BROWSER_FIXTURES, `editor-${width}.png`), fullPage: true });
        }
        for (const width of [320, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            for (const index of [0, 1, 2]) {
                await section(index);
                assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true, `Section ${index + 1} fits at ${width}px`);
                await page.evaluate(() => scrollTo(0, 0));
                await page.screenshot({ path: path.join(process.env.ARTICLE_BROWSER_FIXTURES, `editor-section-${index + 1}-${width}.png`), fullPage: true });
            }
        }
        await section(3);
        assert.equal(await page.locator('.ae-chip').first().evaluate(el => getComputedStyle(el).transitionDuration), '0s');
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        assert.match(await page.locator('.ae-chip').first().evaluate(el => getComputedStyle(el).transitionDuration), /0.18s/);
        await page.emulateMedia({ reducedMotion: 'reduce' });
        // A real submit event starts feedback; the static server intercepts the network request.
        let posted;
        await page.route('**/admin/articles', async route => {
            if (route.request().method() !== 'POST') return route.continue();
            posted = route.request().postData();
            await route.fulfill({ status: 200, contentType: 'text/html', body: '<p>Fixture received submission</p>' });
        });
        await page.locator('[data-publish]').click();
        await page.waitForURL('**/admin/articles');
        assert.match(posted, /intent=publish/);
        assert.match(posted, /Retain\+my\+title/);
        await load('create');
        await section(1);
        await page.locator('#category-food_pattern').focus();
        await page.keyboard.press('Enter');
        assert.equal(page.url(), `${origin}/create.html`, 'Enter on a category cannot submit');
        await section(0);
        await page.fill('#title', 'Enter saves a draft');
        await page.locator('#title').press('Enter');
        await page.waitForURL('**/admin/articles');
        assert.match(posted, /intent=draft/);

        await load('invalid');
        assert.equal(await page.locator('[data-editor-section="2"]').isVisible(), true);
        assert.equal(await page.locator('#reference-url-1').evaluate(el => el === document.activeElement), true);
        assert.equal(await page.locator('#reference-url-1').getAttribute('aria-invalid'), 'true');
        assert.match(await page.locator('[data-section-status="2"]').textContent(), /Errors/);
        assert.equal(await page.locator('#reference-label-1').inputValue(), 'Retained reference');
        await section(0);
        assert.equal(await page.locator('#title').inputValue(), 'Everyday learning');
        await page.locator('[data-error-link]').click();
        assert.equal(await page.locator('#reference-url-1').evaluate(el => el === document.activeElement), true);
        await section(1);
        await page.locator('#category-food_pattern').focus();
        assert.notEqual(await page.locator('#category-food_pattern').evaluate(el => getComputedStyle(el.closest('label')).outlineStyle), 'none');
        let warned = false;
        page.on('dialog', dialog => { if (dialog.type() === 'beforeunload') warned = true; });
        await section(0);
        await page.fill('#title', 'Unsaved new title');
        await section(1);
        assert.equal(warned, false, 'Switching sections does not warn');
        await load('detail');
        await page.locator('#article-tab-videos').click();
        assert.equal(warned, true, 'Leaving a dirty editor warns');
        const videoDialog = page.locator('#video-dialog');
        const videoFrame = page.locator('#video-frame');
        const assertVideoDialogLayout = async (width, height) => {
            await page.setViewportSize({ width, height });
            await page.waitForFunction(({ width, height }) => innerWidth === width && innerHeight === height, { width, height });
            await page.evaluate(() => new Promise(requestAnimationFrame));
            const layout = await videoDialog.evaluate(dialog => {
                const bounds = dialog.getBoundingClientRect();
                const frame = dialog.querySelector('.video-frame-wrap').getBoundingClientRect();
                const title = dialog.querySelector('h2').getBoundingClientRect();
                const close = dialog.querySelector('#close-video-dialog').getBoundingClientRect();
                return {
                    position: getComputedStyle(dialog).position,
                    modal: dialog.matches(':modal'),
                    viewport: { width: innerWidth, height: innerHeight },
                    bounds: { left: bounds.left, top: bounds.top, right: bounds.right, bottom: bounds.bottom, width: bounds.width, height: bounds.height },
                    frame: { width: frame.width, height: frame.height },
                    title: { left: title.left, right: title.right, top: title.top, bottom: title.bottom },
                    close: { left: close.left, right: close.right, top: close.top, bottom: close.bottom },
                    maxHeight: parseFloat(getComputedStyle(dialog).maxHeight),
                    overflowY: getComputedStyle(dialog).overflowY,
                };
            });
            assert.equal(layout.position, 'fixed');
            assert.equal(layout.modal, true, 'The dialog uses the browser top layer and viewport backdrop');
            assert.ok(Math.abs((layout.bounds.left + layout.bounds.right) / 2 - layout.viewport.width / 2) < 1, `Dialog is not centered horizontally at ${width}x${height}; bounds ${JSON.stringify(layout.bounds)}, viewport ${JSON.stringify(layout.viewport)}`);
            assert.ok(Math.abs((layout.bounds.top + layout.bounds.bottom) / 2 - layout.viewport.height / 2) < 1, `Dialog is not centered vertically at ${width}x${height}; bounds ${JSON.stringify(layout.bounds)}, viewport ${JSON.stringify(layout.viewport)}`);
            assert.ok(layout.bounds.left >= 0 && layout.bounds.top >= 0 && layout.bounds.right <= width && layout.bounds.bottom <= height, `Modal stays inside ${width}x${height}`);
            assert.ok(Math.abs(layout.frame.width / layout.frame.height - 16 / 9) < .02, `Video keeps 16:9 at ${width}x${height}`);
            const overlaps = layout.title.left < layout.close.right && layout.title.right > layout.close.left
                && layout.title.top < layout.close.bottom && layout.title.bottom > layout.close.top;
            assert.equal(overlaps, false, `Title does not overlap the close button at ${width}x${height}`);
            assert.ok(layout.maxHeight <= height - 32, `Dialog max-height ${layout.maxHeight}px exceeds ${height - 32}px at ${width}x${height} (innerHeight ${layout.viewport.height}px)`);
            assert.equal(layout.overflowY, 'auto', 'Overflowing dialog content can be scrolled');
        };

        await page.evaluate(() => scrollTo(0, document.documentElement.scrollHeight / 2));
        const middleScroll = await page.evaluate(() => scrollY);
        await page.locator('[data-video-url]').evaluate(button => button.click());
        assert.equal(await videoDialog.evaluate(el => el.open), true);
        assert.match(await videoFrame.getAttribute('src'), /youtube-nocookie/);
        assert.equal(await page.evaluate(() => scrollY), middleScroll, 'Opening the modal preserves article scroll position');
        for (const [width, height] of [[1440, 1000], [1024, 768], [768, 1024], [390, 844], [320, 700]]) {
            await assertVideoDialogLayout(width, height);
        }
        await videoDialog.evaluate(dialog => { dialog.querySelector('h2').textContent = 'A very long video title '.repeat(24); });
        await assertVideoDialogLayout(320, 480);
        assert.ok(await videoDialog.evaluate(dialog => dialog.scrollHeight >= dialog.clientHeight), 'Long dialog content remains accessible by scrolling');
        await page.locator('#close-video-dialog').click();
        assert.equal(await videoDialog.evaluate(el => el.open), false);
        assert.equal(await videoFrame.getAttribute('src'), '', 'Closing the modal stops video playback');
        await page.setViewportSize({ width: 1024, height: 768 });
        await page.evaluate(() => scrollTo(0, document.documentElement.scrollHeight));
        const bottomScroll = await page.evaluate(() => scrollY);
        await page.locator('[data-video-url]').evaluate(button => button.click());
        await assertVideoDialogLayout(1024, 768);
        assert.equal(await page.evaluate(() => scrollY), bottomScroll, 'Reopening at the article bottom preserves scroll position');
        await page.keyboard.press('Escape');
        await page.waitForFunction(() =>
            document.querySelector('#video-frame').getAttribute('src') === ''
        );
        assert.equal(
            await videoFrame.getAttribute('src'),
            '',
            'Escape closes the modal and stops video playback'
        );
        await page.locator('[data-video-url]').evaluate(button => button.click());
        assert.equal(await videoDialog.evaluate(el => el.open), true, 'The modal can be reopened');
        await page.locator('#close-video-dialog').click();
        const videoTrigger = page.locator('[data-video-url]');
        await videoTrigger.focus();
        await page.keyboard.press('Enter');
        assert.equal(await videoDialog.evaluate(el => el.open), true, 'Keyboard activation opens the modal');
        await page.locator('#close-video-dialog').click();
        assert.equal(await videoTrigger.evaluate(button => button === document.activeElement), true, 'Closing restores focus to the video trigger');
        assert.equal(await page.locator('.article-references a').getAttribute('rel'), 'noopener noreferrer');
        for (const width of [320, 390, 1440]) {
            await page.setViewportSize({ width, height: 900 });
            assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
            await page.evaluate(() => scrollTo(0, 0));
            await page.screenshot({ path: path.join(process.env.ARTICLE_BROWSER_FIXTURES, `detail-${width}.png`), fullPage: true });
        }
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
        server.closeAllConnections();
        await new Promise(resolve => server.close(resolve));
    }
});

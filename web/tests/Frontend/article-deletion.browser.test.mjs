// Render the isolated PHP fixture with ARTICLE_DELETION_BROWSER_FIXTURES, after npm run build.
import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

test('article deletion confirmation, cancellation, keyboard focus, mobile layout and duplicate protection', async () => {
    assert.ok(process.env.ARTICLE_DELETION_BROWSER_FIXTURES, 'Set ARTICLE_DELETION_BROWSER_FIXTURES to isolated PHPUnit HTML fixtures.');
    const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright');
    const publicDir = fileURLToPath(new URL('../../public/', import.meta.url));
    let origin;
    const submissions = [];
    const server = createServer(async (request, response) => {
        try {
            const pathname = new URL(request.url, origin).pathname;
            if (request.method === 'POST') {
                let body = '';
                for await (const chunk of request) body += chunk;
                submissions.push({ path: pathname, body: new URLSearchParams(body) });
                response.setHeader('Content-Type', 'text/html');
                response.end('<p>Deletion submitted</p>');
            } else if (pathname === '/index.html') {
                const html = await readFile(path.join(process.env.ARTICLE_DELETION_BROWSER_FIXTURES, 'index.html'), 'utf8');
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
    const page = await browser.newPage({ reducedMotion: 'reduce' });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());

    try {
        for (const width of [320, 390, 768, 1024, 1440]) {
            await page.setViewportSize({ width, height: 1000 });
            await page.goto(`${origin}/index.html`);
            await page.waitForLoadState('networkidle');
            assert.equal(await page.locator('.article-delete-action').count(), 3);
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1), `No horizontal overflow at ${width}px`);
            const cards = page.locator('.article-card');
            for (let index = 0; index < 3; index++) {
                const card = cards.nth(index);
                const button = card.locator('.article-delete-action');
                const articleTitle = (await card.locator('h2').textContent()).trim();
                const contentBox = await card.locator('.article-card-content').boundingBox();
                const actionsBox = await card.locator('.article-actions').boundingBox();
                assert.ok(actionsBox.x >= contentBox.x + contentBox.width - 1 || actionsBox.y >= contentBox.y + contentBox.height - 1, 'Actions do not cover article information');
                await button.focus();
                await page.keyboard.press('Enter');
                const dialog = page.locator('[data-confirmation-dialog]');
                await dialog.waitFor({ state: 'visible' });
                assert.ok(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1), 'Dialog fits the viewport');
                const dialogBox = await dialog.boundingBox();
                assert.ok(Math.abs(dialogBox.x + dialogBox.width / 2 - width / 2) < 2, 'Dialog is centred');
                if (index === 0 && [320, 1440].includes(width)) {
                    await page.screenshot({ path: path.join(process.env.ARTICLE_DELETION_BROWSER_FIXTURES, `delete-${width}.png`), fullPage: true });
                }
                assert.ok((await dialog.textContent()).includes(articleTitle));
                assert.match(await dialog.textContent(), /removes the article from users’ access and cancels any scheduled publication/);
                assert.equal(await dialog.locator('[data-confirmation-submit]').textContent(), 'Delete article');
                assert.equal(await page.locator('[data-confirmation-cancel]').evaluate(el => el === document.activeElement), true);
                await page.keyboard.press('Shift+Tab');
                assert.equal(await page.locator('[data-confirmation-submit]').evaluate(el => el === document.activeElement), true);
                await page.keyboard.press('Tab');
                assert.equal(await page.locator('[data-confirmation-cancel]').evaluate(el => el === document.activeElement), true);
                if (index === 1) await page.keyboard.press('Escape');
                else await page.locator('[data-confirmation-cancel]').click();
                await dialog.waitFor({ state: 'hidden' });
                await page.waitForFunction(() => document.activeElement?.matches('.article-delete-action'));
                assert.equal(await button.isDisabled(), false);
                assert.equal(submissions.length, 0, 'Cancel and Escape never submit');
            }
        }

        await page.locator('.article-delete-action').last().click();
        // Confirm twice synchronously, and attempt to submit again before navigation.
        await page.evaluate(() => {
            const confirm = document.querySelector('[data-confirmation-submit]');
            confirm.click();
            confirm.click();
            document.querySelectorAll('.article-delete-action')[2].form.requestSubmit();
        });
        await page.waitForURL(url => /\/admin\/articles\/\d+/.test(url.pathname));
        assert.equal(submissions.length, 1);
        assert.equal(submissions[0].body.get('_method'), 'DELETE');
        assert.ok(submissions[0].body.get('_token'));
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
        server.closeAllConnections();
        await new Promise(resolve => server.close(resolve));
    }
});

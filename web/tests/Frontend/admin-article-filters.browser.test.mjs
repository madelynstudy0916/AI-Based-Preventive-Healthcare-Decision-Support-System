import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';

test('changing the article category clears stale preferences and limits available options', async () => {
    let chromium;
    try {
        ({ chromium } = await import(process.env.PLAYWRIGHT_MODULE
            ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href
            : 'playwright'));
    } catch (error) {
        if (error.code !== 'ERR_MODULE_NOT_FOUND') throw error;
        return test.skip('Playwright is not installed in this workspace.');
    }
    const modulePath = fileURLToPath(new URL('../../resources/js/admin-article-filters.js', import.meta.url));
    let origin;
    const server = createServer(async (request, response) => {
        if (new URL(request.url, origin).pathname !== '/admin-article-filters.js') {
            response.writeHead(404).end();
            return;
        }

        response.setHeader('Content-Type', 'application/javascript; charset=utf-8');
        response.setHeader('Access-Control-Allow-Origin', '*');
        response.end(await readFile(modulePath));
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    origin = `http://127.0.0.1:${server.address().port}`;
    const browser = await chromium.launch({ channel: process.env.ARTICLE_BROWSER_CHANNEL || 'chrome', headless: true });
    const page = await browser.newPage();

    try {
        await page.setContent(`
            <form class="article-filter-panel">
                <select id="article-category" name="category">
                    <option value="">All categories</option>
                    <option value="food_pattern" selected>Food pattern</option>
                    <option value="movement_interest">Movement</option>
                </select>
                <select id="article-preference" name="preference">
                    <option value="">All values</option>
                    <optgroup label="Food pattern" data-preference-group="food_pattern">
                        <option value="food_pattern:vegan" selected>Vegan</option>
                    </optgroup>
                    <optgroup label="Movement" data-preference-group="movement_interest">
                        <option value="movement_interest:walking">Walking</option>
                    </optgroup>
                </select>
                <button type="submit">Apply</button>
            </form>
            <script type="module" src="${origin}/admin-article-filters.js"></script>
        `);
        await page.waitForFunction(() => document.querySelector('#article-preference').dataset.ready === 'true'
            || document.querySelector('#article-preference optgroup[data-preference-group="movement_interest"]').disabled);

        assert.equal(await page.locator('#article-preference').inputValue(), 'food_pattern:vegan');
        assert.equal(await page.locator('optgroup[data-preference-group="movement_interest"]').isDisabled(), true);
        await page.selectOption('#article-category', 'movement_interest');
        assert.equal(await page.locator('#article-preference').inputValue(), '');
        assert.equal(await page.locator('optgroup[data-preference-group="food_pattern"]').isDisabled(), true);
        assert.equal(await page.locator('optgroup[data-preference-group="movement_interest"]').isDisabled(), false);

        const submitted = await page.locator('form').evaluate(form => {
            const data = new FormData(form);
            return { category: data.get('category'), preference: data.get('preference') };
        });
        assert.deepEqual(submitted, { category: 'movement_interest', preference: '' });
    } finally {
        await browser.close();
        server.closeAllConnections();
        await new Promise(resolve => server.close(resolve));
    }
});

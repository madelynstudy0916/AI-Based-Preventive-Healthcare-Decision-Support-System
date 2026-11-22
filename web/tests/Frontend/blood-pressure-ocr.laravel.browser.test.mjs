// Opt in with an authenticated, isolated local Laravel test server. Unlike the
// fixture suite, these uploads pass through the real Laravel route and service.
import test from 'node:test';
import assert from 'node:assert/strict';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

test('real Laravel browser uploads preserve all three editable OCR values', {
    skip: !process.env.BP_LARAVEL_BROWSER_URL || !process.env.BP_REAL_CASES_JSON,
}, async t => {
    const origin = new URL(process.env.BP_LARAVEL_BROWSER_URL).origin;
    assert.ok(['127.0.0.1', 'localhost'].includes(new URL(origin).hostname));
    const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright');
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    try {
        const page = await browser.newPage();
        const errors = [], unexpectedPosts = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => {
            const request = route.request(), url = new URL(request.url());
            if (url.origin !== origin) return route.abort();
            if (request.method() === 'POST' && url.pathname !== '/my-health/blood-pressure-ocr') {
                unexpectedPosts.push(url.pathname);
                return route.abort();
            }
            return route.continue();
        });
        for (const item of JSON.parse(process.env.BP_REAL_CASES_JSON)) {
            await t.test(path.basename(item.image), async () => {
                await page.goto(`${origin}/my-health?type=blood_pressure&add=1`);
                await page.locator('[data-bp-ocr-file]').setInputFiles(item.image);
                const pending = page.waitForResponse(r => new URL(r.url()).pathname === '/my-health/blood-pressure-ocr');
                await page.locator('[data-bp-ocr-scan]').click();
                const response = await pending;
                assert.equal(response.status(), 200);
                assert.deepEqual(await response.json(), { success: true, ...item.expected, needs_review: true });
                await page.waitForFunction(() => !document.querySelector('[data-bp-ocr-scan]').disabled);
                const actual = await page.locator('#value_primary, #value_secondary, #bp_ocr_pulse').evaluateAll(inputs => inputs.map(input => input.value));
                assert.deepEqual(actual, Object.values(item.expected).map(value => value === null ? '' : String(value)));
                const pulse = page.locator('#bp_ocr_pulse');
                assert.equal(await pulse.getAttribute('name'), null);
                await pulse.fill('101');
                await page.getByRole('button', { name: 'Check Reading', exact: true }).click();
                assert.match(await page.locator('[data-bp-review-pulse]').textContent(), /above the typical adult resting range/);
                await pulse.fill('');
                await page.getByRole('button', { name: 'Check Reading', exact: true }).click();
                assert.match(await page.locator('[data-bp-review-pulse]').textContent(), /No pulse reading is available/);
                assert.equal(await page.locator('#value_primary').inputValue(), String(item.expected.systolic));
                assert.equal(await page.locator('#value_secondary').inputValue(), String(item.expected.diastolic));
                assert.equal(await page.locator('#value_primary').evaluate(input => [...new FormData(input.form).keys()].some(key => /pulse/i.test(key))), false);
            });
        }
        assert.deepEqual(unexpectedPosts, []);
        assert.deepEqual(errors, []);
    } finally {
        await browser.close();
    }
});

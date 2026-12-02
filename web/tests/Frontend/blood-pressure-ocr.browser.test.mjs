// Render actual Blade fixtures with BP_BROWSER_FIXTURES and BloodPressureOcrTest.
import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

test('BP OCR pulse autofill, temporary reading review and explicit Save', async t => {
    assert.ok(process.env.BP_BROWSER_FIXTURES, 'Set BP_BROWSER_FIXTURES to PHPUnit HTML fixtures.');
    const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright');
    const root = fileURLToPath(new URL('../../', import.meta.url));
    let origin;
    const server = createServer(async (req, res) => {
        try {
            const pathname = new URL(req.url, origin).pathname;
            if (pathname === '/my-health/blood-pressure-ocr' && process.env.BP_FLASK_URL) {
                const chunks = [];
                for await (const chunk of req) chunks.push(chunk);
                const upstream = await fetch(`${process.env.BP_FLASK_URL}/ocr/blood-pressure`, {
                    method: 'POST', headers: { 'Content-Type': req.headers['content-type'] }, body: Buffer.concat(chunks),
                });
                res.writeHead(upstream.status, { 'Content-Type': 'application/json' });
                return res.end(await upstream.text());
            }
            if (pathname === '/blood-pressure-ocr.js') {
                res.setHeader('Content-Type', 'application/javascript');
                return res.end(await readFile(path.join(root, 'resources/js/blood-pressure-ocr.js')));
            }
            if (pathname === '/blood-pressure-policy.js') {
                res.setHeader('Content-Type', 'application/javascript');
                return res.end(await readFile(path.join(root, 'resources/js/blood-pressure-policy.js')));
            }
            if (pathname === '/blood-pressure-validation.js') {
                res.setHeader('Content-Type', 'application/javascript');
                return res.end(await readFile(path.join(root, 'resources/js/blood-pressure-validation.js')));
            }
            if (['/blood_pressure.html', '/weight.html'].includes(pathname)) {
                let html = await readFile(path.join(process.env.BP_BROWSER_FIXTURES, pathname.slice(1)), 'utf8');
                html = html.replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, '');
                html = html.replace(/https?:\/\/(?:localhost|127\.0\.0\.1)(?::\d+)?/g, origin);
                res.setHeader('Content-Type', 'text/html');
                return res.end(html.replace('</body>', '<script type="module" src="/blood-pressure-ocr.js"></script><script type="module" src="/blood-pressure-validation.js"></script></body>'));
            }
            const target = path.resolve(root, 'public', '.' + pathname);
            if (!target.startsWith(path.join(root, 'public') + path.sep)) throw new Error('Outside fixture root');
            res.setHeader('Content-Type', target.endsWith('.css') ? 'text/css' : 'application/octet-stream');
            res.end(await readFile(target));
        } catch { res.writeHead(404).end(); }
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    origin = `http://127.0.0.1:${server.address().port}`;
    let browser;
    try {
        browser = await chromium.launch({ channel: process.env.BP_BROWSER_CHANNEL || 'chrome', headless: true });
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        const good = { success: true, systolic: 129, diastolic: 75, pulse: 82, needs_review: true };
        let result = good, code = 200, requests = 0, pending, release;
        await page.route('**/my-health/blood-pressure-ocr', async route => {
            requests += 1;
            assert.match(route.request().headers()['content-type'], /multipart\/form-data/);
            assert.ok(route.request().headers()['x-csrf-token']);
            if (pending) await pending;
            if (code === 0) return route.abort('connectionrefused');
            await route.fulfill({ status: code, contentType: 'application/json', body: JSON.stringify(result) }).catch(() => {});
        });
        const png = { name: 'monitor.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0x8AAAAASUVORK5CYII=', 'base64') };
        const upload = file => page.locator('[data-bp-ocr-file]').setInputFiles(file);
        const scan = () => page.locator('[data-bp-ocr-scan]').click();
        const done = () => page.waitForFunction(() => !document.querySelector('[data-bp-ocr-scan]').disabled);
        const values = () => page.locator('#value_primary, #value_secondary').evaluateAll(fields => fields.map(f => f.value));
        const pulse = page.locator('#bp_ocr_pulse');
        const check = () => page.getByRole('button', { name: 'Check Reading', exact: true }).click();
        const review = page.locator('[data-bp-reading-review]');
        await page.goto(`${origin}/blood_pressure.html`);
        const filename = page.locator('[data-measurement-upload-filename]');
        const removeImage = page.getByRole('button', { name: 'Remove selected image' });
        await page.evaluate(() => {
            window.bpEvents = [];
            for (const id of ['value_primary', 'value_secondary', 'bp_ocr_pulse']) {
                for (const type of ['input', 'change']) document.getElementById(id).addEventListener(type, () => window.bpEvents.push(`${id}:${type}`));
            }
            document.getElementById('value_primary').form.addEventListener('submit', e => { e.preventDefault(); window.bpSubmitted = new FormData(e.target); });
        });
        await scan(); assert.equal(requests, 0);
        await upload(png);
        assert.equal(await filename.textContent(), 'monitor.png');
        assert.equal(await removeImage.isEnabled(), true);
        await page.locator('[data-bp-ocr-preview]').waitFor({ state: 'visible' });
        await page.fill('#value_primary', '111'); await page.fill('#value_secondary', '66');
        await removeImage.click();
        assert.equal(await page.locator('[data-bp-ocr-file]').inputValue(), '');
        assert.equal(await filename.textContent(), 'No image selected');
        assert.equal(await page.locator('[data-bp-ocr-preview]').isVisible(), false);
        assert.deepEqual(await values(), ['111', '66']);
        assert.equal(await page.evaluate(() => !!window.bpSubmitted), false);
        await upload(png);
        assert.equal(await filename.textContent(), 'monitor.png');
        await page.locator('[data-bp-ocr-preview]').waitFor({ state: 'visible' });
        await page.fill('#value_primary', '111'); await page.fill('#value_secondary', '66');
        await scan(); await done();
        assert.deepEqual(await values(), ['129', '75']);
        assert.equal(await pulse.inputValue(), '82');
        assert.equal(await pulse.getAttribute('name'), null);
        assert.equal(await pulse.getAttribute('required'), null);
        assert.equal(await page.locator('[data-bp-ocr-review]').count(), 0);
        assert.match(await page.locator('[data-bp-ocr-status]').textContent(), /Review and edit.*Nothing has been saved/);
        assert.equal(await page.evaluate(() => !!window.bpSubmitted), false);
        assert.ok((await page.evaluate(() => window.bpEvents)).includes('value_secondary:change'));
        assert.ok((await page.evaluate(() => window.bpEvents)).includes('bp_ocr_pulse:change'));

        const beforeChecks = requests;
        for (const [value, expected] of [
            ['59', 'below the typical adult resting range'],
            ['60', 'within the typical resting range for most adults'],
            ['70', 'within the typical resting range for most adults'],
            ['100', 'within the typical resting range for most adults'],
            ['101', 'above the typical adult resting range'],
            ['', 'No pulse reading is available for comparison'],
        ]) {
            await t.test(`pulse ${value || 'unavailable'} review`, async () => {
                await pulse.fill(value);
                await check();
                assert.equal(await review.isVisible(), true);
                assert.ok((await page.locator('[data-bp-review-pulse]').textContent()).includes(expected));
                assert.match(await page.locator('[data-bp-review-pressure]').textContent(), /129.*75/);
                assert.equal(requests, beforeChecks);
                assert.equal(await page.evaluate(() => !!window.bpSubmitted), false);
            });
        }
        for (const value of ['abc', '-1', '0', '70.5', '1e2', 'Infinity', '9007199254740992']) {
            await t.test(`invalid pulse ${value} is not classified`, async () => {
                await pulse.fill(value);
                assert.equal(await review.isVisible(), false);
                assert.equal(await page.locator('[data-bp-check-status]').isVisible(), true);
                await check();
                assert.match(await page.locator('[data-bp-review-pulse]').textContent(), /positive whole-number pulse/);
                assert.equal(await page.locator('[data-bp-review-pressure]').textContent(), '');
                assert.equal(await page.evaluate(() => document.getElementById('bp_ocr_pulse').validity.valid), true);
            });
        }
        await pulse.fill('70'); await check();
        for (const id of ['value_primary', 'value_secondary', 'bp_ocr_pulse']) {
            await t.test(`editing ${id} invalidates the review`, async () => {
                const input = page.locator(`#${id}`);
                const original = await input.inputValue();
                await input.fill(String(Number(original) + 1));
                assert.equal(await review.isVisible(), false);
                assert.match(await page.locator('[data-bp-check-status]').textContent(), /Check Reading again/);
                await check();
                assert.equal(await review.isVisible(), true);
                assert.equal(await page.locator('[data-bp-check-status]').isVisible(), false);
                await input.fill(original); await check();
            });
        }
        for (const [id, value] of [['value_primary', ''], ['value_secondary', ''], ['value_primary', '261'], ['value_secondary', '39']]) {
            await t.test(`invalid ${id} ${value || 'empty'} prevents a misleading review`, async () => {
                const input = page.locator(`#${id}`);
                const original = await input.inputValue();
                await input.fill(value); await check();
                assert.match(await page.locator('[data-bp-review-pressure]').textContent(), /Enter valid Systolic values from 60 to 260.*Diastolic values from 40 to 215/);
                assert.equal(await page.locator('[data-bp-review-pulse]').textContent(), '');
                await input.fill(original);
            });
        }
        for (const optional of [{ pulse: null }, { pulse: undefined }, { pulse: 'unreadable' }]) {
            await t.test(`optional OCR pulse ${String(optional.pulse)} leaves the field blank`, async () => {
                await pulse.fill('105');
                result = { ...good, ...optional };
                await scan(); await done();
                assert.deepEqual(await values(), ['129', '75']);
                assert.equal(await pulse.inputValue(), '');
                assert.match(await page.locator('[data-bp-ocr-status]').textContent(), /Blood pressure readings were recognised\. Pulse could not be read\. Please enter Pulse manually/);
                assert.doesNotMatch(await page.locator('[data-bp-ocr-status]').textContent(), /Blood pressure and Pulse readings were recognised/);
            });
        }
        await t.test('reported 118/78/null response is clearly presented as partial recognition', async () => {
            result = { success: true, systolic: 118, diastolic: 78, pulse: null, needs_review: true };
            await scan(); await done();
            assert.deepEqual(await values(), ['118', '78']);
            assert.equal(await pulse.inputValue(), '');
            assert.match(await page.locator('[data-bp-ocr-status]').textContent(), /Pulse could not be read/);
            await check();
            assert.match(await page.locator('[data-bp-review-pulse]').textContent(), /No pulse reading is available/);
            await pulse.fill('70'); await check();
            assert.match(await page.locator('[data-bp-review-pulse]').textContent(), /within the typical resting range/);
            assert.equal(await page.evaluate(() => !!window.bpSubmitted), false);
        });
        result = good;
        await t.test('new OCR values invalidate the previous review', async () => {
            await check();
            assert.equal(await review.isVisible(), true);
            await scan(); await done();
            assert.equal(await review.isVisible(), false);
            assert.equal(await pulse.inputValue(), '82');
        });
        await page.fill('#value_primary', '130'); await page.fill('#value_secondary', '76');
        await pulse.fill('70');
        for (const failure of [[422, { success: false }], [503, { success: false }], [200, null], [0, null], [200, { ...good, diastolic: '75' }], [200, { ...good, needs_review: false }]]) {
            [code, result] = failure;
            await scan(); await done();
            assert.deepEqual(await values(), ['130', '76']);
            assert.equal(await pulse.inputValue(), '70');
        }
        const before = requests;
        for (const file of [{ name: 'bad.gif', mimeType: 'image/gif', buffer: Buffer.from('GIF89a') }, { ...png, buffer: Buffer.alloc(2 * 1024 * 1024 + 1) }]) {
            await upload(file); await scan(); assert.equal(requests, before);
            assert.equal(await page.locator('[data-bp-ocr-preview]').isVisible(), false);
        }
        [code, result] = [200, good];
        await upload(png);
        pending = new Promise(resolve => { release = resolve; });
        await scan();
        assert.equal(await page.locator('[data-bp-ocr]').getAttribute('aria-busy'), 'true');
        await page.fill('#value_primary', '140');
        release(); pending = null; await done();
        assert.deepEqual(await values(), ['140', '76']);
        assert.match(await page.locator('[data-bp-ocr-status]').textContent(), /entries were kept/);
        pending = new Promise(resolve => { release = resolve; });
        await scan(); await page.waitForTimeout(100);
        await pulse.fill('101');
        release(); pending = null; await done();
        assert.deepEqual(await values(), ['140', '76']);
        assert.equal(await pulse.inputValue(), '101');
        pending = new Promise(resolve => { release = resolve; });
        await scan(); await page.waitForTimeout(100);
        await upload({ ...png, name: 'replacement.png' });
        release(); pending = null; await done();
        assert.deepEqual(await values(), ['140', '76']);
        if (process.env.BP_REAL_IMAGE && process.env.BP_FLASK_URL) {
            const expected = JSON.parse(process.env.BP_REAL_EXPECTED_JSON || '{"systolic":129,"diastolic":75,"pulse":82}');
            const cases = JSON.parse(process.env.BP_REAL_CASES_JSON || JSON.stringify([{ image: process.env.BP_REAL_IMAGE, expected }]));
            await page.unroute('**/my-health/blood-pressure-ocr');
            for (const item of cases) {
                await t.test(`real photo ${path.basename(item.image)} fills the current three readings`, async () => {
                    const expected = item.expected;
                    await upload(item.image); await scan(); await done();
                    assert.deepEqual(await values(), [String(expected.systolic), String(expected.diastolic)]);
                    assert.equal(await pulse.inputValue(), expected.pulse === null ? '' : String(expected.pulse));
                    if (expected.pulse !== null) {
                        await check();
                        const text = expected.pulse < 60 ? 'below the typical adult resting range'
                            : expected.pulse > 100 ? 'above the typical adult resting range' : 'within the typical resting range';
                        assert.ok((await page.locator('[data-bp-review-pulse]').textContent()).includes(text));
                    } else {
                        assert.match(await page.locator('[data-bp-ocr-status]').textContent(), /Pulse could not be read/);
                        await check();
                        assert.match(await page.locator('[data-bp-review-pulse]').textContent(), /No pulse reading is available/);
                    }
                });
            }
        }
        await pulse.fill('101'); await check();
        for (const width of [320, 390, 768, 1024, 1440]) {
            await page.setViewportSize({ width, height: 1000 });
            assert.equal(await page.locator('[data-bp-ocr]').evaluate(e => e.scrollWidth <= e.clientWidth + 1), true);
            assert.equal(await review.evaluate(e => e.scrollWidth <= e.clientWidth + 1), true);
            if (width === 320 && process.env.BP_REVIEW_MOBILE_SCREENSHOT) await page.locator('.bp-reading-check').screenshot({ path: process.env.BP_REVIEW_MOBILE_SCREENSHOT });
        }
        if (process.env.BP_BROWSER_SCREENSHOT) await page.locator('[data-bp-ocr]').screenshot({ path: process.env.BP_BROWSER_SCREENSHOT });
        if (process.env.BP_REVIEW_SCREENSHOT) await page.locator('.health-update-form-grid').screenshot({ path: process.env.BP_REVIEW_SCREENSHOT });
        // Invalid optional text must neither block Save nor enter FormData.
        await pulse.fill('unreadable');
        await page.fill('#value_primary', '131'); await page.fill('#value_secondary', '77');
        await page.fill('#measured_date', await page.locator('#measured_date').getAttribute('max'));
        await page.fill('#measured_time', '00:00');
        await page.locator('button[type="submit"]').filter({ hasText: 'Save measurement' }).click();
        assert.deepEqual(await page.evaluate(() => ['value_primary', 'value_secondary'].map(k => window.bpSubmitted?.get(k))), ['131', '77']);
        assert.equal(await page.evaluate(() => [...window.bpSubmitted.keys()].some(k => /pulse|review/i.test(k))), false);
        await page.goto(`${origin}/weight.html`);
        assert.equal(await page.locator('[data-bp-ocr-file]').count(), 0);
        assert.equal(await pulse.count(), 0);
        assert.equal(await page.locator('[data-bp-check-reading]').count(), 0);
        assert.deepEqual(errors, []);
    } finally {
        await browser?.close();
        await new Promise(resolve => server.close(resolve));
    }
});

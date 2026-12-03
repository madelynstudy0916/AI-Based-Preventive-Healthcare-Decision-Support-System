// Uses real Blade fixtures rendered by OximeterTest; OCR HTTP results are stubbed.
// These are interaction tests, not recognition accuracy measurements.
import test from 'node:test';
import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

test('oximeter preview, editable temporary autofill and scan races', async () => {
    assert.ok(process.env.OXIMETER_BROWSER_FIXTURES, 'Render OximeterTest with OXIMETER_BROWSER_FIXTURES first.');
    const { chromium } = await import(process.env.PLAYWRIGHT_MODULE ? pathToFileURL(process.env.PLAYWRIGHT_MODULE).href : 'playwright');
    const root = fileURLToPath(new URL('../../', import.meta.url));
    let origin;
    const server = createServer(async (req, res) => {
        try {
            const pathname = new URL(req.url, origin).pathname;
            if (pathname === '/my-health/oximeter-ocr' && process.env.OXIMETER_FLASK_URL) {
                const chunks = [];
                for await (const chunk of req) chunks.push(chunk);
                const response = await fetch(`${process.env.OXIMETER_FLASK_URL}/ocr/pulse-oximeter`, {
                    method: 'POST', headers: { 'Content-Type': req.headers['content-type'] }, body: Buffer.concat(chunks),
                });
                res.writeHead(response.status, { 'Content-Type': 'application/json' });
                return res.end(await response.text());
            }
            if (pathname === '/oximeter-ocr.js') {
                res.setHeader('Content-Type', 'application/javascript');
                return res.end(await readFile(path.join(root, 'resources/js/oximeter-ocr.js')));
            }
            if (/^\/(heart_rate|oxygen_saturation|blood_pressure|weight)\.html$/.test(pathname)) {
                const html = (await readFile(path.join(process.env.OXIMETER_BROWSER_FIXTURES, pathname.slice(1)), 'utf8'))
                    .replace(/<script\b[^>]*>[\s\S]*?<\/script>/gi, '')
                    .replace(/https?:\/\/(?:localhost|127\.0\.0\.1)(?::\d+)?/g, origin);
                res.setHeader('Content-Type', 'text/html; charset=utf-8');
                return res.end(html.replace('</body>', '<script type="module" src="/oximeter-ocr.js"></script></body>'));
            }
            const target = path.resolve(root, 'public', '.' + pathname);
            if (!target.startsWith(path.join(root, 'public') + path.sep)) throw new Error('Outside public');
            res.setHeader('Content-Type', target.endsWith('.css') ? 'text/css' : 'application/octet-stream');
            res.end(await readFile(target));
        } catch { res.writeHead(404).end(); }
    });
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    origin = `http://127.0.0.1:${server.address().port}`;
    let browser;
    try {
        browser = await chromium.launch({ channel: process.env.BROWSER_CHANNEL || 'chrome', headless: true });
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
        let result = { success: true, needs_review: true, pulse_rate: 78, oxygen_saturation: 97 };
        let code = 200, requests = 0, release, delay;
        await page.route('**/my-health/oximeter-ocr', async route => {
            requests += 1;
            assert.match(route.request().headers()['content-type'], /multipart\/form-data/);
            assert.ok(route.request().headers()['x-csrf-token']);
            if (delay) await delay;
            await route.fulfill({ status: code, contentType: 'application/json', body: JSON.stringify(result) }).catch(() => {});
        });
        await page.goto(`${origin}/heart_rate.html`);
        await page.evaluate(() => {
            window.savedForms = [];
            document.getElementById('value_primary').form.addEventListener('submit', event => {
                event.preventDefault();
                window.savedForms.push(Object.fromEntries(new FormData(event.target)));
            });
        });
        const pulse = page.locator('#value_primary'), oxygen = page.locator('#oxygen_saturation');
        const scan = page.locator('[data-oximeter-scan]');
        assert.equal(await page.locator('#save_oxygen_saturation').count(), 0);
        const status = page.locator('[data-oximeter-status]');
        const file = { name: 'device.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0x8AAAAASUVORK5CYII=', 'base64') };
        const upload = () => page.locator('[data-oximeter-file]').setInputFiles(file);
        const done = () => page.waitForFunction(() => !document.querySelector('[data-oximeter-scan]').disabled);
        const filename = page.locator('[data-measurement-upload-filename]');
        const removeImage = page.getByRole('button', { name: 'Remove selected image' });
        await pulse.fill('77'); await oxygen.fill('96');
        await upload();
        assert.equal(await filename.textContent(), 'device.png');
        assert.equal(await removeImage.isEnabled(), true);
        await page.locator('[data-oximeter-preview]').waitFor({ state: 'visible' });
        await removeImage.click();
        assert.equal(await page.locator('[data-oximeter-file]').inputValue(), '');
        assert.equal(await filename.textContent(), 'No image selected');
        assert.equal(await page.locator('[data-oximeter-preview]').isVisible(), false);
        assert.equal(await pulse.inputValue(), '77');
        assert.equal(await oxygen.inputValue(), '96');
        assert.equal(await page.evaluate(() => window.savedForms.length), 0);
        await upload();
        assert.equal(await filename.textContent(), 'device.png');
        await page.locator('[data-oximeter-preview]').waitFor({ state: 'visible' });
        await scan.click(); await done();
        assert.equal(await pulse.inputValue(), '78');
        assert.equal(await oxygen.inputValue(), '97');
        assert.match(await status.textContent(), /Nothing has been saved/);
        assert.equal(await page.evaluate(() => window.savedForms.length), 0);

        await pulse.fill('79'); await oxygen.fill('96');
        await oxygen.fill('95');
        await page.locator('#measured_date').fill('2026-11-30');
        await page.locator('#measured_time').fill('11:00');
        await page.locator('button[type="submit"]').filter({ hasText: 'Save measurement' }).click();
        const saved = await page.evaluate(() => window.savedForms);
        assert.equal(saved.length, 1);
        assert.equal(saved[0].value_primary, '79');
        assert.equal(Object.hasOwn(saved[0], 'oxygen_saturation'), false);
        assert.equal(Object.hasOwn(saved[0], 'save_oxygen_saturation'), false);
        assert.equal(saved[0].measurement_type, 'heart_rate');
        if (process.env.OXIMETER_FORM_SCREENSHOT) await page.locator('#value_primary').evaluate(e => e.form.scrollIntoView());
        if (process.env.OXIMETER_FORM_SCREENSHOT) await page.locator('form').filter({ has: pulse }).screenshot({ path: process.env.OXIMETER_FORM_SCREENSHOT });

        result = { ...result, pulse_rate: 124, oxygen_saturation: 92 };
        await scan.click(); await done();
        assert.equal(await pulse.inputValue(), '124');
        assert.equal(await oxygen.inputValue(), '92');
        result = { ...result, pulse_rate: 81, oxygen_saturation: null };
        await scan.click(); await done();
        assert.equal(await pulse.inputValue(), '81');
        assert.equal(await oxygen.inputValue(), '');
        assert.match(await status.textContent(), /SpO₂ could not be read/);
        result = { ...result, pulse_rate: null, oxygen_saturation: 98 };
        await scan.click(); await done();
        assert.equal(await pulse.inputValue(), '');
        assert.equal(await oxygen.inputValue(), '98');
        assert.match(await status.textContent(), /PR could not be read/);

        await pulse.fill('80'); await oxygen.fill('96');
        code = 503;
        await scan.click(); await done();
        assert.equal(await pulse.inputValue(), '80');
        assert.equal(await oxygen.inputValue(), '96');
        assert.match(await status.textContent(), /entries were kept/);
        code = 200;
        result = { ...result, pulse_rate: 120, oxygen_saturation: 99 };
        delay = new Promise(resolve => { release = resolve; });
        await scan.click();
        await pulse.fill('83');
        release(); await done(); delay = undefined;
        assert.equal(await pulse.inputValue(), '83');
        assert.equal(await oxygen.inputValue(), '96');
        assert.match(await status.textContent(), /entries changed/);

        await page.locator('[data-oximeter-file]').setInputFiles({ name: 'bad.txt', mimeType: 'text/plain', buffer: Buffer.from('bad') });
        assert.equal(await page.locator('[data-oximeter-preview]').isVisible(), false);
        const before = requests;
        await scan.click();
        assert.equal(requests, before);
        assert.equal(await pulse.inputValue(), '83');
        await upload();
        for (const width of [320, 390, 768, 1024, 1440]) {
            await page.setViewportSize({ width, height: 1000 });
            assert.equal(await page.locator('[data-oximeter-ocr]').evaluate(e => e.scrollWidth <= e.clientWidth + 1), true);
        }
        await page.setViewportSize({ width: 780, height: 1000 });
        await page.evaluate(() => { document.documentElement.dataset.theme = 'dark'; document.body.style.zoom = '2'; });
        assert.equal(await page.locator('[data-oximeter-ocr]').evaluate(e => e.scrollWidth <= e.clientWidth + 1), true);
        await page.evaluate(() => { document.body.style.zoom = ''; });
        if (process.env.OXIMETER_SCREENSHOT) await page.locator('[data-oximeter-ocr]').screenshot({ path: process.env.OXIMETER_SCREENSHOT });
        if (process.env.OXIMETER_PHOTO_DIR && process.env.OXIMETER_FLASK_URL) {
            await page.unroute('**/my-health/oximeter-ocr');
            for (const [name, expectedPr, expectedOxygen] of [
                ['1_61wjDvbIGDL_desktop.webp', 73, 96], ['s-l1600.webp', 77, 97],
                ['images (3).jpg', 86, 98], ['2685477353_max.jpg', 75, 98],
            ]) {
                const beforeSaves = await page.evaluate(() => window.savedForms.length);
                await page.locator('[data-oximeter-file]').setInputFiles(path.join(process.env.OXIMETER_PHOTO_DIR, name));
                const pending = page.waitForResponse(r => new URL(r.url()).pathname === '/my-health/oximeter-ocr');
                await scan.click();
                const response = await pending;
                assert.equal(response.status(), 200, name);
                const payload = await response.json();
                assert.deepEqual(payload, { success: true, needs_review: true, pulse_rate: expectedPr, oxygen_saturation: expectedOxygen }, name);
                await done();
                assert.equal(await pulse.inputValue(), String(expectedPr), name);
                assert.equal(await oxygen.inputValue(), String(expectedOxygen), name);
                assert.equal(await page.evaluate(() => window.savedForms.length), beforeSaves, 'scan never submits Save');
                await pulse.fill(String(expectedPr + 1));
                await oxygen.fill(String(expectedOxygen - 1));
                await page.locator('button[type="submit"]').filter({ hasText: 'Save measurement' }).click();
                const form = await page.evaluate(() => window.savedForms.at(-1));
                assert.equal(form.value_primary, String(expectedPr + 1));
                assert.equal(Object.hasOwn(form, 'oxygen_saturation'), false);
                assert.equal(Object.hasOwn(form, 'save_oxygen_saturation'), false);
                console.log(JSON.stringify({ image: name, flask: payload, fieldsEditable: true, oxygenSubmitted: false }));
            }
        }
        for (const type of ['blood_pressure', 'weight']) {
            await page.goto(`${origin}/${type}.html`);
            assert.equal(await page.locator('[data-oximeter-file]').count(), 0);
        }
        assert.deepEqual(errors, []);
    } finally {
        if (browser) await browser.close();
        await new Promise(resolve => server.close(resolve));
    }
});

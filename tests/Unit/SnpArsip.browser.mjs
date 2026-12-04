import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { extname, join } from 'node:path';
import puppeteer from 'puppeteer';

let input = '';
for await (const chunk of process.stdin) input += chunk;
const { url: source, html } = JSON.parse(input);
const updatePath = new URL(source).pathname.replace(/\/butir\/tambah$/, '');
const mime = { '.css': 'text/css', '.js': 'text/javascript', '.png': 'image/png', '.woff2': 'font/woff2' };
const executablePath = [
    process.env.PUPPETEER_EXECUTABLE_PATH,
    await puppeteer.executablePath().catch(() => undefined),
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
].find(path => path && existsSync(path));
const browser = await puppeteer.launch({ headless: true, executablePath });

const errors = [];
const diagnostics = [];
try {
    const page = await browser.newPage();
    page.setDefaultTimeout(12000);
    let submitted;
    page.on('pageerror', error => errors.push(error.message));
    page.on('console', message => {
        if (message.text().includes('Alpine') || message.type() === 'error') diagnostics.push(message.text());
    });
    page.on('requestfailed', request => {
        if (request.resourceType() === 'script' || request.resourceType() === 'stylesheet') {
            diagnostics.push(request.url() + ' ' + request.failure()?.errorText);
        }
    });
    await page.setRequestInterception(true);
    page.on('request', request => {
        const url = new URL(request.url());
        if (request.url() === source) {
            return request.respond({ contentType: 'text/html; charset=utf-8', body: html });
        }
        if (url.pathname === updatePath && request.method() === 'PATCH') {
            submitted = JSON.parse(request.postData());
            return request.respond({ contentType: 'application/json', body: JSON.stringify({ redirect: source }) });
        }
        const asset = /^\/build\/assets\/([\w.-]+)$/.exec(url.pathname)?.[1];
        if (asset && mime[extname(asset)]) {
            const file = join('public/build/assets', asset);
            if (existsSync(file)) return request.respond({ contentType: mime[extname(asset)], body: readFileSync(file) });
        }
        return request.abort();
    });

    const clickElement = async element => {
        await element.evaluate(node => node.scrollIntoView({ block: 'center', behavior: 'instant' }));
        await page.waitForFunction(node => {
            const bounds = node.getBoundingClientRect();
            return node.contains(document.elementFromPoint(bounds.left + bounds.width / 2, bounds.top + bounds.height / 2));
        }, {}, element);
        await element.click();
    };
    const click = async (selector, text) => {
        const handle = await page.waitForFunction((selector, text) =>
            [...document.querySelectorAll(selector)].find(element =>
                element.getClientRects().length && element.textContent.trim().startsWith(text)), {}, selector, text);
        await clickElement(handle.asElement());
        await handle.dispose();
    };
    const typeIn = async (scope, label, value) => {
        const selector = '[contenteditable="true"][aria-label="' + label + '"]';
        const editor = await scope.waitForSelector(selector, { visible: true });
        await editor.type(value);
    };
    const fillDate = (selector, date) => page.$eval(selector, (field, value) => {
        field.value = value;
        field.dispatchEvent(new Event('input', { bubbles: true }));
    }, date);

    const roundPicker = 'select[x-model="selectedRoundKey"]';
    const letterNumber = 'input[x-model="response.nomor_surat_direksi"]';
    const waitForRound = text => page.waitForFunction((selector, label) => {
        const select = document.querySelector(selector);
        return select?.selectedOptions[0]?.textContent === label;
    }, {}, roundPicker, text);

    await page.setViewport({ width: 1240, height: 960 });
    await page.goto(source, { waitUntil: 'load' });
    const main = await page.waitForSelector('[data-snp-archive]');
    await typeIn(main, 'Isi Butir SNP', 'Butir pertama');

    await click('button', 'Riwayat Butir');
    await waitForRound('Tanggapan Awal');
    await page.waitForSelector('input[x-model="round.mulai"]', { visible: true });
    assert.deepEqual(await main.$$eval('input[x-model="round.mulai"], input[x-model="round.batas"]', nodes => nodes.map(node => node.value)), ['', '']);
    await fillDate('input[x-model="round.mulai"]', '2022-07-08');
    const tabs = '[aria-label="Bagian riwayat"] button';
    assert.deepEqual(await main.$$eval(tabs, buttons => buttons.map(button => button.textContent.trim())), ['Tanggapan Awal', 'Reviu']);
    assert.equal(await main.$('select[x-model="response.unit_kerja_id"]'), null);
    assert.equal(await main.$('select[x-model="responseKey"]'), null);
    await typeIn(main, 'Tanggapan Awal', 'Tanggapan historis');
    await fillDate('input[x-model="response.tanggal_surat_direksi"]', '2022-07-12');
    await page.type(letterNumber, 'DIR/TANGGAPAN/22');
    await click(tabs, 'Reviu');
    await typeIn(main, 'Hasil Reviu', 'Catatan reviu arsip');

    await click('button', '+ Tambah Putaran');
    await waitForRound('Putaran 1');
    const followUpNumber = await page.waitForFunction(selector =>
        [...document.querySelectorAll(selector)].find(field => field.getClientRects().length), {}, letterNumber);
    await followUpNumber.asElement().type('DIR/PUTARAN/22');
    await followUpNumber.dispose();
    await typeIn(main, 'Isi Tindak Lanjut', 'Perbaikan historis');

    await click('button', '+ Tambah Putaran');
    await waitForRound('Putaran 2');
    assert.equal(await main.$eval(roundPicker, field => field.options.length), 3);
    assert.equal(await main.$$eval('input[type="number"]', fields => fields.filter(field => field.getClientRects().length).length), 0);
    assert.equal(await main.$('input[x-model="round.nomor_surat_direksi"]'), null);
    await page.waitForFunction(selector =>
        [...document.querySelectorAll(selector)].filter(field => field.getClientRects().length).length === 1, {}, letterNumber);

    await page.setViewport({ width: 375, height: 850 });
    const fits = await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth);
    assert.equal(fits, true, 'Arsip form should fit a mobile viewport');
    if (process.env.SNP_ARCHIVE_QA_SCREENSHOT) {
        await page.screenshot({ path: process.env.SNP_ARCHIVE_QA_SCREENSHOT, fullPage: true });
    }
    await click(tabs, 'Reviu');
    await page.waitForFunction(selector =>
        [...document.querySelectorAll(selector)].every(field => !field.getClientRects().length), {}, letterNumber);

    await Promise.all([page.waitForNavigation(), click('button[type=submit]', 'Simpan dan Tambah Butir')]);
    assert.ok(submitted);
    assert.equal(submitted.lanjut, 'butir_baru');
    const [butir] = submitted.butir;
    assert.equal(submitted.butir.length, 1);
    assert.match(butir.butir_snp, /Butir pertama/);
    const [initial, first, second] = submitted.putaran;
    assert.equal(initial.mulai, '2022-07-08');
    assert.equal(initial.batas, null);
    const initialHistory = initial.riwayat[butir.key];
    assert.equal(initialHistory.isian.length, 1);
    assert.match(initialHistory.isian[0].isi, /Tanggapan historis/);
    assert.equal(initialHistory.isian[0].unit_kerja_id, null);
    assert.equal(initialHistory.isian[0].tanggal_surat_direksi, '2022-07-12');
    assert.equal(initialHistory.kompilasi, undefined);
    assert.match(initialHistory.reviu.hasil_review, /Catatan reviu arsip/);
    assert.equal(first.nomor_putaran, undefined);
    assert.equal(second.nomor_putaran, undefined);
    assert.equal(first.nomor_surat_direksi, undefined);
    assert.equal(first.riwayat[butir.key].isian.length, 1);
    assert.equal(first.riwayat[butir.key].isian[0].nomor_surat_direksi, 'DIR/PUTARAN/22');
    assert.match(first.riwayat[butir.key].isian[0].isi, /Perbaikan historis/);
    assert.deepEqual(errors, []);
    process.stdout.write(JSON.stringify(submitted));
} catch (error) {
    if (errors.length || diagnostics.length) console.error([...errors, ...diagnostics].join('\n'));
    throw error;
} finally {
    await browser.close();
}

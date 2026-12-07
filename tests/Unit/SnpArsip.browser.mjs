import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { extname, join } from 'node:path';
import puppeteer from 'puppeteer';

let input = '';
for await (const chunk of process.stdin) input += chunk;
const { url: source, html, editUrl, editHtml, perekamanUrl, perekamanHtml } = JSON.parse(input);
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
    let deleteRequest;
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
        if (request.url() === editUrl) {
            return request.respond({ contentType: 'text/html; charset=utf-8', body: editHtml });
        }
        if (request.url() === perekamanUrl) {
            return request.respond({ contentType: 'text/html; charset=utf-8', body: perekamanHtml });
        }
        if (url.pathname === '/snp/perekaman/cek-nomor-surat' && request.method() === 'POST') {
            const { nomor_surat: number, arsip } = JSON.parse(request.postData());
            const sourceLabel = arsip ? 'Perekaman SNP' : 'Arsip SNP';
            return request.respond({
                contentType: 'application/json',
                body: JSON.stringify({ message: number === 'B/TERPAKAI' ? 'Nomor surat sudah digunakan di ' + sourceLabel + '.' : null }),
            });
        }
        if (url.pathname === updatePath && request.method() === 'PATCH') {
            submitted = JSON.parse(request.postData());
            return request.respond({ contentType: 'application/json', body: JSON.stringify({ redirect: source }) });
        }
        if (url.pathname === updatePath && request.method() === 'POST') {
            deleteRequest = new URLSearchParams(request.postData());
            return request.respond({ contentType: 'text/html; charset=utf-8', body: 'Arsip dihapus' });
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
    const enterNumber = async (selector, number) => {
        await fillDate(selector, number);
        await page.$eval(selector, field => field.dispatchEvent(new Event('change', { bubbles: true })));
    };
    const checkDuplicate = async (selector, message) => {
        await enterNumber(selector, 'B/TERPAKAI');
        await page.waitForFunction((input, text) => {
            const field = document.querySelector(input);
            const notice = document.getElementById(field?.getAttribute('aria-describedby'));
            return field?.validity.customError && field.validationMessage === text && notice?.innerText === text;
        }, {}, selector, message);
        assert.equal(await page.$eval(selector, field => field.checkValidity()), false);
    };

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
    assert.equal(await main.$('input[x-model="butir.tanggal_terbit"]'), null);
    assert.ok(await main.$$eval('.archive-field', fields => fields.some(field =>
        field.textContent.includes('Tanggal Terbit Butir') && field.textContent.includes('29/06/2022'))));

    await click('button', 'Riwayat Butir');
    await waitForRound('Tanggapan Awal');
    await page.waitForSelector('input[x-model="round.batas"]', { visible: true });
    assert.equal(await main.$('input[x-model="round.mulai"]'), null);
    await fillDate('input[x-model="round.batas"]', '2022-07-23');
    const tabs = '[aria-label="Bagian riwayat"] button';
    assert.deepEqual(await main.$$eval(tabs, buttons => buttons.map(button => button.textContent.trim())), ['Tanggapan Awal', 'Reviu']);
    assert.equal(await main.$('select[x-model="response.unit_kerja_id"]'), null);
    assert.equal(await main.$('select[x-model="responseKey"]'), null);
    await typeIn(main, 'Tanggapan Awal', 'Tanggapan historis');
    await fillDate('input[x-model="response.tanggal_surat_direksi"]', '2022-07-12');
    await page.type(letterNumber, 'DIR/TANGGAPAN/22');
    await click(tabs, 'Reviu');
    const dewasNumber = 'input[x-model="history.reviu.nomor_surat_dewas"]';
    const dewasDate = 'input[x-model="history.reviu.tanggal_surat_dewas"]';
    await page.waitForSelector(dewasNumber, { visible: true });
    assert.equal(await main.$('input[x-model="history.reviu.tanggal_reviu"]'), null);
    await page.type(dewasNumber, 'DEWAS/REVIU/22');
    await fillDate(dewasDate, '2022-07-24');
    await typeIn(main, 'Hasil Reviu', 'Catatan reviu arsip');
    assert.ok(await main.evaluate((root, number, date) => {
        const editor = root.querySelector('[contenteditable="true"][aria-label="Hasil Reviu"]');
        return [number, date].every(selector =>
            root.querySelector(selector).compareDocumentPosition(editor) & Node.DOCUMENT_POSITION_FOLLOWING);
    }, dewasNumber, dewasDate));

    await click('button', '+ Tambah Tindak Lanjut');
    await waitForRound('Tindak Lanjut 1');
    const followUpNumber = await page.waitForFunction(selector =>
        [...document.querySelectorAll(selector)].find(field => field.getClientRects().length), {}, letterNumber);
    await followUpNumber.asElement().type('DIR/PUTARAN/22');
    await followUpNumber.dispose();
    await typeIn(main, 'Isi Tindak Lanjut', 'Perbaikan historis');

    await click('button', '+ Tambah Tindak Lanjut');
    await waitForRound('Tindak Lanjut 2');
    assert.equal(await main.$eval(roundPicker, field => field.options.length), 3);
    assert.equal(await main.$$eval('input[type="number"]', fields => fields.filter(field => field.getClientRects().length).length), 0);
    assert.equal(await main.$('input[x-model="round.nomor_surat_direksi"]'), null);
    await page.waitForFunction(selector =>
        [...document.querySelectorAll(selector)].filter(field => field.getClientRects().length).length === 1, {}, letterNumber);

    await page.setViewport({ width: 375, height: 850 });
    const fits = await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth);
    assert.equal(fits, true, 'Arsip form should fit a mobile viewport');
    await click(tabs, 'Reviu');
    await page.waitForFunction(selector =>
        [...document.querySelectorAll(selector)].every(field => !field.getClientRects().length), {}, letterNumber);
    if (process.env.SNP_ARCHIVE_QA_SCREENSHOT) {
        await page.screenshot({ path: process.env.SNP_ARCHIVE_QA_SCREENSHOT, fullPage: true });
    }

    await Promise.all([page.waitForNavigation(), click('button[type=submit]', 'Simpan dan Tambah Butir')]);
    assert.ok(submitted);
    assert.equal(submitted.lanjut, 'butir_baru');
    const [butir] = submitted.butir;
    assert.equal(submitted.butir.length, 1);
    assert.match(butir.butir_snp, /Butir pertama/);
    const [initial, first, second] = submitted.putaran;
    assert.equal(initial.mulai, null);
    assert.equal(initial.batas, '2022-07-23');
    const initialHistory = initial.riwayat[butir.key];
    assert.equal(initialHistory.isian.length, 1);
    assert.match(initialHistory.isian[0].isi, /Tanggapan historis/);
    assert.equal(initialHistory.isian[0].unit_kerja_id, null);
    assert.equal(initialHistory.isian[0].tanggal_surat_direksi, '2022-07-12');
    assert.equal(initialHistory.kompilasi, undefined);
    assert.match(initialHistory.reviu.hasil_review, /Catatan reviu arsip/);
    assert.equal(initialHistory.reviu.nomor_surat_dewas, 'DEWAS/REVIU/22');
    assert.equal(initialHistory.reviu.tanggal_surat_dewas, '2022-07-24');
    assert.equal(initialHistory.reviu.tanggal_reviu, undefined);
    assert.equal(first.nomor_putaran, undefined);
    assert.equal(second.nomor_putaran, undefined);
    assert.equal(first.nomor_surat_direksi, undefined);
    assert.equal(first.riwayat[butir.key].isian.length, 1);
    assert.equal(first.riwayat[butir.key].isian[0].nomor_surat_direksi, 'DIR/PUTARAN/22');
    assert.match(first.riwayat[butir.key].isian[0].isi, /Perbaikan historis/);

    await page.goto(editUrl, { waitUntil: 'load' });
    const archiveNumber = 'input[x-model="form.surat.nomor_surat"]';
    await checkDuplicate(archiveNumber, 'Nomor surat sudah digunakan di Perekaman SNP.');
    await enterNumber(archiveNumber, 'Arsip sedang diedit');
    await page.waitForFunction(selector => document.querySelector(selector).validity.valid, {}, archiveNumber);
    const trigger = 'button[aria-controls="arsip-hapus-dialog"]';
    const dialog = '#arsip-hapus-dialog';
    const checkbox = dialog + ' input[name="konfirmasi_hapus"]';
    const deleteButton = dialog + ' button[type="submit"]';
    await page.click(trigger);
    await page.waitForSelector(dialog + '[open]', { visible: true });
    assert.equal(await page.$eval(deleteButton, button => button.disabled), true);
    assert.ok(await page.$eval(dialog, element => {
        const bounds = element.getBoundingClientRect();
        return bounds.left >= 0 && bounds.right <= window.innerWidth;
    }));
    await page.click(checkbox);
    await page.waitForSelector(deleteButton + ':enabled');
    await click(dialog + ' button', 'Batal');
    await page.waitForSelector(dialog + '[open]', { hidden: true });
    assert.equal(deleteRequest, undefined);

    await page.click(trigger);
    await page.waitForSelector(dialog + '[open]', { visible: true });
    await page.waitForSelector(deleteButton + ':disabled');
    assert.equal(await page.$eval(checkbox, input => input.checked), false);
    await page.click(checkbox);
    await page.waitForSelector(deleteButton + ':enabled');
    const nativeDialogs = [];
    page.on('dialog', async prompt => {
        nativeDialogs.push(prompt.type());
        await prompt.accept();
    });
    await Promise.all([page.waitForNavigation(), page.click(deleteButton)]);
    assert.equal(deleteRequest?.get('_method'), 'DELETE');
    assert.equal(deleteRequest?.get('konfirmasi_hapus'), '1');
    assert.equal(deleteRequest?.get('versi'), '1');
    assert.ok(deleteRequest?.get('_token'));
    assert.deepEqual(nativeDialogs, []);

    await page.goto(perekamanUrl, { waitUntil: 'load' });
    await click('button', 'Tambah Perekaman');
    await page.waitForSelector('#snp-create-letter-number', { visible: true });
    await checkDuplicate('#snp-create-letter-number', 'Nomor surat sudah digunakan di Arsip SNP.');
    await enterNumber('#snp-create-letter-number', 'B/BARU');
    await page.waitForFunction(() => document.querySelector('#snp-create-letter-number').validity.valid);
    assert.deepEqual(errors, []);
    process.stdout.write(JSON.stringify(submitted));
} catch (error) {
    if (errors.length || diagnostics.length) console.error([...errors, ...diagnostics].join('\n'));
    throw error;
} finally {
    await browser.close();
}

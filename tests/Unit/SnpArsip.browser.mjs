import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { extname, join } from 'node:path';
import puppeteer from 'puppeteer';

let html = '';
for await (const chunk of process.stdin) html += chunk;
const source = 'http://127.0.0.1/snp/arsip/tambah';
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
            const body = html.replace(/https?:\/\/[^/"\s]+\/(build\/|snp\/arsip")/g, '/$1');
            return request.respond({ contentType: 'text/html; charset=utf-8', body });
        }
        if (url.pathname === '/snp/arsip' && request.method() === 'POST') {
            submitted = JSON.parse(request.postData());
            return request.respond({ status: 201, contentType: 'application/json', body: '{"redirect":"/snp/arsip"}' });
        }
        if (url.pathname === '/snp/arsip') {
            return request.respond({ contentType: 'text/html; charset=utf-8', body: '<h1>Arsip SNP</h1>' });
        }
        const asset = /^\/build\/assets\/([\w.-]+)$/.exec(url.pathname)?.[1];
        if (asset && mime[extname(asset)]) {
            const file = join('public/build/assets', asset);
            if (existsSync(file)) return request.respond({ contentType: mime[extname(asset)], body: readFileSync(file) });
        }
        return request.abort();
    });

    const click = async (selector, text) => {
        const handle = await page.waitForFunction((selector, text) =>
            [...document.querySelectorAll(selector)].find(element =>
                element.getClientRects().length && element.textContent.trim().startsWith(text)), {}, selector, text);
        await handle.asElement().click();
        await handle.dispose();
    };
    const typeLast = async (label, value) => {
        const selector = '[contenteditable="true"][aria-label="' + label + '"]';
        await page.waitForSelector(selector, { visible: true });
        const editors = await page.$$(selector);
        await editors.at(-1).type(value);
    };
    const fillDate = (selector, date) => page.$eval(selector, (field, value) => {
        field.value = value;
        field.dispatchEvent(new Event('input', { bubbles: true }));
    }, date);

    await page.setViewport({ width: 1240, height: 960 });
    await page.goto(source, { waitUntil: 'load' });
    if (process.env.SNP_ARCHIVE_QA_SCREENSHOT) {
        await page.screenshot({ path: process.env.SNP_ARCHIVE_QA_SCREENSHOT, fullPage: true });
    }
    await page.waitForSelector('[data-snp-archive] .archive-badge.archive-incomplete');
    await page.type('textarea[x-model="form.surat.perihal_surat"]', 'Arsip dari formulir browser');
    await fillDate('input[x-model="form.surat.tanggal_surat"]', '2022-06-29');
    await page.select('select[x-model="form.surat.cluster_id"]', '1');
    await page.waitForFunction(() => document.querySelector('select[x-model="form.surat.sub_cluster_id"] option[value="1"]'));
    await page.select('select[x-model="form.surat.sub_cluster_id"]', '1');

    await click('button', '+ Tambah butir');
    await typeLast('Isi Butir SNP', 'Butir pertama');
    await click('button', '+ Tambah butir');
    await typeLast('Isi Butir SNP', 'Butir kedua');
    await click('summary', 'Tanggapan Awal');
    await page.waitForSelector('input[x-model="round.mulai"]', { visible: true });
    assert.deepEqual(await page.$$eval('input[x-model="round.mulai"], input[x-model="round.batas"]', nodes => nodes.map(node => node.value)), ['', '']);
    await fillDate('input[x-model="round.mulai"]', '2022-07-08');
    await click('.archive-entries summary', 'Butir 1');
    await click('button', '+ Tambah tanggapan');
    await typeLast('Tanggapan Awal', 'Tanggapan historis');
    await page.type('textarea[x-model="response.deliverables"]', 'Bukti tanggapan');
    await click('button', '+ Tambah putaran');
    const round = (await page.$$('.archive-card[aria-labelledby="arsip-putaran-heading"] > details')).at(-1);
    await round.waitForSelector('.archive-entries summary', { visible: true });
    const items = await round.$$('.archive-entries summary');
    await items[1].click();
    await click('button', '+ Tambah tindak lanjut');
    await typeLast('Isi Tindak Lanjut', 'Tindak lanjut historis');
    const reviewStatus = await round.$('select[x-model="history.reviu.status"]');
    await reviewStatus.select('tindak_lanjut_sesuai');

    await page.setViewport({ width: 375, height: 850 });
    const fits = await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth);
    assert.equal(fits, true, 'Arsip form should fit a mobile viewport');

    await Promise.all([page.waitForNavigation(), click('button[type=submit]', 'Simpan arsip')]);
    assert.ok(submitted);
    const [first, second] = submitted.butir;
    assert.match(first.butir_snp, /Butir pertama/);
    assert.match(second.butir_snp, /Butir kedua/);
    const [initial, followUp] = submitted.putaran;
    assert.equal(initial.mulai, '2022-07-08');
    assert.equal(initial.batas, null);
    assert.match(initial.riwayat[first.key].isian[0].isi, /Tanggapan historis/);
    assert.deepEqual(initial.riwayat[second.key].isian, []);
    assert.match(followUp.riwayat[second.key].isian[0].isi, /Tindak lanjut historis/);
    assert.equal(followUp.riwayat[second.key].reviu.status, 'tindak_lanjut_sesuai');
    assert.deepEqual(errors, []);
    process.stdout.write(JSON.stringify(submitted));
} catch (error) {
    if (errors.length || diagnostics.length) console.error([...errors, ...diagnostics].join('\n'));
    throw error;
} finally {
    await browser.close();
}

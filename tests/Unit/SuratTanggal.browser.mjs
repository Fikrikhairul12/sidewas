import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { resolve, sep } from 'node:path';
import puppeteer from 'puppeteer';

let input = '';
for await (const chunk of process.stdin) input += chunk;
const fixture = JSON.parse(input);
const root = resolve('public/build');
const server = createServer((request, response) => {
    const url = new URL(request.url, 'http://localhost');
    const index = /^\/(\d+)$/.exec(url.pathname)?.[1];
    if (index !== undefined) {
        const details = fixture.pages[Number(index)].details;
        if (url.searchParams.has('rincian_surat[]')) {
            response.setHeader('Content-Type', 'application/json');
            response.end(JSON.stringify({ surat: details ?? {} }));
            return;
        }
        response.setHeader('Content-Type', 'text/html; charset=utf-8');
        const styles = [fixture.css, fixture.snpCss].filter(Boolean).map(css => `<link rel="stylesheet" href="/build/${css}">`).join('');
        response.end(fixture.pages[Number(index)].html.replace('</head>', `${styles}<script type="module" src="/build/${fixture.js}"></script></head>`));
        return;
    }
    const path = resolve(root, decodeURIComponent(request.url).replace(/^\/build\//, ''));
    if (!path.startsWith(root + sep) || !existsSync(path)) return response.writeHead(404).end();
    response.setHeader('Content-Type', path.endsWith('.css') ? 'text/css' : 'application/javascript');
    response.end(readFileSync(path));
});
await new Promise(done => server.listen(0, '127.0.0.1', done));
const executablePath = [process.env.PUPPETEER_EXECUTABLE_PATH, await puppeteer.executablePath(), 'C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'].find(path => path && existsSync(path));
let browser;
try {
    browser = await puppeteer.launch({ headless: true, executablePath });
    const page = await browser.newPage();
    page.setDefaultTimeout(8000);
    await page.setViewport({ width: 1366, height: 1100 });
    const errors = [];
    const writes = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.setRequestInterception(true);
    page.on('request', request => {
        if (request.method() !== 'GET') writes.push(request.url());
        if (request.url().startsWith(`http://127.0.0.1:${server.address().port}/`) || request.url().startsWith('data:')) request.continue();
        else request.abort();
    });
    const setDate = async (selector, value) => page.$eval(selector, (node, value) => {
        node.value = value;
        node.dispatchEvent(new Event('input', { bubbles: true }));
    }, value);
    const postData = async selector => page.$eval(selector, node => {
        let result;
        node.addEventListener('submit', event => { event.preventDefault(); result = Object.fromEntries(new FormData(node)); }, { once: true });
        node.requestSubmit();
        return result;
    });
    for (const [index, data] of fixture.pages.entries()) {
        await page.goto(`http://127.0.0.1:${server.address().port}/${index}`, { waitUntil: 'networkidle0' });
        if (data.details) assert.equal(await page.$('[data-edit-reviu]'), null);
        const closedLetters = await page.$$('details[data-snp-surat]:not([open]) > summary');
        for (const summary of closedLetters) {
            await summary.click();
        }
        const reviewDate = '[name="tanggal_surat_reviu"]';
        if (data.kind === 'detail') {
            await page.click('[data-isian-detail]');
            await page.waitForSelector('[data-isian-detail-modal]', { visible: true });
            await page.waitForFunction(() => getComputedStyle(document.querySelector('[data-isian-detail-modal]')).opacity === '1');
            const selector = '[data-isian-detail-modal] [data-detail-tenggat]';
            assert.ok(await page.$eval(selector, node => node.textContent.includes('30/11/2026 23.59 WIB')));
            await page.click(`${selector} summary`);
            assert.ok(await page.$eval(selector, node => node.innerText.includes('pengajuan disetujui')));
            await page.setViewport({ width: 390, height: 844 });
            assert.ok(await page.$eval(selector, node => node.scrollWidth <= node.clientWidth + 1));
            await page.setViewport({ width: 1366, height: 1100 });
        } else if (data.kind === 'correction-review' || data.kind === 'correction-history') {
            const form = '[data-reviu-form]';
            await page.waitForSelector('[data-edit-reviu]', { visible: true });
            await page.click('[data-edit-reviu]');
            await page.waitForSelector(form + ' .tiptap', { visible: true });
            await page.waitForSelector(form + ' input[name="versi_reviu"]');
            assert.equal((await page.$$(form + ' [data-snp-editor]')).length, 1);
            assert.equal(await page.$eval(form, node => node.enctype), 'multipart/form-data');
            const numberSelector = form + ' [name="nomor_surat_direksi"]';
            const letterNumber = await page.waitForSelector(numberSelector, { visible: true });
            assert.equal(await letterNumber.evaluate(input => input.required), true);
            assert.equal(await letterNumber.evaluate(input => input.value), data.letterNumber ?? '');

            if (data.kind === 'correction-history') {
                assert.equal(await page.$eval('#status-reviu', node => node.disabled), true);
                assert.ok(await page.$eval(form, node => node.innerText.includes('Status terkunci')));
                assert.equal(await page.$eval(reviewDate, node => node.required), false);
                assert.equal(await letterNumber.evaluate(input => input.validity.valueMissing), true);
                await letterNumber.type('DIR/RIWAYAT/01');
                await page.focus(form + ' textarea[name="deliverables"]');
                await page.keyboard.press('End');
                await page.keyboard.type(' diperbarui');
                const posted = await postData(form);
                assert.equal(posted.status, undefined);
                assert.equal(posted.hasil_review, '');
                assert.equal(posted.deliverables, 'Bukti awal diperbarui');
                assert.equal(posted.nomor_surat_direksi, 'DIR/RIWAYAT/01');
            } else {
                assert.ok((await page.$eval(form, node => node.action)).endsWith(data.action));
                assert.equal(await page.$eval('#status-reviu', node => node.value), 'tindak_lanjut_sesuai');
                assert.equal(await page.$eval(reviewDate, node => node.value), '2025-12-10');
                assert.ok((await page.$eval(form + ' a[target="_blank"]', node => node.href)).endsWith(data.memo));

                await page.click(form + ' .tiptap');
                await page.keyboard.press('End');
                await page.keyboard.type(' diperbaiki');
                await page.focus(form + ' textarea[name="deliverables"]');
                await page.keyboard.press('End');
                await page.keyboard.type(' diperbarui');
                await setDate(reviewDate, '2025-12-12');

                await page.$eval(form + ' input[name="dokumen"]', node => {
                    const transfer = new DataTransfer();
                    transfer.items.add(new File(['%PDF-1.4'], 'hasil-baru.pdf', { type: 'application/pdf' }));
                    node.files = transfer.files;
                });
                assert.equal(await page.$eval(form + ' input[name="dokumen"]', node => node.files[0].name), 'hasil-baru.pdf');
                await page.click(form + ' input[name="lepas_dokumen_memo"]');
                await page.waitForFunction(() => document.querySelector('#reviu-dokumen_memo').disabled);

                const content = await postData(form);
                assert.equal(content.status, 'tindak_lanjut_sesuai');
                assert.equal(content.tanggal_surat_reviu, '2025-12-12');
                assert.equal(content.tanggal_reviu, undefined);
                assert.equal(content.nomor_surat_direksi, data.letterNumber);
                assert.equal(content.jatuh_tempo_tl, undefined);
                assert.match(content.hasil_review, /Keputusan reviu diperbaiki/);
                assert.equal(content.deliverables, 'Bukti awal diperbarui');
                assert.ok(content.dokumen);
                assert.equal(content.dokumen_memo, undefined);
                assert.equal(content.lepas_dokumen_memo, '1');

                await page.select('#status-reviu', 'tindak_lanjut_belum_sesuai');
                await page.waitForSelector(form + ' [name="jatuh_tempo_tl"]', { visible: true });
                await letterNumber.evaluate(input => {
                    input.value = '';
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                });
                assert.equal(await letterNumber.evaluate(input => input.validity.valueMissing), true);
                await letterNumber.type('DIR/KOREKSI/01');
                const posted = await postData(form);
                assert.equal(posted.status, 'tindak_lanjut_belum_sesuai');
                assert.equal(posted.nomor_surat_direksi, 'DIR/KOREKSI/01');
                assert.equal(posted.jatuh_tempo_tl, data.suggestedDate);
                assert.equal(posted.versi_reviu, data.version);
                assert.equal(posted.tanggal_reviu, undefined);
                assert.equal(posted.hasil_review, content.hasil_review);
            }
        } else {
            const kind = data.kind.includes('compile') ? 'kompilasi' : 'reviu';
            const form = `[data-${kind}-form]`;
            await page.click(`[data-${kind}-putaran]`);
            await page.waitForSelector('[role="dialog"]', { visible: true });
            await page.waitForFunction(() => document.querySelector('.tiptap') && !document.querySelector('[data-snp-editor]')._x_dataStack[0].busy);
            await page.click(`${form} .tiptap`);
            await page.type(`${form} .tiptap`, 'Catatan pemeriksaan tanggal');
            if (kind === 'reviu' && fixture.module === 'snp') {
                await page.type(form + ' [name="nomor_surat_direksi"]', 'DIR/UJI');
            }
            if (data.kind === 'initial-compile') {
                assert.equal((await page.$$(`${form} input[name="ubah_tgl"]`)).length, 0);
            } else if (data.kind === 'open-review') {
                assert.equal((await page.$$('input[name="jatuh_tempo_tl"]')).length, 0);
                assert.equal(await page.$('[name="tanggal_reviu"]'), null);
                if (fixture.module === 'snp') {
                    assert.equal((await page.$$(form + ' ' + reviewDate)).length, 1);
                    assert.equal(await page.$eval(reviewDate, node => node.required), false);
                }
                await page.select('#status-reviu', 'tindak_lanjut_belum_sesuai');
                await page.waitForSelector('[data-next-deadline]', { visible: true });
                assert.equal(await page.$eval('[name="jatuh_tempo_tl"]', node => node.value), '2026-11-15');
                await setDate('[name="jatuh_tempo_tl"]', '2026-11-01');
                assert.equal(await page.$eval('[name="jatuh_tempo_tl"]', node => node.checkValidity()), false);
                await setDate('[name="jatuh_tempo_tl"]', '2026-11-20');
                await page.waitForFunction(() => document.querySelector('[name="alasan_jatuh_tempo"]').required);
                assert.equal(await page.$eval('[name="alasan_jatuh_tempo"]', node => node.checkValidity()), false);
                await page.type('[name="alasan_jatuh_tempo"]', 'Memerlukan koordinasi lebih lanjut');
                const posted = await postData(form);
                assert.equal(posted.jatuh_tempo_tl, '2026-11-20');
                assert.equal(posted.alasan_jatuh_tempo, 'Memerlukan koordinasi lebih lanjut');
                for (const status of ['tindak_lanjut_sesuai', 'tidak_dapat_ditindaklanjuti']) {
                    await page.select('#status-reviu', status);
                    await page.waitForFunction(() => !document.querySelector('[name="jatuh_tempo_tl"]'));
                    if (fixture.module === 'snp') {
                        await page.waitForSelector(reviewDate, { visible: true });
                        assert.equal(await page.$eval(reviewDate, node => node.required), true);
                        await setDate(reviewDate, '2026-10-25');
                    } else {
                        assert.equal(await page.$(reviewDate), null);
                    }
                    const decision = await postData(form);
                    assert.equal(decision.jatuh_tempo_tl, undefined);
                    assert.equal(decision.tanggal_surat_reviu, fixture.module === 'snp' ? '2026-10-25' : undefined);
                    assert.equal(decision.tanggal_reviu, undefined);
                }
                await page.select('#status-reviu', 'belum_ditanggapi');
                if (fixture.module === 'snp') {
                    await page.waitForFunction(selector => !document.querySelector(selector).required, {}, reviewDate);
                }
                assert.equal((await postData(form)).tanggal_reviu, undefined);
            } else if (data.kind === 'follow-compile') {
                await setDate('[name="ubah_tgl"]', '2026-11-30');
                await page.waitForFunction(() => document.querySelector('[name="alasan_pengajuan_tgl"]').required);
                await page.type('[name="alasan_pengajuan_tgl"]', 'Bahan tambahan diperlukan');
                const posted = await postData(form);
                assert.equal(posted.ubah_tgl, '2026-11-30');
                assert.equal(posted.alasan_pengajuan_tgl, 'Bahan tambahan diperlukan');
                assert.equal(posted.tahap_id, String(data.stageId));
            } else {
                await page.select('[name="status_pengajuan_tgl"]', 'disetujui');
                await page.waitForFunction(() => document.querySelector('[name="alasan_keputusan_tgl"]').required);
                await page.type('[name="alasan_keputusan_tgl"]', 'Bukti mendukung perpanjangan');
                const posted = await postData(form);
                assert.equal(posted.status_pengajuan_tgl, 'disetujui');
                assert.equal(posted.alasan_keputusan_tgl, 'Bukti mendukung perpanjangan');
                assert.equal(posted.jatuh_tempo_tl, undefined);
            }
        }
        assert.deepEqual(errors, [], `${data.kind}: Alpine must remain usable`);
        assert.deepEqual(writes, [], 'The browser verification must not submit data');
        if (fixture.screenshot && data.kind === 'detail') await page.screenshot({ path: fixture.screenshot });
    }
} finally {
    await browser?.close();
    await new Promise(done => server.close(done));
}

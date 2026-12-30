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
    const index = /^\/(\d+)$/.exec(request.url)?.[1];
    if (index !== undefined) {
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
const executablePath = [process.env.PUPPETEER_EXECUTABLE_PATH, await puppeteer.executablePath(), 'C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', '/usr/bin/chromium'].find(path => path && existsSync(path));
let browser;
try {
    browser = await puppeteer.launch({ headless: true, executablePath });
    const page = await browser.newPage();
    page.setDefaultTimeout(6000);
    await page.setViewport({ width: 1366, height: 1000 });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.setRequestInterception(true);
    page.on('request', request => request.url().startsWith(`http://127.0.0.1:${server.address().port}/`) || request.url().startsWith('data:') ? request.continue() : request.abort());
    for (const [index, data] of fixture.pages.entries()) {
        await page.goto(`http://127.0.0.1:${server.address().port}/${index}`, { waitUntil: 'networkidle0' });
        await page.waitForFunction(() => document.querySelector('[data-workflow-page]')?._x_dataStack && typeof window.snpButirEditor === 'function');
        const action = `[data-${data.kind}-putaran]`;
        const hasCompilationLoading = data.kind === 'kompilasi' && data.action.startsWith('/snp/');
        if (hasCompilationLoading) assert.equal((await page.$$('details[data-snp-surat][open]')).length, 0);
        const summary = await page.evaluateHandle(selector => document.querySelector(selector)
            ?.closest('details[data-snp-surat]:not([open])')?.querySelector('summary'), action);
        await summary.asElement()?.click();
        await summary.dispose();
        await page.waitForFunction(selector => {
            const button = document.querySelector(selector);
            const letter = button?.closest('details[data-snp-surat]');
            return !letter || (letter.open && letter.getBoundingClientRect().bottom >= button.getBoundingClientRect().bottom);
        }, {}, action);
        await page.click(action);
        await page.waitForSelector('[role="dialog"]', { visible: true });
        await page.waitForFunction(() => getComputedStyle(document.querySelector('[x-show="openModal"]')).opacity === '1');
        await page.waitForFunction(() => document.querySelector('.tiptap') && !document.querySelector('[data-snp-editor]')._x_dataStack[0].busy);
        const form = `[data-${data.kind}-form]`;
        const hasWorkflowLayout = Boolean(fixture.snpCss) && data.action.startsWith('/snp/');
        assert.ok((await page.$eval(form, node => node.action)).endsWith(data.action));
        assert.equal((await page.$$(`${form} textarea[name="deliverables"]`)).length, 1);
        assert.equal((await page.$$(`${form} [aria-label="Format ${data.kind === 'kompilasi' ? 'Hasil Kompilasi' : 'Hasil Reviu'}"]`)).length, 1);
        if (hasWorkflowLayout) {
            await page.waitForFunction(() => document.activeElement.hasAttribute('data-snp-modal-close'));
            await page.setViewport({ width: 360, height: 650 });
            const modal = await page.$eval('[data-snp-modal-open] [role="dialog"]', node => ({
                width: node.clientWidth, viewportWidth: document.documentElement.clientWidth,
            }));
            assert.ok(modal.width >= modal.viewportWidth - 1, JSON.stringify(modal));
            assert.ok(await page.$eval('[data-snp-modal-open] .snp-workflow-dialog__body', node => node.scrollHeight > node.clientHeight));
            assert.ok(await page.$eval('.snp-workflow-dialog__footer button[type="submit"]', (button, selector) => {
                const box = button.getBoundingClientRect();
                return box.top >= 0 && box.bottom <= innerHeight && button.form === document.querySelector(selector);
            }, form));
            await page.setViewport({ width: 1366, height: 1000 });
        }
        if (hasCompilationLoading) {
            const emptySubmission = await page.$eval(form, async node => {
                let blocked;
                node.addEventListener('submit', event => {
                    blocked = event.defaultPrevented;
                    event.preventDefault();
                }, { once: true });
                node.requestSubmit();
                await new Promise(queueMicrotask);
                const button = document.querySelector('.snp-workflow-dialog__footer button[type="submit"]');
                return { blocked, disabled: button.disabled, busy: node.getAttribute('aria-busy') === 'true' };
            });
            assert.deepEqual(emptySubmission, { blocked: true, disabled: false, busy: false });
        }
        await page.click(`${form} [aria-label="Tebal"]`);
        await page.type(`${form} .tiptap`, ' Isi Berformat');
        await page.type(`${form} textarea[name="deliverables"]`, 'Teks <literal>', { delay: 10 });
        const field = data.kind === 'kompilasi' ? 'hasil_kompilasi' : 'hasil_review';
        await page.waitForFunction((selector, name) => document.querySelector(`${selector} input[name="${name}"]`).value.includes('<strong>'), {}, form, field);
        if (data.letterFields) {
            const numberName = data.kind === 'kompilasi' ? 'nomor_surat_direksi' : 'nomor_surat_reviu';
            const dateName = data.kind === 'kompilasi' ? 'tanggal_surat' : 'tanggal_surat_reviu';
            await page.type(form + ' input[name="' + numberName + '"]', 'NO/SURAT/01');
            await page.type(form + ' input[name="perihal_surat"]', 'Perihal surat dari formulir');
            await page.$eval(form + ' input[name="' + dateName + '"]', input => {
                input.value = '2026-10-24';
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }
        if (data.kind === 'reviu') {
            assert.deepEqual(await page.$$eval('#status-reviu option', nodes => nodes.map(node => node.value)), fixture.statuses);
            assert.equal(await page.$eval('#status-reviu', node => node.disabled), false);
            assert.equal(await page.$eval(form + ' input[name="dokumen"]', node => node.disabled), false);
            const numberSelector = form + ' input[name="nomor_surat_direksi"]';
            if (data.directorNumber) {
                const number = await page.waitForSelector(numberSelector, { visible: true });
                assert.equal(await number.evaluate(input => input.readOnly), true);
                assert.equal(await number.evaluate(input => input.value), data.directorNumber);
            } else if (data.action.startsWith('/snp/')) {
                for (const status of fixture.statuses) {
                    await page.select('#status-reviu', status);
                    const number = await page.waitForSelector(numberSelector, { visible: true });
                    assert.equal(await number.evaluate(input => input.required && input.validity.valueMissing), true, status);
                }
                await page.type(numberSelector, 'DIR/UJI');
            } else {
                assert.equal(await page.$(numberSelector), null);
            }
            await page.select('#status-reviu', 'tindak_lanjut_belum_sesuai');
            assert.ok(await page.$eval('[data-compilation-preview]', node => node.innerText.includes('Kompilasi sumber')));
        }
        const { posted, loading } = await page.$eval(form, async (node, useVisibleSubmit, checkLoading) => {
            let result;
            const listenerTarget = checkLoading ? document : node;
            listenerTarget.addEventListener('submit', event => {
                event.preventDefault();
                result = Object.fromEntries(new FormData(node).entries());
            }, { once: true });
            const button = document.querySelector('.snp-workflow-dialog__footer button[type="submit"]');
            if (useVisibleSubmit) button.click();
            else node.requestSubmit();
            await new Promise(queueMicrotask);
            return { posted: result, loading: checkLoading ? {
                disabled: button.disabled, label: button.textContent, busy: node.getAttribute('aria-busy'),
            } : null };
        }, hasWorkflowLayout, hasCompilationLoading);
        assert.ok(posted[field].includes('<strong>'));
        assert.equal(posted.deliverables, 'Teks <literal>');
        if (hasCompilationLoading) assert.deepEqual(loading, { disabled: true, label: 'Mengirim…', busy: 'true' });
        if (data.letterFields) {
            const numberName = data.kind === 'kompilasi' ? 'nomor_surat_direksi' : 'nomor_surat_reviu';
            const dateName = data.kind === 'kompilasi' ? 'tanggal_surat' : 'tanggal_surat_reviu';
            assert.equal(posted[numberName], 'NO/SURAT/01');
            assert.equal(posted[dateName], '2026-10-24');
            assert.equal(posted.perihal_surat, 'Perihal surat dari formulir');
        }
        if (data.kind === 'kompilasi') {
            assert.equal(posted.tahap_kompilasi, data.stageType ?? 'tanggapan');
            if (data.stageId !== undefined) assert.equal(posted.tahap_id, String(data.stageId ?? ''));
            if (data.roundId !== undefined) assert.equal(posted.putaran_id, String(data.roundId ?? ''));
        }
        else {
            assert.equal(posted.status, 'tindak_lanjut_belum_sesuai');
            assert.equal(posted.nomor_surat_direksi, data.directorNumber ?? (data.action.startsWith('/snp/') ? 'DIR/UJI' : undefined));
        }
        assert.deepEqual(errors, [], 'The modal and toolbar must run without Alpine errors');
        if (fixture.screenshot && data.kind === 'reviu') await page.screenshot({ path: fixture.screenshot });
        if (data.screenshot) await page.screenshot({ path: data.screenshot });
        if (hasWorkflowLayout) {
            await page.keyboard.press('Escape');
            await page.waitForSelector('[role="dialog"]', { hidden: true });
            assert.ok(await page.$eval(action, node => document.activeElement === node));
        }
        if (data.editLetterAction) {
            const editButton = '[data-edit-compilation-letter]';
            const editModal = '[data-snp-workflow-modal="edit-compilation-letter"]';
            const panel = await page.evaluateHandle(selector => document.querySelector(selector)
                ?.closest('details[data-snp-surat]:not([open])')?.querySelector('summary'), editButton);
            await panel.asElement()?.click();
            await panel.dispose();
            await page.waitForFunction(selector => {
                const button = document.querySelector(selector);
                const letter = button?.closest('details[data-snp-surat]');
                return button && (!letter || (letter.open && letter.getBoundingClientRect().bottom >= button.getBoundingClientRect().bottom));
            }, {}, editButton);
            await page.locator(editButton).click();
            await page.waitForSelector(editModal, { visible: true });

            const correction = await page.$eval('#edit-compilation-letter-form', node => ({
                action: node.action, fields: Object.fromEntries(new FormData(node)),
            }));
            assert.ok(correction.action.endsWith(data.editLetterAction));
            assert.equal(correction.fields._method, 'PATCH');
            assert.match(correction.fields.versi_surat, /^[0-9a-f]{64}$/);
            assert.equal(correction.fields.nomor_surat_direksi, data.directorNumber);
            assert.ok(Object.hasOwn(correction.fields, 'tanggal_surat'));
            assert.ok(Object.hasOwn(correction.fields, 'perihal_surat'));
            assert.equal(correction.fields.hasil_kompilasi, undefined);
            assert.equal(correction.fields.status, undefined);

            await page.keyboard.press('Escape');
            await page.waitForSelector(editModal, { hidden: true });
            assert.ok(await page.$eval(editButton, node => document.activeElement === node));
            assert.deepEqual(errors, [], 'The correction form must run without Alpine errors');
        }
    }
} finally {
    await browser?.close();
    await new Promise(done => server.close(done));
}

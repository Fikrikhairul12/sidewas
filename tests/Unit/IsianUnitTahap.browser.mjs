import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { extname, resolve, sep } from 'node:path';
import puppeteer from 'puppeteer';

let input = '';
for await (const chunk of process.stdin) input += chunk;
const fixture = JSON.parse(input);
const buildRoot = resolve('public/build');
const savedPages = new Set();
const server = createServer((request, response) => {
    const url = new URL(request.url, 'http://localhost');
    const index = /^\/(\d+)$/.exec(url.pathname)?.[1];
    if (index !== undefined) {
        const data = fixture.pages[Number(index)];
        if (data.mode === 'tanggapan-ui' && request.method === 'POST') {
            savedPages.add(index);
            request.resume();
            setTimeout(() => response.writeHead(303, { Location: url.pathname }).end(), 700);
            return;
        }
        response.setHeader('Content-Type', 'text/html; charset=utf-8');
        const styles = [fixture.css, fixture.workspaceCss, fixture.snpCss].filter(Boolean)
            .map(css => `<link rel="stylesheet" href="/build/${css}">`).join('');
        const saved = savedPages.has(index);
        let html = data.mode === 'tanggapan-ui'
            ? (url.search ? (saved ? data.restoredHtml : data.filteredHtml) : (saved ? data.successHtml : data.html))
            : data.html;
        if (fixture.logo) {
            html = html.replace(/class="workspace-emblem" src="[^"]*"/, `class="workspace-emblem" src="/build/${fixture.logo}"`);
        }
        response.end(html
            .replace(/https?:\/\/[^/"\s]+\/build\//g, '/build/')
            .replace('</head>', `${styles}<script type="module" src="/build/${fixture.js}"></script></head>`));
        return;
    }
    const path = resolve(buildRoot, decodeURIComponent(request.url).replace(/^\/build\//, ''));
    if (!path.startsWith(buildRoot + sep) || !existsSync(path)) {
        response.writeHead(404).end();
        return;
    }
    const assetTypes = { '.css': 'text/css', '.png': 'image/png', '.woff2': 'font/woff2' };
    response.setHeader('Content-Type', assetTypes[extname(path)] ?? 'application/javascript');
    response.end(readFileSync(path));
});

async function checkWorkflowLayout(page, data, surat) {
    const panel = '#snp-workflow-filters';
    const filterButton = '[data-snp-workflow-filter]';
    await page.waitForSelector(panel, { hidden: true });
    await page.click(filterButton);
    await page.waitForSelector(panel, { visible: true });
    assert.equal(await page.$eval(filterButton, node => node.getAttribute('aria-expanded')), 'true');
    assert.equal(await page.$eval(panel + ' form', node => new FormData(node).get('keyword')), 'SURAT-UJI');
    assert.equal(await page.$eval('[data-snp-surat-total]', node => node.textContent), '2');
    assert.equal((await page.$$(panel + ' input[name="tanggal_mulai"]')).length, data.page === 'reviu' ? 1 : 0);
    await page.click(filterButton);
    await page.waitForSelector(panel, { hidden: true });

    const row = `${surat} [data-snp-butir-search^="${data.butirId} "]`;
    const label = `${data.page}${data.legacy ? ' alur lama' : ''}`;
    for (const width of [1920, 1440, 1366, 1280, 1024, 768, 390, 360]) {
        await page.setViewport({ width, height: 900 });
        const metrics = await page.$eval(row, node => ({
            row: getComputedStyle(node).display,
            documentFits: document.documentElement.scrollWidth <= innerWidth + 2,
            tableFits: node.closest('.overflow-x-auto').scrollWidth <= node.closest('.overflow-x-auto').clientWidth + 2,
        }));
        assert.deepEqual(metrics, { row: width < 768 ? 'block' : 'table-row', documentFits: true, tableFits: true }, `${label} pada ${width} px`);
    }

    if (data.page === 'reviu') {
        const clipped = `${row} .snp-workflow-preview[data-preview-clipped]`;
        await page.waitForSelector(clipped, { visible: true });
        assert.ok(await page.$eval(clipped, node => {
            const area = node.querySelector('.snp-workflow-preview__area');
            return area.clientHeight < area.scrollHeight;
        }));
        if (data.legacy) {
            const trigger = `${row} [data-snp-legacy-detail]`;
            const previousScroll = await page.$eval(trigger, node => {
                node.scrollIntoView({ block: 'center' });
                node.focus({ preventScroll: true });
                return scrollY;
            });
            await page.click(trigger);
            const dialog = '[data-snp-workflow-modal="detail"] [role="dialog"]';
            await page.waitForSelector(dialog, { visible: true });
            assert.match(await page.$eval(dialog, node => node.textContent), /Penutup hasil reviu dan rujukan dokumen/);
            await page.waitForFunction(() => document.activeElement.hasAttribute('data-snp-modal-close'));
            assert.equal(await page.evaluate(() => getComputedStyle(document.body).overflow), 'hidden');
            const drawer = await page.$eval(dialog, node => ({
                width: node.clientWidth, height: node.clientHeight,
                viewportWidth: document.documentElement.clientWidth, viewportHeight: document.documentElement.clientHeight,
            }));
            assert.ok(drawer.width >= drawer.viewportWidth - 1 && drawer.height >= drawer.viewportHeight - 1, JSON.stringify(drawer));
            await page.keyboard.press('Escape');
            await page.waitForSelector(dialog, { hidden: true });
            assert.ok(await page.$eval(trigger, node => document.activeElement === node));
            assert.ok(await page.evaluate(scroll => Math.abs(scrollY - scroll) <= 2, previousScroll));
        } else {
            const more = `${clipped} button`;
            await page.click(more);
            assert.ok(await page.$eval(`${row} [data-preview-expanded]`, node => {
                const area = node.querySelector('.snp-workflow-preview__area');
                return area.scrollHeight <= area.clientHeight + 1 && area.querySelector('strong');
            }));
            await page.click(`${row} [data-preview-expanded] button`);
            await page.waitForSelector(clipped, { visible: true });
        }
    }

    assert.equal(await page.$eval(surat, node => node.open), true);
    assert.equal(await page.$eval('[data-snp-surat-search]', node => node.value), 'SURAT-UJI');
    await page.setViewport({ width: 1440, height: 900 });
}

async function clickVisible(page, selector) {
    await page.waitForFunction(target => {
        const node = document.querySelector(target);
        if (!node?.getClientRects().length || node.matches(':disabled')) return false;

        const box = node.getBoundingClientRect();
        if (node.contains(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2))) return true;

        node.scrollIntoView({ block: 'center', behavior: 'instant' });
        return false;
    }, {}, selector);
    await page.locator(selector).click();
}

async function checkIsianLayout(page, minimumActions, screenshot) {
    const previousViewport = page.viewport();
    for (const width of [360, 390, 768, 1024, 1366, 1920]) {
        await page.setViewport({ width, height: 900 });
        const layout = await page.$eval('main', main => ({
            overflow: Math.max(main.scrollWidth - main.clientWidth, document.documentElement.scrollWidth - innerWidth),
            rowDisplay: getComputedStyle(main.querySelector('[data-isian-butir]')).display,
            columns: [...main.querySelectorAll('.snp-isian-unit__table:first-of-type > thead th')].slice(0, 3)
                .map(column => column.getBoundingClientRect().width / column.closest('table').getBoundingClientRect().width),
            actions: [...main.querySelectorAll('.snp-isian-unit__action')].map(button => {
                const { width, height } = button.getBoundingClientRect();
                return { width, height, fits: button.scrollWidth <= button.clientWidth + 1, nowrap: getComputedStyle(button).whiteSpace === 'nowrap' };
            }),
        }));
        assert.ok(layout.overflow <= 1, `Horizontal overflow at ${width}px`);
        assert.equal(layout.rowDisplay, width < 768 ? 'block' : 'table-row');
        if (width >= 1366) assert.ok(layout.columns[0] >= 0.53 && layout.columns[2] <= 0.17);
        assert.ok(layout.actions.length >= minimumActions);
        for (const action of layout.actions) {
            assert.ok(action.fits && action.nowrap, `Action text at ${width}px`);
            assert.ok(Math.abs(action.width - layout.actions[0].width) <= 1, `Action width at ${width}px`);
            assert.equal(action.height, layout.actions[0].height);
            assert.ok(action.height >= (width < 768 ? 44 : 36));
        }
        if (screenshot && [390, 1366].includes(width)) {
            await page.evaluate(() => window.scrollTo(0, 0));
            await page.screenshot({ path: screenshot.replace('.png', `-${width}.png`), fullPage: true });
        }
    }
    await page.setViewport(previousViewport);
}

async function checkTanggapanLayout(page, data) {
    const letter = `[data-snp-surat="${data.suratId}"]`;
    const other = `[data-snp-surat="${data.otherId}"]`;
    const butir = `[data-isian-butir="${data.butirId}"]`;
    const richButir = `[data-isian-butir="${data.richButirId}"]`;
    const butirSearch = `${letter} [data-snp-butir-filter]`;
    const list = '[data-snp-surat-list]';
    const openAll = '[data-snp-open-all]';
    const closeAll = '[data-snp-close-all]';
    const form = '[data-isian-create]';
    const filterPanel = '#snp-workflow-filters';
    const pageUrl = page.url();
    await page.waitForSelector(openAll, { visible: true });
    assert.equal(await page.$eval(closeAll, button => button.disabled), true);
    assert.equal((await page.$$('details[data-snp-surat][open]')).length, 0);
    assert.equal(await page.$eval(`${letter} [role="progressbar"]`, node => node.getAttribute('aria-valuenow')), '0');
    assert.equal(await page.$eval(`${other} [role="progressbar"]`, node => node.getAttribute('aria-valuenow')), '100');
    await page.click(openAll);
    await page.waitForFunction(() => document.querySelectorAll('details[data-snp-surat][open]').length === 2);
    assert.equal(await page.$eval(openAll, button => button.disabled), true);
    await page.click(closeAll);
    await page.waitForFunction(() => !document.querySelector('details[data-snp-surat][open]'));

    await page.focus(`${letter} > summary`);
    await page.keyboard.press('Enter');
    await clickVisible(page, `${other} > summary`);
    assert.equal((await page.$$('details[data-snp-surat][open]')).length, 2);
    await page.waitForSelector(`${richButir} .snp-workflow-preview__toggle`, { visible: true });
    assert.equal((await page.$$(`${richButir} .snp-rich-content ol > li`)).length, 2);
    await clickVisible(page, `${richButir} .snp-workflow-preview__toggle`);
    assert.equal(await page.$eval(`${richButir} .snp-workflow-preview__toggle`, node => node.getAttribute('aria-expanded')), 'true');
    await clickVisible(page, `${richButir} .snp-workflow-preview__toggle`);

    await clickVisible(page, `${butir} [data-isian-detail]`);
    await page.waitForSelector('[data-isian-detail-modal]', { visible: true });
    await page.keyboard.press('Escape');
    await page.waitForSelector('[data-isian-detail-modal]', { hidden: true });
    assert.equal((await page.$$('details[data-snp-surat][open]')).length, 2);
    await page.type(butirSearch, 'tidak akan ditemukan');
    await page.waitForSelector(`${letter} [role="status"]`, { visible: true });
    await page.$eval(butirSearch, input => {
        input.value = '';
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
    await page.waitForSelector(`${butir} [data-beri-isian]`, { visible: true });

    await checkIsianLayout(page, 3, fixture.tanggapanScreenshots && resolve(fixture.tanggapanScreenshots, 'tanggapan.png'));
    await page.goto(pageUrl + data.query, { waitUntil: 'networkidle0' });
    await page.waitForSelector(openAll, { visible: true });
    assert.equal(await page.$eval(letter, node => node.open), true);
    assert.equal(await page.$eval('[data-snp-workflow-filter]', node => node.textContent.trim()), 'Filter Lanjutan · 2 aktif');
    await page.click('[data-snp-workflow-filter]');
    await page.waitForSelector(filterPanel, { visible: true });
    assert.equal(await page.$eval(`${filterPanel} select[name="unit_kerja_utama_id"]`, node => node.value), '1');
    assert.equal(await page.$eval('[data-snp-surat-reset]', node => new URL(node.href).search), '?per_page=25');
    await page.click('[data-snp-workflow-filter]');
    await page.type(butirSearch, 'Tuntaskan salinan');
    await clickVisible(page, `${butir} [data-beri-isian]`);
    await page.waitForSelector('[data-isian-create-modal]', { visible: true });
    assert.equal(await page.$eval(form, node => new URL(node.action).pathname), data.createPath);
    await page.$eval(form, (node, destination) => {
        node.action = destination;
        for (const [name, value] of Object.entries({
            isi: 'Jawaban unit A', deliverables: 'Hasil unit', nomor_surat_direksi: 'DIR/UJI',
            tanggal_surat_direksi: '2026-10-25', batas_waktu: '2026-11-02',
        })) {
            const field = node.elements.namedItem(name);
            field.value = value;
            field.dispatchEvent(new Event('input', { bubbles: true }));
        }
    }, pageUrl);
    const submitted = page.waitForRequest(request => request.url() === pageUrl && request.method() === 'POST');
    const [, loading] = await Promise.all([submitted, page.$eval(form, async node => {
        const invalid = [...node.elements].filter(field => field.validity && !field.validity.valid).map(field => field.name);
        if (invalid.length) throw new Error(`Invalid fixture form fields: ${invalid.join(', ')}`);
        node.requestSubmit();
        await new Promise(queueMicrotask);
        const button = node.querySelector('[type="submit"]');
        return { disabled: button.disabled, text: button.textContent, busy: node.getAttribute('aria-busy') };
    })]);
    assert.deepEqual(loading, { disabled: true, text: 'Menyimpan…', busy: 'true' });
    await page.waitForFunction((query, selector) => location.search === query
        && document.querySelector(`${selector} [role="progressbar"]`)?.getAttribute('aria-valuenow') === '50', {}, data.query, letter);
    await page.waitForFunction(selector => document.querySelector(selector)?.value === 'Tuntaskan salinan', {}, butirSearch);
    assert.equal(await page.$eval(letter, node => node.open), true);
    assert.equal(await page.$eval(`${list} .snp-workflow-notice--success`, node => node.textContent), 'Tanggapan Awal berhasil disimpan.');
}

await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const executablePath = [
    process.env.PUPPETEER_EXECUTABLE_PATH, await puppeteer.executablePath(),
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', '/usr/bin/chromium',
].find(path => path && existsSync(path));
let browser;
try {
    browser = await puppeteer.launch({ headless: true, executablePath });
    const page = await browser.newPage();
    page.setDefaultTimeout(5000);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.setRequestInterception(true);
    page.on('request', request => {
        if (request.url().startsWith(`http://127.0.0.1:${server.address().port}/`) || request.url().startsWith('data:')) request.continue();
        else request.abort();
    });
    await page.setViewport({ width: 1366, height: 900 });
    for (const [index, data] of fixture.pages.entries()) {
        await page.goto(`http://127.0.0.1:${server.address().port}/${index}`, { waitUntil: 'networkidle0' });
        if (data.mode === 'tanggapan-ui') {
            try {
                await checkTanggapanLayout(page, data);
            } catch (error) {
                const state = await page.evaluate(() => {
                    const list = document.querySelector('[data-snp-surat-list]');
                    const openAll = document.querySelector('[data-snp-open-all]');
                    return { open: [...document.querySelectorAll('details[data-snp-surat]')].map(card => card.open),
                        domCards: list?.querySelectorAll('details[data-snp-surat]').length,
                        alpine: list?._x_dataStack?.map(({ cardCount, openCount }) => ({ cardCount, openCount })),
                        disabled: openAll?.disabled, filter: location.search,
                        controls: openAll?.outerHTML };
                });
                throw new Error(JSON.stringify({ state, posts: savedPages.size, errors }), { cause: error });
            }
            assert.deepEqual(errors, []);
            continue;
        }
        if (data.mode === 'surat') {
            const surat = `[data-snp-surat="${data.suratId}"]`;
            const other = `[data-snp-surat="${data.otherId}"]`;
            const filter = `${surat} [data-snp-butir-filter]`;
            const rows = '[data-snp-butir-search]';
            const visibleRows = `${surat} ${rows}:not([style*="display: none"])`;
            const showSearchResults = data.page === 'tanggapan' || data.page === 'kompilasi';
            await page.waitForFunction(selector => document.querySelector(selector)?._x_dataStack, {}, surat);
            assert.equal(await page.$eval(surat, node => node.open), showSearchResults);
            assert.equal(await page.$eval(other, node => node.open), showSearchResults);
            assert.deepEqual(await page.$$eval('select[name="per_page"] option', options => options.map(option => option.value)), ['10', '25', '50']);
            if (!showSearchResults) {
                await page.click(`${surat} > summary`);
                await page.click(`${other} > summary`);
            }
            await page.waitForSelector(filter, { visible: true });
            assert.equal((await page.$$(visibleRows)).length, 2);
            await page.type(filter, 'BUTIR TAMBAHAN');
            await page.waitForFunction(selector => document.querySelectorAll(selector).length === 1, {}, visibleRows);
            assert.match(await page.$eval(visibleRows, row => row.dataset.snpButirSearch), /Butir tambahan/);
            await page.waitForSelector(`${other} ${rows}`, { visible: true });
            await page.type(filter, ' tidak ditemukan');
            await page.waitForSelector(`${surat} [role="status"]`, { visible: true });
            assert.equal((await page.$$(visibleRows)).length, 0);
            await page.$eval(filter, input => {
                input.value = '';
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
            await page.waitForFunction(selector => document.querySelectorAll(selector).length === 2, {}, visibleRows);
            await clickVisible(page, `${other} > summary`);
            if (data.page === 'kompilasi') {
                assert.equal(await page.$eval(`${surat} [role="progressbar"]`, node => node.getAttribute('aria-valuenow')), '0');
                assert.equal(await page.$eval('[data-snp-workflow-filter]', node => node.textContent.trim()), 'Filter Lanjutan');
                await page.waitForFunction(() => !document.querySelector('[data-snp-open-all]').disabled);
                await clickVisible(page, '[data-snp-open-all]');
                await page.waitForFunction(() => document.querySelectorAll('details[data-snp-surat][open]').length === 2);
                await clickVisible(page, '[data-snp-close-all]');
                await page.waitForFunction(() => !document.querySelector('details[data-snp-surat][open]'));
                await clickVisible(page, `${surat} > summary`);
            }
            if (data.page === 'kompilasi' || data.page === 'reviu') {
                await checkWorkflowLayout(page, data, surat);
            } else {
                assert.ok(await page.$('[data-snp-open-all]'));
            }
            await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
            if (data.screenshot) await page.screenshot({ path: data.screenshot, fullPage: true });
            await page.setViewport({ width: 390, height: 844 });
            assert.equal(await page.$eval(visibleRows, row => getComputedStyle(row).display), 'block');
            assert.ok(await page.$eval('[data-snp-surat-search]', input => input.clientWidth >= 180));
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2));
            if (data.screenshot) await page.screenshot({ path: data.screenshot.replace('.png', '-mobile.png'), fullPage: true });
            await page.setViewport({ width: 1366, height: 900 });
            assert.deepEqual(errors, [], `${data.page}: daftar dan pencarian butir`);
            continue;
        }
        await page.waitForFunction(() => window.Alpine && document.querySelector('[x-data="isianUnitTahapPage()"]')?._x_dataStack);
        if (await page.$('[data-snp-open-all]')) await clickVisible(page, '[data-snp-open-all]');
        assert.deepEqual(errors, [], `${data.mode}: Alpine initialization`);
        if (data.followUpDeadline) {
            assert.equal(await page.$eval('[data-snp-surat-progress]', summary => summary.dataset.snpSuratProgress), 'pending');
            assert.equal(await page.$eval('.snp-isian-unit__round', row => row.textContent.trim().replace(/\s+/g, ' ')), 'Tindak Lanjut Putaran 1 Aktif');
            await checkIsianLayout(page, 2, fixture.screenshot?.replace('.png', '-daftar.png'));
        }
        assert.equal((await page.$$('[data-beri-isian]')).length, data.canCreate ? 1 : 0);
        assert.equal((await page.$$('tbody .snp-butir-read-button')).length, 0);
        if (data.canCreate) {
            await clickVisible(page, '[data-beri-isian]');
            await page.waitForSelector('[data-isian-create-modal]', { visible: true });
            assert.equal(await page.$eval('[data-isian-create] input[name="butir_id"]', node => node.value), String(data.butirId));
            assert.equal(await page.$eval('[data-isian-create] input[name="tahap_id"]', node => node.value), String(data.stageId ?? ''));
            assert.equal(await page.$eval('[data-isian-create] select', node => node.value), String(data.picId));
            assert.equal((await page.$$('[data-isian-create] textarea')).length, 2);
            if (data.followUpDeadline) {
                assert.equal(await page.$eval('[data-isian-round-context] p:first-child', heading => heading.textContent), 'Tindak Lanjut Putaran 1');
                assert.equal(await page.$eval('[data-isian-round-context] p:last-child', deadline => deadline.textContent), 'Batas pengisian ' + data.followUpDeadline);
            }
            const dateFields = await page.$$eval('[data-isian-create] input[type="date"]', inputs =>
                inputs.map(({ name, required, value }) => ({ name, required, value })));
            if (data.responseDates) {
                assert.deepEqual(dateFields, Object.keys(data.responseDates).map(name => ({ name, required: true, value: '' })));
                const memoLabels = await page.$eval('[data-isian-create]', form => ['nomor_surat_direksi', 'tanggal_surat_direksi', 'perihal_memo']
                    .map(name => form.elements.namedItem(name).closest('label').textContent.trim()));
                assert.deepEqual(memoLabels, ['Nomor Memo', 'Tanggal Memo dari Direksi', 'Perihal Memo']);
            }
            if (data.responseDates?.batas_waktu) {
                const measure = () => page.$eval('[data-isian-create]', form => {
                    const labelBounds = name => form.elements.namedItem(name).closest('label').getBoundingClientRect().toJSON();
                    return {
                        number: labelBounds('nomor_surat_direksi'),
                        letterDate: labelBounds('tanggal_surat_direksi'),
                        document: labelBounds('dokumen'),
                        deadline: labelBounds('batas_waktu'),
                    };
                });
                const desktop = await measure();
                assert.equal(desktop.number.top, desktop.letterDate.top);
                assert.ok(desktop.letterDate.left > desktop.number.right && desktop.deadline.top > desktop.document.bottom);

                await page.setViewport({ width: 390, height: 844 });
                const mobile = await measure();
                assert.ok(mobile.letterDate.top > mobile.number.bottom && mobile.deadline.top > mobile.document.bottom);
                assert.ok(mobile.letterDate.right <= 390 && mobile.deadline.right <= 390);
                await page.setViewport({ width: 1366, height: 900 });
            }
            if (!data.responseDates) assert.deepEqual(dateFields, []);
            await page.keyboard.press('Escape');
            await page.waitForSelector('[data-isian-create-modal]', { hidden: true });
        }
        await clickVisible(page, '[data-isian-detail]');
        await page.waitForSelector('[data-isian-detail-modal]', { visible: true });
        await page.waitForFunction(() => getComputedStyle(document.querySelector('[data-isian-detail-modal]')).opacity === '1');
        assert.ok(await page.$eval('[data-isian-detail-modal] .snp-rich-content', node => node.textContent.includes('Isi butir lama')));
        if (data.oldStageId) {
            const options = await page.$$eval('[data-isian-stage] option', nodes => nodes.map(node => ({value: node.value, text: node.textContent})));
            assert.ok(options.some(option => option.text.includes('Putaran 1')));
            assert.ok(options.some(option => option.text.includes('Putaran 2')));
            await page.select('[data-isian-stage]', '1');
            await page.waitForSelector('[data-isian-locked]', { visible: true });
            assert.equal(await page.$eval('[data-edit-via-detail]', node => getComputedStyle(node).display), 'none');
            await page.select('[data-isian-stage]', '0');
        }
        if (data.canEdit) {
            if (data.responseDates) {
                assert.deepEqual(await page.$$eval('[data-isian-detail-modal] time', dates =>
                    dates.filter(node => node.dateTime).map(node => ({ date: node.dateTime, text: node.textContent.trim() }))),
                Object.values(data.responseDates).map(date => ({ date, text: date.split('-').reverse().join('/') })));
            }
            if (data.memoSubject) {
                assert.ok(await page.$eval('[data-isian-detail-modal]', (modal, subject) => modal.innerText.includes(subject), data.memoSubject));
            }
            await page.waitForSelector('[data-edit-via-detail]', { visible: true });
            await page.click('[data-edit-via-detail]');
            await page.waitForSelector('[data-isian-edit-modal]', { visible: true });
            assert.ok((await page.$eval('[data-isian-edit]', node => node.action)).endsWith(data.editPath));
            assert.equal(await page.$eval('[data-isian-edit] textarea[name="isi"]', node => node.value), data.content);
            const dates = await page.$$eval('[data-isian-edit] input[type="date"]', inputs =>
                Object.fromEntries(inputs.map(({ name, value }) => [name, value])));
            assert.deepEqual(dates, data.responseDates ?? {});
            if (data.memoSubject) {
                assert.equal(await page.$eval('[data-isian-edit] input[name="perihal_memo"]', input => input.value), data.memoSubject);
            }
            await page.keyboard.press('Escape');
            await page.waitForSelector('[data-isian-edit-modal]', { hidden: true });
            await clickVisible(page, '[data-isian-detail]');
            await page.waitForSelector('[data-isian-detail-modal]', { visible: true });
        }
        if (data.mode === 'late') {
            await page.click('[data-isian-unit-next]');
            await page.waitForSelector('[data-isian-after-close]', { visible: true });
            await page.waitForSelector('[data-isian-not-compiled]', { visible: true });
            assert.equal(await page.$eval('[data-edit-via-detail]', node => getComputedStyle(node).display), 'none');
        }
        if (data.mode === 'latest') {
            await page.waitForFunction(() => getComputedStyle(document.querySelector('[data-isian-detail-modal]')).opacity === '1');
            if (fixture.screenshot) await page.screenshot({ path: fixture.screenshot, fullPage: true });
            await page.setViewport({ width: 390, height: 844 });
            await page.waitForFunction(() => getComputedStyle(document.querySelector('header').parentElement).paddingLeft === '0px');
            if (fixture.screenshot) await page.screenshot({ path: fixture.screenshot.replace('.png', '-mobile.png'), fullPage: true });
            const overflow = await page.evaluate(() => [...document.querySelectorAll('body *')]
                .filter(node => getComputedStyle(node).position !== 'fixed' && node.getBoundingClientRect().right > innerWidth + 2)
                .map(node => ({ tag: node.tagName, class: node.className, right: Math.round(node.getBoundingClientRect().right) })).slice(0, 15));
            assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2), JSON.stringify(overflow));
            await page.setViewport({ width: 1366, height: 900 });
        }
        assert.deepEqual(errors, [], `${data.mode}: navigation and editing`);
    }
    process.stdout.write('R2 browser: create, Detail, editing, history locking and late markers passed.\n');
} finally {
    await browser?.close();
    await new Promise(resolve => server.close(resolve));
}

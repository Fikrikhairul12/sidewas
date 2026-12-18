import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { extname, join } from 'node:path';
import puppeteer from 'puppeteer';

let input = '';
for await (const chunk of process.stdin) input += chunk;
const { pages, detailPath } = JSON.parse(input);
const previewDirectory = process.env.SIDEWAS_PRODUK_HUKUM_PREVIEW_DIR;
const indexPath = '/produk-hukum';
const mimeTypes = { '.css': 'text/css', '.js': 'application/javascript', '.png': 'image/png', '.woff2': 'font/woff2' };

const server = createServer((request, response) => {
    const url = new URL(request.url, origin);
    const asset = /^\/build\/assets\/([\w.-]+)$/.exec(url.pathname)?.[1];
    if (asset) {
        const path = join('public/build/assets', asset);
        if (existsSync(path)) {
            response.setHeader('Content-Type', mimeTypes[extname(asset)] || 'application/octet-stream');
            return response.end(readFileSync(path));
        }
    }

    let html;
    if (url.pathname === indexPath) {
        if (url.searchParams.get('keyword') === 'Tidak ditemukan') html = pages.empty;
        else if (url.searchParams.get('page') === '2') html = pages.page2;
        else if (url.searchParams.get('keyword')) html = pages.filtered;
        else html = pages.index;
    } else if (url.pathname === detailPath) {
        html = pages.detail;
    }

    if (!html) return response.writeHead(404).end();
    response.setHeader('Content-Type', 'text/html; charset=utf-8');
    response.end(html.replaceAll('http://localhost', origin));
});
await new Promise(done => server.listen(0, '127.0.0.1', done));
const origin = 'http://127.0.0.1:' + server.address().port;
const executablePath = [
    process.env.PUPPETEER_EXECUTABLE_PATH,
    await puppeteer.executablePath().catch(() => undefined),
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    '/usr/bin/chromium', '/usr/bin/google-chrome',
].find(path => path && existsSync(path));

const reducedMotion = [{ name: 'prefers-reduced-motion', value: 'reduce' }];
const menuTrigger = '.produk-hukum-row-menu summary';
const reportDialog = 'dialog[aria-labelledby="produk-hukum-report-title"]';
let browser;

async function waitForLayout(page) {
    await page.evaluate(() => document.fonts.ready.then(() => {}));
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
}

async function capture(page, name, width) {
    if (previewDirectory && [1440, 768, 390].includes(width)) {
        await page.screenshot({
            path: join(previewDirectory, name + '-' + width + '.png'),
            fullPage: name === 'produk-hukum-detail',
        });
    }
}

async function navigate(page, action) {
    await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), action()]);
}

try {
    browser = await puppeteer.launch({ headless: true, executablePath, ignoreDefaultArgs: ['--hide-scrollbars'] });
    const page = await browser.newPage();
    const errors = [];
    page.setDefaultTimeout(9000);
    page.on('pageerror', error => errors.push(error.message));
    await page.evaluateOnNewDocument(() => {
        window.summaryCounted = false;
        new MutationObserver(records => {
            if (records.some(record => record.target.closest('[data-produk-hukum-summary]'))) window.summaryCounted = true;
        }).observe(document, { subtree: true, attributes: true, attributeFilter: ['data-statistics-counting'] });
    });
    await page.setRequestInterception(true);
    page.on('request', request => request.url().startsWith(origin + '/') || request.url().startsWith('data:')
        ? request.continue() : request.abort());

    await page.setViewport({ width: 1440, height: 1040 });
    await page.goto(origin + indexPath, { waitUntil: 'load' });
    await page.waitForFunction(() => window.summaryCounted);
    await page.emulateMediaFeatures(reducedMotion);
    await page.waitForFunction(() => document.querySelector('[data-summary-status="total"] [data-statistics-number-text]').textContent === '17');

    for (const width of [1440, 1024, 768, 390, 320]) {
        await page.setViewport({ width, height: width >= 768 ? 1040 : 950 });
        await page.goto(origin + indexPath, { waitUntil: 'load' });
        await page.waitForFunction(() => Boolean(window.Alpine));
        if (width <= 640) await page.waitForFunction(() => !document.querySelector('.produk-hukum-filters').open);
        await waitForLayout(page);

        const layout = await page.evaluate(() => {
            const masthead = document.querySelector('.workspace-masthead');
            const bounds = selector => document.querySelector(selector).getBoundingClientRect();
            return {
                overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
                summaryColumns: getComputedStyle(document.querySelector('.produk-hukum-summary-cards')).gridTemplateColumns.split(' ').length,
                tableDisplay: getComputedStyle(document.querySelector('.produk-hukum-table')).display,
                filtersOpen: document.querySelector('.produk-hukum-filters').open,
                navbarFits: bounds('.workspace-brand').right <= bounds('.workspace-header-actions').left
                    && bounds('.workspace-header-actions').right <= masthead.getBoundingClientRect().right,
                logoLoaded: document.querySelector('.workspace-emblem').naturalWidth === 612,
            };
        });

        assert.ok(layout.overflow <= 1 && layout.navbarFits && layout.logoLoaded, 'Catalog at ' + width + ': ' + JSON.stringify(layout));
        assert.equal(layout.summaryColumns, width >= 1024 ? 4 : 2);
        assert.equal(layout.tableDisplay, width >= 1024 ? 'table' : 'block');
        assert.equal(layout.filtersOpen, width > 640);
        assert.equal(await page.$eval('.workspace-name', name => name.textContent.trim()), 'Produk Hukum');
        assert.equal(await page.evaluate(() => window.summaryCounted), false);
        await capture(page, 'produk-hukum-daftar', width);
    }

    const summary = '.produk-hukum-filters summary';
    await page.focus(summary);
    await page.keyboard.press('Enter');
    await page.waitForSelector('.produk-hukum-filters[open] select[name="bidang_pengaturan"]', { visible: true });
    await page.focus(summary);
    await page.keyboard.press('Enter');
    await page.waitForFunction(() => !document.querySelector('.produk-hukum-filters').open);

    await page.setViewport({ width: 1440, height: 1040 });
    await page.goto(origin + indexPath, { waitUntil: 'load' });
    await page.click('.workspace-menu-button');
    await page.waitForSelector('#workspace-dialog[open] a[aria-label="Produk Hukum"][aria-current="location"]');
    await page.keyboard.press('Escape');
    await page.waitForSelector('#workspace-dialog', { hidden: true });

    await page.click('.workspace-account-button');
    await page.waitForSelector('#workspace-account-menu', { visible: true });
    assert.equal(await page.$eval('#workspace-account-menu a', link => new URL(link.href).pathname), '/profile');
    await page.keyboard.press('Escape');
    await page.waitForSelector('#workspace-account-menu', { hidden: true });

    await page.click('.produk-hukum-heading-actions button:first-child');
    await page.waitForSelector(reportDialog + '[open]');
    assert.deepEqual(await page.$$eval(reportDialog + ' input[name="report-format"]', radios => radios.map(radio => radio.value)), ['pdf', 'xlsx']);
    await page.click(reportDialog + ' button[aria-label="Tutup rekap"]');
    await page.waitForSelector(reportDialog, { hidden: true });

    const createTrigger = '.produk-hukum-heading-actions button:last-child';
    await page.click(createTrigger);
    await page.waitForSelector('#produk-hukum-create:modal form', { visible: true });
    assert.ok(await page.$eval('#produk-hukum-create', modal => modal.contains(document.activeElement)));
    await page.keyboard.press('Escape');
    await page.waitForSelector('#produk-hukum-create', { hidden: true });
    assert.ok(await page.$eval(createTrigger, trigger => trigger === document.activeElement));

    await page.focus(menuTrigger);
    await page.keyboard.press('Enter');
    await page.waitForSelector('.produk-hukum-row-menu[open] button[type="submit"]', { visible: true });
    await page.keyboard.press('Escape');
    await page.waitForSelector('.produk-hukum-row-menu[open]', { hidden: true });
    assert.ok(await page.$eval(menuTrigger, trigger => trigger === document.activeElement));

    await page.click(menuTrigger);
    await page.waitForSelector('.produk-hukum-row-menu[open] button[type="submit"]', { visible: true });
    const confirmation = new Promise(resolve => page.once('dialog', async dialog => {
        const message = dialog.message();
        await dialog.dismiss();
        resolve(message);
    }));
    const [message] = await Promise.all([confirmation, page.click('.produk-hukum-row-menu[open] button[type="submit"]')]);
    assert.ok(message.includes('Ajukan penghapusan'));
    await page.keyboard.press('Escape');

    await page.type('#produk-hukum-keyword', 'Arsip');
    await page.select('#filter-status-peraturan', 'berlaku');
    await page.focus('#produk-hukum-keyword');
    await navigate(page, () => page.keyboard.press('Enter'));
    let url = new URL(page.url());
    assert.equal(url.searchParams.get('keyword'), 'Arsip');
    assert.equal(url.searchParams.get('status_peraturan'), 'berlaku');
    assert.equal(await page.$eval('.statistics-dashboard__active-filters', element => element.textContent.trim()), '2 aktif');
    assert.equal(await page.$eval('[data-summary-status="total"] [data-statistics-number-text]', number => number.textContent), '17');

    await navigate(page, () => page.click('.produk-hukum-pagination a[aria-label="Halaman 2"]'));
    url = new URL(page.url());
    assert.equal(url.searchParams.get('keyword'), 'Arsip');
    assert.equal(url.searchParams.get('page'), '2');
    assert.match(await page.$eval('.produk-hukum-pagination p', element => element.textContent), /9–12/);
    await page.goBack({ waitUntil: 'load' });

    await navigate(page, () => page.click('.produk-hukum-entry-title[href*="' + detailPath + '?"]'));
    const detailUrl = page.url();
    assert.equal(new URL(detailUrl).pathname, detailPath);
    assert.equal(new URL(detailUrl).searchParams.get('status_peraturan'), 'berlaku');
    const backUrl = await page.$eval('.produk-hukum-back', link => new URL(link.href).searchParams.get('keyword'));
    assert.equal(backUrl, 'Arsip');
    assert.equal(await page.$$('.produk-hukum-file').then(items => items.length), 4);
    assert.equal(await page.$$('.produk-hukum-file a[aria-label^="Preview"]').then(items => items.length), 2);
    assert.equal(await page.$$('.produk-hukum-relation a').then(items => items.length), 1);

    for (const width of [1440, 1024, 768, 390, 320]) {
        await page.setViewport({ width, height: width >= 768 ? 1100 : 950 });
        await waitForLayout(page);
        const geometry = await page.evaluate(() => {
            const bounds = selector => document.querySelector(selector).getBoundingClientRect().toJSON();
            const flatRows = selector => Array.from(document.querySelectorAll(selector), (row, index) => {
                const style = getComputedStyle(row);
                return style.backgroundColor === 'rgba(0, 0, 0, 0)' && style.backgroundImage === 'none'
                    && style.borderRadius === '0px' && style.borderTopWidth === (index === 0 ? '0px' : '1px')
                    && style.borderRightWidth === '0px' && style.borderBottomWidth === '0px' && style.borderLeftWidth === '0px';
            });
            return {
                overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
                documents: bounds('.produk-hukum-documents'),
                reading: bounds('.produk-hukum-reading'),
                regulation: bounds('.produk-hukum-regulation'),
                metadataColumns: Array.from(document.querySelectorAll('.produk-hukum-metadata-group dl'),
                    group => getComputedStyle(group).gridTemplateColumns.split(' ').length),
                metadataGroups: flatRows('.produk-hukum-metadata-group'),
                fileRows: flatRows('.produk-hukum-file'),
                relatedRows: flatRows('.produk-hukum-relation'),
            };
        });
        assert.ok(geometry.overflow <= 1, 'Detail overflow at ' + width + ': ' + JSON.stringify(geometry));
        assert.deepEqual(geometry.metadataColumns, [2, 2, 2]);
        assert.deepEqual(geometry.metadataGroups, [true, true, true], 'Metadata groups should use only dividers');
        assert.deepEqual(geometry.fileRows, [true, true, true, true], 'Attachments should use only row dividers');
        assert.deepEqual(geometry.relatedRows, [true, true], 'Related regulations should use only row dividers');
        if (width >= 1024) {
            assert.ok(geometry.documents.left >= geometry.reading.right);
            assert.ok(geometry.reading.width > geometry.documents.width * 1.8);
        } else {
            assert.ok(geometry.documents.top >= geometry.regulation.bottom);
            assert.ok(geometry.documents.bottom <= geometry.reading.top);
        }
        await capture(page, 'produk-hukum-detail', width);
    }

    await navigate(page, () => page.click('.produk-hukum-back'));
    assert.equal(new URL(page.url()).searchParams.get('keyword'), 'Arsip');
    await navigate(page, () => page.click('.produk-hukum-filter-actions a'));
    await page.type('#produk-hukum-keyword', 'Tidak ditemukan');
    await navigate(page, () => page.keyboard.press('Enter'));
    await page.waitForSelector('.produk-hukum-empty');
    assert.equal(await page.$eval('.produk-hukum-empty h3', heading => heading.textContent), 'Tidak ada hasil pencarian');
    await navigate(page, () => page.click('.produk-hukum-empty a'));
    assert.equal(new URL(page.url()).search, '');
    assert.deepEqual(errors, []);
} finally {
    await browser?.close();
    server.close();
}

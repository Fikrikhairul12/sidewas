import assert from 'node:assert/strict';
import { existsSync, mkdirSync, readFileSync } from 'node:fs';
import { extname, join } from 'node:path';
import puppeteer from 'puppeteer';

let input = '';
for await (const chunk of process.stdin) input += chunk;
const { pages, recordId, formLookups } = JSON.parse(input);
const origin = 'http://127.0.0.1';
const index = '/snp/perekaman';
const cards = 'details[data-snp-jenis]';
const first = cards + '[data-snp-surat="aktif-' + recordId + '"]';
const filter = '[data-snp-workflow-filter]';
const filterPanel = '#snp-workflow-filters';
const previewDir = process.env.SIDEWAS_PEREKAMAN_PREVIEW_DIR;
const mime = { '.css': 'text/css', '.js': 'text/javascript', '.png': 'image/png', '.woff2': 'font/woff2' };
const executablePath = [
    process.env.PUPPETEER_EXECUTABLE_PATH,
    await puppeteer.executablePath().catch(() => undefined),
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
].find(path => path && existsSync(path));

function pageKey(url) {
    for (const [name, value] of [...url.searchParams]) {
        if (!value) url.searchParams.delete(name);
    }
    url.searchParams.sort();
    return url.pathname + url.search;
}

const fixtures = new Map(Object.entries(pages).map(([path, html]) => [pageKey(new URL(path, origin)), html]));
const browser = await puppeteer.launch({ headless: true, executablePath });
const errors = [];

try {
    const page = await browser.newPage();
    page.setDefaultTimeout(12000);
    page.on('pageerror', error => errors.push(error.message));
    await page.setRequestInterception(true);
    page.on('request', async request => {
        const url = new URL(request.url());
        const html = fixtures.get(pageKey(url));
        if (request.isNavigationRequest() && request.method() === 'GET' && html) {
            return request.respond({ contentType: 'text/html; charset=utf-8', body: html });
        }
        const lookup = formLookups[pageKey(url)];
        if (request.method() === 'GET' && lookup) {
            return request.respond({ contentType: 'application/json', body: JSON.stringify(lookup) });
        }
        const asset = url.pathname.match(/^\/build\/assets\/([\w.-]+)$/)?.[1];
        if (asset && mime[extname(asset)]) {
            const file = join('public/build/assets', asset);
            if (existsSync(file)) return request.respond({ contentType: mime[extname(asset)], body: readFileSync(file) });
        }
        if (request.isNavigationRequest()) console.error('Missing fixture for ' + request.method() + ' ' + pageKey(url));
        return request.abort();
    });

    async function open(path = index) {
        await page.goto(origin + path, { waitUntil: 'load' });
        if (path.startsWith(index) && !path.includes('tidak%20ada%20hasil')) {
            await page.waitForFunction(() => window.Alpine && !document.querySelector('[data-snp-open-all]')?.closest('[x-cloak]'));
        }
    }

    async function capture(name, selector) {
        if (!previewDir) return;
        mkdirSync(previewDir, { recursive: true });
        await page.evaluate(() => document.fonts.ready);
        const target = selector ? await page.$(selector) : page;
        if (selector) {
            await target.evaluate(element => Promise.allSettled(element.getAnimations({ subtree: true }).map(animation => animation.finished)));
        }
        await target.screenshot({ path: join(previewDir, name + '.png') });
    }

    function readNavbar() {
        const header = document.querySelector('.workspace-header');
        const style = getComputedStyle(header);
        return [style.backgroundImage, style.fontFamily, style.borderBottomWidth, style.boxShadow];
    }

    await page.setViewport({ width: 1440, height: 1000 });
    await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
    await open('/snp/tanggapan');
    const referenceNavbar = await page.evaluate(readNavbar);
    const referenceToolbar = await page.$eval('[data-snp-workflow-toolbar]', element => {
        const style = getComputedStyle(element);
        return [style.backgroundColor, style.borderColor, style.borderRadius];
    });
    await capture('reference-tanggapan');
    await open('/snp/dashboard');
    assert.deepEqual(await page.evaluate(readNavbar), referenceNavbar);
    await capture('reference-dashboard-snp');
    await open('/?jenis_rapat=snp');
    assert.deepEqual(await page.evaluate(readNavbar), referenceNavbar);
    await capture('reference-statistik');

    await open();
    assert.deepEqual(await page.evaluate(readNavbar), referenceNavbar);
    assert.deepEqual(await page.$eval('[data-snp-workflow-toolbar]', element => {
        const style = getComputedStyle(element);
        return [style.backgroundColor, style.borderColor, style.borderRadius];
    }), referenceToolbar);
    await page.emulateMediaFeatures([]);
    await open();
    assert.equal(await page.$$eval(cards, elements => elements.length), 10);
    assert.equal(await page.$$eval(cards + '[open]', elements => elements.length), 0);
    assert.deepEqual(await page.$$eval('select[name="per_page"] option', elements => elements.map(option => option.value)), ['5', '10', '25', '50']);
    assert.equal(await page.$eval(filter, element => element.getAttribute('aria-expanded')), 'false');
    await page.waitForFunction(() => [...document.querySelectorAll('[data-snp-summary-value]')]
        .every(element => element.textContent === element.dataset.snpSummaryValue));
    await capture('perekaman-desktop');

    await page.focus(first + ' > summary');
    await page.keyboard.press('Enter');
    await page.waitForSelector(first + '[open]');
    assert.equal(await page.$$eval(cards + '[open]', elements => elements.length), 1);
    assert.equal(await page.$$eval(first + ' > summary a, ' + first + ' > summary button', elements => elements.length), 0);
    await page.waitForSelector(first + ' [data-deadline="soon"]', { visible: true });
    assert.match(await page.$eval(first + ' .snp-perekaman-card__dates', dates => dates.textContent), /2 hari tersisa/);
    assert.match(await page.$eval(first + ' .snp-perekaman-card__items', items => items.textContent), /Operasional Layanan/);
    assert.equal(await page.$$eval(first + ' .snp-perekaman-card__previews > li', items => items.length), 3);
    assert.equal(await page.$$eval(first + ' .snp-perekaman-card__documents a', links => links.length), 2);
    await page.focus(first + ' [data-surat-tenggat] details > summary');
    await page.keyboard.press('Enter');
    await page.waitForSelector(first + ' [data-surat-tenggat] details[open]');
    await page.evaluate(() => window.scrollTo(0, 0));
    await capture('perekaman-expanded', first);

    for (const [button, kind] of [['detail', 'detail'], ['edit', 'edit'], ['add-butir', 'add-butir']]) {
        const trigger = first + ' [data-perekaman-' + button + ']';
        const dialog = '[data-perekaman-dialog="' + kind + '"]';
        await page.click(trigger);
        await page.waitForSelector(dialog + ' [role="dialog"]', { visible: true });
        assert.equal(await page.$$eval(cards + '[open]', elements => elements.length), 1);
        if (kind === 'detail') {
            await page.waitForFunction(selector => document.querySelector(selector).textContent.includes('Detail Butir SNP')
                && document.querySelector(selector).textContent.includes('Mencatat perkembangan setiap rekomendasi pengawasan.'), {}, dialog);
        }
        await page.waitForFunction(selector => document.activeElement.matches(selector + ' [data-snp-modal-close]'), {}, dialog);
        await page.keyboard.press('Escape');
        await page.waitForSelector(dialog, { hidden: true });
        await page.waitForFunction(selector => document.activeElement.matches(selector), {}, trigger);
    }

    const createDialog = '[data-perekaman-dialog="create"]';
    const createForm = createDialog + ' form';
    const noticeFields = createForm + ' [data-perekaman-notification-fields]';
    const check = noticeFields + ' input[name="kirim_notifikasi"]';
    const address = noticeFields + ' input[type="email"]';
    await page.click('.snp-perekaman-heading button');
    await page.waitForSelector(createForm, { visible: true });
    assert.ok(await page.$eval(noticeFields, fieldset =>
        fieldset.nextElementSibling.querySelector('button[type="submit"]').textContent.includes('Simpan Perekaman Surat')));
    assert.equal(await page.$eval(check, node => node.checked), false);
    await page.waitForSelector(address, { hidden: true });

    await page.$eval(createForm + ' input[name="tanggal_surat"]', node => {
        node.value = '2027-01-04';
        node.dispatchEvent(new Event('change', { bubbles: true }));
    });
    await page.waitForFunction(selector => document.querySelector(selector).textContent === 'Senin, 25 Januari 2027 pukul 23.59 WIB',
        {}, createForm + ' [data-snp-deadline-preview]');

    await page.click(check);
    await page.waitForSelector(address, { visible: true });
    await page.waitForSelector(noticeFields + ' datalist option');
    await page.type(address, 'pic-surat@gmail.com');
    await page.click(noticeFields + ' > div > button:last-child');
    await page.type(address + '[id="snp-penerima-email-1"]', 'pic-surat@example.test');
    assert.deepEqual(await page.$eval(createForm, form => new FormData(form).getAll('penerima_notifikasi[]')),
        ['pic-surat@gmail.com', 'pic-surat@example.test']);
    await page.click(check);
    await page.waitForSelector(address, { hidden: true });
    assert.deepEqual(await page.$eval(createForm, form => new FormData(form).getAll('penerima_notifikasi[]')), []);
    await page.keyboard.press('Escape');
    await page.waitForSelector(createDialog, { hidden: true });

    const deleteTrigger = first + ' [data-perekaman-permanent-delete]';
    const deleteDialog = first + ' dialog.snp-perekaman-delete-dialog';
    const deleteSubmit = deleteDialog + ' [type="submit"]';
    await page.click(deleteTrigger);
    await page.waitForSelector(deleteDialog + '[open]', { visible: true });
    assert.equal(await page.$eval(deleteSubmit, button => button.disabled), true);
    await page.type(deleteDialog + ' [name="alasan"]', 'Surat uji');
    await page.type(deleteDialog + ' [name="konfirmasi_nomor_surat"]', 'B/203/PENGAWASAN/2026');
    await page.waitForFunction(selector => !document.querySelector(selector).disabled, {}, deleteSubmit);
    await page.click(deleteDialog + ' [type="button"]');
    await page.waitForSelector(deleteDialog, { hidden: true });
    assert.equal(await page.$$eval(cards + '[open]', elements => elements.length), 1);
    assert.equal(await page.$('[data-snp-surat-loading]').then(async element => element.isVisible()), false);

    await page.click('[data-snp-open-all]');
    await page.waitForFunction(selector => [...document.querySelectorAll(selector)].every(element => element.open), {}, cards);
    await page.click('[data-snp-close-all]');
    await page.waitForFunction(selector => [...document.querySelectorAll(selector)].every(element => !element.open), {}, cards);

    const nextLink = '.snp-surat-pagination a[aria-label="Halaman berikutnya"]';
    await page.$eval(nextLink, link => {
        link.addEventListener('click', event => event.preventDefault(), { once: true });
    });
    await page.focus(nextLink);
    await page.keyboard.press('Enter');
    await page.waitForSelector('[data-snp-surat-loading]', { visible: true });
    await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
    assert.match(await page.$eval('.snp-surat-pagination p', element => element.textContent), /11–14 dari 14 surat/);
    assert.equal(await page.$$eval(cards + '[open]', elements => elements.length), 0);

    await open();
    await page.type('[data-snp-surat-search]', 'evaluasi');
    await Promise.all([page.waitForNavigation(), page.focus('[data-snp-surat-search]').then(() => page.keyboard.press('Enter'))]);
    assert.equal(await page.$$eval(cards, elements => elements.length), 2);
    assert.equal(await page.$$eval(cards + '[open]', elements => elements.length), 0);
    await page.click(filter);
    await page.waitForSelector(filterPanel, { visible: true });
    await page.select('#filter-snp-cluster', '1');
    assert.equal(await page.$eval('#filter-snp-subcluster option[value="2"]', element => element.hidden), true);
    await page.select('#filter-snp-subcluster', '1');
    await Promise.all([page.waitForNavigation(), page.click(filterPanel + ' button[type="submit"]')]);
    assert.equal(await page.$$eval(cards, elements => elements.length), 1);
    assert.equal(await page.$$eval('[data-snp-surat-filter-remove]', elements => elements.length), 3);
    assert.equal(await page.$eval(filter, element => element.getAttribute('aria-expanded')), 'false');
    assert.match(await page.$eval('[data-snp-surat-filter-remove="sub_cluster_id"]', element => element.textContent), /Pengelolaan SDM/);
    await Promise.all([page.waitForNavigation(), page.click('[data-snp-surat-filter-remove="sub_cluster_id"]')]);
    assert.deepEqual(await page.$$eval('[data-snp-surat-filter-remove]', elements =>
        elements.map(element => element.dataset.snpSuratFilterRemove)), ['keyword', 'cluster_id']);
    await Promise.all([page.waitForNavigation(), page.click('[data-snp-surat-reset]')]);
    assert.equal(await page.$$eval(cards, elements => elements.length), 10);

    await page.type('[data-snp-surat-search]', 'tidak ada hasil');
    await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
    assert.match(await page.$eval('.snp-workflow-empty', element => element.textContent), /Tidak ada surat yang sesuai/);

    await open();
    await Promise.all([page.waitForNavigation(), page.select('select[name="per_page"]', '5')]);
    assert.equal(await page.$$eval(cards, elements => elements.length), 5);

    for (const width of [820, 390, 320]) {
        await page.setViewport({ width, height: 900 });
        await open();
        if (width === 390) {
            await page.waitForFunction(() => document.querySelector('[data-snp-summary-value="14"]').textContent === '14');
            await capture('perekaman-mobile');
        }
        await page.click(first + ' > summary');
        await page.waitForSelector(first + '[open] [data-perekaman-detail]', { visible: true });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth), true, String(width));
        const columns = await page.$eval(first + ' .snp-perekaman-card__sections', element =>
            getComputedStyle(element).gridTemplateColumns.split(' ').length);
        assert.equal(columns, 1);
        if (width === 390) {
            await capture('perekaman-mobile-expanded', first);
        }
    }

    await open(index + '?keyword=evaluasi&cluster_id=1&sub_cluster_id=1&per_page=10');
    await page.click(filter);
    await page.waitForSelector(filterPanel, { visible: true });
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth), true, '320 with filters');

    await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
    await open();
    assert.equal(await page.$eval('[data-snp-summary-value="14"]', element => element.textContent), '14');
    assert.equal(await page.$eval(first, element => parseFloat(getComputedStyle(element).transitionDuration) < .01), true);
    assert.deepEqual(errors, []);
} catch (error) {
    if (errors.length) console.error(errors.join('\n'));
    throw error;
} finally {
    await browser.close();
}

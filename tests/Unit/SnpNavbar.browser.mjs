import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { extname, join } from 'node:path';
import puppeteer from 'puppeteer';

let dashboard = '';
for await (const chunk of process.stdin) dashboard += chunk;

const url = 'http://127.0.0.1/snp/dashboard';
const contentTypes = { '.css': 'text/css', '.js': 'application/javascript', '.png': 'image/png', '.woff2': 'font/woff2' };
const executablePath = [
    process.env.PUPPETEER_EXECUTABLE_PATH,
    await puppeteer.executablePath().catch(() => undefined),
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
].find(path => path && existsSync(path));

const browser = await puppeteer.launch({ headless: true, executablePath, ignoreDefaultArgs: ['--hide-scrollbars'] });
try {
    const page = await browser.newPage();
    await page.evaluateOnNewDocument(() => {
        window.snpAnimatedPanels = new Set();
        document.addEventListener('animationstart', event => {
            if (event.animationName === 'snp-appear') window.snpAnimatedPanels.add(event.target);
        });
    });
    await page.setRequestInterception(true);
    page.on('request', request => {
        if (request.url() === url) {
            return request.respond({
                contentType: 'text/html; charset=utf-8',
                body: dashboard.replace(/https?:\/\/[^/"\s]+\/build\//g, '/build/'),
            });
        }

        const asset = /^\/build\/assets\/([\w.-]+)$/.exec(new URL(request.url()).pathname)?.[1];
        const contentType = asset && contentTypes[extname(asset)];
        if (contentType) {
            const file = join('public/build/assets', asset);
            if (existsSync(file)) return request.respond({ contentType, body: readFileSync(file) });
        }

        return request.abort();
    });

    await page.setViewport({ width: 1536, height: 900 });
    await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'no-preference' }]);
    await page.goto(url, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    await page.waitForSelector('#snp-committee-chart[style][width]');
    await page.waitForSelector('#snp-year-chart[style][width]');
    assert.equal(await page.evaluate(() => window.scrollY), 0);
    await page.waitForFunction(() => {
        const overview = document.querySelector('.snp-dashboard-overview.snp-revealed');
        return overview && getComputedStyle(overview).transform === 'none';
    });

    const scrollWithinSummary = await page.evaluate(async () => {
        const nav = document.querySelector('[data-snp-section-nav]');
        let changes = 0;
        const observer = new MutationObserver(records => { changes += records.length; });
        observer.observe(nav, { subtree: true, attributes: true, attributeFilter: ['aria-current'] });
        for (const top of [35, 70, 105, 140]) {
            window.scrollTo({ top, behavior: 'instant' });
            await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        }
        observer.disconnect();
        return { active: nav.querySelector('[aria-current="location"]').hash, changes, scrollY };
    });
    assert.equal(scrollWithinSummary.scrollY, 140);
    assert.equal(scrollWithinSummary.active, '#ringkasan');
    assert.equal(scrollWithinSummary.changes, 0);

    await page.click('[data-snp-section-nav] a[href="#komite"]');
    await page.waitForFunction(() => document.querySelector('[data-snp-section-nav] a[aria-current="location"]').hash === '#komite');
    assert.equal(await page.$eval('#komite .snp-chart-panel', el => getComputedStyle(el).animationName), 'none');
    await page.$eval('#komite .snp-view-switch', el => el.scrollIntoView({ block: 'center', behavior: 'instant' }));
    await page.click('#komite .snp-view-switch button:nth-child(2)');
    await page.waitForFunction(() => window.snpAnimatedPanels.has(document.querySelector('#komite .snp-table-panel')));
    await page.evaluate(() => window.snpAnimatedPanels.clear());
    await page.click('#komite .snp-view-switch button:nth-child(1)');
    await page.waitForFunction(() => window.snpAnimatedPanels.has(document.querySelector('#komite .snp-chart-panel')));
    await page.evaluate(() => window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' }));
    await page.waitForFunction(() => document.querySelector('[data-snp-section-nav] a[aria-current="location"]').hash === '#pic');
    await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));

    for (const width of [1536, 1440, 1366, 1280, 820, 390, 320]) {
        await page.setViewport({ width, height: 900 });
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        const layout = await page.evaluate(() => {
            const bounds = selector => document.querySelector(selector).getBoundingClientRect();
            const navbar = document.querySelector('.workspace-navbar');
            const dashboard = bounds('.snp-dashboard');
            const masthead = bounds('.workspace-masthead');
            const sectionLinks = bounds('.snp-section-links');
            const brand = bounds('.workspace-brand');
            const logo = bounds('.workspace-emblem');
            const actions = bounds('.workspace-header-actions');
            return {
                aligned: [masthead, sectionLinks].every(box => Math.abs(box.left - dashboard.left) < 1 && Math.abs(box.right - dashboard.right) < 1),
                links: [...navbar.querySelectorAll('a')].map(link => link.textContent.trim()),
                separateRow: navbar.getBoundingClientRect().top >= brand.bottom,
                navOverflow: navbar.scrollWidth - navbar.clientWidth,
                pageOverflow: Math.max(0, document.documentElement.scrollWidth - document.documentElement.clientWidth),
                logoWidth: logo.width,
                logoFits: logo.right <= actions.left && brand.right <= actions.left,
                logoRight: logo.right,
                brandRight: brand.right,
                actionsLeft: actions.left,
            };
        });

        assert.ok(layout.aligned && layout.pageOverflow === 0, 'Header and dashboard must fit and align at ' + width + ': ' + JSON.stringify(layout));
        const minLogoWidth = width >= 1366 ? 110 : width > 500 ? 78 : 56;
        assert.ok(layout.logoFits && layout.logoWidth >= minLogoWidth, 'The larger logo must fit beside the header actions at ' + width + ': ' + JSON.stringify(layout));
        assert.equal(layout.links.length, 9);
        assert.ok(layout.links.includes('Arsip SNP'));
        if (width >= 1440) assert.equal(layout.separateRow, false);
        if (width <= 1280) assert.equal(layout.separateRow, true);
        if (width >= 820) assert.equal(layout.navOverflow, 0, 'All SNP navigation links should fit at ' + width);
    }

    await page.focus('.workspace-navbar li:last-child a');
    await page.waitForFunction(() => {
        const link = document.activeElement;
        const navbar = link.closest('.workspace-navbar');
        return navbar && navbar.scrollLeft > 0 && link.getBoundingClientRect().right <= navbar.getBoundingClientRect().right + 1;
    });

    await page.click('.workspace-header [data-workspace-toggle]');
    await page.waitForSelector('#workspace-dialog[open]');
    assert.ok(await page.$eval('.sidewas-sidebar-logo', element => {
        const logo = element.getBoundingClientRect();
        const close = document.querySelector('.sidewas-sidebar-close').getBoundingClientRect();
        return logo.width > 160 && logo.right <= close.left;
    }));
} finally {
    await browser.close();
}

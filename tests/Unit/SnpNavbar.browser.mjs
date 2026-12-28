import assert from 'node:assert/strict';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { extname, join } from 'node:path';
import puppeteer from 'puppeteer';

let input = '';
for await (const chunk of process.stdin) input += chunk;
const pages = JSON.parse(input);

const snpUrl = 'http://127.0.0.1/snp/dashboard';
const statisticsUrl = 'http://127.0.0.1/';
const widths = [1536, 1440, 1366, 1280, 820, 500, 390, 320];
const previewDirectory = process.env.SIDEWAS_NAVBAR_PREVIEW_DIR;
const dashboardPreviewDirectory = process.env.SIDEWAS_SNP_PREVIEW_DIR;
const contentTypes = { '.css': 'text/css', '.js': 'application/javascript', '.png': 'image/png', '.woff2': 'font/woff2' };
const executablePath = [
    process.env.PUPPETEER_EXECUTABLE_PATH,
    await puppeteer.executablePath().catch(() => undefined),
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
].find(path => path && existsSync(path));

function readHeader() {
    const element = selector => document.querySelector(selector);
    const bounds = selector => element(selector).getBoundingClientRect();
    const masthead = bounds('.workspace-masthead');
    const header = bounds('.workspace-header');
    const actions = bounds('.workspace-header-actions');
    const sharedProperties = {
        '.workspace-header': ['backgroundImage', 'borderBottomWidth', 'boxShadow', 'fontFamily'],
        '.workspace-masthead': ['minHeight', 'columnGap'],
        '.workspace-emblem': ['width', 'height'],
        '.workspace-name': ['color', 'fontSize', 'fontWeight'],
        '.workspace-menu-button': ['minHeight', 'borderRadius', 'paddingInlineStart', 'backgroundImage', 'boxShadow'],
        '.workspace-avatar': ['height', 'width', 'backgroundColor', 'color'],
        '.workspace-account-menu': ['width', 'borderRadius', 'backgroundColor', 'boxShadow'],
    };

    return {
        styles: Object.fromEntries(Object.entries(sharedProperties).map(([selector, properties]) => {
            const style = getComputedStyle(element(selector));
            return [selector, properties.map(property => style[property])];
        })),
        insets: [masthead.left - header.left, header.right - masthead.right],
        height: header.height,
        title: element('.workspace-name').textContent.trim(),
        titleVisible: getComputedStyle(element('.workspace-name')).display !== 'none',
        username: element('.workspace-account-name').textContent.trim(),
        usernameVisible: getComputedStyle(element('.workspace-account-name')).display !== 'none',
        initial: element('.workspace-avatar').textContent.trim(),
        fits: bounds('.workspace-brand').right <= actions.left && actions.right <= masthead.right
            && bounds('.workspace-menu-button').right <= bounds('.workspace-account-button').left
            && element('.workspace-header').scrollWidth === element('.workspace-header').clientWidth,
    };
}

async function captureHeader(page, name, width) {
    if (!previewDirectory || ![1536, 390].includes(width)) return;
    const header = await page.waitForSelector('.workspace-header', { visible: true });
    await header.screenshot({ path: join(previewDirectory, name + '-' + width + '.png') });
}

async function checkDashboardAppearance(page) {
    await page.waitForFunction(() => {
        const count = document.querySelector('.snp-hero-number [data-snp-count]');
        return count.textContent === count.dataset.snpCount;
    });

    const appearance = await page.evaluate(() => {
        const style = (selector, pseudo) => getComputedStyle(document.querySelector(selector), pseudo);

        return {
            background: style('.snp-dashboard-page').backgroundImage,
            heroBackground: style('.snp-hero').backgroundImage,
            heroDecoration: style('.snp-hero', '::after').content,
            committeeTints: new Set([...document.querySelectorAll('.snp-committee')]
                .map(card => getComputedStyle(card).backgroundImage)).size,
            recapSurface: style('.snp-recap').backgroundColor,
            recapBlur: style('.snp-recap').backdropFilter,
            navBlur: style('.snp-section-nav').backdropFilter,
            responseBlur: style('.snp-response').backdropFilter,
            donutCenter: style('.snp-committee .snp-donut > div').backgroundColor,
            period: document.querySelector('.snp-period select').name,
            refresh: new URL(document.querySelector('.snp-refresh').href).pathname,
        };
    });

    assert.match(appearance.background, /radial-gradient.*radial-gradient/);
    assert.match(appearance.heroBackground, /radial-gradient.*radial-gradient/);
    assert.equal(appearance.heroDecoration, 'none');
    assert.equal(appearance.committeeTints, 3);
    assert.match(appearance.recapSurface, /rgba\(/);
    assert.equal(appearance.recapBlur, 'none');
    assert.equal(appearance.navBlur, 'none');
    assert.equal(appearance.responseBlur, 'blur(14px)');
    assert.equal(appearance.donutCenter, 'rgba(0, 0, 0, 0)');
    assert.equal(appearance.period, 'periode_dewas');
    assert.equal(appearance.refresh, '/snp/dashboard');

    for (const type of ['committee', 'year']) {
        const chart = await page.$eval('#snp-' + type + '-chart', canvas => {
            const context = canvas.getContext('2d');
            const { width, height } = canvas;
            const pixels = context.getImageData(0, 0, width, height).data;
            const colors = getComputedStyle(canvas);
            const contains = key => {
                const hex = colors.getPropertyValue('--snp-' + key).trim().slice(1);
                const [red, green, blue] = hex.match(/../g).map(channel => parseInt(channel, 16));
                for (let offset = 0; offset < pixels.length; offset += 4) {
                    if (pixels[offset] === red && pixels[offset + 1] === green && pixels[offset + 2] === blue
                        && pixels[offset + 3] === 255) return true;
                }
                return false;
            };
            const { rows } = JSON.parse(document.querySelector('#' + canvas.id + '-data').textContent);
            const table = [...canvas.closest('.snp-recap').querySelectorAll('tbody tr')]
                .map(row => [...row.cells].slice(0, 5).map(cell => cell.textContent.trim()));
            const series = rows.map(({ label, counts }) => (
                [label, counts.surat, counts.jumlah, counts.selesai, counts.proses].map(String)
            ));

            return { transparent: pixels[3] === 0, finished: contains('selesai'), active: contains('proses'), table, series };
        });

        assert.ok(chart.transparent && chart.finished && chart.active, type + ' chart keeps a clear background and semantic colors');
        assert.deepEqual(chart.series, chart.table, type + ' chart and table report the same counts');
    }
}

async function checkDrillDown(page, selector, filterName) {
    const link = await page.waitForSelector(selector, { visible: true });
    await link.evaluate(element => element.scrollIntoView({ block: 'center', behavior: 'instant' }));
    const label = await link.evaluate(element => element.dataset.groupLabel);
    await link.click();
    await page.waitForSelector('#snp-letter-dialog[open]', { visible: true });

    assert.equal(await page.$eval('#snp-letter-dialog-title', heading => heading.textContent.trim()), label);
    assert.ok(await page.$('#snp-letter-dialog [data-snp-letter-list] li a'));
    assert.ok(await page.$eval('[data-snp-letter-detail]', (anchor, filter) => new URL(anchor.href).searchParams.has(filter), filterName));

    await page.keyboard.press('Escape');
    await page.waitForSelector('#snp-letter-dialog', { hidden: true });
}

async function captureDashboard(page) {
    const samples = await page.evaluate(async () => {
        const distance = document.documentElement.scrollHeight - innerHeight;
        const nextFrame = () => new Promise(resolve => requestAnimationFrame(resolve));
        const timestamps = [await nextFrame()];
        for (let frame = 1; frame <= 45; frame++) {
            window.scrollTo({ top: distance * frame / 45, behavior: 'instant' });
            timestamps.push(await nextFrame());
        }
        window.scrollTo({ top: 0, behavior: 'instant' });
        await nextFrame();

        return timestamps.slice(1).map((time, index) => time - timestamps[index]);
    });
    await page.waitForFunction(() => document.querySelector('.snp-dashboard')
        .getAnimations({ subtree: true }).every(animation => animation.playState !== 'running'));
    await page.screenshot({ path: join(dashboardPreviewDirectory, 'snp-dashboard.png'), fullPage: true });
    writeFileSync(join(dashboardPreviewDirectory, 'scroll-frame-times.json'), JSON.stringify(samples));
}

async function waitForWorkspace(page) {
    await page.waitForFunction(() => {
        const drawer = document.querySelector('#workspace-dialog');
        return drawer?.open && Math.abs(drawer.getBoundingClientRect().left) < 1;
    });
}

async function checkStatisticsNavigation(page, width) {
    const account = '.workspace-account-button';
    const menu = '#workspace-account-menu';
    const workspace = '.workspace-menu-button';
    const dialog = '#workspace-dialog';

    await page.click(account);
    await page.waitForSelector(menu, { visible: true });
    assert.equal(await page.$eval(account, button => button.getAttribute('aria-expanded')), 'true');
    assert.equal(await page.$eval(menu + ' .workspace-account-email', email => email.textContent.trim()), 'nama.pengguna@sidewas.test');
    assert.equal(await page.$eval(menu + ' a', link => new URL(link.href).pathname), '/profile');
    assert.deepEqual(await page.$eval(menu + ' form', form => [
        new URL(form.action).pathname, form.method, Boolean(form.querySelector('input[name="_token"]')?.value),
    ]), ['/logout', 'post', true]);
    await page.focus(menu + ' a');
    await page.keyboard.press('Escape');
    await page.waitForSelector(menu, { hidden: true });
    assert.ok(await page.$eval(account, button => document.activeElement === button && button.getAttribute('aria-expanded') === 'false'));
    await page.click(account);
    const emptyHeaderPoint = await page.evaluate(() => {
        const brand = document.querySelector('.workspace-brand').getBoundingClientRect();
        const actions = document.querySelector('.workspace-header-actions').getBoundingClientRect();
        return { x: (brand.right + actions.left) / 2, y: (actions.top + actions.bottom) / 2 };
    });
    await page.mouse.click(emptyHeaderPoint.x, emptyHeaderPoint.y);
    await page.waitForSelector(menu, { hidden: true });
    assert.equal(await page.$eval(account, button => button.getAttribute('aria-expanded')), 'false');

    await page.click(workspace);
    await waitForWorkspace(page);
    assert.equal(await page.$eval(workspace, button => button.getAttribute('aria-expanded')), 'true');
    await page.waitForSelector(dialog + ' a[aria-label="Statistik"][aria-current="location"]', { visible: true });

    const submenu = dialog + ' summary[aria-label="Ragab"]';
    const expanded = dialog + ' details[open] summary[aria-label="Ragab"]';
    await page.click(submenu);
    await page.waitForSelector(expanded);
    await page.click(submenu);
    await page.waitForSelector(expanded, { hidden: true });

    await page.click(dialog + ' [data-workspace-close]');
    await page.waitForSelector(dialog, { hidden: true });
    assert.ok(await page.$eval(workspace, button => document.activeElement === button && button.getAttribute('aria-expanded') === 'false'));

    await page.click(workspace);
    await waitForWorkspace(page);
    await page.mouse.click(width - 28, 300);
    await page.waitForSelector(dialog, { hidden: true });
}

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
        const path = new URL(request.url()).pathname;
        if (request.isNavigationRequest() && Object.hasOwn(pages, path)) {
            return request.respond({
                contentType: 'text/html; charset=utf-8',
                body: pages[path].replace(/https?:\/\/[^/"\s]+\/build\//g, '/build/'),
            });
        }

        const asset = /^\/build\/assets\/([\w.-]+)$/.exec(path)?.[1];
        const contentType = asset && contentTypes[extname(asset)];
        if (contentType) {
            const file = join('public/build/assets', asset);
            if (existsSync(file)) return request.respond({ contentType, body: readFileSync(file) });
        }

        return request.abort();
    });

    await page.setViewport({ width: 1536, height: 900 });
    await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'no-preference' }]);
    await page.goto(snpUrl, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    await page.waitForSelector('#snp-committee-chart[style][width]');
    await page.waitForSelector('#snp-year-chart[style][width]');
    assert.equal(await page.evaluate(() => window.scrollY), 0);
    await page.waitForFunction(() => {
        const overview = document.querySelector('.snp-dashboard-overview.snp-revealed');
        return overview && getComputedStyle(overview).transform === 'none';
    });

    await checkDashboardAppearance(page);
    if (dashboardPreviewDirectory) {
        await page.screenshot({ path: join(dashboardPreviewDirectory, 'snp-ringkasan.png') });
    }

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
    if (dashboardPreviewDirectory) {
        await captureDashboard(page);
    }

    const areaMode = '#area [aria-label="Dasar rekap area"] button';
    await page.$eval(areaMode, button => button.scrollIntoView({ block: 'center', behavior: 'instant' }));
    await page.click(areaMode + ':nth-child(2)');
    await page.waitForSelector(areaMode + ':nth-child(2)[aria-pressed="true"]');
    await page.click(areaMode + ':nth-child(1)');
    await page.waitForSelector(areaMode + ':nth-child(1)[aria-pressed="true"]');
    await checkDrillDown(page, '#area .snp-rank-row[data-snp-letters]', 'area_id');
    await checkDrillDown(page, '#pic .snp-rank-row[data-snp-letters^="direktorat-"]', 'direktorat_id');

    await page.evaluate(() => window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'instant' }));
    await page.waitForFunction(() => document.querySelector('[data-snp-section-nav] a[aria-current="location"]').hash === '#pic');
    await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));

    const snpHeaders = new Map();
    for (const width of widths) {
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
        snpHeaders.set(width, await page.evaluate(readHeader));
        await captureHeader(page, 'snp-dewas', width);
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

    await page.goto(statisticsUrl, { waitUntil: 'load' });
    await page.evaluate(() => document.fonts.ready);
    for (const width of widths) {
        await page.setViewport({ width, height: 900 });
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
        const header = await page.evaluate(readHeader);
        const reference = snpHeaders.get(width);
        assert.deepEqual(header.styles, reference.styles, 'Shared navbar styles at ' + width);
        assert.deepEqual(header.insets, reference.insets, 'Shared navbar insets at ' + width);
        if (width >= 1440) assert.equal(header.height, reference.height, 'Shared desktop navbar height');
        assert.ok(header.fits, 'Statistics navbar must fit at ' + width);
        assert.equal(header.title, 'Statistik Pengawasan');
        assert.equal(header.username, 'nama.pengguna');
        assert.equal(header.initial, 'N');
        assert.equal(header.titleVisible, width > 440);
        assert.equal(header.usernameVisible, width > 780);
        assert.equal(await page.$('.workspace-header nav'), null);
        await captureHeader(page, 'statistik-pengawasan', width);
        if ([1536, 390].includes(width)) await checkStatisticsNavigation(page, width);
    }

    await page.click('.workspace-menu-button');
    await waitForWorkspace(page);
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'load' }),
        page.click('#workspace-dialog a[aria-label="SNP Dewas"]'),
    ]);
    assert.equal(new URL(page.url()).pathname, '/snp/dashboard');
    await page.waitForSelector('.workspace-navbar a[aria-current="page"]');
    await page.click('.workspace-menu-button');
    await waitForWorkspace(page);
    await page.waitForSelector('#workspace-dialog a[aria-label="SNP Dewas"][aria-current="location"]', { visible: true });
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'load' }),
        page.click('#workspace-dialog a[aria-label="Statistik"]'),
    ]);
    assert.equal(new URL(page.url()).pathname, '/');
    assert.equal(await page.$eval('.workspace-name', title => title.textContent.trim()), 'Statistik Pengawasan');

    await page.setViewport({ width: 390, height: 900 });
    await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
    await page.goto(snpUrl, { waitUntil: 'load' });
    await page.waitForSelector('#snp-year-chart[style][width]');
    assert.equal(await page.$('.snp-dashboard-overview.snp-revealed'), null);
    assert.equal(await page.$eval('.snp-hero-donut', element => getComputedStyle(element, '::before').animationName), 'none');
    assert.equal(await page.$eval('.snp-year-chart', element => getComputedStyle(element).animationName), 'none');
    assert.equal(await page.$eval('.snp-hero-number [data-snp-count]', element => element.textContent === element.dataset.snpCount), true);

    if (dashboardPreviewDirectory) {
        await page.evaluate(() => document.fonts.ready);
        await page.screenshot({ path: join(dashboardPreviewDirectory, 'snp-mobile.png'), fullPage: true });
    }
} finally {
    await browser.close();
}

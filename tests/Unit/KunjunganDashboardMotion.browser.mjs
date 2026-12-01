import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { extname, join } from 'node:path';
import puppeteer from 'puppeteer';

let input = '';
for await (const chunk of process.stdin) input += chunk;
const pages = JSON.parse(input);
const [dashboardPath, mapPath, monevPath, legacyPath] = Object.keys(pages);
const contentTypes = { '.css': 'text/css', '.js': 'application/javascript', '.png': 'image/png', '.woff2': 'font/woff2', '.json': 'application/json' };
const server = createServer((request, response) => {
    if (Object.hasOwn(pages, request.url)) {
        response.setHeader('Content-Type', 'text/html; charset=utf-8');
        return response.end(pages[request.url].replace(/https?:\/\/[^/"\s]+\/build\//g, '/build/'));
    }

    const asset = /^\/build\/assets\/([\w.-]+)$/.exec(request.url)?.[1];
    const type = asset && contentTypes[extname(asset)];
    if (type) {
        const file = join('public/build/assets', asset);
        if (existsSync(file)) {
            response.setHeader('Content-Type', type);
            return response.end(readFileSync(file));
        }
    }

    response.writeHead(404).end();
});
const executablePath = [
    process.env.PUPPETEER_EXECUTABLE_PATH,
    await puppeteer.executablePath().catch(() => undefined),
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
].find(path => path && existsSync(path));

await new Promise(done => server.listen(0, '127.0.0.1', done));
const origin = `http://127.0.0.1:${server.address().port}`;
let browser;
try {
    browser = await puppeteer.launch({ headless: true, executablePath, ignoreDefaultArgs: ['--hide-scrollbars'] });
    const page = await browser.newPage();
    page.setDefaultTimeout(8000);
    await page.setViewport({ width: 1366, height: 1000 });
    await page.setRequestInterception(true);
    page.on('request', request => request.url().startsWith(origin + '/') || request.url().startsWith('data:')
        ? request.continue() : request.abort());

    await page.evaluateOnNewDocument(() => localStorage.setItem('sidewas.workspace.expanded', 'true'));
    const media = value => page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value }]);
    await media('no-preference');
    await page.goto(origin + dashboardPath, { waitUntil: 'networkidle0' });
    await page.waitForSelector('.visit-map-pulse');

    const samples = await page.evaluate(async () => {
        const header = document.querySelector('.workspace-header');
        const tab = header.querySelector('.workspace-navbar a[aria-current="page"]');
        const indicator = tab.querySelector('.workspace-nav-indicator');
        const menu = header.querySelector('.workspace-menu-button');
        const point = document.querySelector('.visit-map-point');
        const ring = document.querySelector('.visit-map-pulse');
        const mapPane = document.querySelector('.leaflet-map-pane');
        const animations = [...header.getAnimations({ subtree: true }), ...ring.getAnimations()];
        for (const animation of animations) animation.pause();
        await Promise.all(animations.map(animation => animation.ready));

        const box = element => {
            const { x, y, width, height } = element.getBoundingClientRect();
            return [x + width / 2, y + height / 2, width, height];
        };
        const sample = progress => {
            for (const animation of animations) {
                const { delay, duration } = animation.effect.getTiming();
                animation.currentTime = delay + progress * duration;
            }
            return {
                divider: Number.parseFloat(getComputedStyle(header).backgroundPositionX.split(',')[1]),
                tabGlow: Number.parseFloat(getComputedStyle(indicator).backgroundPositionX.split(',')[1]),
                menuShine: getComputedStyle(menu, '::after').backgroundPosition,
                fixed: [header, tab, menu, point].map(box).concat(mapPane.style.transform, point.getAttribute('d')),
                ring: box(ring),
                opacity: Number(getComputedStyle(ring).opacity),
            };
        };
        const frames = [0, 0.15, 0.55, 0.8, 0.9].map(sample);
        sample(0.15);
        return { frames, count: animations.length, pointerEvents: getComputedStyle(ring).pointerEvents };
    });

    const [start, sweep, middle, rest, end] = samples.frames;
    assert.equal(samples.count, 4);
    assert.equal(samples.pointerEvents, 'none');
    assert.ok(start.divider < sweep.divider && sweep.divider < end.divider);
    assert.ok(start.tabGlow > sweep.tabGlow && sweep.tabGlow > middle.tabGlow);
    assert.equal(rest.tabGlow, end.tabGlow);
    assert.notEqual(start.menuShine, sweep.menuShine);
    assert.notEqual(sweep.menuShine, middle.menuShine);
    assert.equal(middle.menuShine, end.menuShine);
    assert.ok(sweep.ring[2] > start.ring[2] && middle.ring[2] > sweep.ring[2]);
    assert.ok(sweep.opacity > middle.opacity && end.opacity === 0);
    for (const frame of samples.frames) {
        assert.deepEqual(frame.fixed, start.fixed);
        const [x, y] = frame.fixed[3];
        assert.ok(Math.abs(frame.ring[0] - x) < 0.05 && Math.abs(frame.ring[1] - y) < 0.05);
    }

    const checkMarker = async () => {
        await page.click('.visit-map-point');
        await page.waitForSelector('.leaflet-popup .map-popup h3');
        assert.equal(await page.$eval('.leaflet-popup .map-popup h3', node => node.textContent), 'Kantor Jakarta');
        await page.click('.leaflet-popup-close-button');
    };

    await checkMarker();
    await media('reduce');
    await page.waitForFunction(() => window.matchMedia('(prefers-reduced-motion: reduce)').matches
        && document.querySelector('.workspace-header').getAnimations({ subtree: true }).length === 0);
    assert.equal(await page.$eval('.visit-map-point', point => point.getAnimations().length), 0);
    assert.equal(await page.$eval('.visit-map-pulse', ring => getComputedStyle(ring).opacity), '0');
    await checkMarker();

    await media('no-preference');

    const panel = '#workspace-dialog';
    const toggle = '[data-workspace-toggle]';
    const closeButton = '[data-workspace-close]';
    const snp = 'a[aria-label="SNP Dewas"]';
    const checkOverflow = async () => {
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
    };
    const layout = () => page.evaluate(() => {
        const selectors = ['.sidewas-workspace-main', '.sidewas-workspace-main > header', '.workspace-content',
            '.monev-kpis', '.monev-map-svg', '.map-canvas'];
        return {
            scroll: [window.scrollX, window.scrollY],
            boxes: selectors.map(selector => document.querySelector(selector)).filter(Boolean).map(element => {
                const { x, y, width, height } = element.getBoundingClientRect();
                return [x, y, width, height];
            }),
        };
    });

    async function checkInitiallyClosed() {
        await page.waitForSelector(panel, { hidden: true });
        assert.equal(await page.$eval(panel, drawer => drawer.open), false);
        assert.equal(await page.$eval(toggle, button => button.getAttribute('aria-expanded')), 'false');
        assert.equal((await layout()).boxes[0][0], 0);
    }

    async function openDrawer() {
        await page.$eval(toggle, button => button.scrollIntoView({ block: 'nearest' }));
        const before = await layout();
        await page.click(toggle);
        await page.waitForFunction(() => {
            const drawer = document.querySelector('#workspace-dialog');
            return drawer.matches(':modal') && Math.abs(drawer.getBoundingClientRect().left) < .5;
        });
        assert.equal(await page.$eval(toggle, button => button.getAttribute('aria-expanded')), 'true');
        assert.equal(await page.$eval(closeButton, button => document.activeElement === button), true);
        assert.deepEqual(await page.$eval('.sidewas-sidebar-logo', image => [
            image.naturalWidth, image.naturalHeight, image.parentElement.getBoundingClientRect().height,
        ]), [612, 242, 70]);
        assert.equal(await page.$eval(panel, drawer => drawer.contains(document.elementFromPoint(12, 12))), true);
        assert.equal(await page.$eval('html', html => getComputedStyle(html).overflowY), 'hidden');
        assert.deepEqual(await layout(), before);
        await checkOverflow();
        return before;
    }

    async function checkDrawerClosed(before) {
        await page.waitForFunction(() => {
            const button = document.querySelector('[data-workspace-toggle]');
            return !document.querySelector('#workspace-dialog').open
                && document.activeElement === button && button.getAttribute('aria-expanded') === 'false';
        });
        await page.waitForSelector(panel, { hidden: true });
        assert.equal(await page.$eval(toggle, button => button.getAttribute('aria-expanded')), 'false');
        assert.deepEqual(await layout(), before);
    }

    await checkInitiallyClosed();
    assert.equal(await page.$eval(toggle, button => button.textContent.trim()), 'Workspace');
    assert.ok(await page.$eval('.workspace-navbar', nav => nav.scrollWidth <= nav.clientWidth));
    const dashboardLayout = await openDrawer();
    assert.match(await page.$eval(snp, link => link.href), /\/snp\/dashboard$/);
    assert.equal(await page.$('summary[aria-label="SNP Dewas"]'), null);
    const mainIcons = await page.$$eval(':is(a[aria-label="Kunjungan Kerja"], a[aria-label="SNP Dewas"]) > svg.sidewas-sidebar-icon',
        icons => icons.map(icon => Array.from(icon.children, part => part.getAttribute('d'))));
    assert.equal(mainIcons.length, 2);
    assert.deepEqual(mainIcons[0], mainIcons[1]);
    assert.equal(await page.$eval('a[aria-label="Kunjungan Kerja"]', link => link.getAttribute('aria-current')), 'location');
    await page.keyboard.press('Escape');
    await checkDrawerClosed(dashboardLayout);
    await checkMarker();

    await page.goto(origin + legacyPath, { waitUntil: 'networkidle0' });
    await checkInitiallyClosed();
    assert.equal(await page.$eval(toggle, button => button.textContent.trim()), 'Workspace');
    const legacyLayout = await openDrawer();
    assert.ok(await page.$('a[aria-label="Manajemen User"]'));
    await page.click(closeButton);
    await checkDrawerClosed(legacyLayout);

    await page.goto(origin + mapPath, { waitUntil: 'networkidle0' });
    await page.waitForSelector('.visit-map-point');
    await checkInitiallyClosed();
    assert.equal(await page.$('.visit-map-pulse'), null);
    assert.equal(await page.$eval('.workspace-header', header => header.getAnimations({ subtree: true }).length), 0);

    assert.equal(await page.$eval('.workspace-emblem[alt="Logo SIDEWAS"]', logo => logo.naturalWidth), 612);
    await page.waitForSelector('.visit-map-geography .monev-provinces path');
    const nativePaths = await page.$$eval('.visit-map-geography .monev-provinces path', paths => paths.map(path => path.getAttribute('d')));
    assert.equal(await page.$('.leaflet-tile-pane img'), null);
    await checkMarker();
    const countryWidth = await page.$eval('.visit-map-geography', svg => svg.getBoundingClientRect().width);
    await page.click('.map-region-button');
    await page.waitForFunction(width => document.querySelector('.visit-map-geography').getBoundingClientRect().width > width * 2, {}, countryWidth);
    assert.match(await page.$eval('.map-unit-history', link => link.href), /[?&]unit_id=\d+/);
    await page.click('.map-reset');
    await page.waitForFunction(width => Math.abs(document.querySelector('.visit-map-geography').getBoundingClientRect().width - width) < 1, {}, countryWidth);
    assert.equal(await page.$eval('.map-region-button', button => document.activeElement === button), true);

    await page.goto(origin + monevPath, { waitUntil: 'networkidle0' });
    await page.waitForSelector('.monev-map-svg .monev-provinces path');
    await checkInitiallyClosed();
    const monevLayout = await openDrawer();
    await page.mouse.click(900, 170);
    await checkDrawerClosed(monevLayout);
    const dashboardPaths = await page.$$eval('.monev-map-svg .monev-provinces path', paths => paths.map(path => path.getAttribute('d')));
    assert.deepEqual(dashboardPaths, nativePaths);
    await page.$eval('.monev-map-svg', svg => svg.scrollIntoView({ block: 'center' }));
    const mapView = () => page.$eval('.monev-map-svg', svg => svg.getAttribute('viewBox'));
    assert.equal(await mapView(), '0 -12 1000 400');
    const regionPin = '.monev-region-pin.is-visited';
    const originalPosition = await page.$eval(regionPin, pin => pin.getAttribute('transform'));
    const westJava = await page.$$eval('.monev-map-svg path[data-map-region="jabar"]', paths => {
        for (const path of paths) {
            const bounds = path.getBoundingClientRect();
            for (let y = bounds.top + 2; y < bounds.bottom; y += 4) {
                for (let x = bounds.left + 2; x < bounds.right; x += 4) {
                    if (document.elementFromPoint(x, y) === path) return { x, y };
                }
            }
        }
    });
    assert.ok(westJava);
    await page.mouse.click(westJava.x, westJava.y);
    await page.waitForFunction(() => {
        const width = document.querySelector('.monev-map-svg').viewBox.baseVal.width;
        return width > 300 && width < 950;
    });
    await page.waitForFunction(() => document.querySelector('.monev-map-svg').viewBox.baseVal.width <= 200);
    assert.match(await page.$eval('.monev-map-selected strong', node => node.textContent), /Jawa Barat/);
    assert.equal(await page.$eval(regionPin, pin => pin.getAttribute('transform')), originalPosition);
    await page.click('.monev-map-selected .monev-text-action');
    await page.waitForSelector('.monev-drawer[open]');
    await page.keyboard.press('Escape');
    await page.waitForSelector('.monev-drawer[open]', { hidden: true });

    await media('reduce');
    assert.equal(await page.$eval('.monev-map-pulse', ring => getComputedStyle(ring).display), 'none');
    await page.click('.monev-map-clear');
    assert.equal(await mapView(), '0 -12 1000 400');
    await page.click('.monev-region-row');
    assert.ok(Number((await mapView()).split(' ')[2]) <= 200);
    await page.click('.monev-map-tabs button[aria-pressed="false"]');
    assert.equal(await mapView(), '0 -12 1000 400');
    assert.ok(await page.$('.monev-network-pin'));

    await media('no-preference');
    await page.setViewport({ width: 900, height: 850 });
    await checkInitiallyClosed();
    const tabletLayout = await openDrawer();
    await page.mouse.click(650, 160);
    await checkDrawerClosed(tabletLayout);

    await page.setViewport({ width: 390, height: 640 });
    await checkInitiallyClosed();
    const mobileLayout = await openDrawer();
    await page.waitForSelector(snp, { visible: true });
    await page.click('summary[aria-label="Ragab"]');
    await page.waitForSelector('details[open] a[href$="/ragab/perekaman"]', { visible: true });
    const headerStayedPut = await page.$eval('.sidewas-sidebar-nav', nav => {
        const header = nav.previousElementSibling;
        const start = header.getBoundingClientRect().top;
        nav.scrollTop = nav.scrollHeight;
        return nav.scrollTop > 0 && header.getBoundingClientRect().top === start;
    });
    assert.equal(headerStayedPut, true);
    await checkOverflow();
    await page.keyboard.press('Escape');
    await checkDrawerClosed(mobileLayout);

    await media('reduce');
    await openDrawer();
    assert.equal(await page.$eval(panel, drawer => getComputedStyle(drawer).transitionDuration), '0s');
    await page.setViewport({ width: 1366, height: 1000 });
    assert.equal(await page.$eval(panel, drawer => drawer.matches(':modal')), true);
    const resizedLayout = await layout();
    await page.click(closeButton);
    await checkDrawerClosed(resizedLayout);
    assert.equal(await page.$eval('html', html => getComputedStyle(html).overflowY), 'visible');

    await page.setViewport({ width: 390, height: 740 });
    await page.goto(origin + legacyPath, { waitUntil: 'networkidle0' });
    await checkInitiallyClosed();
    const mobileLegacyLayout = await openDrawer();
    await page.keyboard.press('Escape');
    await checkDrawerClosed(mobileLegacyLayout);
} finally {
    await browser?.close();
    server.close();
}

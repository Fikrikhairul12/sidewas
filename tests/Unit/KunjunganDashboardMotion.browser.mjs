import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { extname, join } from 'node:path';
import puppeteer from 'puppeteer';

let input = '';
for await (const chunk of process.stdin) input += chunk;
const { pages, assets } = JSON.parse(input);
const [dashboardPath, mapPath] = Object.keys(pages);
const tags = assets.map(asset => asset.endsWith('.css')
    ? `<link rel="stylesheet" href="/build/${asset}">`
    : `<script type="module" src="/build/${asset}"></script>`).join('');
const contentTypes = { '.css': 'text/css', '.js': 'application/javascript', '.png': 'image/png', '.woff2': 'font/woff2', '.geojson': 'application/json' };
const server = createServer((request, response) => {
    if (Object.hasOwn(pages, request.url)) {
        response.setHeader('Content-Type', 'text/html; charset=utf-8');
        return response.end(pages[request.url].replace('</head>', tags + '</head>'));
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
    browser = await puppeteer.launch({ headless: true, executablePath });
    const page = await browser.newPage();
    page.setDefaultTimeout(8000);
    await page.setViewport({ width: 1366, height: 1000 });
    await page.setRequestInterception(true);
    page.on('request', request => request.url().startsWith(origin + '/') || request.url().startsWith('data:')
        ? request.continue() : request.abort());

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

    const checkClicks = async () => {
        await page.click('.workspace-menu-button');
        await page.waitForSelector('#workspace-dialog[open]');
        await page.keyboard.press('Escape');
        await page.waitForSelector('#workspace-dialog[open]', { hidden: true });
        await page.click('.visit-map-point');
        await page.waitForSelector('.leaflet-popup .map-popup h3');
        assert.equal(await page.$eval('.leaflet-popup .map-popup h3', node => node.textContent), 'Kantor Jakarta');
        await page.click('.leaflet-popup-close-button');
    };

    await checkClicks();
    await media('reduce');
    await page.waitForFunction(() => window.matchMedia('(prefers-reduced-motion: reduce)').matches
        && document.querySelector('.workspace-header').getAnimations({ subtree: true }).length === 0);
    assert.equal(await page.$eval('.visit-map-point', point => point.getAnimations().length), 0);
    assert.equal(await page.$eval('.visit-map-pulse', ring => getComputedStyle(ring).opacity), '0');
    await checkClicks();

    await media('no-preference');
    await page.goto(origin + mapPath, { waitUntil: 'networkidle0' });
    await page.waitForSelector('.visit-map-point');
    assert.equal(await page.$('.visit-map-pulse'), null);
    assert.equal(await page.$eval('.workspace-header', header => header.getAnimations({ subtree: true }).length), 0);
} finally {
    await browser?.close();
    server.close();
}

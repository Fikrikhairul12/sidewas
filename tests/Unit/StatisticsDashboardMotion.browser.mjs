import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { extname, join } from 'node:path';
import puppeteer from 'puppeteer';

let input = '';
for await (const chunk of process.stdin) input += chunk;
const pages = JSON.parse(input);
const contentTypes = { '.css': 'text/css', '.js': 'application/javascript', '.png': 'image/png', '.woff2': 'font/woff2', '.json': 'application/json' };
let pauseNext = 0;
let failNext = false;
const server = createServer((request, response) => {
    const url = new URL(request.url, origin);
    const asset = /^\/build\/assets\/([\w.-]+)$/.exec(url.pathname)?.[1];
    if (asset && existsSync(join('public/build/assets', asset))) {
        response.setHeader('Content-Type', contentTypes[extname(asset)]);
        return response.end(readFileSync(join('public/build/assets', asset)));
    }
    if (url.pathname === '/test/statistics-motion.js') {
        response.setHeader('Content-Type', 'application/javascript');
        return response.end(readFileSync('resources/js/statistics-motion.js'));
    }
    if (url.pathname !== '/') return response.writeHead(404).end();
    if (failNext) {
        failNext = false;
        return response.writeHead(503).end();
    }

    const key = url.searchParams.has('status_surat') ? 'closed' : url.searchParams.has('status_butir') ? 'items' : 'all';
    const reply = () => {
        response.setHeader('Content-Type', 'text/html; charset=utf-8');
        response.end(pages[key].replaceAll('http://localhost', origin));
    };
    const delay = pauseNext;
    pauseNext = 0;
    if (delay) setTimeout(reply, delay);
    else reply();
});
await new Promise(done => server.listen(0, '127.0.0.1', done));
const origin = 'http://127.0.0.1:' + server.address().port;
const executablePath = [
    process.env.PUPPETEER_EXECUTABLE_PATH,
    await puppeteer.executablePath().catch(() => undefined),
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
].find(path => path && existsSync(path));

const counter = key => `[data-statistics-number="${key}"]`;
const total = counter('surat:total');
const ring = '[data-statistics-donut="surat:summary"]';
const text = (page, key) => page.$eval(counter(key) + ' [data-statistics-number-text]', element => element.textContent);
let browser;

async function expectSettled(page) {
    await page.waitForFunction(() =>
        !document.querySelector('[data-statistics-counting], [data-statistics-progress-active], [data-statistics-results][aria-busy="true"]'));
}

async function expectReloadAtTop(page) {
    const scrollRestoration = await page.evaluate(() => window.history.scrollRestoration);
    await page.evaluate(() => window.scrollTo({ top: 48, behavior: 'instant' }));
    assert.equal(await page.evaluate(() => window.scrollY), 48);
    await page.reload({ waitUntil: 'load' });
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    assert.equal(await page.evaluate(() => window.scrollY), 0, 'Browser reload should return Statistik Pengawasan to the top');
    assert.equal(await page.evaluate(() => window.history.scrollRestoration), scrollRestoration);
}

try {
    browser = await puppeteer.launch({ headless: true, executablePath });
    const page = await browser.newPage();
    const errors = [];
    page.setDefaultTimeout(6500);
    page.on('pageerror', error => errors.push(error.message));
    await page.evaluateOnNewDocument(() => {
        window.statisticsIntro = [];
        const animate = Element.prototype.animate;
        const introParts = Object.entries({
            welcome: '[data-statistics-welcome]',
            heading: '[data-statistics-welcome] h1',
            description: '.statistics-dashboard__welcome-description',
            logo: '.statistics-dashboard__welcome-logo',
            statistics: '.statistics-dashboard__heading',
            filter: '[data-statistics-filter-panel]',
        });
        Element.prototype.animate = function (frames, timing) {
            const part = introParts.find(([, selector]) => this.matches(selector));
            if (part) {
                window.statisticsIntro.push({ part: part[0], delay: timing.delay, duration: timing.duration, ...frames[0] });
            }
            return animate.call(this, frames, timing);
        };

        window.chartAnimationFrames = [];
        window.statisticsTooltip = '';
        window.statisticsCounts = {};
        window.statisticsStarts = {};
        new MutationObserver(records => {
            for (const { target } of records) {
                if (target.hasAttribute('data-statistics-counting')) {
                    const key = target.dataset.statisticsNumber;
                    window.statisticsCounts[key] = (window.statisticsCounts[key] ?? 0) + 1;
                    if (key === 'surat:total') {
                        (window.statisticsStarts[key] ??= []).push({
                            value: target.querySelector('[data-statistics-number-text]').textContent,
                            width: target.getBoundingClientRect().width,
                            ring: document.querySelector('[data-statistics-donut="surat:summary"]').style.getPropertyValue('--statistics-donut-motion'),
                        });
                    }
                }
            }
        }).observe(document, { subtree: true, attributes: true, attributeFilter: ['data-statistics-counting'] });

        const colors = new Set([0x206bac, 0xb96b1e, 0x7561be, 0x2b7757]);
        const fillText = CanvasRenderingContext2D.prototype.fillText;
        CanvasRenderingContext2D.prototype.fillText = function (value, ...args) {
            if (this.canvas.closest('#grafik-surat') && (value === '12' || value === '5') && this.fillStyle === '#0f2a45') {
                const ratio = this.getTransform().d;
                const y = Math.round(args[1] * ratio);
                const pixels = this.getImageData(0, y, this.canvas.width, 1).data;
                let width = 0;
                let first = -1;
                let last = -1;
                for (let i = 0; i < pixels.length; i += 4) {
                    if (!colors.has((pixels[i] << 16) + (pixels[i + 1] << 8) + pixels[i + 2])) continue;
                    if (first < 0) first = i / 4;
                    last = i / 4;
                    width++;
                }
                window.chartAnimationFrames.push({ value, opacity: this.globalAlpha, width, gaps: last - first + 1 - width, first: first / ratio, y: args[1] });
            }
            if (this.canvas.closest('#grafik-surat') && typeof value === 'string' && value.includes(' surat (')) {
                window.statisticsTooltip = value;
            }
            return fillText.call(this, value, ...args);
        };
    });
    await page.setRequestInterception(true);
    page.on('request', request => request.url().startsWith(origin + '/') || request.url().startsWith('data:')
        ? request.continue() : request.abort());
    await page.setViewport({ width: 1280, height: 700 });
    await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'no-preference' }]);
    await page.goto(origin, { waitUntil: 'domcontentloaded' });
    await page.waitForFunction(() => window.statisticsStarts['surat:total']?.length === 1);
    const intro = await page.evaluate(() => window.statisticsIntro);
    assert.deepEqual(intro.map(({ part }) => part).sort(), ['description', 'filter', 'heading', 'logo', 'statistics', 'welcome']);
    assert.ok(intro.every(({ duration, opacity }) => duration >= 400 && duration <= 600 && opacity === 0));
    const { welcome, heading, description, logo, statistics, filter } = Object.fromEntries(intro.map(animation => [animation.part, animation]));
    assert.match(welcome.transform, /translateY\(/);
    assert.match(logo.transform, /translateX\(/);
    assert.ok(welcome.delay < heading.delay && heading.delay < description.delay);
    assert.ok(description.delay < statistics.delay && statistics.delay < filter.delay);

    const initial = await page.evaluate(() => window.statisticsStarts['surat:total'][0]);
    assert.equal(initial.value, '0');
    assert.ok(initial.ring);
    assert.equal(await page.$eval(total + ' .sr-only', el => el.textContent), '16');
    assert.equal(await page.evaluate(() => window.statisticsCounts['butir:total']), undefined);
    await expectSettled(page);
    assert.equal(await text(page, 'surat:total'), '16');
    assert.equal(await text(page, 'surat:summary:percent'), '31,3%');
    assert.equal(await page.$eval(ring, el => el.style.getPropertyValue('--statistics-donut-motion')), '');
    const samples = await page.evaluate(async () => {
        const { createDashboardMotion } = await import('/test/statistics-motion.js');
        const fixture = document.createElement('div');
        fixture.className = 'statistics-dashboard';
        fixture.style.cssText = 'position: fixed; top: 0; left: 0';
        fixture.innerHTML = `<div data-statistics-reveal>
            <span class="statistics-dashboard__number" data-statistics-number="total" data-statistics-value="26" data-statistics-label="26" data-statistics-precision="0"><span data-statistics-number-text>26</span></span>
            <span class="statistics-dashboard__number" data-statistics-number="persen" data-statistics-value="7.7" data-statistics-label="7,7%" data-statistics-precision="1"><span data-statistics-number-text>7,7%</span></span>
        </div>`;
        document.body.append(fixture);

        const request = window.requestAnimationFrame;
        const cancel = window.cancelAnimationFrame;
        let nextFrame;
        window.requestAnimationFrame = callback => { nextFrame = callback; return 1; };
        window.cancelAnimationFrame = () => { nextFrame = undefined; };
        try {
            const motion = createDashboardMotion(fixture, undefined, () => {});
            const startedAt = performance.now();
            const numbers = [...fixture.querySelectorAll('[data-statistics-number-text]')];
            const result = [0, 150, 300, 600, 1300].map(elapsed => {
                const frame = nextFrame;
                nextFrame = undefined;
                frame?.(startedAt + elapsed);
                const [total, percent] = numbers.map(number => number.textContent);
                return { total, percent, transform: getComputedStyle(numbers[0]).transform };
            });
            motion.stop();
            return result;
        } finally {
            window.requestAnimationFrame = request;
            window.cancelAnimationFrame = cancel;
            fixture.remove();
        }
    });
    assert.equal(samples[0].total, '0');
    assert.equal(samples.at(-1).total, '26');
    assert.ok(samples.every(({ total }) => /^\d+$/.test(total) && Number(total) >= 0 && Number(total) <= 26));
    assert.ok(samples.some(({ total }) => Number(total) > 0 && Number(total) < 26));
    assert.ok(samples.every(({ percent, transform }) => /^\d+,\d%$/.test(percent) && transform === 'none'));

    await page.$eval('#grafik-surat', el => el.scrollIntoView({ block: 'end' }));
    await page.waitForFunction(() => window.chartAnimationFrames.some(frame => frame.value === '12' && frame.opacity < .99)).catch(async error => {
        throw new Error(error.message + ' ' + JSON.stringify(await page.evaluate(() => window.chartAnimationFrames.slice(-6))));
    });
    assert.ok(await page.$eval('#grafik-surat canvas', el => el.width > 0));
    await page.waitForFunction(() => window.chartAnimationFrames.at(-1)?.opacity === 1);
    const initialBar = await page.evaluate(() => window.chartAnimationFrames.filter(frame => frame.value === '12'));
    assert.ok(
        initialBar.some(frame => frame.opacity < .99 && frame.width > 0 && frame.width < initialBar.at(-1).width * .95),
        JSON.stringify(initialBar.filter(frame => frame.opacity < .99).slice(0, 8)),
    );
    assert.ok(initialBar.filter(frame => frame.width > 20).every(frame => frame.gaps <= 3));
    const chart = await page.$('#grafik-surat canvas');
    const chartBox = await chart.boundingBox();
    await page.mouse.move(chartBox.x + initialBar.at(-1).first + 8, chartBox.y + initialBar.at(-1).y);
    await page.waitForFunction(() => window.statisticsTooltip.includes(' surat (') && window.statisticsTooltip.endsWith('%)'));
    await page.mouse.move(0, 0);
    await page.focus('[aria-controls="tabel-surat"]');
    await page.keyboard.press('Enter');
    assert.equal(await page.$eval('#tabel-surat', el => el.hidden), false);
    await page.focus('[aria-controls="grafik-surat"]');
    await page.keyboard.press('Enter');
    assert.equal(await page.$eval('#grafik-surat', el => el.hidden), false);

    await page.$eval('[data-statistics-workflow="butir"] .statistics-dashboard__hero', el => el.scrollIntoView({ block: 'center' }));
    await page.waitForFunction(() => window.statisticsCounts['butir:total'] === 1);
    await expectSettled(page);
    assert.equal(await text(page, 'butir:total'), '6');
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.$eval('[data-statistics-workflow="butir"] .statistics-dashboard__hero', el => el.scrollIntoView({ block: 'center' }));
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))));
    assert.equal(await page.evaluate(() => window.statisticsCounts['butir:total']), 1);

    await page.evaluate(() => window.scrollTo(0, 0));
    await page.select('[name="status_surat"]', 'tuntas');
    await page.evaluate(() => window.scrollTo(0, 160));
    const scrollBeforeFilter = await page.evaluate(() => window.scrollY);
    pauseNext = 300;
    await page.click('[data-statistics-action="apply"]');
    assert.equal(await page.$eval('[data-statistics-action="apply"]', el => el.getAttribute('aria-busy')), 'true');
    await page.waitForSelector(total + '[data-statistics-value="5"]');
    await page.waitForFunction(() => window.statisticsStarts['surat:total'].length === 2);
    const filterStart = await page.evaluate(() => window.statisticsStarts['surat:total'].at(-1));
    assert.equal(filterStart.value, '16');
    assert.equal(await page.evaluate(() => window.scrollY), scrollBeforeFilter);
    assert.equal(await page.$eval(total + ' .sr-only', el => el.textContent), '5');
    await expectSettled(page);
    assert.equal(await text(page, 'surat:total'), '5');
    assert.equal(await text(page, 'surat:summary:percent'), '100,0%');
    assert.equal(await page.evaluate(() => window.statisticsIntro.length), intro.length);
    const finalWidth = await page.$eval(total, el => el.getBoundingClientRect().width);
    assert.ok(filterStart.width >= finalWidth, 'Countdown must reserve enough room for the previous value');
    assert.equal(await page.$eval('[data-statistics-progress="snp"] progress', el => el.value), 100);
    assert.equal(await page.$eval('[data-statistics-donut="module:djsn"] .statistics-dashboard__donut-center', el => el.textContent.trim()), 'Belum ada data');

    await page.$eval('#grafik-surat', el => el.scrollIntoView({ block: 'end' }));
    await page.waitForFunction(() => window.chartAnimationFrames.some(frame => frame.value === '5' && frame.opacity < .1 && frame.width > 40));
    await page.waitForFunction(() => window.chartAnimationFrames.at(-1)?.opacity === 1);
    await page.evaluate(() => window.scrollTo({ top: 96, behavior: 'instant' }));
    const beforeRefresh = await page.evaluate(() => window.statisticsCounts['surat:total']);
    assert.equal(beforeRefresh, 2);
    pauseNext = 250;
    await page.click('[data-statistics-action="refresh"]');
    assert.equal(await page.$eval('[data-statistics-action="refresh"]', el => el.getAttribute('aria-busy')), 'true');
    await expectSettled(page);
    assert.equal(await text(page, 'surat:total'), '5');
    assert.equal(await page.evaluate(() => window.scrollY), 96, 'Updating data in place should preserve the scroll position');
    assert.equal(await page.evaluate(() => window.statisticsCounts['surat:total']), beforeRefresh);
    assert.equal(await page.evaluate(() => window.statisticsIntro.length), intro.length);
    failNext = true;
    await page.click('[data-statistics-action="reset"]');
    await page.waitForSelector('[data-statistics-error]:not([hidden])');
    assert.equal(await text(page, 'surat:total'), '5');

    pauseNext = 600;
    await page.click('[data-statistics-action="reset"]');
    await page.select('[name="status_surat"]', '');
    await page.select('[name="status_butir"]', 'selesai_tuntas');
    await page.click('[data-statistics-action="apply"]');
    await page.waitForSelector(total + '[data-statistics-value="16"]');
    await page.waitForSelector(counter('butir:total') + '[data-statistics-value="2"]');
    await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
    await expectSettled(page);
    assert.equal(await text(page, 'surat:total'), '16');
    assert.equal(await text(page, 'butir:total'), '2');
    assert.equal(new URL(page.url()).searchParams.get('status_butir'), 'selesai_tuntas');

    await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'no-preference' }]);
    await expectReloadAtTop(page);
    await expectSettled(page);
    assert.equal(await page.evaluate(() => window.scrollY), 0);
    assert.equal(await page.$eval('[name="status_butir"]', select => select.value), 'selesai_tuntas');

    await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
    await page.setViewport({ width: 320, height: 800 });
    await page.goto(origin, { waitUntil: 'domcontentloaded' });
    assert.equal(await text(page, 'surat:total'), '16');
    assert.equal(await text(page, 'surat:summary:percent'), '31,3%');
    assert.equal(await page.$('[data-statistics-counting]'), null);
    assert.deepEqual(await page.evaluate(() => window.statisticsIntro), []);
    await page.waitForFunction(() => document.querySelector('.statistics-dashboard__welcome-logo').naturalWidth === 612);
    await page.evaluate(() => document.fonts.ready.then(() => {}));
    await expectReloadAtTop(page);
    for (const width of [320, 360, 390, 768, 1024, 1280, 1440]) {
        await page.setViewport({ width, height: 800 });
        await page.waitForFunction(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1, { timeout: 2000 }).catch(error => {
            throw new Error(`Overflow at ${width}px`, { cause: error });
        });
        const layout = await page.$eval('[data-statistics-welcome]', welcome => ({
            banner: welcome.getBoundingClientRect().toJSON(),
            logo: welcome.querySelector('img').getBoundingClientRect().toJSON(),
            copy: welcome.querySelector('[data-statistics-welcome-copy]').getBoundingClientRect().toJSON(),
            headingTop: welcome.querySelector('h1').getBoundingClientRect().top,
        }));
        if (width <= 390) {
            assert.ok(layout.logo.bottom <= layout.headingTop, `Logo must be above the heading at ${width}px`);
        } else {
            assert.ok(layout.logo.left >= layout.copy.right, `Logo must be to the right of the text at ${width}px`);
            const logoCenter = layout.logo.top + layout.logo.height / 2;
            const copyCenter = layout.copy.top + layout.copy.height / 2;
            assert.ok(Math.abs(logoCenter - copyCenter) <= 1, `Logo and text must be vertically aligned at ${width}px`);
        }
        if (width >= 1024) {
            assert.ok(layout.logo.width >= 220 && layout.logo.width <= 260, `Logo width at ${width}px`);
            assert.ok(layout.banner.height >= 160 && layout.banner.height <= 190, `Banner height at ${width}px`);
        }
    }

    await page.setJavaScriptEnabled(false);
    await page.goto(origin, { waitUntil: 'domcontentloaded' });
    assert.equal(await text(page, 'surat:total'), '16');
    assert.equal(await text(page, 'surat:summary:percent'), '31,3%');
    assert.equal(await page.$eval('#tabel-surat', el => el.hidden), false);
    assert.equal(await page.$eval('.statistics-dashboard__welcome time', el => el.textContent), 'Kamis, 10 Desember 2026');
    assert.deepEqual(errors, []);
} finally {
    await browser?.close();
    server.close();
}

import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { createServer } from 'node:http';
import { resolve, sep } from 'node:path';
import puppeteer from 'puppeteer';

let input = '';
for await (const chunk of process.stdin) input += chunk;
const fixture = JSON.parse(input);
const build = resolve('public/build');
const destinations = [
    ['/snp/dashboard', 'Dashboard SNP'],
    ['/snp/dashboard/detil', 'Detil TL SNP'],
    ['/snp/perekaman', 'Perekaman SNP'],
    ['/snp/arsip', 'Arsip SNP'],
    ['/snp/tanggapan', 'Tanggapan SNP'],
    ['/snp/kompilasi', 'Kompilasi SNP'],
    ['/snp/reviu', 'Reviu SNP'],
    ['/snp/tindak-lanjut', 'Tindak Lanjut SNP'],
    ['/snp/report?page=2', 'Cetak Laporan SNP'],
    ['/djsn/perekaman', 'Perekaman DJSN'],
    ['/ragab/perekaman', 'Perekaman RAGAB'],
    ['/rawas/perekaman', 'Perekaman RAWAS'],
    ['/eksternal/perekaman', 'Perekaman Rapat Eksternal'],
    ['/kunjungan/dashboard', 'Kunjungan Kerja'],
    ['/produk-hukum', 'Produk Hukum'],
    ['/', 'Statistik Pengawasan'],
    ['/workspace/apps', 'Workspace'],
];
const requests = [];
const downloadRequests = new Map();
let holdNextResponse;

function holdSlowRequest() {
    return new Promise((resolve, reject) => {
        const timer = setTimeout(() => reject(new Error('The expected request did not reach the server')), 6000);
        holdNextResponse = send => { clearTimeout(timer); resolve(send); };
    });
}

function waitForDownload(path) {
    return new Promise((resolve, reject) => {
        const timeout = setTimeout(() => {
            downloadRequests.delete(path);
            reject(new Error('Download request did not reach the server: ' + path));
        }, 5000);
        downloadRequests.set(path, () => {
            clearTimeout(timeout);
            downloadRequests.delete(path);
            resolve();
        });
    });
}

const controls = destinations.map(([path], index) => '<a id="destination-' + index + '" href="' + path + (path.includes('?') ? '&' : '?') + 'slow=1">Buka ' + index + '</a>').join(' ');
const feedbackObserver = '<script>(() => {'
    + 'const indicator = document.querySelector("[data-navigation-indicator]");'
    + 'let previous = "";'
    + 'new MutationObserver(() => {'
    + 'const active = indicator.hasAttribute("data-active");'
    + 'const label = indicator.querySelector("[data-navigation-announcement]").textContent;'
    + 'const state = active ? label : "";'
    + 'if (state === previous) return;'
    + 'previous = state;'
    + 'const pill = indicator.querySelector(".sidewas-navigation-loading__pill");'
    + 'const spinner = indicator.querySelector(".sidewas-navigation-loading__spinner");'
    + 'console.info("navigation-feedback:" + JSON.stringify({ active, label, top: indicator.getBoundingClientRect().top, transition: getComputedStyle(pill).transitionDuration, animation: getComputedStyle(spinner).animationName }));'
    + '}).observe(indicator, { attributes: true, childList: true, subtree: true });'
    + '})();</script>';
const document = '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
    + '<link rel="stylesheet" href="/build/' + fixture.css + '"><script type="module" src="/build/' + fixture.js + '"></script><body>'
    + '<header data-navigation-header style="height:80px">SIDEWAS</header>' + fixture.indicator + '<main>' + controls
    + '<a id="fragment" href="#anchor">Bagian</a> <a id="new-tab" href="/workspace/apps" target="_blank">Tab lain</a>'
    + '<a id="download" href="/snp/report/monitoring">Unduh</a> <a id="native-download" href="/download-file" download>Unduh file</a>'
    + '<a id="cancel" href="/snp/perekaman?pause=1">Batalkan</a> <a id="failure" href="/snp/report?fail=1">Gagal</a>'
    + '<form id="filter" method="get" action="/snp/report"><input name="slow" value="1"><button>Cari</button></form>'
    + '<form id="submit" method="post" action="/snp/report/cetak?slow=1"><button>Pratinjau</button></form>'
    + '<form id="async" method="get" action="/dashboard" onsubmit="event.preventDefault()"><button>Filter AJAX</button></form>'
    + '<p id="anchor">Bagian halaman</p></main>' + feedbackObserver + '</body></html>';

const server = createServer((request, response) => {
    const url = new URL(request.url, 'http://localhost');
    if (url.pathname.startsWith('/build/')) {
        const asset = resolve(build, decodeURIComponent(url.pathname.slice(7)));
        if (!asset.startsWith(build + sep) || !existsSync(asset)) return response.writeHead(404).end();
        response.setHeader('Content-Type', asset.endsWith('.css') ? 'text/css' : 'application/javascript');
        return response.end(readFileSync(asset));
    }

    if (url.pathname === '/favicon.ico') return response.writeHead(204).end();
    requests.push({ method: request.method, path: url.pathname });
    if (['/snp/report/monitoring', '/download-file'].includes(url.pathname)) {
        downloadRequests.get(url.pathname)?.();
        return response.writeHead(200, {
            'Content-Type': 'application/octet-stream',
            'Content-Disposition': 'attachment; filename=report.xlsx',
        }).end('test download');
    }
    if (url.searchParams.has('pause')) {
        const timer = setTimeout(() => response.end(document), 16000);
        response.on('close', () => clearTimeout(timer));
        return;
    }

    const send = () => {
        if (response.destroyed) return;
        response.writeHead(url.searchParams.has('fail') ? 500 : 200, { 'Content-Type': 'text/html; charset=utf-8' });
        response.end(document);
    };
    if (url.searchParams.has('slow') && holdNextResponse) {
        const release = holdNextResponse;
        holdNextResponse = undefined;
        const timeout = setTimeout(send, 9000);
        release(() => { clearTimeout(timeout); send(); });
    } else send();
});

await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const origin = 'http://127.0.0.1:' + server.address().port;
const executablePath = [process.env.PUPPETEER_EXECUTABLE_PATH, puppeteer.executablePath(), 'C:/Program Files/Google/Chrome/Application/chrome.exe', '/usr/bin/chromium'].find(path => path && existsSync(path));
const active = '[data-navigation-indicator][data-active]';
let browser;
let phase = 'browser setup';
try {
    browser = await puppeteer.launch({ headless: true, executablePath, protocolTimeout: 12000 });
    await browser.defaultBrowserContext().setDownloadBehavior({ policy: 'deny' });
    const page = await browser.newPage();
    const errors = [];
    const activations = [];
    page.on('console', message => {
        const source = message.text();
        if (!source.startsWith('navigation-feedback:')) return;
        const state = JSON.parse(source.slice('navigation-feedback:'.length));
        if (state.active) activations.push(state.label);
    });
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(origin + '/workspace/apps');

    function waitForFeedback(predicate, context, timeout = 4500) {
        return new Promise((resolve, reject) => {
            const timer = setTimeout(() => {
                page.off('console', callback);
                reject(new Error('Indicator did not update for ' + context + ' (' + errors.join(', ') + ')'));
            }, timeout);
            const callback = message => {
                const source = message.text();
                if (!source.startsWith('navigation-feedback:')) return;
                const state = JSON.parse(source.slice('navigation-feedback:'.length));
                if (!predicate(state)) return;
                clearTimeout(timer);
                page.off('console', callback);
                resolve(state);
            };
            page.on('console', callback);
        });
    }

    function clickTwice(selector) {
        return page.evaluate(control => {
            setTimeout(() => {
                const element = document.querySelector(control);
                element.click();
                element.click();
            }, 0);
        }, selector);
    }

    async function navigate(selector, label, repeat = false) {
        phase = label;
        const requested = holdSlowRequest();
        const starting = waitForFeedback(state => state.active && state.label === 'Memuat ' + label + '…', label);
        const finished = page.waitForNavigation({ waitUntil: 'domcontentloaded' });
        const click = repeat ? clickTwice(selector) : page.click(selector);
        const [release] = await Promise.all([requested, starting]);
        release();
        await Promise.all([click, finished]);
        await page.waitForSelector(active, { hidden: true, timeout: 3500 });
    }

    for (const [index, [, title]] of destinations.entries()) await navigate('#destination-' + index, title);
    const previousDashboardRequests = requests.filter(entry => entry.path === '/snp/dashboard').length;
    await navigate('#destination-0', 'Dashboard SNP', true);
    assert.equal(requests.filter(entry => entry.path === '/snp/dashboard').length, previousDashboardRequests + 1);
    await navigate('#filter button', 'Cetak Laporan SNP');
    phase = 'browser history';
    await page.goBack();
    await page.waitForSelector(active, { hidden: true, timeout: 3500 });
    await page.goForward();
    await page.waitForSelector(active, { hidden: true, timeout: 3500 });

    phase = 'duplicate form submission';
    const before = requests.filter(entry => entry.method === 'POST').length;
    const heldPreview = holdSlowRequest();
    const previewFeedback = waitForFeedback(state => state.active, 'report preview');
    const preview = page.waitForNavigation();
    await clickTwice('#submit button');
    const [releasePreview] = await Promise.all([heldPreview, previewFeedback]);
    releasePreview();
    await preview;
    assert.equal(requests.filter(entry => entry.method === 'POST').length, before + 1, 'Only one submit reaches the server');

    const exclusionsStart = activations.length;
    for (const selector of ['#fragment', '#async button']) {
        phase = selector;
        await page.click(selector);
        await page.waitForSelector(active, { hidden: true, timeout: 3500 });
    }

    phase = 'new tab';
    const newTab = browser.waitForTarget(target => target.opener() === page.target());
    await page.click('#new-tab');
    await (await (await newTab).page()).close();
    await page.bringToFront();
    await page.waitForSelector(active, { hidden: true, timeout: 3500 });

    for (const [selector, path] of [['#download', '/snp/report/monitoring'], ['#native-download', '/download-file']]) {
        phase = selector;
        await Promise.all([waitForDownload(path), page.click(selector)]);
        await page.waitForSelector(active, { hidden: true, timeout: 3500 });
    }
    assert.deepEqual(activations.slice(exclusionsStart), []);

    phase = 'failed request';
    const failed = page.waitForNavigation();
    await page.click('#failure');
    assert.equal((await failed).status(), 500);
    await page.waitForSelector(active, { hidden: true, timeout: 3500 });

    phase = 'cancelled mobile navigation';
    await page.setViewport({ width: 390, height: 820 });
    await page.emulateMediaFeatures([{ name: 'prefers-reduced-motion', value: 'reduce' }]);
    const slow = waitForFeedback(state => state.active, 'cancellable mobile navigation');
    const longWait = waitForFeedback(state => state.label === 'Masih memuat halaman…', 'long navigation', 12000);
    const slowClick = page.click('#cancel');
    const placement = await slow;
    assert.ok(placement.top >= 90);
    assert.equal(placement.transition, '0s');
    assert.equal(placement.animation, 'none');
    await longWait;

    const cancelled = waitForFeedback(state => !state.active, 'cancelled navigation');
    const cdp = await page.createCDPSession();
    await cdp.send('Page.stopLoading');
    await Promise.all([slowClick, cancelled]);
    assert.deepEqual(errors, []);
    console.log('Module navigation, forms, downloads, history, slow requests, cancellation, and reduced motion passed.');
} catch (error) {
    throw new Error('Navigation test failed during ' + phase, { cause: error });
} finally {
    await browser?.close();
    await new Promise(resolve => server.close(resolve));
}

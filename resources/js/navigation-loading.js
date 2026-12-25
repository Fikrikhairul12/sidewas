const modules = {
    snp: 'SNP',
    djsn: 'DJSN',
    ragab: 'RAGAB',
    rawas: 'RAWAS',
    eksternal: 'Rapat Eksternal',
};

const sections = {
    dashboard: 'Dashboard',
    perekaman: 'Perekaman',
    arsip: 'Arsip',
    tanggapan: 'Tanggapan',
    kompilasi: 'Kompilasi',
    reviu: 'Reviu',
    'tindak-lanjut': 'Tindak Lanjut',
    report: 'Cetak Laporan',
};

const attachmentRoute = /\/(?:storage|build|uploads|download(?:-custom)?|cetak-excel(?:-custom)?|dokumen(?:-memo)?|hasil-dokumen|lampiran|ekspor|export|unduh|template)(?:\/|$)|\/snp\/report\/monitoring\/?$/i;
const attachmentExtension = /\.(?:pdf|xlsx?|csv|zip|docx?|jpe?g|png|webp|svg)(?:\/)?$/i;
const optedOut = '[data-navigation-loading="off"]';

function titleFor(pathname) {
    const parts = pathname.split('/').filter(Boolean);
    const moduleIndex = parts.findIndex(part => Object.hasOwn(modules, part));
    if (moduleIndex !== -1) {
        const module = modules[parts[moduleIndex]];
        const section = parts[moduleIndex + 1];
        if (section === 'dashboard' && module === 'SNP' && parts[moduleIndex + 2] === 'detil') return 'Detil TL SNP';
        return Object.hasOwn(sections, section) ? sections[section] + ' ' + module : module;
    }

    if (parts.includes('kunjungan')) return 'Kunjungan Kerja';
    if (parts.includes('produk-hukum')) return 'Produk Hukum';
    if (parts.includes('workspace')) return 'Workspace';
    if (parts.at(-1) === 'dashboard' || parts.length === 0) return 'Statistik Pengawasan';

    return 'halaman';
}

function isInternalPage(url) {
    return ['http:', 'https:'].includes(url.protocol)
        && url.origin === location.origin
        && !attachmentRoute.test(url.pathname)
        && !attachmentExtension.test(url.pathname);
}

function skipsFeedback(element) {
    return element?.closest?.(optedOut) || element?.form?.closest(optedOut);
}

function opensHere(target) {
    const effectiveTarget = target ?? document.querySelector('base[target]')?.getAttribute('target');
    return !effectiveTarget || effectiveTarget.toLowerCase() === '_self';
}

function bindNavigationLoading(indicator) {
    const message = indicator.querySelector('[data-navigation-message]');
    const announcement = indicator.querySelector('[data-navigation-announcement]');
    let active = null;
    let slowMessageTimer;

    const position = () => {
        const header = document.querySelector('[data-navigation-header]');
        const belowHeader = Math.max(12, (header?.getBoundingClientRect().bottom ?? 0) + 10);
        indicator.style.setProperty('--sidewas-navigation-top', belowHeader + 'px');
    };
    const say = text => {
        message.textContent = text;
        announcement.textContent = text;
    };

    function finish(request = active) {
        if (!request || active !== request) return;

        clearTimeout(slowMessageTimer);
        active = null;
        indicator.removeAttribute('data-active');
        announcement.textContent = '';
    }

    function start(url, control) {
        clearTimeout(slowMessageTimer);
        position();
        const request = { url, control };
        active = request;
        say('Memuat ' + titleFor(url.pathname) + '…');
        indicator.setAttribute('data-active', '');
        slowMessageTimer = setTimeout(() => {
            if (active === request) say('Masih memuat halaman…');
        }, 8000);

        return request;
    }

    window.addEventListener('click', event => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const link = event.target.closest?.('a[href], area[href]');
        if (!link || skipsFeedback(link) || link.hasAttribute('download') || !opensHere(link.getAttribute('target'))) return;

        const href = link.getAttribute('href').trim();
        if (!href || href.startsWith('#')) return;

        const url = new URL(link.href, document.baseURI);
        if (!isInternalPage(url) || (url.hash && url.pathname === location.pathname && url.search === location.search)) return;
        if (active?.url.href === url.href) {
            event.preventDefault();
            return;
        }

        start(url, link);
    });

    window.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        const form = event.target;
        const submitter = event.submitter;
        if (!(form instanceof HTMLFormElement) || skipsFeedback(form) || skipsFeedback(submitter)) return;
        if (!opensHere(submitter?.getAttribute('formtarget') ?? form.getAttribute('target'))) return;
        if ((submitter?.getAttribute('formmethod') ?? form.method).toLowerCase() === 'dialog') return;

        const url = new URL(submitter?.getAttribute('formaction') ?? form.action, document.baseURI);
        if (!isInternalPage(url)) return;
        if (active?.control === form) {
            event.preventDefault();
            return;
        }

        start(url, form);
    });

    window.navigation?.addEventListener('navigate', event => {
        if (event.defaultPrevented || typeof event.downloadRequest === 'string' || event.hashChange || event.destination.sameDocument) return;
        if (skipsFeedback(event.sourceElement)) return;
        const url = new URL(event.destination.url);
        if (!isInternalPage(url)) return;

        const request = active?.url.pathname === url.pathname ? active : start(url, event.sourceElement);
        request.url = url;
        request.signal = event.signal;
        request.signal.addEventListener('abort', () => {
            if (request.signal === event.signal) finish(request);
        }, { once: true });
    });
    window.navigation?.addEventListener('navigateerror', () => {
        if (!active?.signal || active.signal.aborted) finish();
    });

    window.addEventListener('pageshow', () => finish());
    window.addEventListener('pagehide', () => finish());
    window.addEventListener('popstate', () => finish());
    if (!window.navigation) {
        window.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !event.defaultPrevented) finish();
        });
    }
    for (const type of ['resize', 'scroll']) {
        window.addEventListener(type, () => { if (active) position(); }, { passive: true });
    }
}

const indicator = document.querySelector('[data-navigation-indicator]');
if (indicator) bindNavigationLoading(indicator);

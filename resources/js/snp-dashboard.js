const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
const formatCount = new Intl.NumberFormat('id-ID');

function startSectionNavigation(navigation, dashboard) {
    const sections = Array.from(navigation.querySelectorAll('a[href^="#"]'))
        .map(link => ({ link, section: document.getElementById(link.hash.slice(1)) }))
        .filter(({ section }) => section !== null);
    const last = sections.at(-1);
    let activeLink = navigation.querySelector('[aria-current="location"]');
    let frame;

    const update = () => {
        frame = undefined;
        const top = navigation.getBoundingClientRect().bottom;
        const edge = Math.max(top + 46, window.innerHeight / 3);
        const anchor = sections.find(({ link }) => link.hash === window.location.hash);
        const anchorTop = anchor?.section.getBoundingClientRect().top;
        let active = sections[0];

        for (const item of sections) {
            if (item.section.getBoundingClientRect().top <= edge) active = item;
        }
        if (anchorTop >= top - 8 && anchorTop <= edge) {
            active = anchor;
        } else if (window.scrollY > 0 && window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 3) {
            active = last;
        }

        const nextLink = active?.link ?? null;
        if (nextLink === activeLink) return;

        activeLink?.removeAttribute('aria-current');
        nextLink?.setAttribute('aria-current', 'location');
        activeLink = nextLink;
    };
    const queueUpdate = () => {
        if (frame === undefined) frame = requestAnimationFrame(update);
    };

    window.addEventListener('scroll', queueUpdate, { passive: true });
    window.addEventListener('resize', queueUpdate);
    window.addEventListener('hashchange', queueUpdate);
    if ('ResizeObserver' in window) new ResizeObserver(queueUpdate).observe(dashboard);
    update();
}

function animateCount(element) {
    const value = Number(element.dataset.snpCount);
    if (!Number.isSafeInteger(value) || value < 1) return;

    const start = performance.now();
    let displayed;
    const step = (time) => {
        const progress = reducedMotion.matches ? 1 : Math.min(1, (time - start) / 640);
        const eased = 1 - (1 - progress) ** 3;
        const count = Math.round(value * eased);
        if (count !== displayed) {
            element.textContent = formatCount.format(count);
            displayed = count;
        }
        if (progress < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
}

function revealDashboardSections(dashboard) {
    if (reducedMotion.matches || !('IntersectionObserver' in window)) return;

    const observer = new IntersectionObserver((entries) => {
        for (const { target, isIntersecting } of entries) {
            if (!isIntersecting) continue;
            observer.unobserve(target);
            if (reducedMotion.matches) continue;

            target.classList.add('snp-revealed');
            target.querySelectorAll('[data-snp-count]').forEach(animateCount);
        }
    }, { threshold: .1 });
    dashboard.querySelectorAll('[data-snp-reveal]').forEach(section => observer.observe(section));
}

function startLetterDialog(dashboard, dialog, { groups, letters }) {
    const title = dialog.querySelector('#snp-letter-dialog-title');
    const count = dialog.querySelector('[data-snp-letter-count]');
    const list = dialog.querySelector('[data-snp-letter-list]');
    const detailLink = dialog.querySelector('[data-snp-letter-detail]');
    let opener;

    dashboard.addEventListener('click', (event) => {
        const link = event.target.closest('a[data-snp-letters]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

        const records = (groups[link.dataset.snpLetters] ?? []).map(id => letters[id]).filter(Boolean);
        if (!records.length) return;

        event.preventDefault();
        opener = link;
        title.textContent = link.dataset.groupLabel;
        count.textContent = `${formatCount.format(records.length)} surat SNP`;
        detailLink.href = link.href;
        list.replaceChildren(...records.map((record) => {
            const item = document.createElement('li');
            const letter = document.createElement('a');
            letter.className = 'snp-record-link';
            letter.href = record.url;
            letter.textContent = record.number;
            item.append(letter);

            if (record.subject) {
                const subject = document.createElement('p');
                subject.textContent = record.subject;
                item.append(subject);
            }
            if (record.date) {
                const date = document.createElement('p');
                date.className = 'snp-muted';
                date.textContent = record.date;
                item.append(date);
            }

            return item;
        }));
        list.scrollTop = 0;
        dialog.showModal();
    });

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', () => opener?.focus({ preventScroll: true }));
}

document.addEventListener('DOMContentLoaded', () => {
    const dashboard = document.querySelector('.snp-dashboard');
    if (!dashboard) return;

    const navigation = document.querySelector('[data-snp-section-nav]');
    if (navigation) startSectionNavigation(navigation, dashboard);
    revealDashboardSections(dashboard);

    const dialog = dashboard.querySelector('#snp-letter-dialog');
    const payload = dashboard.querySelector('#snp-letter-data');
    if (dialog && payload) startLetterDialog(dashboard, dialog, JSON.parse(payload.textContent));
});

export const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
const easing = 'cubic-bezier(0.22, 1, 0.36, 1)';
const integer = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
const decimal = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
const blend = (from, to, progress) => from + (to - from) * progress;

export function mergeStatusOrder(previous, next) {
    const order = Object.keys(next);
    let insertAt = order.length;

    for (const status of Object.keys(previous).reverse()) {
        const index = order.indexOf(status);
        if (index === -1) {
            order.splice(insertAt, 0, status);
        } else {
            insertAt = index;
        }
    }
    return order;
}

function inViewport(element) {
    const { top, bottom, height } = element.getBoundingClientRect();
    return height > 0 && bottom > 0 && top < window.innerHeight;
}

function readShares(element) {
    return JSON.parse(element.dataset.statisticsSegments);
}

function equalShares(before, after) {
    return Object.keys(before).length === Object.keys(after).length
        && Object.entries(after).every(([status, { share, color }]) =>
            before[status]?.share === share && before[status]?.color === color);
}

function paintDonut(element, shares) {
    let offset = 0;
    const stops = [];
    for (const { share, color } of Object.values(shares)) {
        if (share <= 0) continue;
        const end = Math.min(1, offset + share);
        stops.push(`${color} ${offset}turn ${end}turn`);
        offset = end;
    }
    if (offset < 1) stops.push(`var(--statistics-donut-track) ${offset}turn 1turn`);
    element.style.setProperty('--statistics-donut-motion', `conic-gradient(${stops.join(', ')})`);
}

export function createDashboardMotion(dashboard, previous, revealChart) {
    const jobs = new Map();
    const displayed = new WeakMap();
    const entrances = new Set();
    const numbers = [...dashboard.querySelectorAll('[data-statistics-number]')];
    const donuts = [...dashboard.querySelectorAll('[data-statistics-donut]')];
    const bars = [...dashboard.querySelectorAll('[data-statistics-progress]')];
    const attention = dashboard.querySelector('[data-statistics-attention]');
    const activities = [...dashboard.querySelectorAll('[data-statistics-activity]')];
    const activityContent = new Map(activities.map(row => [row.dataset.statisticsActivity, row.innerHTML]));
    const groups = [...dashboard.querySelectorAll('[data-statistics-reveal]')];
    let frame;
    let observer;

    function requestFrame() {
        if (frame !== undefined) return;
        frame = requestAnimationFrame((time) => {
            frame = undefined;
            for (const [element, { start, duration, paint, finish }] of jobs) {
                if (time < start) continue;
                const progress = Math.min(1, (time - start) / duration);
                if (progress === 1) {
                    finish();
                    displayed.delete(element);
                    jobs.delete(element);
                } else {
                    paint(1 - (1 - progress) ** 4);
                }
            }
            if (jobs.size) requestFrame();
        });
    }

    function tween(element, duration, delay, paint, finish) {
        paint(0);
        jobs.set(element, { start: performance.now() + delay, duration, paint, finish });
        requestFrame();
    }

    function entrance(element, distance, duration, delay, { opacity = 0, axis = 'Y' } = {}) {
        if (!element?.animate) return;
        const animation = element.animate([
            { opacity, transform: `translate${axis}(${distance}px)` },
            { opacity: 1, transform: `translate${axis}(0)` },
        ], { duration, delay, easing, fill: 'backwards' });
        entrances.add(animation);
        animation.onfinish = () => entrances.delete(animation);
    }

    function animateNumber(element, delay) {
        const target = Number(element.dataset.statisticsValue);
        if (!Number.isFinite(target) || target < 0) return;
        const old = previous?.numbers.get(element.dataset.statisticsNumber);
        if (previous && (!old || old.target === target)) return;
        const from = old?.visible ?? 0;
        if (from === target) return;

        const fraction = element.dataset.statisticsPrecision === '1';
        const format = fraction ? value => `${decimal.format(value)}%` : value => integer.format(value);
        const text = element.querySelector('[data-statistics-number-text]');
        element.setAttribute('data-statistics-counting', format(Math.max(from, target)));
        tween(element, fraction ? 1200 : 1000, delay, (progress) => {
            const value = blend(from, target, progress);
            displayed.set(element, value);
            const output = format(value);
            if (text.textContent !== output) text.textContent = output;
        }, () => {
            text.textContent = element.dataset.statisticsLabel;
            element.removeAttribute('data-statistics-counting');
        });
    }

    function animateDonut(element, delay) {
        const target = readShares(element);
        const old = previous?.donuts.get(element.dataset.statisticsDonut);
        if ((previous && !old) || equalShares(old?.target ?? {}, target)) return;
        const from = old?.visible ?? {};
        const statuses = mergeStatusOrder(from, target);
        tween(element, 1200, delay, (progress) => {
            const shares = Object.fromEntries(statuses.map(status => [status, {
                color: target[status]?.color ?? from[status].color,
                share: blend(from[status]?.share ?? 0, target[status]?.share ?? 0, progress),
            }]));
            displayed.set(element, shares);
            paintDonut(element, shares);
        }, () => element.style.removeProperty('--statistics-donut-motion'));
    }

    function animateProgress(element, delay) {
        const target = Number(element.dataset.statisticsValue);
        if (!Number.isFinite(target) || target < 0 || target > 100) return;
        const old = previous?.progress.get(element.dataset.statisticsProgress);
        if (previous && (!old || old.target === target)) return;
        const from = old?.visible ?? 0;
        if (from === target) return;
        element.setAttribute('data-statistics-progress-active', '');
        tween(element, 800, delay, (progress) => {
            const value = blend(from, target, progress);
            displayed.set(element, value);
            element.style.setProperty('--statistics-progress-fill', value / 100);
        }, () => {
            element.removeAttribute('data-statistics-progress-active');
            element.style.removeProperty('--statistics-progress-fill');
        });
    }

    function reveal(group, delay) {
        if (reducedMotion.matches) return;
        if (!previous && !group.contains(document.activeElement)) entrance(group, 10, 400, delay);
        group.querySelectorAll('[data-statistics-number]').forEach(element => animateNumber(element, delay));
        group.querySelectorAll('[data-statistics-donut]').forEach(element => animateDonut(element, delay));
        group.querySelectorAll('[data-statistics-progress]').forEach(element => animateProgress(element, delay));

        const rows = [...group.querySelectorAll('[data-statistics-activity]')].filter(row =>
            previous?.activities.get(row.dataset.statisticsActivity) !== activityContent.get(row.dataset.statisticsActivity));
        rows.forEach((row, index) => entrance(row, 6, 350, delay + index * 50));
        if (previous && group.contains(attention) && previous.attention !== attention.innerHTML) {
            entrance(attention, 0, 200, 0, { opacity: .72 });
        }
        if (group.matches('[data-statistics-distribution]')) revealChart(group, delay);
    }

    if (!reducedMotion.matches) {
        const welcome = dashboard.querySelector('[data-statistics-welcome]');
        const showWelcome = !previous && welcome && inViewport(welcome);
        if (showWelcome) {
            entrance(welcome, 12, 480, 0);
            welcome.querySelectorAll('[data-statistics-welcome-copy] > *').forEach((element, index) => {
                entrance(element, 7, 440, 60 + index * 45);
            });
            entrance(welcome.querySelector('img'), 14, 480, 100, { axis: 'X' });
        }

        const pending = new Map();
        let visible = 0;
        for (const group of groups) {
            if (inViewport(group)) {
                reveal(group, previous ? 0 : (showWelcome ? 200 : 0) + Math.min(visible++, 4) * 75);
            } else {
                pending.set(group.querySelector(':scope > [data-statistics-trigger]') ?? group, group);
            }
        }
        if (pending.size && 'IntersectionObserver' in window) {
            observer = new IntersectionObserver(entries => {
                let index = 0;
                for (const entry of entries) {
                    if (!entry.isIntersecting || entry.intersectionRatio < .18) continue;
                    observer.unobserve(entry.target);
                    const group = pending.get(entry.target);
                    pending.delete(entry.target);
                    if (group) reveal(group, previous ? 0 : Math.min(index++, 3) * 75);
                }
            }, { threshold: .18, rootMargin: '0px 0px 36px 0px' });
            for (const trigger of pending.keys()) observer.observe(trigger);
        }
    }

    function remember(elements, key, targetOf) {
        return new Map(elements.map(element => {
            const target = targetOf(element);
            return [element.dataset[key], { target, visible: displayed.get(element) ?? target }];
        }));
    }

    return {
        snapshot() {
            const value = element => Number(element.dataset.statisticsValue);
            return {
                numbers: remember(numbers, 'statisticsNumber', value),
                donuts: remember(donuts, 'statisticsDonut', readShares),
                progress: remember(bars, 'statisticsProgress', value),
                activities: activityContent,
                attention: attention?.innerHTML,
            };
        },
        stop() {
            observer?.disconnect();
            if (frame !== undefined) cancelAnimationFrame(frame);
            frame = undefined;
            for (const [element, job] of jobs) {
                job.finish();
                displayed.delete(element);
            }
            jobs.clear();
            for (const animation of entrances) animation.cancel();
            entrances.clear();
        },
    };
}

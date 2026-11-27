import L from 'leaflet';

const dialogOpeners = new WeakMap();

for (const button of document.querySelectorAll('[data-dialog-open]')) {
    const dialog = document.getElementById(button.dataset.dialogOpen);
    if (!(dialog instanceof HTMLDialogElement)) continue;

    button.addEventListener('click', () => {
        dialogOpeners.set(dialog, button);
        dialog.showModal();
        if (button.hasAttribute('aria-expanded')) button.setAttribute('aria-expanded', 'true');
    });
}

for (const dialog of document.querySelectorAll('.workspace-drawer, .workflow-drawer')) {

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog || event.target.closest('[data-dialog-close]')) {
            dialog.close();
        }

        const workspaceLink = event.target.closest('.workspace-sidebar-link');
        if (workspaceLink?.href === window.location.href && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            dialog.close();
        }
    });

    dialog.addEventListener('close', () => {
        const openButton = dialogOpeners.get(dialog);
        if (openButton?.hasAttribute('aria-expanded')) openButton.setAttribute('aria-expanded', 'false');
        openButton?.focus({ preventScroll: true });
        dialogOpeners.delete(dialog);
    });
}

const navbar = document.querySelector('.workspace-navbar');
const activeLink = navbar?.querySelector('[aria-current="page"]');
if (activeLink) {
    const overflow = activeLink.getBoundingClientRect().right - navbar.getBoundingClientRect().right;
    if (overflow > 0) navbar.scrollLeft += overflow + 7;
}

const confirmation = document.getElementById('workflow-confirm');
if (confirmation) {
    const message = confirmation.querySelector('[data-confirm-message]');
    const proceed = confirmation.querySelector('[data-confirm-submit]');
    let pending = null;
    let confirmedForm = null;

    for (const form of document.querySelectorAll('form[data-confirm]')) {
        form.addEventListener('submit', (event) => {
            if (form === confirmedForm) return;

            event.preventDefault();
            pending = { form, submitter: event.submitter };
            message.textContent = form.dataset.confirm;
            proceed.textContent = event.submitter?.textContent.trim() || 'Lanjutkan';
            dialogOpeners.set(confirmation, event.submitter ?? document.activeElement);
            confirmation.showModal();
        });
    }

    confirmation.addEventListener('close', () => { pending = null; });
    proceed.addEventListener('click', () => {
        if (!pending) return;

        const { form, submitter } = pending;
        confirmation.close();
        confirmedForm = form;
        try {
            form.requestSubmit(submitter ?? undefined);
        } finally {
            confirmedForm = null;
        }
    });
}

for (const picker of document.querySelectorAll('[data-check-picker]')) {
    const search = picker.querySelector('[data-picker-search]');
    const options = Array.from(picker.querySelectorAll('[data-picker-option]'));
    const checkboxes = Array.from(picker.querySelectorAll('[data-picker-checkbox]'));
    const chips = picker.querySelector('[data-picker-chips]');
    const count = picker.querySelector('[data-picker-count]');
    const empty = picker.querySelector('[data-picker-empty]');
    const noResults = picker.querySelector('[data-picker-no-results]');
    const validationAnchor = checkboxes[0];

    function filterOptions() {
        const query = search.value.trim().toLocaleLowerCase('id');
        for (const option of options) {
            option.hidden = !option.textContent.toLocaleLowerCase('id').includes(query);
        }
        noResults.hidden = options.some((option) => !option.hidden);
    }

    function renderSelection() {
        const selected = checkboxes.filter((checkbox) => checkbox.checked);
        chips.replaceChildren();
        count.textContent = '(' + selected.length + ')';
        empty.hidden = selected.length > 0;
        validationAnchor?.setCustomValidity(selected.length ? '' : picker.dataset.validationMessage);

        for (const checkbox of selected) {
            const name = checkbox.dataset.chipLabel;
            const chip = element('span', 'check-picker-chip', name);
            const remove = element('button', '', '×');
            remove.type = 'button';
            remove.setAttribute('aria-label', 'Hapus ' + name);
            remove.addEventListener('click', () => {
                checkbox.checked = false;
                checkbox.dispatchEvent(new Event('change', { bubbles: true }));
                search.focus({ preventScroll: true });
            });
            chip.append(remove);
            chips.append(chip);
        }
    }

    search.addEventListener('input', filterOptions);
    validationAnchor?.addEventListener('invalid', () => {
        if (validationAnchor.closest('[data-picker-option]').hidden) {
            search.value = '';
            filterOptions();
        }
    });
    for (const checkbox of checkboxes) {
        checkbox.addEventListener('change', renderSelection);
    }
    filterOptions();
    renderSelection();
}

const mapPanel = document.querySelector('[data-map-panel]');
if (mapPanel) initializeMap(mapPanel);

function element(tag, className, text) {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
}

function mapPopup(unit) {
    const content = element('div', 'map-popup');
    content.append(element('h3', '', unit.name));
    content.append(element('p', '', [unit.city, unit.province].filter(Boolean).join(', ')));

    if (unit.total > 0) {
        const stats = element('div', 'popup-stats');
        for (const [label, value] of Object.entries({
            'Total kunjungan': unit.total,
            'Tahun ini': unit.year,
            'Terakhir': unit.last || '-',
            'Mendatang': unit.next || '-',
        })) {
            const row = element('span', '', label + ' ');
            row.append(element('strong', '', value));
            stats.append(row);
        }
        content.append(stats);
    } else {
        content.append(element('p', '', 'Belum ada riwayat kunjungan.'));
    }

    const history = element('a', 'text-link', 'Lihat riwayat →');
    history.href = unit.history_url;
    content.append(history);
    return content;
}

function initializeMap(panel) {
    const mapNode = panel.querySelector('.map-canvas');
    const modeButtons = Array.from(panel.querySelectorAll('[data-map-mode]'));
    const summary = panel.querySelector('[data-map-summary]');
    const list = panel.querySelector('[data-map-list]');
    const title = panel.querySelector('[data-map-list-title]');
    const reset = panel.querySelector('[data-map-reset]');
    const provinceFallback = 'Provinsi belum tercatat';
    const compareName = new Intl.Collator('id');
    const countryBounds = L.latLngBounds([-11.5, 94], [6.5, 142]);
    const map = L.map(mapNode, { scrollWheelZoom: false });
    const points = L.featureGroup().addTo(map);

    L.tileLayer(mapNode.dataset.tileUrl || 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18,
        attribution: '&copy; OpenStreetMap contributors',
    }).addTo(map);

    const units = JSON.parse(mapNode.dataset.markers || '[]')
        .filter((unit) => Number.isFinite(unit.lat) && Number.isFinite(unit.lng))
        .map((unit) => {
            const fillColor = unit.upcoming_count > 0 ? '#24835e' : (unit.total > 0 ? '#167da2' : '#8397a5');
            const point = L.circleMarker([unit.lat, unit.lng], {
                radius: Math.min(11, 4 + Math.sqrt(unit.total)),
                fillColor,
                color: '#fff',
                weight: 1.5,
                fillOpacity: 0.93,
            }).bindPopup(() => mapPopup(unit));
            return { ...unit, point, region: unit.province?.trim() || provinceFallback };
        });

    let mode = 'visits';
    let province = null;

    function render() {
        const available = mode === 'visits' ? units.filter((unit) => unit.total > 0) : units;
        const visible = province ? available.filter((unit) => unit.region === province) : available;
        points.clearLayers();
        for (const unit of visible) points.addLayer(unit.point);

        if (province && visible.length) {
            map.fitBounds(points.getBounds(), { padding: [30, 30], maxZoom: 9 });
        } else {
            map.fitBounds(countryBounds, { padding: [12, 12], maxZoom: 5 });
        }

        reset.hidden = !province;
        title.textContent = province || 'Per provinsi';
        const scope = mode === 'visits' ? 'unit dengan riwayat kunjungan' : 'unit dengan koordinat';
        summary.textContent = visible.length + ' ' + scope;

        if (!visible.length) {
            list.replaceChildren(element('p', 'quiet-empty', 'Belum ada unit yang cocok untuk tampilan ini.'));
            return;
        }

        if (province) {
            const ordered = visible.sort((a, b) => b.total - a.total || compareName.compare(a.name, b.name));
            list.replaceChildren(...ordered.map(unitRow));
            return;
        }

        const counts = new Map();
        for (const unit of visible) {
            counts.set(unit.region, (counts.get(unit.region) || 0) + 1);
        }
        const provinces = Array.from(counts).sort(([nameA, countA], [nameB, countB]) => {
            return countB - countA || compareName.compare(nameA, nameB);
        });
        list.replaceChildren(...provinces.map(([name, count]) => provinceButton(name, count, provinces[0][1])));
    }

    function provinceButton(name, count, maxCount) {
        const button = element('button', 'map-region-button');
        button.type = 'button';
        button.dataset.province = name;
        const meter = element('span', 'map-region-meter');
        const fill = element('span');
        fill.style.width = (count / maxCount * 100) + '%';
        meter.setAttribute('aria-hidden', 'true');
        meter.append(fill);
        button.append(element('span', '', name), meter, element('span', 'map-region-number', count));
        button.setAttribute('aria-label', name + ', ' + count + ' unit. Lihat lokasi.');
        button.addEventListener('click', () => {
            province = name;
            render();
            reset.focus({ preventScroll: true });
        });
        return button;
    }

    function unitRow(unit) {
        const row = element('div', 'map-unit-row');
        const button = element('button', 'map-unit-button', unit.name);
        button.type = 'button';
        button.append(element('span', 'map-unit-info', [unit.city, unit.total + ' kunjungan'].filter(Boolean).join(' · ')));
        button.addEventListener('click', () => {
            map.panTo(unit.point.getLatLng());
            unit.point.openPopup();
        });
        const history = element('a', 'text-link map-unit-history', 'Riwayat');
        history.href = unit.history_url;
        history.setAttribute('aria-label', 'Riwayat ' + unit.name);
        row.append(button, history);
        return row;
    }

    for (const button of modeButtons) {
        button.addEventListener('click', () => {
            if (button.dataset.mapMode === mode) return;
            mode = button.dataset.mapMode;
            province = null;
            for (const candidate of modeButtons) {
                candidate.setAttribute('aria-pressed', String(candidate === button));
            }
            render();
        });
    }

    reset.addEventListener('click', () => {
        const selected = province;
        province = null;
        render();
        Array.from(list.children).find((button) => button.dataset.province === selected)?.focus({ preventScroll: true });
    });

    render();
}

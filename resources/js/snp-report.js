function downloadName(header) {
    const encoded = header.match(/filename\*=UTF-8''([^;]+)/i)?.[1];
    if (encoded) {
        try {
            return decodeURIComponent(encoded);
        } catch {
            // Use the plain filename when no valid encoded name is available.
        }
    }

    return header.match(/filename="([^"]+)"|filename=([^;]+)/i)?.slice(1).find(Boolean)?.trim();
}

function initializeReportSelection(page) {
    const form = page.querySelector('#reportForm');
    const count = page.querySelector('[data-snp-report-selection-count]');
    const hint = page.querySelector('[data-snp-report-selection-hint]');
    const actions = [...page.querySelectorAll('[data-snp-report-actions]')];
    const standardButtons = [...page.querySelectorAll('[data-snp-report-selected-action]')];

    function synchronize() {
        const selected = form.querySelectorAll('input[name="record_ids[]"]:checked').length;
        const mode = page.querySelector('[data-snp-report-type]:checked').value;
        count.textContent = selected + ' surat dipilih';
        hint.hidden = selected > 0 || mode !== 'standard';
        standardButtons.forEach(button => { button.disabled = selected === 0; });
        actions.forEach(group => { group.hidden = group.dataset.snpReportActions !== mode; });
    }

    page.addEventListener('change', event => {
        if (event.target.matches('[data-snp-report-type], .record-report-checkbox, #selectAllReportRecords')) synchronize();
    });
    form.addEventListener('submit', event => {
        if (!form.querySelector('input[name="record_ids[]"]:checked')) event.preventDefault();
    });
    window.addEventListener('pageshow', synchronize);
    synchronize();
}

const activeDownloads = new WeakSet();

async function handleReportDownload(event) {
    const button = event.submitter;
    const form = event.target;
    if (event.defaultPrevented || !(form instanceof HTMLFormElement)) return;
    if (activeDownloads.has(form)) {
        event.preventDefault();
        return;
    }

    if (!button?.hasAttribute('data-snp-report-file')) return;
    const status = button.closest('[data-snp-report-file-area]')?.querySelector('[data-snp-report-file-status]');
    if (!status) return;

    const url = new URL(button.getAttribute('formaction') ?? form.action, document.baseURI);
    if (url.origin !== location.origin) return;

    event.preventDefault();
    const method = (button.getAttribute('formmethod') ?? form.method).toUpperCase();
    const fields = new URLSearchParams(new FormData(form, button));
    if (method === 'GET') url.search = fields.toString();

    const request = new AbortController();
    const cancel = () => request.abort();
    const announce = (text, state) => {
        status.hidden = false;
        status.dataset.state = state;
        status.textContent = text;
    };
    activeDownloads.add(form);
    window.addEventListener('pagehide', cancel, { once: true });
    button.setAttribute('aria-disabled', 'true');
    button.setAttribute('aria-busy', 'true');
    announce('Menyiapkan unduhan…', 'loading');

    try {
        const response = await fetch(url, {
            method,
            body: method === 'GET' ? undefined : fields,
            headers: { Accept: 'application/json' },
            signal: request.signal,
        });
        const name = downloadName(response.headers.get('Content-Disposition') ?? '');
        if (!response.ok || !name) {
            const error = response.status === 422 && response.headers.get('Content-Type')?.includes('application/json')
                ? await response.json()
                : null;
            const validation = Object.values(error?.errors ?? {}).flat()[0] ?? error?.message;
            announce(validation || 'Laporan gagal diunduh. Silakan coba lagi.', 'error');
            return;
        }

        const file = await response.blob();
        const downloadUrl = URL.createObjectURL(file);
        const link = document.createElement('a');
        link.href = downloadUrl;
        link.download = name;
        link.hidden = true;
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(downloadUrl), 1000);
        announce('Unduhan siap.', 'success');
    } catch {
        if (request.signal.aborted) {
            status.hidden = true;
        } else {
            announce('Laporan gagal diunduh. Periksa koneksi dan coba lagi.', 'error');
        }
    } finally {
        window.removeEventListener('pagehide', cancel);
        activeDownloads.delete(form);
        button.removeAttribute('aria-disabled');
        button.removeAttribute('aria-busy');
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const report = document.querySelector('.snp-report[data-report-index]');
    if (report) initializeReportSelection(report);
    if (report || document.querySelector('.snp-report-preview')) {
        document.addEventListener('submit', handleReportDownload);
    }
});

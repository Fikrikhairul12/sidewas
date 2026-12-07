export function registerSnpWorkflow(Alpine) {
    let previewObserver;
    const previews = new WeakMap();

    Alpine.directive('snp-content-preview', (element, _directive, { cleanup }) => {
        if (!('ResizeObserver' in window)) return;

        const area = element.querySelector('.snp-workflow-preview__area');
        const content = element.querySelector('.snp-workflow-preview__content');
        const toggle = element.querySelector('.snp-workflow-preview__toggle');
        const measure = () => {
            const expanded = element.hasAttribute('data-preview-expanded');
            const clipped = area.scrollHeight > area.clientHeight + 1;
            element.toggleAttribute('data-preview-clipped', clipped);
            if (toggle) toggle.hidden = !expanded && !clipped;
        };
        const togglePreview = () => {
            const expanded = element.toggleAttribute('data-preview-expanded');
            toggle.setAttribute('aria-expanded', String(expanded));
            measure();
        };

        element.setAttribute('data-preview-ready', '');
        previews.set(content, measure);
        previewObserver ??= new ResizeObserver(entries => {
            for (const entry of entries) previews.get(entry.target)?.();
        });
        previewObserver.observe(content);
        toggle?.addEventListener('click', togglePreview);
        measure();

        cleanup(() => {
            previewObserver.unobserve(content);
            previews.delete(content);
            toggle?.removeEventListener('click', togglePreview);
        });
    });

    Alpine.directive('snp-workflow-modal', (element, { expression }, { effect, evaluateLater, cleanup }) => {
        const isOpen = evaluateLater(expression);
        let trigger;

        effect(() => isOpen(open => {
            if (open) {
                trigger = document.activeElement;
                element.setAttribute('data-snp-modal-open', '');
                Alpine.nextTick(() => {
                    if (!element.hasAttribute('data-snp-modal-open')) return;
                    element.querySelector('.snp-workflow-dialog__body')?.scrollTo({ top: 0 });
                    element.querySelector('[data-snp-modal-close]')?.focus({ preventScroll: true });
                });
            } else if (element.hasAttribute('data-snp-modal-open')) {
                element.removeAttribute('data-snp-modal-open');
                if (trigger?.isConnected) trigger.focus({ preventScroll: true });
            }
        }));

        const keepFocus = event => {
            if (event.key !== 'Tab' || !element.hasAttribute('data-snp-modal-open') || event.target.closest('dialog[open]')) return;

            const focusable = [...element.querySelectorAll('a[href], button, input, select, textarea, summary, [tabindex], [contenteditable="true"]')]
                .filter(node => node.tabIndex >= 0 && !node.matches(':disabled, input[type="hidden"]') && node.getClientRects().length);
            const first = focusable[0];
            const last = focusable.at(-1);
            const edge = event.shiftKey ? first : last;
            if (edge && document.activeElement === edge) {
                event.preventDefault();
                (event.shiftKey ? last : first).focus();
            }
        };

        element.addEventListener('keydown', keepFocus);
        cleanup(() => element.removeEventListener('keydown', keepFocus));
    });
}

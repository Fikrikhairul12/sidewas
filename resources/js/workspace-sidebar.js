export function initializeWorkspaceSidebar() {
    const panel = document.getElementById('workspace-dialog');
    const trigger = document.querySelector('[data-workspace-toggle]');
    if (!panel || !trigger) return;

    const close = panel.querySelector('[data-workspace-close]');
    trigger.addEventListener('click', () => {
        panel.showModal();
        trigger.setAttribute('aria-expanded', 'true');
        close.focus({ preventScroll: true });
    });
    close.addEventListener('click', () => panel.close());
    panel.addEventListener('close', () => {
        if (panel.open) return;
        trigger.setAttribute('aria-expanded', 'false');
        trigger.focus({ preventScroll: true });
    });

    panel.addEventListener('click', (event) => {
        const link = event.target.closest('nav a');
        const modified = event.ctrlKey || event.metaKey || event.altKey || event.shiftKey;
        if (event.target === panel || (link?.href === window.location.href && !modified)) {
            event.preventDefault();
            panel.close();
        }
    });
}

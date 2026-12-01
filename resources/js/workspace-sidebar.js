export function initializeWorkspaceSidebar() {
    const panel = document.getElementById('workspace-dialog');
    const pageToggle = document.querySelector('[data-workspace-toggle]:not([data-workspace-panel-toggle])');
    if (!panel || !pageToggle) return;

    const panelToggle = panel.querySelector('[data-workspace-panel-toggle]');
    const nav = panel.querySelector('.sidewas-sidebar-nav');
    const tooltip = panel.querySelector('[data-workspace-label]');
    const desktop = window.matchMedia('(min-width: 1024px)');
    const root = document.documentElement;
    const isExpanded = () => root.hasAttribute('data-workspace-expanded');
    let tooltipItem = null;

    function updateControls() {
        const expanded = desktop.matches ? isExpanded() : panel.open;
        pageToggle.setAttribute('aria-expanded', String(expanded));
        if (desktop.matches) {
            const label = expanded ? 'Ciutkan Workspace' : 'Perluas Workspace';
            pageToggle.removeAttribute('aria-haspopup');
            pageToggle.setAttribute('aria-label', label);
            panelToggle.setAttribute('aria-label', label);
            panelToggle.setAttribute('aria-expanded', String(expanded));
        } else {
            pageToggle.setAttribute('aria-haspopup', 'dialog');
            pageToggle.setAttribute('aria-label', 'Buka Workspace');
            panelToggle.setAttribute('aria-label', 'Tutup Workspace');
            panelToggle.removeAttribute('aria-expanded');
        }
    }

    function hideTooltip() {
        tooltip.hidden = true;
        tooltipItem = null;
    }

    function changeWidth(expanded) {
        root.toggleAttribute('data-workspace-expanded', expanded);
        try {
            localStorage.setItem(panel.dataset.workspacePreference, String(expanded));
        } catch { }
        hideTooltip();
        updateControls();
    }

    function synchronizeMode() {
        hideTooltip();
        if (desktop.matches) {
            if (panel.matches(':modal')) panel.close();
            panel.setAttribute('open', '');
        } else {
            const focusInPanel = panel.contains(document.activeElement);
            panel.removeAttribute('open');
            if (focusInPanel) pageToggle.focus({ preventScroll: true });
        }
        updateControls();
    }

    function toggle() {
        if (desktop.matches) {
            changeWidth(!isExpanded());
        } else if (panel.open) {
            panel.close();
        } else {
            panel.showModal();
            panelToggle.focus({ preventScroll: true });
            updateControls();
        }
    }

    function showTooltip(event) {
        if (!desktop.matches || isExpanded() || event.pointerType === 'touch') return;
        if (event.type === 'focusin' && !event.target.matches(':focus-visible')) return;

        const item = event.target.closest('[data-workspace-tooltip]');
        if (!item || item === tooltipItem) return;

        const bounds = item.getBoundingClientRect();
        tooltip.textContent = item.getAttribute('aria-label');
        tooltip.style.left = bounds.right + 10 + 'px';
        tooltip.style.top = Math.min(Math.max(bounds.top + bounds.height / 2, 20), window.innerHeight - 20) + 'px';
        tooltip.hidden = false;
        tooltipItem = item;
    }

    function leaveItem(event) {
        if (!tooltipItem || !tooltipItem.contains(event.target)) return;
        const next = event.relatedTarget;
        if (next instanceof Node && tooltipItem.contains(next)) return;
        if (event.type === 'pointerout' && tooltipItem.matches(':focus-visible')) return;
        hideTooltip();
    }

    pageToggle.addEventListener('click', toggle);
    panelToggle.addEventListener('click', toggle);
    panel.addEventListener('close', () => {
        if (desktop.matches || panel.open) return;
        updateControls();
        pageToggle.focus({ preventScroll: true });
    });

    panel.addEventListener('click', (event) => {
        const module = event.target.closest('summary.sidewas-sidebar-item');
        if (desktop.matches && !isExpanded() && module) {
            event.preventDefault();
            module.parentElement.open = true;
            changeWidth(true);
        }

        if (desktop.matches) return;
        const link = event.target.closest('nav a');
        const modified = event.ctrlKey || event.metaKey || event.altKey || event.shiftKey;
        if (event.target === panel || (link?.href === window.location.href && !modified)) {
            event.preventDefault();
            panel.close();
        }
    });

    panel.addEventListener('pointerover', showTooltip);
    panel.addEventListener('focusin', showTooltip);
    panel.addEventListener('pointerout', leaveItem);
    panel.addEventListener('focusout', leaveItem);
    panel.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && desktop.matches) hideTooltip();
    });
    nav.addEventListener('scroll', hideTooltip, { passive: true });
    desktop.addEventListener('change', synchronizeMode);
    synchronizeMode();
}

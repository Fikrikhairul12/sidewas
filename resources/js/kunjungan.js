import { createElement } from 'react';
import { flushSync } from 'react-dom';
import { createRoot } from 'react-dom/client';
import { Workspace } from './kunjungan/workspace.jsx';
import { initializeWorkspaceSidebar } from './workspace-sidebar.js';

const mount = document.getElementById('kunjungan-app');
const bootstrap = document.getElementById('kunjungan-data');

if (mount && bootstrap) {
    const root = createRoot(mount);
    const props = JSON.parse(bootstrap.textContent);
    flushSync(() => root.render(createElement(Workspace, props)));
    initializeWorkspaceSidebar();
}

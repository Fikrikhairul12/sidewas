import React, { useEffect, useLayoutEffect, useRef, useState } from 'react';
import logo from './logo-pepd.png';
import { DecisionProvider, Icon, PostForm } from './ui.jsx';
import { Dashboard } from './dashboard.jsx';
import { Approvals, VisitDetail } from './decisions.jsx';
import { Calendar, Directory, VisitForm, Visits } from './visits.jsx';
import { MapPage } from './map.jsx';

const pages = {
    dashboard: Dashboard,
    visits: Visits,
    'visit-form': VisitForm,
    'visit-detail': VisitDetail,
    calendar: Calendar,
    map: MapPage,
    approvals: Approvals,
    employees: Directory,
};

export function Workspace({ page, workspace, data, success, errors }) {
    const Page = pages[page];
    const error = Object.values(errors).flat()[0];
    return (
        <>
            <a className="workspace-skip-link" href="#kunjungan-content">Langsung ke konten</a>
            <WorkspaceHeader workspace={workspace} dashboard={page === 'dashboard'} monev={page === 'dashboard' && Boolean(data.monev)} />
            <main id="kunjungan-content" className="workspace-container workspace-content" tabIndex={-1}>
                {success && <div className="workspace-notice success" role="status">{success}</div>}
                {error && <div className="workspace-notice error" role="alert">{error}</div>}
                <DecisionProvider><Page data={data} workspace={workspace} errors={errors} /></DecisionProvider>
            </main>
            <footer className="workspace-footer">
                <div className="workspace-container">
                    <p>© {workspace.year} Sekretariat Dewan Pengawas</p>
                    <a href="https://mail.google.com/mail/?view=cm&fs=1&to=pepd.sekdewas@bpjsketenagakerjaan.go.id" target="_blank" rel="noopener">Hubungi Kami</a>
                </div>
            </footer>
        </>
    );
}

function WorkspaceHeader({ workspace, dashboard, monev }) {
    const navbar = useRef(null);
    const activeLink = useRef(null);

    useLayoutEffect(() => {
        const active = activeLink.current;
        if (!active) return;
        const nav = navbar.current;
        const viewport = nav.getBoundingClientRect();
        const link = active.getBoundingClientRect();
        if (link.right > viewport.right - 6) nav.scrollLeft += link.right - viewport.right + 6;
    }, []);

    return (
        <header className={'workspace-header' + (dashboard ? ' dashboard-header' : '') + (monev ? ' monev-header' : '')}>
            <div className="workspace-container workspace-masthead">
                <a href={workspace.dashboardUrl} className="workspace-brand" aria-label="SIDEWAS, Dashboard Kunjungan Kerja">
                    <img className="workspace-emblem" src={logo} width="838" height="380" alt="PEPD Sekretariat Dewan Pengawas" />
                    <span className="workspace-name">
                        {monev ? <strong>Monitoring Kegiatan<br />Dewan Pengawas</strong> : <>
                            <span className="workspace-wordmark">SIDEWAS</span>
                            <strong>Kunjungan Kerja</strong>
                        </>}
                    </span>
                </a>
                <nav className="workspace-navbar" ref={navbar} aria-label="Navigasi Kunjungan Kerja">
                    <ul>
                        {workspace.navigation.map((link) => (
                            <li key={link.label}>
                                <a href={link.url} aria-current={link.active ? 'page' : undefined} ref={link.active ? activeLink : undefined}>
                                    {link.active && <span className="workspace-nav-indicator" aria-hidden="true" />}
                                    <span>{link.label}</span>
                                </a>
                            </li>
                        ))}
                    </ul>
                </nav>
                <div className="workspace-header-actions">
                    <WorkspaceButton monev={monev} />
                    <AccountMenu account={workspace.account} />
                </div>
            </div>
        </header>
    );
}

function WorkspaceButton({ monev }) {
    const trigger = useRef(null);
    const [open, setOpen] = useState(false);
    const dialog = document.getElementById('workspace-dialog');

    useEffect(() => {
        function onClose() {
            setOpen(false);
            trigger.current?.focus({ preventScroll: true });
        }
        function onClick(event) {
            const selected = event.target.closest('.workspace-sidebar-link');
            const modifiers = event.ctrlKey || event.metaKey || event.shiftKey || event.altKey;
            if (selected?.href === window.location.href && !modifiers) {
                event.preventDefault();
                dialog.close();
            } else if (event.target === dialog || event.target.closest('[data-dialog-close]')) {
                dialog.close();
            }
        }
        dialog.addEventListener('close', onClose);
        dialog.addEventListener('click', onClick);
        return () => {
            dialog.removeEventListener('close', onClose);
            dialog.removeEventListener('click', onClick);
        };
    }, [dialog]);

    return (
        <button ref={trigger} type="button" className="workspace-menu-button" aria-controls="workspace-dialog"
            aria-haspopup="dialog" aria-expanded={open} aria-label="Buka Integrated Workspace"
            onClick={() => { dialog.showModal(); setOpen(true); }}>
            <Icon name={monev ? "grid" : "menu"} size={20} />
            <span>{monev ? "Integrated Workspace" : "Workspace"}</span>
        </button>
    );
}

function AccountMenu({ account }) {
    const [open, setOpen] = useState(false);
    const container = useRef(null);
    const trigger = useRef(null);

    useEffect(() => {
        if (!open) return;
        const outside = (event) => {
            if (!container.current.contains(event.target)) setOpen(false);
        };
        document.addEventListener('click', outside);
        return () => document.removeEventListener('click', outside);
    }, [open]);

    return (
        <div className="workspace-account" ref={container} onKeyDown={(event) => {
            if (open && event.key === 'Escape') {
                setOpen(false);
                trigger.current.focus();
            }
        }}>
            <button ref={trigger} className="workspace-account-button" type="button" aria-label={'Menu akun ' + account.name}
                aria-controls="kunjungan-account" aria-expanded={open} onClick={() => setOpen(!open)}>
                {account.avatar
                    ? <img className="workspace-avatar" src={account.avatar} alt="" referrerPolicy="no-referrer" />
                    : <span className="workspace-avatar" aria-hidden="true">{account.initial}</span>}
                <span className="workspace-account-name">{account.name}</span>
                <Icon name="down" size={15} />
            </button>
            <div className="workspace-account-menu" id="kunjungan-account" hidden={!open}>
                <a href={account.profileUrl}>Profil</a>
                <PostForm action={account.logoutUrl}><button type="submit">Keluar</button></PostForm>
            </div>
        </div>
    );
}

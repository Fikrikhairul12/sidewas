import React, { createContext, useContext, useId, useLayoutEffect, useRef, useState } from 'react';

const iconPaths = {
    menu: 'M4 6h16M4 12h16M4 18h16',
    grid: 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z',
    close: 'm6 6 12 12M18 6 6 18',
    chevron: 'm9 5 7 7-7 7',
    down: 'm6 9 6 6 6-6',
    arrow: 'M4 12h15m-6-6 6 6-6 6',
    search: 'M21 21l-4.8-4.8M18 10.5a7.5 7.5 0 1 1-15 0 7.5 7.5 0 0 1 15 0Z',
    plus: 'M12 5v14M5 12h14',
    calendar: 'M7 3v4m10-4v4M4 10h16M5 5h14l1 1v14l-1 1H5l-1-1V6l1-1Zm3 9h3m2 0h3m-8 3h3m2 0h3',
    report: 'M6 3h8l4 4v14H6V3Zm8 0v5h4M9 12h6m-6 4h6',
    check: 'm5 12 4 4L19 6',
    pin: 'M20 10c0 5-8 10-8 10S4 15 4 10a8 8 0 1 1 16 0Zm-5 0a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
    clock: 'M12 7v5l4 3m5-3a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
};

export function Icon({ name, size = 18 }) {
    return (
        <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor"
            strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false">
            <path d={iconPaths[name]} />
        </svg>
    );
}

export function PageHeader({ title, description, eyebrow, children }) {
    return (
        <header className="page-header-card">
            <div>
                {eyebrow && <p className="eyebrow">{eyebrow}</p>}
                <h1 className="page-title">{title}</h1>
                {description && <p className="page-description">{description}</p>}
            </div>
            {children && <div className="header-actions">{children}</div>}
        </header>
    );
}

export function SectionHeading({ title, description, children, titleId }) {
    return (
        <header className="section-heading">
            <div>
                <h2 id={titleId}>{title}</h2>
                {description && <p>{description}</p>}
            </div>
            {children}
        </header>
    );
}

export function Badge({ status, overdue = false, children }) {
    return (
        <>
            <span className={'badge badge-' + status.tone}>{children ?? status.label}</span>
            {overdue && <span className="overdue">Lewat Jadwal / Perlu Konfirmasi</span>}
        </>
    );
}

export function Empty({ title, description }) {
    return (
        <div className="empty-state">
            <span className="empty-icon"><Icon name="calendar" size={22} /></span>
            <p><strong>{title}</strong></p>
            {description && <p>{description}</p>}
        </div>
    );
}

export function DateRange({ visit }) {
    return (
        <>
            <div className="cell-title">{visit.start}</div>
            {visit.end && <div className="cell-sub">s.d. {visit.end}</div>}
        </>
    );
}

export function Destination({ visit }) {
    return (
        <>
            <div className="cell-title">{visit.destination || 'Belum tersedia'}</div>
            <div className="cell-sub">
                {[visit.city, visit.moreDestinations > 0 ? '+' + visit.moreDestinations + ' lokasi' : null].filter(Boolean).join(' · ')}
            </div>
        </>
    );
}

export function VisitItem({ visit }) {
    const locations = visit.moreDestinations > 0 ? ' +' + visit.moreDestinations + ' lokasi' : '';
    return (
        <a className="visit-mini" href={visit.url}>
            <time className="visit-mini-date" dateTime={visit.date}>
                <strong>{visit.day}</strong>
                <span>{visit.month}</span>
            </time>
            <div className="visit-mini-copy">
                <h3>{visit.title}</h3>
                <p>{visit.destination || 'Lokasi belum tersedia'}{locations}</p>
            </div>
            <Badge status={visit.status} />
        </a>
    );
}

export function SearchField({ id, label, placeholder, value }) {
    return (
        <div className="field">
            <label htmlFor={id}>{label}</label>
            <div className="input-with-icon">
                <Icon name="search" />
                <input className="input" id={id} name={id} type="search" defaultValue={value ?? ''} placeholder={placeholder} />
            </div>
        </div>
    );
}

export function FilterSelect({ name, label, placeholder, options, value }) {
    return (
        <div className="field">
            <label htmlFor={name}>{label}</label>
            <select className="select" id={name} name={name} defaultValue={value ?? ''}>
                <option value="">{placeholder}</option>
                {options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
            </select>
        </div>
    );
}

export function Table({ label, columns, children }) {
    return (
        <div className="table-scroll" role="region" aria-label={label} tabIndex={0}>
            <table className="data-table">
                <thead><tr>{columns.map((column) => <th scope="col" key={column}>{column}</th>)}</tr></thead>
                <tbody>{children}</tbody>
            </table>
        </div>
    );
}

export function Pagination({ page }) {
    if (page.last <= 1) return null;
    return (
        <nav className="pagination" aria-label="Navigasi halaman">
            <p>Halaman {page.current} dari {page.last}</p>
            <div className="pagination-links">
                {page.previous ? <a className="pagination-button" rel="prev" href={page.previous}>← Sebelumnya</a> : <span aria-disabled="true" className="pagination-button">← Sebelumnya</span>}
                {page.links.map((link, index) => (
                    <React.Fragment key={link.page}>
                        {index > 0 && link.page - page.links[index - 1].page > 1 && <span className="pagination-ellipsis" aria-hidden="true">…</span>}
                        {link.page === page.current
                            ? <span className="pagination-number active" aria-current="page">{link.page}</span>
                            : <a className="pagination-number" href={link.url}>{link.page}</a>}
                    </React.Fragment>
                ))}
                {page.next ? <a className="pagination-button" rel="next" href={page.next}>Berikutnya →</a> : <span aria-disabled="true" className="pagination-button">Berikutnya →</span>}
            </div>
        </nav>
    );
}

export function StatCard({ label, value, tone = '', href, icon = 'report' }) {
    const Tag = href ? 'a' : 'div';
    return (
        <Tag className={'card stat-card ' + tone} href={href}>
            <span className="stat-icon"><Icon name={icon} size={20} /></span>
            <div><p className="stat-label">{label}</p><p className="stat-value">{value}</p></div>
        </Tag>
    );
}

export function PostForm({ action, method = 'POST', children, ...props }) {
    return (
        <form method="post" action={action} {...props}>
            <input type="hidden" name="_token" value={document.querySelector('meta[name="csrf-token"]').content} />
            {method !== 'POST' && <input type="hidden" name="_method" value={method} />}
            {children}
        </form>
    );
}

const DecisionContext = createContext(null);

export function DecisionProvider({ children }) {
    const [action, setAction] = useState(null);
    const [notes, setNotes] = useState('');
    const ref = useRef(null);
    const opener = useRef(null);
    const titleId = useId();
    const descriptionId = useId();
    const notesId = useId();

    useLayoutEffect(() => {
        if (action && !ref.current.open) ref.current.showModal();
    }, [action]);

    function open(nextAction, button) {
        opener.current = button;
        setNotes('');
        setAction({ ...nextAction });
    }

    const close = () => ref.current.close();

    return (
        <DecisionContext.Provider value={open}>
            {children}
            <dialog ref={ref} className="workflow-drawer" aria-labelledby={titleId}
                aria-describedby={action?.description ? descriptionId : undefined}
                onClose={() => opener.current?.focus({ preventScroll: true })}
                onClick={(event) => { if (event.target === ref.current) close(); }}>
                {action && (
                    <div className="workflow-drawer-inner">
                        <header className="workflow-drawer-heading">
                            <h2 id={titleId}>{action.title}</h2>
                            <button className="workspace-close" type="button" onClick={close} aria-label="Tutup panel"><Icon name="close" /></button>
                        </header>
                        <div className="workflow-drawer-body">
                            {action.description && <p id={descriptionId}>{action.description}</p>}
                            <PostForm action={action.url}>
                                {action.field && (
                                    <div className="field">
                                        <label htmlFor={notesId}>{action.field.label}</label>
                                        <textarea id={notesId} className="textarea" name={action.field.name} maxLength={2000}
                                            minLength={action.field.required ? 5 : undefined} required={action.field.required}
                                            value={notes} onChange={(event) => setNotes(event.target.value)} />
                                    </div>
                                )}
                                <div className="form-actions">
                                    <button className="btn btn-light" type="button" onClick={close}>{action.dismissLabel ?? 'Batal'}</button>
                                    <button className={'btn btn-' + (action.tone ?? 'primary')} type="submit">{action.submitLabel ?? action.button}</button>
                                </div>
                            </PostForm>
                        </div>
                    </div>
                )}
            </dialog>
        </DecisionContext.Provider>
    );
}

export function DecisionButton({ action, small = false }) {
    const open = useContext(DecisionContext);
    if (!action.url) return null;
    return (
        <button type="button" className={'btn btn-' + (action.tone ?? 'primary') + (small ? ' btn-sm' : '')}
            onClick={(event) => open(action, event.currentTarget)} aria-haspopup="dialog">{action.button}</button>
    );
}

export function ReportActions({ report }) {
    return (
        <>
            <DecisionButton small action={{
                url: report.approve, button: 'Setujui Laporan', tone: 'success',
                title: 'Setujui Laporan', description: 'Laporan versi ' + report.version + ' akan disetujui.',
            }} />
            <DecisionButton small action={{
                url: report.reject, button: 'Tolak Laporan', tone: 'danger', title: 'Tolak Laporan Versi ' + report.version,
                description: 'Jelaskan perbaikan yang harus dilakukan oleh peserta.',
                field: { name: 'notes', label: 'Alasan penolakan *', required: true },
            }} />
        </>
    );
}

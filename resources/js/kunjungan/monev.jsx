import React, { useId, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { Empty } from './ui.jsx';
import { MonevDrawer } from './monev-drawer.jsx';
import { MonevMap } from './monev-map.jsx';
import { indexVisitedOffices, normalizeMonevName, summarizeMonev, summarizeMonevMember } from './monev-summary.js';
import {
    datedPeriod, monthNames, MonevAvatars, MonevCommittee, MonevDate, MonevIcon,
    MonevPortrait, MonevReportBadge, MonevSegments, MonevTitle, periodLabel,
} from './monev-ui.jsx';

const hourInJakarta = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', hour: 'numeric', hourCycle: 'h23' });

function greeting() {
    const hour = Number(hourInJakarta.format(new Date()));
    if (hour < 11) return 'Selamat pagi,';
    if (hour < 15) return 'Selamat siang,';
    return hour < 18 ? 'Selamat sore,' : 'Selamat malam,';
}

export default function MonevOverview({ archive, dashboardUrl }) {
    const [semester, setSemester] = useState(0);
    const [panels, setPanels] = useState([]);
    const dialog = useRef(null);
    const trigger = useRef(null);
    const dialogTitle = useId();
    const { year, members } = archive;
    const indexes = useMemo(() => ({
        offices: new Map(archive.offices.map(office => [office.id, office])),
        members: new Map(archive.members.map(member => [member.id, member])),
        reports: new Map(archive.reports.map(report => [report.id, report])),
    }), [archive]);
    const summary = useMemo(() => summarizeMonev(archive, semester), [archive, semester]);
    const visited = useMemo(() => indexVisitedOffices(summary.trips, indexes.offices), [summary, indexes]);
    const panel = panels.at(-1);

    useLayoutEffect(() => {
        if (panel && !dialog.current.open) dialog.current.showModal();
    }, [panel]);

    function open(event, next, returnFocus = event.currentTarget) {
        trigger.current = returnFocus;
        setPanels([next]);
    }

    function restoreFocus() {
        setPanels([]);
        trigger.current?.focus({ preventScroll: true });
    }

    return (
        <div className="monev-dashboard">
            <header className="monev-intro">
                <h1>{greeting()} <strong>Bagian Perencanaan dan Evaluasi Pengawasan Dewan Pengawas</strong></h1>
                <div className="monev-toolbar">
                    <div className="monev-toolbar-control">
                        <span className="monev-period-label">Periode</span>
                        <span className="monev-year">{year}</span>
                        <MonevSegments year={year} semester={semester} onChange={setSemester} />
                    </div>
                    <div className="monev-toolbar-control monev-toolbar-meta">
                        <span>Menampilkan {year}{semester > 0 && ' · semester ' + semester}</span>
                        <a href={dashboardUrl}><MonevIcon name="refresh" size={16} />Perbarui data</a>
                    </div>
                </div>
            </header>

            <MonevKpis year={year} semester={semester} summary={summary} open={open} />
            <MonevMap visited={visited} open={open} />
            <MonevSearch archive={archive} indexes={indexes} open={open} />

            <div className="monev-rank-grid">
                <MonevRank type="kw" visited={visited} period={periodLabel(year, semester)} open={open} members={indexes.members} />
                <MonevRank type="kc" visited={visited} period={periodLabel(year, semester)} open={open} members={indexes.members} />
            </div>

            <section className="monev-people" aria-labelledby="monev-members-title">
                <header>
                    <h2 id="monev-members-title">Kunjungan per Dewan Pengawas</h2>
                    <span>Klik foto untuk melihat riwayat kunjungan</span>
                </header>
                <div className="monev-member-grid">
                    {members.map(person => (
                        <MonevMember key={person.id} person={person} open={open} history={summarizeMonevMember(archive, person.id, semester)} />
                    ))}
                </div>
            </section>

            <section className="monev-card monev-recent" aria-labelledby="monev-recent-title">
                <h2 id="monev-recent-title">Kunjungan terbaru</h2>
                {summary.trips.length ? <div className="monev-recent-grid">
                    {summary.trips.slice(0, 8).map(trip => (
                        <button type="button" key={trip.id} className="monev-recent-trip" aria-haspopup="dialog"
                            onClick={event => open(event, { type: 'trip', trip })}>
                            <MonevDate trip={trip} short />
                            <span className="monev-recent-copy">
                                <strong>{trip.officeIds[0]}{trip.officeIds.length > 1 && ' +' + (trip.officeIds.length - 1) + ' kantor'}</strong>
                                <span>{trip.memberIds.map(id => indexes.members.get(id)?.name).filter(Boolean).join(', ')}</span>
                            </span>
                            <MonevReportBadge complete={trip.reportComplete} />
                        </button>
                    ))}
                </div> : <Empty title="Belum ada kunjungan pada periode ini." />}
            </section>

            <dialog ref={dialog} className="monev-drawer" aria-labelledby={dialogTitle} onClose={restoreFocus}
                onClick={event => { if (event.target === dialog.current) dialog.current.close(); }}>
                {panel && <MonevDrawer panel={panel} titleId={dialogTitle} archive={archive} indexes={indexes}
                    summary={summary} visited={visited} semester={semester}
                    open={next => setPanels(previous => [...previous, next])}
                    back={panels.length > 1 ? () => setPanels(previous => previous.slice(0, -1)) : null}
                    close={() => dialog.current.close()} />}
            </dialog>
        </div>
    );
}

function MonevKpis({ year, semester, summary, open }) {
    const period = periodLabel(year, semester);
    return <section className="monev-kpis" aria-label={'Ringkasan Monev ' + year}>
        <article className="monev-card monev-kpi monev-kpi-main">
            <div className="monev-kpi-title">
                <h2>Total Perjalanan Dinas Monev</h2>
                <span>{period}</span>
            </div>
            <strong className="monev-kpi-number">{summary.trips.length}</strong>
            <MonevChart tripsByMonth={summary.months} year={year} semester={semester} open={open} />
        </article>
        <article className="monev-card monev-kpi">
            <div className="monev-kpi-title"><h2>Kantor Daerah dikunjungi</h2></div>
            <strong className="monev-kpi-number">{summary.offices.regional + summary.offices.branch}</strong>
            <div className="monev-kpi-actions">
                <KpiButton label="Kantor Wilayah" count={summary.offices.regional} title="Lihat Kantor Wilayah yang telah dikunjungi"
                    onClick={event => open(event, { type: 'offices', kind: 'kw' })} />
                <KpiButton label="Kantor Cabang" count={summary.offices.branch} title="Lihat Kantor Cabang yang telah dikunjungi"
                    onClick={event => open(event, { type: 'offices', kind: 'kc' })} />
            </div>
        </article>
        <article className="monev-card monev-kpi">
            <div className="monev-kpi-title"><h2>Laporan monev lengkap</h2></div>
            <strong className="monev-kpi-number">{summary.percentage}<small>%</small></strong>
            <div className="monev-kpi-actions">
                <KpiButton label="Laporan lengkap" count={summary.complete} title="Lihat laporan yang sudah lengkap"
                    onClick={event => open(event, { type: 'reports', complete: true })} />
                <KpiButton label="Laporan dalam proses" count={summary.inProgress} title="Lihat laporan yang masih dalam proses"
                    onClick={event => open(event, { type: 'reports', complete: false })} />
            </div>
        </article>
    </section>;
}

function KpiButton({ label, count, title, onClick }) {
    return <button type="button" aria-haspopup="dialog" aria-label={title} className="monev-kpi-action" onClick={onClick}>
        <span>{label}</span><b>{count}</b><MonevIcon name="chevron" size={13} />
    </button>;
}

function MonevChart({ tripsByMonth, year, semester, open }) {
    const max = Math.max(1, ...tripsByMonth.map(trips => trips.length));
    return <div className="monev-chart" aria-label={'Perjalanan dinas Monev per bulan ' + year}>
        {tripsByMonth.map((trips, index) => {
            const label = monthNames[index] + ': ' + trips.length + ' perjalanan dinas';
            const muted = semester && (index < 6 ? 1 : 2) !== semester;
            return <button type="button" key={monthNames[index]} data-count={trips.length}
                className={'monev-chart-column' + (muted ? ' monev-chart-muted' : '')}
                aria-label={label + (trips.length ? ', klik untuk rincian' : '')}
                aria-haspopup={trips.length ? 'dialog' : undefined}
                onClick={trips.length ? event => open(event, { type: 'month', month: index, trips }) : undefined}>
                <span className="monev-bar-track">
                    <span className="monev-chart-bar" style={{ '--bar-height': (trips.length ? Math.max(8, trips.length * 100 / max) : 0) + '%', '--bar-delay': index * 26 + 'ms' }} />
                </span>
                <span className="monev-month">{monthNames[index]}</span>
                <span className="monev-chart-tip" aria-hidden="true">{datedPeriod(year, index)} · {trips.length} perjalanan dinas</span>
            </button>;
        })}
    </div>;
}

function MonevRank({ type, visited, period, members, open }) {
    const [expanded, setExpanded] = useState(false);
    const isRegion = type === 'kw';
    const title = isRegion ? 'Kunjungan ke Kantor Wilayah' : 'Kunjungan ke Kantor Cabang';
    const rows = visited.filter(office => office.type === type)
        .sort((a, b) => b.dates.length - a.dates.length || a.id.localeCompare(b.id, 'id'));
    const top = rows[0]?.dates.length || 1;
    return <section className="monev-card monev-rank">
        <MonevTitle title={title} icon={isRegion ? 'regional' : 'branch'} subtitle={period + ' · diurutkan dari jumlah kunjungan'} />
        {rows.length ? <div className="monev-rank-rows">
            {(expanded ? rows : rows.slice(0, 6)).map(office => (
                <button type="button" className="monev-rank-row" key={office.id} aria-haspopup="dialog"
                    onClick={event => open(event, { type: 'office', office })}>
                    <span className="monev-rank-row-top"><strong>{office.name}</strong><span>Dikunjungi <b>{office.dates.length}</b> kali</span></span>
                    <span className="monev-rank-bar"><span style={{ width: office.dates.length * 100 / top + '%' }} /></span>
                    <span className="monev-rank-row-meta">
                        <span>{!isRegion && office.region && 'Wilayah ' + office.region + ' · '}{office.memberIds.size} Anggota Dewan Pengawas</span>
                        <MonevAvatars ids={office.memberIds} members={members} />
                    </span>
                </button>
            ))}
        </div> : <Empty title="Belum ada kunjungan pada periode ini." />}
        {rows.length > 6 && <button type="button" className="monev-text-action" aria-expanded={expanded} onClick={() => setExpanded(!expanded)}>
            {expanded ? 'Tampilkan lebih sedikit' : 'Lihat semua ' + rows.length + ' kantor'}<MonevIcon name="down" size={14} />
        </button>}
    </section>;
}

function MonevMember({ person, history, open }) {
    const [position, ...role] = person.role.split(' ');
    const chair = position.toLowerCase() === 'ketua';
    return <button type="button" className={'monev-member-card' + (chair ? ' monev-chair' : '')}
        aria-haspopup="dialog" onClick={event => open(event, { type: 'member', person })}>
        <span className="monev-member-photo">
            <MonevPortrait person={person} />
            <MonevCommittee committee={person.committee} />
            <span className="monev-member-role"><span><b>{position}</b><small>{role.join(' ')}</small></span></span>
        </span>
        <strong className="monev-member-name">{person.name}</strong>
        <span className="monev-member-stats">
            <span><span>Total Perjalanan Dinas Monev</span><b>{history.trips.length}</b></span>
            <span><span>Kantor Daerah</span><b>{history.regional + history.branch}</b></span>
        </span>
    </button>;
}

function MonevSearch({ archive, indexes, open }) {
    const [query, setQuery] = useState('');
    const [focused, setFocused] = useState(false);
    const [active, setActive] = useState(-1);
    const listId = useId();
    const input = useRef(null);
    const options = useMemo(() => {
        const offices = indexVisitedOffices(archive.trips, indexes.offices);
        const terms = normalizeMonevName(query).split(' ').filter(Boolean);
        const matches = text => terms.every(term => normalizeMonevName(text).includes(term));
        const people = archive.members.filter(person => matches(person.name)).sort((a, b) => a.name.localeCompare(b.name, 'id'));
        const places = offices.filter(office => matches([office.name, office.id, office.region].join(' ')))
            .sort((a, b) => a.name.localeCompare(b.name, 'id'));
        const limit = terms.length ? 5 : 2;
        return [
            ...people.slice(0, limit).map(person => ({
                key: person.id, name: person.name, description: person.role, person,
                trips: archive.trips.filter(trip => trip.memberIds.includes(person.id)),
            })),
            ...places.slice(0, limit).map(office => ({
                key: office.id, name: office.name, description: office.type === 'kc' ? 'Wilayah ' + office.region : '',
                trips: office.trips,
            })),
        ];
    }, [archive, indexes, query]);

    function select(event, result) {
        setFocused(false);
        open(event, { type: 'memos', result }, input.current);
    }

    return <section className="monev-card monev-search">
        <MonevTitle icon="report" title="Cari laporan monev" subtitle="Lihat memo laporan per Dewan Pengawas atau kantor daerah" />
        <div className="monev-search-field">
            <MonevIcon name="search" size={18} />
            <input ref={input} type="search" role="combobox" aria-autocomplete="list" aria-expanded={focused} aria-controls={listId}
                aria-activedescendant={focused && active >= 0 ? listId + '-' + active : undefined}
                aria-label="Cari nama Dewan Pengawas atau kantor daerah" value={query}
                placeholder="Nama Dewan Pengawas atau kantor daerah"
                onFocus={() => setFocused(true)} onBlur={() => { setFocused(false); setActive(-1); }}
                onChange={event => { setQuery(event.target.value); setActive(-1); setFocused(true); }}
                onKeyDown={event => {
                    if (event.key === 'Escape') { setFocused(false); setActive(-1); return; }
                    if (!options.length) return;
                    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                        event.preventDefault();
                        setFocused(true);
                        const next = event.key === 'ArrowDown'
                            ? (active + 1) % options.length
                            : (active < 0 ? options.length - 1 : (active - 1 + options.length) % options.length);
                        setActive(next);
                    }
                    if (event.key === 'Enter' && focused) {
                        event.preventDefault();
                        select(event, options[Math.max(0, active)]);
                    }
                }} />
            <div id={listId} role="listbox" aria-label="Hasil pencarian laporan Monev" className="monev-search-results" hidden={!focused}>
                {options.length ? options.map((result, index) => {
                    const memos = new Set(result.trips.map(trip => trip.reportId).filter(Boolean)).size;
                    return <button type="button" tabIndex={-1} role="option" aria-selected={active === index}
                        id={listId + '-' + index} key={result.key} className="monev-search-option"
                        onMouseDown={event => event.preventDefault()} onClick={event => select(event, result)}>
                        {result.person && <MonevPortrait person={result.person} />}
                        <span><strong>{result.name}</strong><small>
                            {[result.description, result.trips.length + ' perjalanan dinas monev'].filter(Boolean).join(' · ')}
                        </small></span>
                        <b>{memos} memo</b><MonevIcon name="chevron" size={14} />
                    </button>;
                }) : <p className="monev-no-results">Nama atau kantor daerah tidak ditemukan.</p>}
            </div>
        </div>
    </section>;
}

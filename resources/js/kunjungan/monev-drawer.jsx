import React, { useLayoutEffect, useRef, useState } from 'react';
import { Empty } from './ui.jsx';
import { compareOfficeHistory, monevCompanions, summarizeMonevMember } from './monev-summary.js';
import {
    datedPeriod, MonevAvatars, MonevCommittee, MonevDate, MonevIcon,
    MonevPortrait, MonevReportBadge, MonevReportContent, MonevSegments, periodLabel,
} from './monev-ui.jsx';

const officeKinds = { kw: 'Kantor Wilayah', kc: 'Kantor Cabang' };

export function MonevDrawer({ panel, titleId, archive, indexes, summary, visited, semester, open, back, close }) {
    const scroll = useRef(null);
    const heading = useRef(null);
    const [profileSemester, setProfileSemester] = useState(semester);

    useLayoutEffect(() => {
        scroll.current.scrollTop = 0;
        heading.current.focus({ preventScroll: true });
    }, [panel]);

    const { year } = archive;
    const period = periodLabel(year, semester);
    const props = { archive, indexes, open };
    let title;
    let subtitle = 'Perjalanan Dinas Monev';
    let icon = 'report';
    let body;

    switch (panel.type) {
        case 'member':
            title = panel.person.name;
            subtitle = 'Perjalanan Dinas Monev Tahun ' + year;
            body = <MemberHistory {...props} person={panel.person} semester={profileSemester} onPeriodChange={setProfileSemester} />;
            break;
        case 'month':
            title = datedPeriod(year, panel.month);
            icon = 'calendar';
            body = <>
                <GoldStat label="Total perjalanan dinas" detail={new Set(panel.trips.flatMap(trip => trip.officeIds)).size + ' kantor daerah dikunjungi'}
                    value={panel.trips.length} />
                <TripList trips={panel.trips} {...props} />
            </>;
            break;
        case 'offices': {
            title = officeKinds[panel.kind];
            subtitle = period;
            icon = panel.kind === 'kw' ? 'regional' : 'branch';
            const offices = visited.filter(office => office.type === panel.kind).sort(compareOfficeHistory);
            body = <>
                <GoldStat label={title + ' yang telah dikunjungi'} detail={period} value={offices.length} />
                <OfficeGroups offices={offices} branch={panel.kind === 'kc'} onOffice={office => open({ type: 'office', office })} />
            </>;
            break;
        }
        case 'office':
            title = panel.office.name;
            subtitle = panel.office.type === 'kc' ? 'Wilayah ' + panel.office.region + ' · ' + period : period;
            icon = panel.office.type === 'kw' ? 'regional' : 'branch';
            body = <OfficeDetails office={panel.office} period={period} {...props} />;
            break;
        case 'region': {
            title = 'Wilayah ' + panel.region;
            subtitle = period;
            icon = 'regional';
            const offices = visited.filter(office => office.region === panel.region).sort(compareOfficeHistory);
            body = <>
                <GoldStat label="Kantor daerah dikunjungi" detail={period} value={offices.length} />
                <OfficeGroups offices={offices} onOffice={office => open({ type: 'office', office })} />
            </>;
            break;
        }
        case 'network':
            title = 'Kantor Wilayah ' + panel.region;
            subtitle = 'Jaringan kantor';
            icon = 'regional';
            body = <>
                <GoldStat label="Kantor Cabang" detail={title} value={panel.branches.length} />
                <div className="monev-drawer-section">
                    <h3>Kantor Cabang</h3>
                    {panel.branches.map(branch => {
                        const content = <>
                            <span><strong>{branch.name}</strong></span>
                            <span className={branch.office ? 'monev-attended-chip' : 'monev-neutral-chip'}>
                                {branch.office ? 'Dikunjungi' : 'Belum dikunjungi'}
                            </span>
                        </>;
                        return branch.office
                            ? <button className="monev-office-history-row" type="button" key={branch.name}
                                onClick={() => open({ type: 'office', office: branch.office })}>{content}</button>
                            : <div className="monev-office-history-row" key={branch.name}>{content}</div>;
                    })}
                </div>
            </>;
            break;
        case 'reports': {
            title = panel.complete ? 'Laporan lengkap' : 'Laporan dalam proses';
            subtitle = period;
            const trips = summary.trips.filter(trip => trip.reportComplete === panel.complete);
            body = <>
                <GoldStat label={title} detail={period} value={trips.length} />
                <TripList trips={trips} {...props} />
            </>;
            break;
        }
        case 'memos': {
            const { person, name, trips } = panel.result;
            title = name;
            subtitle = 'Memo laporan Monev Tahun ' + year;
            body = <MemoList trips={trips} person={person} {...props} />;
            break;
        }
        case 'trip': {
            const { trip } = panel;
            const report = indexes.reports.get(trip.reportId);
            const regions = new Set(trip.officeIds.map(id => indexes.offices.get(id)?.region).filter(Boolean));
            title = report?.agenda || ('Perjalanan Dinas Monev' + (regions.size ? ' wilayah ' + [...regions].join(', ') : ''));
            subtitle = trip.dateLabel + ' · ' + trip.officeIds.length + ' kantor';
            body = <TripDetails trip={trip} report={report} {...props} />;
            break;
        }
    }

    const person = panel.person || panel.result?.person;

    return <div className="monev-drawer-inner">
        <header className="monev-drawer-header">
            {person
                ? <MonevPortrait person={person} className="monev-drawer-portrait" />
                : <span className="monev-drawer-icon"><MonevIcon name={icon} size={30} /></span>}
            <div>
                <h2 id={titleId} ref={heading} tabIndex={-1}>{title}</h2>
                {person && <div className="monev-drawer-role"><p>{person.role}</p><MonevCommittee committee={person.committee} /></div>}
                <p>{subtitle}</p>
            </div>
            <button type="button" className="monev-drawer-close" aria-label="Tutup" onClick={close}><MonevIcon name="close" size={20} /></button>
        </header>
        <div className="monev-drawer-body" ref={scroll}>
            {back && <button type="button" className="monev-text-action monev-back" onClick={back}>
                <MonevIcon name="arrow" size={15} />Kembali
            </button>}
            {body}
        </div>
    </div>;
}

function GoldStat({ label, detail, value }) {
    return <div className="monev-gold-stat">
        <div><strong>{label}</strong><span>{detail}</span></div><b>{value}</b>
    </div>;
}

function MemberHistory({ archive, indexes, person, semester, onPeriodChange, open }) {
    const history = summarizeMonevMember(archive, person.id, semester);
    return <>
        <MonevSegments year={archive.year} semester={semester} onChange={onPeriodChange} counts={history.periodCounts} />
        <GoldStat label="Total Perjalanan Dinas Monev" detail={periodLabel(archive.year, semester)} value={history.trips.length} />
        <div className="monev-together">
            <span><MonevIcon name="people" /></span>
            <p><b>{history.together}</b> dari <b>{history.trips.length}</b> perjalanan dinas monev dilaksanakan bersama Anggota Dewan Pengawas lain</p>
        </div>
        <div className="monev-member-office-counts">
            <div><b>{history.regional}</b><span>Kantor Wilayah yang telah dikunjungi</span></div>
            <div><b>{history.branch}</b><span>Kantor Cabang yang telah dikunjungi</span></div>
        </div>
        {Object.entries(officeKinds).map(([kind, label]) => {
            const offices = history.offices.filter(office => office.type === kind);
            return <section className="monev-drawer-section" key={kind}>
                <h3>{label} yang telah dikunjungi · {offices.length}</h3>
                <OfficeGroups offices={offices} branch={kind === 'kc'} />
            </section>;
        })}
        <section className="monev-drawer-section">
            <h3>Riwayat perjalanan dinas monev</h3>
            {history.trips.length ? <div className="monev-timeline">
                {[...history.trips].reverse().map((trip, index) => {
                    const companions = monevCompanions(archive, person.id, trip);
                    return <article className="monev-timeline-row" key={trip.id}>
                        <span>{index + 1}</span>
                        <div>
                            <h4>{trip.dateLabel} {companions.length > 0 && <span className="monev-neutral-chip">Bersama</span>}</h4>
                            <p>{trip.officeIds.map(id => indexes.offices.get(id).name).join(', ')}</p>
                            {companions.length > 0 && <div className="monev-named-people">
                                {companions.map(id => <span key={id}><MonevPortrait person={indexes.members.get(id)} />{indexes.members.get(id).name}</span>)}
                            </div>}
                            <div className="monev-timeline-actions">
                                <MonevReportBadge complete={trip.reportComplete} />
                                <button className="monev-text-action" type="button" onClick={() => open({ type: 'trip', trip })}>Lihat hasil <MonevIcon name="arrow" size={14} /></button>
                            </div>
                        </div>
                    </article>;
                })}
            </div> : <Empty title="Belum ada perjalanan dinas monev pada periode ini." />}
        </section>
    </>;
}

function OfficeGroups({ offices, branch, onOffice }) {
    if (!offices.length) return <p className="monev-empty-line">Belum ada kunjungan pada periode ini.</p>;
    const groups = new Map();
    for (const office of offices) {
        const name = branch ? office.region : '';
        if (!groups.has(name)) groups.set(name, []);
        groups.get(name).push(office);
    }

    return [...groups].map(([name, group]) => <div className="monev-office-group" key={name || 'semua'}>
        {name && <h4>Wilayah {name} · {group.length}</h4>}
        {group.map(office => {
            const content = <>
                <span><strong>{office.name}</strong><small>{office.dates.map(([, label]) => label).join(' · ')}</small></span>
                <b>{office.dates.length} kali</b>
            </>;
            return onOffice
                ? <button className="monev-office-history-row" type="button" key={office.id} onClick={() => onOffice(office)}>{content}</button>
                : <div className="monev-office-history-row" key={office.id}>{content}</div>;
        })}
    </div>);
}

function OfficeDetails({ office, period, indexes, open }) {
    return <>
        <GoldStat label="Total kunjungan" detail={period} value={office.dates.length} />
        <section className="monev-drawer-section">
            <h3>Anggota Dewan Pengawas · {office.memberIds.size}</h3>
            <div className="monev-named-people">
                {[...office.memberIds].map(id => {
                    const person = indexes.members.get(id);
                    return <span key={id}><MonevPortrait person={person} />{person.name}</span>;
                })}
            </div>
        </section>
        <section className="monev-drawer-section"><h3>Riwayat kunjungan</h3>
            <TripList trips={office.trips} indexes={indexes} open={open} />
        </section>
    </>;
}

function TripList({ trips, indexes, open }) {
    if (!trips.length) return <Empty title="Belum ada perjalanan Monev pada periode ini." />;
    return <div className="monev-drawer-trips">
        {trips.map(trip => (
            <button type="button" className="monev-drawer-trip" key={trip.id} onClick={() => open({ type: 'trip', trip })}>
                <MonevDate trip={trip} />
                <span className="monev-drawer-trip-info">
                    <span><MonevAvatars ids={trip.memberIds} members={indexes.members} />
                        <strong>{trip.memberIds.map(id => indexes.members.get(id)?.name).filter(Boolean).join(', ')}</strong></span>
                    <span className="monev-office-chips">{trip.officeIds.map(id => <span key={id}>{id}</span>)}</span>
                </span>
                <span className="monev-drawer-trip-arrow"><MonevIcon name="arrow" size={13} /></span>
            </button>
        ))}
    </div>;
}

function MemoList({ trips, indexes, open, person }) {
    const byReport = new Map();
    for (const trip of trips) {
        if (trip.reportId && !byReport.has(trip.reportId)) byReport.set(trip.reportId, trip);
    }
    return <>
        <GoldStat label="Memo laporan" detail={person ? person.name : 'Perjalanan Dinas Monev'} value={byReport.size} />
        {byReport.size ? [...byReport].map(([id, trip]) => {
            const report = indexes.reports.get(id);
            return <section className="monev-drawer-section monev-memo-item" key={id}>
                <p>{trip.dateLabel}</p>
                <h3>{report.agenda || report.memo || 'Memo laporan Monev'}</h3>
                <div className="monev-timeline-actions">
                    {report.memoUrl && <a className="monev-text-action" href={report.memoUrl} target="_blank" rel="noopener noreferrer">Buka memo laporan <MonevIcon name="arrow" size={14} /></a>}
                    <button className="monev-text-action" type="button" onClick={() => open({ type: 'trip', trip })}>Lihat hasil <MonevIcon name="arrow" size={14} /></button>
                </div>
            </section>;
        }) : <p className="monev-empty-line">Belum ada memo laporan untuk hasil pencarian ini.</p>}
    </>;
}

function TripDetails({ trip, report, indexes }) {
    return <>
        <section className="monev-drawer-section">
            <h3>Anggota Dewan Pengawas</h3>
            <div className="monev-named-people">
                {trip.memberIds.map(id => {
                    const person = indexes.members.get(id);
                    return <span key={id}><MonevPortrait person={person} />{person.name}</span>;
                })}
            </div>
        </section>
        <section className="monev-drawer-section">
            <h3>Kantor yang dikunjungi</h3>
            <div className="monev-office-chips">{trip.officeIds.map(id => <span key={id}>{indexes.offices.get(id)?.name || id}</span>)}</div>
        </section>
        <section className="monev-drawer-section">
            <h3>Hasil Monev</h3>
            <div className="monev-trip-report"><MonevReportContent report={report} /></div>
            <div className="monev-timeline-actions">
                <MonevReportBadge complete={trip.reportComplete} />
                {trip.url && <a className="monev-text-action" href={trip.url}>Lihat Detail Kunjungan <MonevIcon name="arrow" size={14} /></a>}
            </div>
        </section>
    </>;
}

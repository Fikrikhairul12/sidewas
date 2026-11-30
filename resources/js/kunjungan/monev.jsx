import React, { useId, useLayoutEffect, useRef, useState } from 'react';
import { Badge, Empty, Icon, SectionHeading } from './ui.jsx';
import { summarizeMonev, summarizeMonevMember } from './monev-summary.js';

const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const monthTitle = new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric', timeZone: 'UTC' });

export function MonevOverview({ archive }) {
    const [semester, setSemester] = useState(0);
    const [selection, setSelection] = useState(null);
    const [memberSemester, setMemberSemester] = useState(0);
    const dialog = useRef(null);
    const trigger = useRef(null);
    const dialogTitle = useId();
    const { year, members } = archive;
    const summary = summarizeMonev(archive, semester);
    const member = selection?.member;
    const memberHistory = member ? summarizeMonevMember(archive, member.id, memberSemester) : null;
    const offices = new Map(archive.offices.map(office => [office.id, office]));
    const names = new Map(members.map(person => [person.id, person.name]));
    const reports = new Map(archive.reports.map(report => [report.id, report]));

    useLayoutEffect(() => {
        if (selection && !dialog.current.open) dialog.current.showModal();
    }, [selection]);

    function open(event, next) {
        trigger.current = event.currentTarget;
        setMemberSemester(semester);
        setSelection(next);
    }

    function restoreFocus() {
        setSelection(null);
        trigger.current?.focus({ preventScroll: true });
    }

    return (
        <>
            <MonevPeriod year={year} semester={semester} onChange={setSemester} />

            <section className="overview-grid" aria-label={'Ringkasan Monev ' + year}>
                <article className="card overview-card overview-trend">
                    <div className="overview-heading">
                        <h2>Total Perjalanan Dinas Monev</h2>
                        <span className="period-label">{semester ? 'Semester ' + semester : 'Tahun ' + year}</span>
                    </div>
                    <p className="overview-number">{summary.trips.length}</p>
                    <MonevMonthlyChart year={year} tripsByMonth={summary.months} semester={semester} open={open} />
                </article>
                <article className="card overview-card">
                    <div className="overview-heading"><h2>Kantor Daerah Dikunjungi</h2></div>
                    <p className="overview-number">{summary.offices.regional + summary.offices.branch}</p>
                    <dl className="monev-stats">
                        <div><dt>Kantor Wilayah</dt><dd>{summary.offices.regional}</dd></div>
                        <div><dt>Kantor Cabang</dt><dd>{summary.offices.branch}</dd></div>
                    </dl>
                </article>
                <article className="card overview-card overview-reports">
                    <div className="overview-heading"><h2>Laporan Monev Lengkap</h2></div>
                    <p className="overview-number">{summary.percentage}<small>%</small></p>
                    <div className="report-progress" role="progressbar" aria-label="Persentase laporan Monev lengkap"
                        aria-valuenow={summary.percentage} aria-valuemin={0} aria-valuemax={100}>
                        <span style={{ width: summary.percentage + '%' }} />
                    </div>
                    <dl className="monev-stats">
                        <div><dt>Laporan lengkap</dt><dd>{summary.complete}</dd></div>
                        <div><dt>Laporan dalam proses</dt><dd>{summary.inProgress}</dd></div>
                    </dl>
                </article>
            </section>

            <section className="card section-card monev-section">
                <SectionHeading title="Kunjungan per Dewan Pengawas" />
                <div className="monev-members">
                    {members.map(person => {
                        const history = summarizeMonevMember(archive, person.id, semester);
                        return (
                            <button key={person.id} type="button" className="monev-member" aria-haspopup="dialog"
                                onClick={event => open(event, { member: person })}>
                                <strong>{person.name}</strong>
                                <span className="cell-sub">{person.role}{person.committee && ' · ' + person.committee}</span>
                                <span><b>{history.trips.length}</b> perjalanan · <b>{history.regional + history.branch}</b> kantor</span>
                            </button>
                        );
                    })}
                </div>
            </section>

            <section className="card section-card monev-section">
                <SectionHeading title="Perjalanan Monev terbaru">
                    {summary.trips.length > 8 && <button type="button" className="text-link"
                        onClick={event => open(event, { title: 'Perjalanan Monev ' + year, trips: summary.trips })}>
                        Lihat semua <Icon name="arrow" size={16} />
                    </button>}
                </SectionHeading>
                <MonevTrips trips={summary.trips.slice(0, 8)} offices={offices} names={names} reports={reports} />
            </section>

            <dialog ref={dialog} className="workflow-drawer month-drawer" aria-labelledby={dialogTitle}
                onClose={restoreFocus} onClick={event => { if (event.target === dialog.current) dialog.current.close(); }}>
                {selection && <div className="workflow-drawer-inner">
                    <header className="workflow-drawer-heading month-drawer-heading">
                        <div>
                            <h2 id={dialogTitle}>{member?.name || selection.title}</h2>
                            {member && <p>{member.role}{member.committee && ' · ' + member.committee}</p>}
                        </div>
                        <button type="button" className="btn btn-light btn-sm" onClick={() => dialog.current.close()}>
                            <Icon name="close" size={16} /> Tutup
                        </button>
                    </header>
                    <div className="workflow-drawer-body month-drawer-body">
                        {memberHistory && <>
                            <MonevPeriod year={year} semester={memberSemester} onChange={setMemberSemester}
                                counts={memberHistory.periodCounts} />
                            <dl className="monev-stats monev-profile-stats">
                                <div><dt>Total Perjalanan Dinas Monev</dt><dd>{memberHistory.trips.length}</dd></div>
                                <div><dt>Perjalanan bersama anggota Dewan Pengawas lain</dt><dd>{memberHistory.together}</dd></div>
                                <div><dt>Kantor Wilayah dikunjungi</dt><dd>{memberHistory.regional}</dd></div>
                                <div><dt>Kantor Cabang dikunjungi</dt><dd>{memberHistory.branch}</dd></div>
                            </dl>
                            <OfficeHistory offices={memberHistory.offices} />
                            <h3 className="monev-drawer-subheading">Riwayat perjalanan</h3>
                        </>}
                        {!memberHistory && <p>{selection.trips.length} perjalanan dinas</p>}
                        <MonevTrips trips={memberHistory ? memberHistory.trips : selection.trips}
                            offices={offices} names={names} reports={reports} />
                    </div>
                </div>}
            </dialog>
        </>
    );
}

function MonevPeriod({ year, semester, onChange, counts }) {
    return (
        <div className="segmented monev-period" role="group" aria-label="Periode Monev">
            {['Semua ' + year, 'Semester 1', 'Semester 2'].map((label, index) => (
                <button key={label} type="button" aria-pressed={semester === index} onClick={() => onChange(index)}>
                    {label}{counts && <span className="monev-period-count">{counts[index]}</span>}
                </button>
            ))}
        </div>
    );
}

function MonevMonthlyChart({ year, tripsByMonth, semester, open }) {
    const max = Math.max(1, ...tripsByMonth.map(trips => trips.length));
    return (
        <div className="monthly-chart" role="group" aria-label={'Perjalanan dinas Monev per bulan ' + year}>
            {tripsByMonth.map((trips, index) => {
                const label = months[index] + ': ' + trips.length + ' perjalanan dinas';
                const className = 'month-column' + (semester && (index < 6 ? 1 : 2) !== semester ? ' monev-month-muted' : '');
                const bar = (
                    <>
                        <span className="month-track" aria-hidden="true">
                            <span className={'month-bar' + (trips.length ? '' : ' empty')}
                                style={{ '--bar-height': (trips.length ? Math.max(8, trips.length / max * 100) : 0) + '%', '--bar-delay': (index * 26) + 'ms' }} />
                        </span>
                        <span aria-hidden="true">{months[index]}</span>
                    </>
                );
                return trips.length ? (
                    <button className={className} key={months[index]} type="button" aria-haspopup="dialog" aria-label={label}
                        onClick={event => open(event, { title: monthTitle.format(new Date(Date.UTC(year, index, 1))), trips })}>
                        {bar}<span className="month-tip" aria-hidden="true">{label}</span>
                    </button>
                ) : (
                    <div className={className} key={months[index]} title={label}>
                        {bar}<span className="workspace-visually-hidden">{label}</span>
                    </div>
                );
            })}
        </div>
    );
}

function OfficeHistory({ offices }) {
    return [['kw', 'Kantor Wilayah'], ['kc', 'Kantor Cabang']].map(([type, label]) => {
        const rows = offices.filter(office => office.type === type);
        return (
            <section key={type}>
                <h3 className="monev-drawer-subheading">{label} yang telah dikunjungi · {rows.length}</h3>
                {rows.length ? <ul className="monev-office-list">
                    {rows.map(office => <li key={office.id}>
                        <div><strong>{office.name}</strong>
                            {type === 'kc' && office.region && <p className="cell-sub">Wilayah {office.region}</p>}
                            <p>{office.dates.map(([, dateLabel]) => dateLabel).join(' · ')}</p>
                        </div>
                        <span>{office.dates.length} kali</span>
                    </li>)}
                </ul> : <Empty title={'Belum ada ' + label.toLowerCase() + ' yang dikunjungi.'} />}
            </section>
        );
    });
}

function MonevTrips({ trips, offices, names, reports }) {
    if (!trips.length) return <Empty title="Belum ada perjalanan Monev pada periode ini." />;

    return <div className="monev-trips">
        {trips.map(trip => {
            const report = reports.get(trip.reportId);
            const destinations = trip.officeIds.map(id => offices.get(id).name).join(', ');
            return (
                <details className="monev-trip" key={trip.id}>
                    <summary>
                        <span className="cell-sub">{trip.dateLabel}</span>
                        <strong>{destinations}</strong>
                        <span>{trip.memberIds.map(id => names.get(id)).join(', ')}</span>
                        <span className="cell-sub">{trip.reportComplete ? 'Laporan lengkap' : 'Laporan dalam proses'}</span>
                    </summary>
                    <div className="monev-trip-report">
                        <MonevReportContent report={report} />
                        <a className="text-link" href={trip.url}>Lihat Detail Kunjungan <Icon name="arrow" size={16} /></a>
                    </div>
                </details>
            );
        })}
    </div>;
}

export function MonevReportBadge({ complete }) {
    return <Badge status={{ tone: complete ? 'success' : 'orange' }}>
        {complete ? 'Laporan lengkap' : 'Laporan dalam proses'}
    </Badge>;
}

export function MonevReportContent({ report }) {
    if (!report) return <p className="cell-sub">Detail laporan belum tersedia.</p>;

    return (
        <>
            {report.agenda && <><h4>Agenda Monev</h4><p>{report.agenda}</p></>}
            {report.findings.length > 0 && <><h4>Temuan utama</h4><ul>{report.findings.map((point, index) => <li key={index}>{point}</li>)}</ul></>}
            {report.recommendations.length > 0 && <><h4>Rekomendasi</h4><ul>{report.recommendations.map((point, index) => <li key={index}>{point}</li>)}</ul></>}
            {report.memoUrl?.startsWith('https://') && <p><a className="text-link" href={report.memoUrl} target="_blank" rel="noopener noreferrer">Buka memo laporan <Icon name="arrow" size={16} /></a></p>}
        </>
    );
}

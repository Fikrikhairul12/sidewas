import React, { useId, useLayoutEffect, useRef, useState } from 'react';
import { Empty, Icon, PageHeader, SectionHeading, VisitItem } from './ui.jsx';
import { VisitMap } from './map.jsx';
import { MonevDashboard } from './monev.jsx';

const formatNumber = new Intl.NumberFormat('id-ID').format;

export function Dashboard({ data, workspace }) {
    if (data.monev) return <MonevDashboard archive={data.monev} operationalUrl={data.operationalUrl} />;

    const { stats, reportHealth, statusUrls } = data;
    return (
        <>
            <PageHeader title="Monitoring Kunjungan Kerja"
                description={data.canViewAll ? 'Jadwal, sebaran unit tujuan, dan laporan kunjungan kerja.' : 'Jadwal, lokasi, dan laporan kunjungan yang Anda ikuti.'}>
                {data.monevAvailable && <a className="btn btn-light" href={workspace.dashboardUrl}>Rekap Monev 2026</a>}
                {workspace.createUrl && <a className="btn btn-primary" href={workspace.createUrl}><Icon name="plus" />Ajukan Kunjungan</a>}
            </PageHeader>

            <section className="overview-grid" aria-label="Ringkasan kunjungan">
                <article className="card overview-card overview-trend">
                    <div className="overview-heading">
                        <h2>{data.canViewAll ? 'Total Kunjungan' : 'Total Kunjungan Saya'}</h2>
                        <span className="period-label">Tren {data.chartYear}</span>
                    </div>
                    <div className="overview-headline">
                        <p className="overview-number">{formatNumber(stats.total)}</p>
                        <a className="text-link" href={workspace.listUrl}>Lihat semua <Icon name="arrow" size={14} /></a>
                    </div>
                    <MonthlyChart months={data.months} year={data.chartYear} />
                </article>

                <article className="card overview-card">
                    <div className="overview-heading">
                        <h2>Kunjungan Bulan Ini</h2>
                        <span className="period-label">{data.monthLabel}</span>
                    </div>
                    <p className="overview-number">{formatNumber(stats.month)}</p>
                    <div className="overview-links">
                        <MetricLink url={data.monthUrl} label="Daftar bulan ini" />
                        {data.canViewAll
                            ? <MetricLink url={statusUrls.ONGOING} label="Sedang berlangsung" value={stats.ongoing} />
                            : <MetricLink url={workspace.calendarUrl} label="Kunjungan mendatang" value={stats.upcoming} />}
                        {data.canModerate && <MetricLink url={statusUrls.PENDING} label="Rencana menunggu persetujuan" value={stats.pending} />}
                    </div>
                </article>

                <article className="card overview-card overview-reports">
                    <div className="overview-heading"><h2>Kelengkapan Laporan</h2></div>
                    {reportHealth.required > 0 ? (
                        <>
                            <p className="overview-number">{reportHealth.percentage}<small>%</small></p>
                            <div className="report-progress" role="progressbar" aria-label="Persentase laporan disetujui"
                                aria-valuenow={reportHealth.percentage} aria-valuemin="0" aria-valuemax="100">
                                <span style={{ width: reportHealth.percentage + '%' }} />
                            </div>
                            <p className="overview-caption">{reportHealth.approved} dari {reportHealth.required} laporan disetujui</p>
                        </>
                    ) : (
                        <><p className="overview-number">0</p><p className="overview-caption">Belum ada laporan yang wajib dilengkapi.</p></>
                    )}
                    <div className="overview-links">
                        <MetricLink url={statusUrls.WAITING_REPORT} label="Dalam proses pelaporan" value={stats.waiting_report} />
                        <MetricLink url={statusUrls.COMPLETED} label="Kunjungan selesai" value={stats.completed} />
                    </div>
                </article>
            </section>

            <VisitMap markers={data.markers} previewUrl={workspace.mapUrl} />

            {reportHealth.actionable > 0 && (
                <section className="card section-card report-tasks">
                    <SectionHeading title="Laporan perlu ditindaklanjuti"
                        description={reportHealth.missing + ' perlu diunggah · ' + reportHealth.rejected + ' perlu diperbaiki'}>
                        <a className="text-link" href={statusUrls.WAITING_REPORT}>Lihat semua</a>
                    </SectionHeading>
                    <div className="report-task-list">
                        {data.reportTasks.map((task) => (
                            <a href={task.url} key={task.id}><strong>{task.title}</strong><span>{task.action} →</span></a>
                        ))}
                    </div>
                </section>
            )}

            <div className="dashboard-grid">
                <section className="card section-card">
                    <SectionHeading title="Kunjungan Terdekat" description="Agenda berikutnya yang sudah disetujui.">
                        <a className="text-link" href={workspace.calendarUrl}>Buka Kalender</a>
                    </SectionHeading>
                    {data.upcoming ? (
                        <div className="upcoming-highlight">
                            <div className="visit-number">{data.upcoming.number}</div>
                            <h3>{data.upcoming.title}</h3>
                            <p>{data.upcoming.start}{data.upcoming.end && ' s.d. ' + data.upcoming.end}</p>
                            <p>{data.upcoming.destination || 'Lokasi belum tersedia'}</p>
                            <p>{data.upcoming.pic} · {data.upcoming.participants} peserta</p>
                            <div className="upcoming-actions">
                                <a className="btn btn-light btn-sm" href={data.upcoming.url}>Lihat Detail <Icon name="arrow" size={14} /></a>
                            </div>
                        </div>
                    ) : <Empty title="Belum ada kunjungan mendatang." />}
                </section>

                <section className="card section-card">
                    <SectionHeading title={data.canViewAll ? 'Kunjungan Terbaru' : 'Riwayat Terbaru'}>
                        <a className="text-link" href={workspace.listUrl}>Lihat Semua</a>
                    </SectionHeading>
                    {data.recent.length > 0
                        ? <div className="visit-mini-list">{data.recent.map((visit) => <VisitItem key={visit.id} visit={visit} />)}</div>
                        : <Empty title="Belum ada kunjungan." />}
                </section>
            </div>
        </>
    );
}

function MetricLink({ url, label, value }) {
    return (
        <a href={url}>
            {label}
            <span>{value !== undefined && <strong>{formatNumber(value)}</strong>}<Icon name="chevron" size={15} /></span>
        </a>
    );
}

function MonthlyChart({ months, year }) {
    const [selection, setSelection] = useState(null);
    const dialog = useRef(null);
    const dialogId = useId();
    const titleId = useId();
    const maxCount = Math.max(0, ...months.map((month) => month.count));
    const selectedMonth = selection?.month;
    const close = () => dialog.current.close();

    useLayoutEffect(() => {
        if (selection && !dialog.current.open) dialog.current.showModal();
    }, [selection]);

    return (
        <>
            <div className="monthly-chart" role="group" aria-label={'Jumlah kunjungan per bulan pada ' + year}>
                {months.map((month, index) => {
                    const hasDetails = month.visits.length > 0;
                    const description = month.longLabel + ' · ' + formatNumber(month.count) + ' kunjungan';
                    const bar = (
                        <>
                            <span className="month-track" aria-hidden="true">
                                <span className={'month-bar' + (month.count === 0 ? ' empty' : '')}
                                    style={{ '--bar-height': (month.count / (maxCount || 1) * 100) + '%', '--bar-delay': (index * 26) + 'ms' }} />
                            </span>
                            <span aria-hidden="true">{month.label}</span>
                        </>
                    );

                    return hasDetails ? (
                        <button type="button" className="month-column" key={month.longLabel}
                            aria-label={description + '. Buka rincian.'} aria-haspopup="dialog" aria-controls={dialogId}
                            onClick={(event) => setSelection({ month, trigger: event.currentTarget })}>
                            {bar}
                            <span className="month-tip" aria-hidden="true">{description}</span>
                        </button>
                    ) : (
                        <div className="month-column" key={month.longLabel} title={description}>
                            {bar}
                            <span className="workspace-visually-hidden">{description}</span>
                        </div>
                    );
                })}
            </div>
            {maxCount === 0 &&
                <p className="month-empty">Belum ada kunjungan dalam ringkasan {year}.</p>}
            <dialog ref={dialog} id={dialogId} className="workflow-drawer month-drawer" aria-labelledby={titleId}
                onClose={() => selection?.trigger.focus({ preventScroll: true })}
                onClick={(event) => { if (event.target === dialog.current) close(); }}>
                {selectedMonth && (
                    <div className="workflow-drawer-inner">
                        <header className="workflow-drawer-heading month-drawer-heading">
                            <div>
                                <h2 id={titleId}>{selectedMonth.longLabel}</h2>
                                <p>{formatNumber(selectedMonth.count)} kunjungan</p>
                            </div>
                            <button type="button" className="btn btn-light btn-sm" onClick={close}>
                                <Icon name="close" size={16} /> Tutup
                            </button>
                        </header>
                        <div className="workflow-drawer-body month-drawer-body">
                            {selectedMonth.count > selectedMonth.visits.length &&
                                <p>Menampilkan {selectedMonth.visits.length} kunjungan dengan tanggal mulai terbaru.</p>}
                            <div className="visit-mini-list">
                                {selectedMonth.visits.map((visit) => <VisitItem key={visit.id} visit={visit} />)}
                            </div>
                            <a className="btn btn-light month-list-link" href={selectedMonth.url}>
                                Buka Daftar Bulan Ini <Icon name="arrow" size={16} />
                            </a>
                        </div>
                    </div>
                )}
            </dialog>
        </>
    );
}

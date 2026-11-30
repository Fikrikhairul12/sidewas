import React from 'react';
import { Empty, Icon, PageHeader, SectionHeading, VisitItem } from './ui.jsx';
import { VisitMap } from './map.jsx';

const formatNumber = new Intl.NumberFormat('id-ID').format;

export function Dashboard({ data, workspace }) {
    const { stats, reportHealth, statusUrls } = data;
    return (
        <>
            <PageHeader title="Monitoring Kunjungan Kerja"
                description={data.canViewAll ? 'Jadwal, sebaran unit tujuan, dan laporan kunjungan kerja.' : 'Jadwal, lokasi, dan laporan kunjungan yang Anda ikuti.'}>
                {workspace.createUrl && <a className="btn btn-primary" href={workspace.createUrl}><Icon name="plus" />Ajukan Kunjungan</a>}
            </PageHeader>

            <section className="overview-grid" aria-label="Ringkasan kunjungan">
                <article className="card overview-card overview-trend">
                    <div className="overview-heading">
                        <h2>{data.canViewAll ? 'Total Kunjungan' : 'Total Kunjungan Saya'}</h2>
                        <span className="period-label">Tren {workspace.year}</span>
                    </div>
                    <div className="overview-headline">
                        <p className="overview-number">{formatNumber(stats.total)}</p>
                        <a className="text-link" href={workspace.listUrl}>Lihat semua <Icon name="arrow" size={14} /></a>
                    </div>
                    <MonthlyChart months={data.months} />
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

function MonthlyChart({ months }) {
    const max = Math.max(1, ...months.map((month) => month.count));
    return (
        <div className="monthly-chart" aria-label="Tren jumlah kunjungan per bulan">
            {months.map((month, index) => (
                <a href={month.url} className="month-column" key={month.longLabel}
                    aria-label={month.longLabel + ', ' + month.count + ' kunjungan pada grafik. Buka daftar.'}
                    title={month.longLabel + ' · ' + month.count + ' kunjungan'}>
                    <span className="month-track" aria-hidden="true">
                        <span className={'month-bar' + (month.count === 0 ? ' empty' : '')}
                            style={{ '--bar-height': (month.count / max * 100) + '%', '--bar-delay': (index * 26) + 'ms' }} />
                    </span>
                    <span aria-hidden="true">{month.label}</span>
                </a>
            ))}
        </div>
    );
}

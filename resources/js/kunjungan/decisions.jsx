import React from 'react';
import { Badge, DateRange, DecisionButton, Destination, Empty, PageHeader, Pagination, PostForm, ReportActions, SectionHeading, StatCard, Table } from './ui.jsx';
import { MonevReportBadge, MonevReportContent } from './monev-ui.jsx';

export function Approvals({ data }) {
    const { stats, plans, reports, planPagination, reportPagination } = data;
    return (
        <>
            <PageHeader title="Persetujuan Kunjungan" description="Periksa rencana sebelum kunjungan dan laporan setelah pelaksanaan." />
            <div className="stats-grid">
                <StatCard label="Rencana menunggu persetujuan" value={stats.pending} tone="warning" icon="calendar" href="#antrean-rencana" />
                <StatCard label="Laporan menunggu persetujuan" value={stats.reports_pending} tone="info" href="#antrean-laporan" />
                <StatCard label="Rencana disetujui bulan ini" value={stats.approved} tone="success" icon="check" />
                <StatCard label="Rencana ditolak bulan ini" value={stats.rejected} tone="danger" icon="close" />
            </div>

            <section id="antrean-rencana" className="card table-card approval-queue" aria-labelledby="visit-queue-title">
                <div className="table-header">
                    <h2 id="visit-queue-title">Antrean Rencana Kunjungan</h2>
                    <p>{planPagination.total} pengajuan menunggu pemeriksaan, diurutkan dari yang paling awal dikirim.</p>
                </div>
                {plans.length > 0 ? (
                    <Table label="Rencana kunjungan menunggu persetujuan" columns={['Pengajuan', 'Unit Tujuan', 'Jadwal', 'PIC Unit & Peserta', 'Putaran', 'Aksi']}>
                        {plans.map((visit) => (
                            <tr key={visit.id}>
                                <td>
                                    <span className="visit-number">{visit.number}</span>
                                    <a className="cell-title" href={visit.url}>{visit.title}</a>
                                    <div className="cell-sub">Dikirim {visit.submitted}</div>
                                </td>
                                <td><Destination visit={visit} /></td>
                                <td><DateRange visit={visit} /></td>
                                <td><div className="cell-title">{visit.pic}</div><div className="cell-sub">{visit.participants} peserta</div></td>
                                <td><Badge status={{ tone: 'warning', label: 'Putaran ' + visit.round }} /></td>
                                <td><div className="actions">
                                    <a className="btn btn-light btn-sm" href={visit.url}>Detail</a>
                                    <PlanActions visit={visit} actions={visit} quick />
                                </div></td>
                            </tr>
                        ))}
                    </Table>
                ) : <Empty title="Tidak ada rencana yang menunggu pemeriksaan." />}
                <Pagination page={planPagination} />
            </section>

            <section id="antrean-laporan" className="card table-card approval-queue" aria-labelledby="report-queue-title">
                <div className="table-header">
                    <h2 id="report-queue-title">Antrean Laporan Kunjungan</h2>
                    <p>{reportPagination.total} laporan PDF menunggu keputusan moderator.</p>
                </div>
                {reports.length > 0 ? (
                    <Table label="Laporan kunjungan menunggu persetujuan" columns={['Laporan', 'Kunjungan', 'Unit Tujuan', 'Waktu Unggah', 'Status', 'Aksi']}>
                        {reports.map((report) => (
                            <tr key={report.id}>
                                <td><span className="visit-number">Versi {report.version}</span><div className="cell-title">{report.name}</div><div className="cell-sub">{report.size}</div></td>
                                <td><a className="cell-title" href={report.visitUrl}>{report.number}</a><div className="cell-sub">{report.title}</div></td>
                                <td><Destination visit={report} /></td>
                                <td><div className="cell-title">{report.date}</div><div className="cell-sub">{report.time}</div></td>
                                <td><Badge status={report.status} /></td>
                                <td><div className="actions">
                                    <a className="btn btn-light btn-sm" href={report.view} target="_blank" rel="noopener">Lihat PDF</a>
                                    <a className="btn btn-light btn-sm" href={report.visitUrl}>Detail</a>
                                    <ReportActions report={report} />
                                </div></td>
                            </tr>
                        ))}
                    </Table>
                ) : <Empty title="Tidak ada laporan yang menunggu pemeriksaan." />}
                <Pagination page={reportPagination} />
            </section>
        </>
    );
}

function PlanActions({ visit, actions, quick = false }) {
    return (
        <>
            <DecisionButton small={quick} action={{
                url: actions.approve, button: 'Setujui', tone: 'success',
                title: 'Setujui Kunjungan', description: 'Rencana ' + visit.number + ' akan masuk ke jadwal pelaksanaan.',
                submitLabel: 'Ya, Setujui',
                field: quick ? undefined : { name: 'notes', label: 'Catatan untuk pegawai (opsional)' },
            }} />
            <DecisionButton small={quick} action={{
                url: actions.reject, button: 'Tolak', tone: 'danger',
                title: 'Tolak Kunjungan ' + visit.number, description: 'Pegawai akan melihat alasan penolakan saat memperbaiki pengajuan.',
                submitLabel: 'Tolak Pengajuan', field: { name: 'notes', label: 'Alasan penolakan *', required: true },
            }} />
        </>
    );
}

export function VisitDetail({ data, errors }) {
    const { visit, actions, facts, destinations, participants, approvals, logs, reports, monev } = data;
    return (
        <>
            <PageHeader title={visit.title} eyebrow={visit.number}>
                {actions.edit && <a className="btn btn-light" href={actions.edit}>Edit Rencana</a>}
                <DecisionButton action={{
                    url: actions.resubmit, button: 'Ajukan Kembali', title: 'Ajukan Kembali Kunjungan',
                    description: 'Kirim rencana yang telah diperbaiki untuk diperiksa kembali oleh moderator.',
                }} />
                <PlanActions visit={visit} actions={actions} />
                <DecisionButton action={{
                    url: actions.finish, button: 'Tandai Kunjungan Selesai', tone: 'success',
                    title: 'Tandai Kunjungan Selesai', description: 'Pastikan kunjungan sudah dilaksanakan. Setelah ini peserta dapat mengunggah laporan.',
                }} />
                <DecisionButton action={{
                    url: actions.cancel, button: 'Batalkan', tone: 'danger', title: 'Batalkan Kunjungan',
                    description: 'Alasan pembatalan akan disimpan dalam riwayat status.', submitLabel: 'Batalkan Kunjungan', dismissLabel: 'Kembali',
                    field: { name: 'reason', label: 'Alasan pembatalan *', required: true },
                }} />
            </PageHeader>

            <div className="detail-grid">
                <div className="stack">
                    <section className="card section-card">
                        <SectionHeading title="Informasi Kunjungan">
                            <div className="status-group"><Badge status={visit.status} overdue={visit.overdue} /></div>
                        </SectionHeading>
                        <dl className="info-grid">
                            {facts.map((fact) => (
                                <div className={'info-row' + (fact.full ? ' field-full' : '')} key={fact.label}>
                                    <dt>{fact.label}</dt><dd className={fact.full ? 'preserve-lines' : undefined}>{fact.value}</dd>
                                </div>
                            ))}
                        </dl>
                        <div className="detail-group">
                            <h3>Lokasi tujuan <span>{destinations.length} unit</span></h3>
                            <div className="destination-detail-list">
                                {destinations.map((unit) => (
                                    <div className="destination-detail-item" key={unit.id}>
                                        {unit.code && <span>{unit.code}</span>}<div><strong>{unit.name}</strong><small>{unit.location}</small></div>
                                    </div>
                                ))}
                            </div>
                        </div>
                        <div className="detail-group">
                            <h3>Peserta <span>{participants.length} orang</span></h3>
                            <div className="participants">
                                {participants.map((employee) => (
                                    <span className="person-chip" key={employee.id}><strong>{employee.name}</strong> · {employee.unit}</span>
                                ))}
                            </div>
                        </div>
                    </section>
                    {!monev && <section className="card section-card">
                        <SectionHeading title="Riwayat Persetujuan Rencana" />
                        <Timeline entries={approvals} empty="Belum ada keputusan moderator." />
                    </section>}
                </div>

                <aside className="stack" aria-label="Laporan dan riwayat status">
                    {monev ? <section className="card section-card">
                        <SectionHeading title="Laporan Monev">
                            <MonevReportBadge complete={monev.reportComplete} />
                        </SectionHeading>
                        <div className="monev-trip-report"><MonevReportContent report={monev.report} /></div>
                    </section> : <>
                        <section className="card section-card">
                            <SectionHeading title="Laporan Kunjungan" />
                            {actions.upload && <Upload action={actions.upload} label={data.uploadLabel} error={errors.report?.[0]} />}
                            {reports.map((report) => <Report key={report.id} report={report} />)}
                            {reports.length === 0 && !actions.upload && <p className="quiet-empty">Belum ada laporan PDF. Peserta dapat mengunggah setelah kunjungan ditandai selesai.</p>}
                        </section>

                        <section className="card section-card">
                            <SectionHeading title="Riwayat Status" />
                            <Timeline entries={logs} empty="Belum ada perubahan status yang tercatat." />
                        </section>
                    </>}
                </aside>
            </div>
        </>
    );
}

function Timeline({ entries, empty }) {
    if (entries.length === 0) return <p className="quiet-empty">{empty}</p>;
    return (
        <ol className="timeline">
            {entries.map((entry) => (
                <li className="timeline-item" key={entry.id}>
                    <h3>{entry.title}</h3>
                    {entry.notes && <p className="preserve-lines">{entry.notes}</p>}
                    {entry.actor && <p>Oleh {entry.actor}</p>}
                    {entry.changes?.length > 0 && (
                        <dl className="change-list">
                            {entry.changes.map((change) => (
                                <div key={change.label}><dt>{change.label}</dt><dd>{change.from} → {change.to}</dd></div>
                            ))}
                        </dl>
                    )}
                    <p>{entry.time}</p>
                </li>
            ))}
        </ol>
    );
}

function Upload({ action, label, error }) {
    return (
        <PostForm action={action} encType="multipart/form-data" className="report-upload">
            <div className="field">
                <label htmlFor="report">{label}</label>
                <input id="report" type="file" name="report" accept="application/pdf,.pdf"
                    className={'input' + (error ? ' invalid' : '')} required
                    aria-invalid={Boolean(error) || undefined} aria-describedby={error ? 'report-help report-error' : 'report-help'} />
                <span id="report-help" className="help">PDF, maksimal 10 MB.</span>
                {error && <span className="field-error" id="report-error">{error}</span>}
            </div>
            <button className="btn btn-primary btn-sm" type="submit">Kirim Laporan</button>
        </PostForm>
    );
}

function Report({ report }) {
    return (
        <div className="report-item">
            <div className="report-meta">
                <span className="visit-number">Versi {report.version}</span>{' '}
                <Badge status={report.status} />
                <h3>{report.name}</h3>
                <p>{report.size} · {report.date}, {report.time}</p>
                <p>Oleh {report.uploader}</p>
            </div>
            {report.notes && <div className="report-review-note"><strong>Catatan moderator</strong><p className="preserve-lines">{report.notes}</p></div>}
            <div className="actions report-actions">
                <a href={report.view} className="btn btn-light btn-sm" target="_blank" rel="noopener">Lihat PDF</a>
                <a href={report.download} className="btn btn-light btn-sm">Unduh</a>
                <ReportActions report={report} />
            </div>
        </div>
    );
}

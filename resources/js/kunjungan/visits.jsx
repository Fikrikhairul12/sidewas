import React, { useState } from 'react';
import { MonevReportBadge } from './monev-ui.jsx';
import { Badge, DateRange, Destination, Empty, FilterSelect, Icon, PageHeader, Pagination, PostForm, SearchField, Table } from './ui.jsx';

export function Visits({ data, workspace }) {
    const { rows, pagination } = data;
    return (
        <>
            <PageHeader title="Daftar Kunjungan" description="Cari agenda, lihat status pengajuan dan laporan, atau buka riwayat kunjungan.">
                {workspace.createUrl && <a className="btn btn-primary" href={workspace.createUrl}><Icon name="plus" />Ajukan Kunjungan</a>}
            </PageHeader>
            <VisitFilters data={data} action={workspace.listUrl} />
            <section className="card table-card" aria-labelledby="visit-results-title">
                <div className="table-header">
                    <h2 id="visit-results-title">Semua Kunjungan</h2>
                    <p>Menampilkan {pagination.firstItem}–{pagination.lastItem} dari {pagination.total} kunjungan.</p>
                </div>
                {rows.length > 0 ? (
                    <Table label="Semua Kunjungan" columns={['Kunjungan', 'Unit Tujuan', 'Jadwal', 'PIC Unit & Peserta', 'Status', 'Laporan', 'Aksi']}>
                        {rows.map((visit) => (
                            <tr key={visit.id}>
                                <td>
                                    <span className="visit-number">{visit.number}</span>
                                    <a className="cell-title" href={visit.url}>{visit.title}</a>
                                    <div className="cell-sub">{visit.excerpt}</div>
                                </td>
                                <td><Destination visit={visit} /></td>
                                <td><DateRange visit={visit} /></td>
                                <td><div className="cell-title">{visit.pic}</div><div className="cell-sub">{visit.participants} peserta</div></td>
                                <td><Badge status={visit.status} overdue={visit.overdue} /></td>
                                <td>{visit.monevReportComplete != null ? (
                                    <MonevReportBadge complete={visit.monevReportComplete} />
                                ) : visit.report ? (
                                    <Badge status={visit.report.status}>PDF v{visit.report.version} · {visit.report.status.label}</Badge>
                                ) : <span className="cell-sub">Belum tersedia</span>}</td>
                                <td><div className="actions">
                                    <a className="btn btn-light btn-sm" href={visit.url}>Detail</a>
                                    {visit.editUrl && <a className="btn btn-light btn-sm" href={visit.editUrl}>Edit</a>}
                                </div></td>
                            </tr>
                        ))}
                    </Table>
                ) : <Empty title="Kunjungan tidak ditemukan." description="Ubah kata kunci atau filter untuk mencari kembali." />}
                <Pagination page={pagination} />
            </section>
        </>
    );
}

function VisitFilters({ data, action }) {
    const { values } = data;
    const advanced = ['province', 'unit_id', 'pic_unit_kerja_id', 'employee_id', 'date_from', 'date_to'].some((key) => Boolean(values[key]));
    const selects = [
        ['province', 'Provinsi', 'Semua provinsi', data.provinces],
        ['unit_id', 'Unit tujuan', 'Semua unit tujuan', data.units],
        ['pic_unit_kerja_id', 'PIC unit kerja', 'Semua PIC', data.picUnits],
        ['employee_id', 'Peserta', 'Semua peserta', data.employees],
    ];
    return (
        <form className="card filter-card" method="get" action={action} aria-label="Filter daftar kunjungan">
            <div className="filter-primary">
                <SearchField id="search" label="Cari kunjungan" value={values.search} placeholder="Nomor, agenda, keperluan, unit, PIC, atau peserta" />
                <FilterSelect name="status" label="Status" placeholder="Semua status" options={data.statuses} value={values.status} />
                <div className="filter-actions">
                    <button className="btn btn-primary" type="submit">Terapkan</button>
                    <a className="btn btn-light" href={action}>Reset</a>
                </div>
            </div>
            <details className="filter-details" open={advanced}>
                <summary>Filter lanjutan</summary>
                <div className="filter-grid">
                    {selects.map(([name, label, placeholder, options]) => (
                        <FilterSelect key={name} name={name} label={label} placeholder={placeholder} options={options} value={values[name]} />
                    ))}
                    <InputField name="date_from" type="date" label="Tanggal mulai" value={values.date_from} />
                    <InputField name="date_to" type="date" label="Tanggal akhir" value={values.date_to} />
                </div>
            </details>
        </form>
    );
}

function inputError(errors, name) {
    return errors[name]?.[0] ?? Object.entries(errors).find(([field]) => field.startsWith(name + '.'))?.[1][0];
}

function InputField({ name, label, value, error, className = '', ...props }) {
    const errorId = name + '-error';
    return (
        <div className={'field ' + className}>
            <label htmlFor={name}>{label}</label>
            <input className={'input' + (error ? ' invalid' : '')} id={name} name={name} defaultValue={value ?? ''}
                aria-invalid={Boolean(error) || undefined} aria-describedby={error ? errorId : undefined} {...props} />
            {error && <span className="field-error" id={errorId}>{error}</span>}
        </div>
    );
}

export function VisitForm({ data, errors }) {
    const [locations, setLocations] = useState(data.values.destination_unit_ids);
    const [participants, setParticipants] = useState(data.values.participant_ids);
    const [attempted, setAttempted] = useState(false);
    const locationMissing = attempted && locations.length === 0;
    const participantsMissing = attempted && participants.length === 0;

    function validate(event) {
        if (locations.length && participants.length) return;
        event.preventDefault();
        setAttempted(true);
        const field = locations.length === 0 ? 'destination_unit_ids' : 'participant_ids';
        document.getElementById(field + '-search').focus();
    }

    return (
        <>
            <PageHeader title={data.editing ? 'Edit Rencana Kunjungan' : 'Ajukan Rencana Kunjungan'} eyebrow={data.number}
                description={data.editing ? 'Perbarui informasi agenda, jadwal, lokasi, dan peserta.'
                    : 'Lengkapi agenda, jadwal, lokasi tujuan, dan peserta sebelum mengirim rencana kepada moderator.'} />
            {data.rejection && <div className="workspace-notice error"><strong>Alasan penolakan terakhir</strong><p>{data.rejection}</p></div>}
            <PostForm className="visit-form" action={data.action} method={data.editing ? 'PUT' : 'POST'} onSubmit={validate}>
                <section className="card form-card" aria-labelledby="visit-plan-title">
                    <div className="section-heading"><h2 id="visit-plan-title">Rencana dan Jadwal</h2><p>* Wajib diisi</p></div>
                    <div className="form-grid">
                        <InputField name="title" label="Nama agenda *" value={data.values.title} error={inputError(errors, 'title')}
                            maxLength={150} required placeholder="Contoh: Monitoring Implementasi Sistem Informasi" />
                        <InputField name="letter_number" label="Nomor surat" value={data.values.letter_number} error={inputError(errors, 'letter_number')}
                            maxLength={100} placeholder="Contoh: 123/DPW/IX/2026" />
                        <InputField name="start_at" label="Tanggal mulai *" type="date" value={data.values.start_at} error={inputError(errors, 'start_at')} required />
                        <InputField name="end_at" label="Tanggal selesai *" type="date" value={data.values.end_at} error={inputError(errors, 'end_at')} required />
                        <div className="field field-full">
                            <label htmlFor="purpose">Keperluan kunjungan *</label>
                            <textarea id="purpose" name="purpose" className={'textarea' + (errors.purpose ? ' invalid' : '')}
                                defaultValue={data.values.purpose ?? ''} maxLength={5000} required
                                placeholder="Jelaskan tujuan, ruang lingkup, dan hasil yang diharapkan." />
                            {errors.purpose && <span className="field-error">{errors.purpose[0]}</span>}
                        </div>
                    </div>
                </section>
                <section className="card form-card" aria-labelledby="visit-assignment-title">
                    <div className="section-heading"><h2 id="visit-assignment-title">Lokasi dan Peserta</h2></div>
                    <div className="form-grid">
                        <div className="field field-full">
                            <label htmlFor="pic_unit_kerja_id">PIC unit kerja *</label>
                            <select className={'select' + (errors.pic_unit_kerja_id ? ' invalid' : '')} id="pic_unit_kerja_id" name="pic_unit_kerja_id"
                                defaultValue={data.values.pic_unit_kerja_id ?? ''} required>
                                <option value="">Pilih PIC unit kerja</option>
                                {data.picGroups.map((group) => (
                                    <optgroup key={group.name} label={group.name}>
                                        {group.options.map((option) => <option key={option.value} value={option.value}>{option.label}</option>)}
                                    </optgroup>
                                ))}
                            </select>
                            {errors.pic_unit_kerja_id && <span className="field-error">{errors.pic_unit_kerja_id[0]}</span>}
                        </div>
                        <Picker name="destination_unit_ids" label="Unit kerja tujuan *" searchLabel="Cari lokasi tujuan" placeholder="Cari unit, kota, atau provinsi"
                            options={data.units} selected={locations} onChange={setLocations} selectionLabel="Lokasi terpilih"
                            emptyLabel="Belum ada lokasi dipilih" noResults="Lokasi tidak ditemukan."
                            error={locationMissing ? 'Pilih minimal satu lokasi tujuan.' : inputError(errors, 'destination_unit_ids')}
                            help="Anda dapat memilih lebih dari satu lokasi." />
                        <Picker name="participant_ids" label="Peserta *" searchLabel="Cari peserta" placeholder="Cari nama, unit, atau peran"
                            options={data.employees} selected={participants} onChange={setParticipants} selectionLabel="Peserta terpilih"
                            emptyLabel="Belum ada peserta dipilih" noResults="Peserta tidak ditemukan."
                            error={participantsMissing ? 'Pilih minimal satu peserta.' : inputError(errors, 'participant_ids')}
                            help="Sistem menambahkan Anda sebagai peserta secara otomatis." />
                    </div>
                </section>
                <div className="form-actions">
                    <a className="btn btn-light" href={data.backUrl}>Batal</a>
                    <button className="btn btn-primary" type="submit">{data.editing ? 'Simpan Perubahan' : 'Ajukan Kunjungan'} <Icon name="arrow" size={16} /></button>
                </div>
            </PostForm>
        </>
    );
}

function Picker({ name, label, searchLabel, placeholder, options, selected, onChange, selectionLabel, emptyLabel, noResults, error, help }) {
    const [search, setSearch] = useState('');
    const filter = search.trim().toLocaleLowerCase('id-ID');
    const matches = (option) => (option.label + ' ' + option.description).toLocaleLowerCase('id-ID').includes(filter);
    const selectedSet = new Set(selected);
    const searchId = name + '-search';

    function remove(value) {
        onChange(selected.filter((item) => item !== value));
        document.getElementById(searchId).focus({ preventScroll: true });
    }

    return (
        <fieldset className="field picker-fieldset" aria-describedby={error ? name + '-error' : undefined}>
            <legend>{label}</legend>
            <div className={'check-picker' + (error ? ' invalid' : '')}>
                <div className="check-picker-search">
                    <Icon name="search" />
                    <input type="search" id={searchId} value={search} aria-label={searchLabel} placeholder={placeholder}
                        onChange={(event) => setSearch(event.target.value)} />
                </div>
                <div className="check-picker-selected">
                    <div className="check-picker-selected-title" aria-live="polite">{selectionLabel} ({selected.length})</div>
                    <div className="check-picker-chips">
                        {options.filter((option) => selectedSet.has(option.value)).map((option) => (
                            <span className="check-picker-chip" key={option.value}>
                                {option.label}
                                <button type="button" aria-label={'Hapus ' + option.label} onClick={() => remove(option.value)}>×</button>
                            </span>
                        ))}
                    </div>
                    {selected.length === 0 && <span>{emptyLabel}</span>}
                </div>
                <div className="check-picker-list">
                    {options.map((option) => (
                        <label className="check-picker-option" key={option.value} hidden={!matches(option)}>
                            <input type="checkbox" name={name + '[]'} value={option.value} checked={selectedSet.has(option.value)}
                                onChange={(event) => onChange(event.target.checked ? [...selected, option.value] : selected.filter((item) => item !== option.value))} />
                            <span className="check-picker-copy"><strong>{option.label}</strong><small>{option.description}</small></span>
                        </label>
                    ))}
                    {!options.some(matches) && <p className="quiet-empty">{noResults}</p>}
                </div>
            </div>
            {error && <span className="field-error" id={name + '-error'} role={options.length ? undefined : 'alert'}>{error}</span>}
            <p className="help">{help}</p>
        </fieldset>
    );
}

export function Calendar({ data, workspace }) {
    const legends = [['upcoming', 'Mendatang'], ['active', 'Berlangsung'], ['past', 'Sudah berlalu'], ['pending', 'Menunggu persetujuan']];
    return (
        <>
            <PageHeader title="Kalender Kunjungan" description={data.personal ? 'Lihat jadwal kunjungan yang Anda ikuti.' : 'Pantau jadwal kunjungan seluruh pegawai.'}>
                <a className="btn btn-light" href={data.currentUrl}>Bulan Ini</a>
            </PageHeader>
            <section className="card calendar-card" aria-labelledby="calendar-month">
                <div className="calendar-toolbar">
                    <div className="calendar-navigation">
                        <a className="calendar-nav-button" href={data.previousUrl} aria-label="Bulan sebelumnya">←</a>
                        <h2 id="calendar-month">{data.monthLabel}</h2>
                        <a className="calendar-nav-button" href={data.nextUrl} aria-label="Bulan berikutnya">→</a>
                    </div>
                    {data.personal ? (
                        <span className="calendar-scope"><Icon name="check" /><strong>Agenda pribadi</strong></span>
                    ) : (
                        <form className="calendar-filter" method="get" action={workspace.calendarUrl}>
                            <input type="hidden" name="month" value={data.month} />
                            <label htmlFor="employee_id">Tampilkan agenda</label>
                            <select className="select" id="employee_id" name="employee_id" defaultValue={data.selectedEmployee ?? ''}
                                onChange={(event) => event.currentTarget.form.requestSubmit()}>
                                <option value="">Semua pegawai</option>
                                {data.employees.map((employee) => <option key={employee.value} value={employee.value}>{employee.label}</option>)}
                            </select>
                        </form>
                    )}
                </div>

                <div className="calendar-legend" aria-label="Legenda jadwal">
                    {legends.map(([className, label]) => <span key={className}><i className={'legend-status ' + className} aria-hidden="true" />{label}</span>)}
                </div>
                <div className="calendar-scroll" role="region" aria-label="Jadwal per hari" tabIndex={0}>
                    <div className="calendar-grid">
                        {['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'].map((day) => <div className="calendar-weekday" key={day}>{day}</div>)}
                        {data.days.map((day) => (
                            <div key={day.date} className={'calendar-day' + (day.outside ? ' outside' : '') + (day.today ? ' today' : '')}>
                                <div className="calendar-date">
                                    <span><time dateTime={day.date} aria-label={day.label}>{day.day}</time></span>
                                    {day.today && <small>Hari ini</small>}
                                </div>
                                <div className="calendar-events">
                                    {day.events.map((visit) => (
                                        <a key={visit.id} className={'calendar-event ' + visit.timing} href={visit.url} title={visit.title}>
                                            <span className="calendar-event-time">{visit.continues ? 'Lanjut' : 'Agenda'}</span>
                                            <strong>{visit.title}</strong><small>{visit.meta}</small>
                                        </a>
                                    ))}
                                    {day.more > 0 && <a className="calendar-more" href={day.moreUrl}>+{day.more} agenda lainnya</a>}
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            </section>

            <section className="calendar-summary-grid" aria-labelledby="calendar-summary-title">
                <header className="calendar-summary-heading"><h2 id="calendar-summary-title">Ringkasan agenda</h2></header>
                {[
                    ['upcoming', 'Agenda mendatang', 'clock'],
                    ['past', 'Agenda sudah berlalu', 'check'],
                    ['total', 'Total agenda pada tampilan kalender', 'calendar'],
                ].map(([count, label, icon]) => (
                    <div className="card calendar-summary" key={count}>
                        <span className="calendar-summary-icon"><Icon name={icon} size={21} /></span>
                        <div><strong>{data.summary[count]}</strong><span>{label}</span></div>
                    </div>
                ))}
            </section>
        </>
    );
}

export function Directory({ data }) {
    return (
        <>
            <PageHeader title="Direktori Pegawai" description="Data pegawai, unit, peran, dan status dari master user SIDEWAS." />
            <form className="card filter-card" method="get" action={data.url} aria-label="Filter pegawai">
                <div className="filter-primary">
                    <SearchField id="search" label="Cari pegawai" placeholder="ID, nama, email, unit, atau direktorat" value={data.values.search} />
                    <FilterSelect name="status" label="Status" placeholder="Semua status" value={data.values.status}
                        options={[{ value: 'active', label: 'Aktif' }, { value: 'inactive', label: 'Nonaktif' }]} />
                    <div className="filter-actions">
                        <button className="btn btn-primary" type="submit">Terapkan</button>
                        <a className="btn btn-light" href={data.url}>Reset</a>
                    </div>
                </div>
            </form>
            <section className="card table-card">
                <div className="table-header"><h2>Daftar Pegawai SIDEWAS</h2><p>{data.pagination.total} pengguna tersinkron.</p></div>
                {data.rows.length > 0 ? (
                    <Table label="Daftar Pegawai SIDEWAS" columns={['Pegawai', 'Email Login', 'Peran SIDEWAS', 'Unit Organisasi', 'Status']}>
                        {data.rows.map((employee) => (
                            <tr key={employee.id}>
                                <td><span className="visit-number">ID {employee.userId}</span><div className="cell-title">{employee.name}</div></td>
                                <td>{employee.email}</td>
                                <td>{employee.role || '-'}</td>
                                <td>{employee.unit || '-'}<div className="cell-sub">{employee.directorate}</div></td>
                                <td><Badge status={employee.status} /></td>
                            </tr>
                        ))}
                    </Table>
                ) : <Empty title="Pegawai tidak ditemukan." description="Ubah filter untuk mencari kembali." />}
                <Pagination page={data.pagination} />
            </section>
        </>
    );
}

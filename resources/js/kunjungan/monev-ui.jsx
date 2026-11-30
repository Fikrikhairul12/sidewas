import React from 'react';
import { Badge, Icon } from './ui.jsx';

export const monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const shortDay = new Intl.DateTimeFormat('id-ID', { weekday: 'short', timeZone: 'UTC' });
const monthTitle = new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric', timeZone: 'UTC' });
const portraits = new Set(['dedi', 'swartoko', 'sudarso', 'ujang', 'abdur', 'sumarjono', 'alif']);
const iconPaths = {
    regional: 'M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6',
    branch: 'M6 3h12a2 2 0 0 1 2 2v16H4V5a2 2 0 0 1 2-2Zm3 4h1m4 0h1M9 11h1m4 0h1m-6 4h1m4 0h1',
    people: 'M3 20a6 6 0 0 1 12 0m1-5a5 5 0 0 1 5 5M12.2 8.5a3.2 3.2 0 1 1-6.4 0 3.2 3.2 0 0 1 6.4 0ZM19.5 9a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0Z',
    refresh: 'M19.5 10a7.5 7.5 0 0 0-13.4-4L4 8m0 0V4m0 4h4m-3.5 6A7.5 7.5 0 0 0 18 18l2-2m0 0v4m0-4h-4',
};

export function MonevIcon({ name, size = 20 }) {
    return iconPaths[name]
        ? <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8"
            strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={iconPaths[name]} /></svg>
        : <Icon name={name} size={size} />;
}

export function periodLabel(year, semester) {
    return semester ? 'Semester ' + semester + ' ' + year : 'Tahun ' + year;
}

export function datedPeriod(year, month) {
    return monthTitle.format(new Date(Date.UTC(year, month, 1)));
}

export function MonevSegments({ year, semester, onChange, counts }) {
    return (
        <div className={'monev-segments' + (counts ? ' monev-segments-profile' : '')} role="group" aria-label="Periode Monev">
            {[counts ? 'Semua ' + year : 'Semua', 'Semester 1', 'Semester 2'].map((label, index) => (
                <button key={label} type="button" aria-pressed={semester === index} onClick={() => onChange(index)}>
                    {label}{counts && <b>{counts[index]}</b>}
                </button>
            ))}
        </div>
    );
}

export function MonevPortrait({ person, className = '', label = false }) {
    return portraits.has(person.id)
        ? <img className={className} src={'/images/kunjungan/dewas/' + person.id + '.jpg'} width="245" height="245" alt={label ? person.name : ''} />
        : <span className={'monev-initials ' + className} aria-hidden="true">{person.name.split(' ').slice(0, 2).map(word => word[0]).join('')}</span>;
}

export function MonevAvatars({ ids, members }) {
    return <span className="monev-avatars" aria-hidden="true">
        {Array.from(ids, id => members.get(id)).filter(Boolean).map(person => <MonevPortrait key={person.id} person={person} />)}
    </span>;
}

export function MonevCommittee({ committee }) {
    return committee ? <span className={'monev-committee committee-' + committee.toLowerCase()}>{committee}</span> : null;
}

export function MonevDate({ trip, short = false }) {
    const date = new Date(trip.date + 'T00:00:00Z');
    const day = date.getUTCDate();
    const month = monthNames[date.getUTCMonth()];
    if (short) {
        return <time dateTime={trip.date} className="monev-date"><strong>{day}</strong><span>{month.toUpperCase()}</span></time>;
    }
    const end = new Date(trip.endDate + 'T00:00:00Z');
    const sameMonth = date.getUTCMonth() === end.getUTCMonth();
    const range = trip.date === trip.endDate ? null : (sameMonth ? day + '–' + end.getUTCDate() : day + ' ' + month);
    return <time dateTime={trip.date} className="monev-date">
        <strong>{range || day}</strong>
        <span>{range && !sameMonth ? 's.d. ' + end.getUTCDate() + ' ' + monthNames[end.getUTCMonth()] : shortDay.format(date)}</span>
    </time>;
}

export function MonevTitle({ icon, title, subtitle, children }) {
    return <header className="monev-section-title">
        <span className="monev-section-icon"><MonevIcon name={icon} size={22} /></span>
        <div>
            <h2>{title}</h2>
            {subtitle && <p>{subtitle}</p>}
        </div>
        {children}
    </header>;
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

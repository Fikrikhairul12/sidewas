import React, { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import L from 'leaflet';
import indonesiaUrl from './indonesia.geojson?url';
import { Icon, PageHeader, SectionHeading, VisitItem } from './ui.jsx';

const indonesiaBounds = L.latLngBounds([-11.1, 94.5], [6.7, 141.5]);
const tileAttribution = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';
const defaultTiles = 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png';
const compareName = new Intl.Collator('id-ID');
const acronyms = new Set(['DKI', 'DI', 'DIY', 'NTB', 'NTT']);

function provinceName(name) {
    return (name?.trim() || 'Provinsi belum tercatat').toLocaleLowerCase('id-ID').replace(/\S+/g, (word) => {
        const upper = word.toUpperCase();
        return acronyms.has(upper) ? upper : upper[0] + word.slice(1);
    });
}

function popup(unit) {
    const content = document.createElement('div');
    content.className = 'map-popup';
    const heading = document.createElement('h3');
    heading.textContent = unit.name;
    const place = document.createElement('p');
    place.textContent = [unit.city, unit.province].filter(Boolean).join(', ');
    content.append(heading, place);

    const summary = document.createElement('div');
    summary.className = 'popup-stats';
    if (unit.total > 0) {
        for (const [label, value] of [
            ['Total kunjungan', unit.total],
            ['Tahun ini', unit.year],
            ['Terakhir', unit.last || '-'],
            ['Mendatang', unit.next || '-'],
        ]) {
            const line = document.createElement('span');
            const count = document.createElement('strong');
            count.textContent = value;
            line.append(label + ' ', count);
            summary.append(line);
        }
    } else {
        summary.textContent = 'Belum ada riwayat kunjungan.';
    }
    const link = document.createElement('a');
    link.className = 'text-link';
    link.href = unit.history_url;
    link.textContent = 'Lihat riwayat →';
    content.append(summary, link);
    return content;
}

function marker(unit, preview) {
    const fillColor = unit.upcoming_count > 0 ? '#207b54' : (unit.total > 0 ? '#125d8f' : '#778c99');
    const coordinate = [unit.lat, unit.lng];
    const size = Math.min(11, 4 + Math.sqrt(unit.total));
    const point = L.circleMarker(coordinate, {
        radius: size,
        color: '#fff',
        weight: 1.7,
        fillColor,
        fillOpacity: 1,
        className: 'visit-map-point' + (unit.upcoming_count > 0 ? ' upcoming' : ''),
    }).bindPopup(() => popup(unit));
    const halo = L.circleMarker(coordinate, {
        radius: size + 3,
        stroke: false,
        fillColor,
        fillOpacity: 0.2,
        interactive: false,
    });
    const layers = [halo, point];
    if (preview) {
        layers.unshift(L.circleMarker(coordinate, {
            radius: size + 3,
            color: fillColor,
            weight: 1.5,
            fill: false,
            interactive: false,
            className: 'visit-map-pulse',
        }));
    }

    return { point, layer: L.featureGroup(layers) };
}

export function VisitMap({ markers, tileUrl, previewUrl }) {
    const preview = Boolean(previewUrl);
    const canvas = useRef(null);
    const state = useRef(null);
    const reset = useRef(null);
    const regionButtons = useRef(new Map());
    const restoreRegion = useRef(null);
    const [selectedMode, setMode] = useState('visits');
    const [province, setProvince] = useState(null);
    const units = useMemo(() => markers.filter((unit) => Number.isFinite(unit.lat) && Number.isFinite(unit.lng))
        .map((unit) => ({ ...unit, region: provinceName(unit.province) })), [markers]);
    const visited = useMemo(() => units.filter((unit) => unit.total > 0), [units]);
    const hasNetwork = !preview && units.length > 0;
    const canSwitch = hasNetwork && visited.length > 0;
    const mode = hasNetwork && (visited.length === 0 || selectedMode === 'network') ? 'network' : 'visits';
    const available = mode === 'visits' ? visited : units;
    const visible = useMemo(() => province ? available.filter((unit) => unit.region === province) : available, [available, province]);
    const regions = useMemo(() => {
        const counts = new Map();
        for (const unit of available) counts.set(unit.region, (counts.get(unit.region) || 0) + 1);
        return Array.from(counts.entries()).sort(([nameA, countA], [nameB, countB]) => countB - countA || compareName.compare(nameA, nameB));
    }, [available]);

    useEffect(() => {
        const animate = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const map = L.map(canvas.current, {
            scrollWheelZoom: false,
            zoomControl: !preview,
            attributionControl: !preview,
            zoomSnap: 0.25,
            zoomAnimation: animate,
            fadeAnimation: animate,
            markerZoomAnimation: animate,
        });
        map.fitBounds(indonesiaBounds, { padding: [12, 15] });
        const points = L.featureGroup().addTo(map);
        state.current = { map, points, byId: new Map() };
        const tiles = () => L.tileLayer(tileUrl || defaultTiles, { maxZoom: 18, attribution: tileAttribution });
        const request = new AbortController();
        if (preview) {
            fetch(indonesiaUrl, { signal: request.signal })
                .then((response) => {
                    if (!response.ok) throw new Error('Basemap unavailable');
                    return response.json();
                })
                .then((geometry) => {
                    if (request.signal.aborted) return;
                    L.geoJSON(geometry, {
                        interactive: false,
                        style: (feature) => feature.properties.iso === 'IDN'
                            ? { color: '#f5fcfd', weight: 1, fillColor: '#59a9ba', fillOpacity: 0.87 }
                            : { color: '#eaf1f7', weight: 0.7, fillColor: '#c9dce9', fillOpacity: 0.7 },
                    }).addTo(map).bringToBack();
                }).catch(() => {
                    if (!request.signal.aborted) {
                        tiles().addTo(map);
                        L.control.attribution().addTo(map);
                    }
                });
        } else {
            tiles().addTo(map);
        }

        return () => {
            request.abort();
            state.current = null;
            map.remove();
        };
    }, [preview, tileUrl]);

    useEffect(() => {
        const { map, points, byId } = state.current;
        points.clearLayers();
        byId.clear();
        for (const unit of visible) {
            const entry = marker(unit, preview);
            points.addLayer(entry.layer);
            byId.set(unit.id, entry.point);
        }
        if (province && visible.length > 0) {
            map.fitBounds(points.getBounds(), { padding: [30, 30], maxZoom: preview ? 6 : 9, animate: !window.matchMedia('(prefers-reduced-motion: reduce)').matches });
        } else {
            map.fitBounds(indonesiaBounds, { padding: [12, 15], animate: false });
        }
    }, [visible, province, preview, tileUrl]);

    useLayoutEffect(() => {
        if (province) {
            reset.current?.focus({ preventScroll: true });
        } else if (restoreRegion.current) {
            regionButtons.current.get(restoreRegion.current)?.focus({ preventScroll: true });
            restoreRegion.current = null;
        }
    }, [province]);

    function showUnit(unit) {
        const { map, byId } = state.current;
        const point = byId.get(unit.id);
        if (!point) return;
        map.panTo(point.getLatLng(), { animate: !window.matchMedia('(prefers-reduced-motion: reduce)').matches });
        point.openPopup();
    }

    return (
        <section className={'card map-card' + (preview ? ' map-preview' : '')} aria-labelledby="visit-map-title">
            <div className="map-layout">
                <div className="map-visual">
                    <header className="map-heading">
                        {canSwitch ? (
                            <>
                                <h2 id="visit-map-title" className="workspace-visually-hidden">Peta unit kerja</h2>
                                <div className="segmented map-mode" role="group" aria-label="Tampilan peta">
                                    {[['visits', 'Peta kunjungan'], ['network', 'Jaringan kantor']].map(([value, label]) => (
                                        <button key={value} type="button" aria-pressed={mode === value}
                                            onClick={() => { if (mode !== value) { setMode(value); setProvince(null); } }}>{label}</button>
                                    ))}
                                </div>
                            </>
                        ) : (
                            <h2 id="visit-map-title" className={available.length > 0 ? 'map-mode-label' : undefined}>
                                {mode === 'network' ? 'Jaringan kantor' : 'Peta kunjungan'}
                            </h2>
                        )}
                        {preview && <a className="btn btn-light btn-sm" href={previewUrl}>Buka Peta <Icon name="arrow" size={14} /></a>}
                        {available.length > 0 && <p>Pilih provinsi atau titik lokasi untuk melihat riwayat.</p>}
                    </header>
                    <div className="map-canvas" ref={canvas} role="region" aria-label="Peta sebaran unit kerja di Indonesia" />
                    <div className="map-legend" aria-label="Legenda peta">
                        {visited.length > 0 && <span><i className="legend-dot visited" aria-hidden="true" />Ada riwayat kunjungan</span>}
                        {visited.length > 0 && <span><i className="legend-dot upcoming" aria-hidden="true" />Ada kunjungan mendatang</span>}
                        {mode === 'network' && <span><i className="legend-dot" aria-hidden="true" />Belum ada riwayat</span>}
                        {preview && <a className="map-source" href="https://www.naturalearthdata.com/" target="_blank" rel="noopener">Natural Earth</a>}
                    </div>
                </div>

                <aside className="map-index" aria-label="Daftar lokasi kunjungan">
                    {province && (
                        <button type="button" className="text-link map-reset" ref={reset} onClick={() => {
                            restoreRegion.current = province;
                            setProvince(null);
                        }}>← Semua provinsi</button>
                    )}
                    <h3>{province || 'Per provinsi'}</h3>
                    <p aria-live="polite">{visible.length} {mode === 'visits' ? 'unit dengan riwayat kunjungan' : 'unit dengan koordinat'}</p>
                    <div className="map-index-list" key={province || mode}>
                        {visible.length === 0 && (
                            <p className="quiet-empty">{preview ? 'Belum ada kunjungan dengan lokasi yang dapat dipetakan.' : 'Belum ada kantor dengan koordinat.'}</p>
                        )}
                        {province ? [...visible].sort((a, b) => b.total - a.total || compareName.compare(a.name, b.name)).map((unit) => (
                            <div className="map-unit-row" key={unit.id}>
                                <button className="map-unit-button" type="button" onClick={() => showUnit(unit)}>
                                    {unit.name}
                                    <span className="map-unit-info">{[unit.city, unit.total + ' kunjungan'].filter(Boolean).join(' · ')}</span>
                                </button>
                                <a className="text-link map-unit-history" href={unit.history_url} aria-label={'Riwayat ' + unit.name}>Riwayat</a>
                            </div>
                        )) : regions.map(([name, count], index) => (
                            <button className="map-region-button" type="button" key={name} ref={(button) => {
                                if (button) regionButtons.current.set(name, button);
                                else regionButtons.current.delete(name);
                            }} style={{ '--region-delay': (Math.min(index, 8) * 28) + 'ms' }}
                                aria-label={name + ', ' + count + ' unit. Lihat lokasi.'} onClick={() => setProvince(name)}>
                                <span className="map-region-name">{name}</span>
                                <span className="map-region-meter" aria-hidden="true"><span style={{ width: (count / regions[0][1] * 100) + '%' }} /></span>
                                <span className="map-region-number">{count}</span>
                            </button>
                        ))}
                    </div>
                </aside>
            </div>
        </section>
    );
}

export function MapPage({ data, workspace }) {
    return (
        <>
            <PageHeader title="Peta Kunjungan" description="Telusuri sebaran kunjungan dan jaringan unit kerja di seluruh Indonesia.">
                <a className="btn btn-light" href={workspace.listUrl}>Buka Daftar</a>
            </PageHeader>
            <VisitMap markers={data.markers} tileUrl={data.tileUrl} />
            <div className="map-sections">
                {data.sections.map((section) => (
                    <section className="card section-card" key={section.title}>
                        <SectionHeading title={section.title} description={section.description}>
                            <a className="text-link" href={section.url}>Lihat Semua</a>
                        </SectionHeading>
                        <div className="visit-mini-list">
                            {section.visits.length > 0 ? section.visits.map((visit) => <VisitItem visit={visit} key={visit.id} />)
                                : <p className="quiet-empty">Belum ada kunjungan dengan status ini.</p>}
                        </div>
                    </section>
                ))}
            </div>
        </>
    );
}

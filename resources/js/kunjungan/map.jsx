import React, { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import L from 'leaflet';
import { fillByCount, indonesiaBounds, indonesiaViewBox, loadMapGeometry, regionForOffice, regionIndex } from './map-geography.js';
import { Icon, PageHeader, SectionHeading, VisitItem } from './ui.jsx';

const svgNamespace = 'http://www.w3.org/2000/svg';
const geographyAttribution = '<a href="https://www.naturalearthdata.com/">Natural Earth</a>';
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

function basemap(geometry, network, visitedCounts) {
    const svg = document.createElementNS(svgNamespace, 'svg');
    svg.setAttribute('viewBox', indonesiaViewBox.join(' '));
    svg.setAttribute('preserveAspectRatio', 'none');
    svg.setAttribute('aria-hidden', 'true');
    svg.classList.add('visit-map-geography');

    function draw(className, paths) {
        const group = document.createElementNS(svgNamespace, 'g');
        group.setAttribute('class', className);
        for (const [path, fill] of paths) {
            const shape = document.createElementNS(svgNamespace, 'path');
            shape.setAttribute('d', path);
            shape.setAttribute('fill-rule', 'evenodd');
            if (fill) shape.setAttribute('fill', fill);
            group.append(shape);
        }
        svg.append(group);
    }

    draw('monev-neighbors', geometry.neighbors.map(path => [path]));
    draw('monev-provinces', geometry.provinces.map(([id, path]) => [
        path, network ? regionIndex.get(id).color : fillByCount(visitedCounts.get(id) || 0),
    ]));
    return svg;
}

function marker(unit, preview, network) {
    let fillColor;
    let border = '#fff';
    if (unit.upcoming_count > 0) {
        fillColor = '#207b54';
    } else if (network) {
        fillColor = unit.total > 0 ? '#ffd96e' : '#f8fdff';
        border = unit.total > 0 ? '#b58025' : '#5c95c0';
    } else {
        fillColor = '#1f6cb0';
    }
    const coordinate = [unit.lat, unit.lng];
    const size = Math.min(11, 4 + Math.sqrt(unit.total));
    const point = L.circleMarker(coordinate, {
        radius: size,
        color: border,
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

export function VisitMap({ markers, previewUrl }) {
    const preview = Boolean(previewUrl);
    const canvas = useRef(null);
    const state = useRef(null);
    const reset = useRef(null);
    const regionButtons = useRef(new Map());
    const restoreRegion = useRef(null);
    const [selectedMode, setMode] = useState('visits');
    const [province, setProvince] = useState(null);
    const [geometry, setGeometry] = useState(null);
    const [mapFailed, setMapFailed] = useState(false);
    const units = useMemo(() => markers.filter((unit) => Number.isFinite(unit.lat) && Number.isFinite(unit.lng))
        .map((unit) => ({ ...unit, region: provinceName(unit.province) })), [markers]);
    const visited = useMemo(() => units.filter((unit) => unit.total > 0), [units]);
    const visitedCounts = useMemo(() => {
        const counts = new Map();
        for (const unit of visited) {
            const id = regionForOffice(unit.region_code);
            if (id) counts.set(id, (counts.get(id) || 0) + 1);
        }
        return counts;
    }, [visited]);
    const hasNetwork = !preview && units.length > 0;
    const canSwitch = hasNetwork && visited.length > 0;
    const network = hasNetwork && (visited.length === 0 || selectedMode === 'network');
    const available = network ? units : visited;
    const visible = useMemo(() => province ? available.filter((unit) => unit.region === province) : available, [available, province]);
    const regions = useMemo(() => {
        const counts = new Map();
        for (const unit of available) counts.set(unit.region, (counts.get(unit.region) || 0) + 1);
        return Array.from(counts.entries()).sort(([nameA, countA], [nameB, countB]) => countB - countA || compareName.compare(nameA, nameB));
    }, [available]);

    useEffect(() => {
        const request = new AbortController();
        loadMapGeometry(request.signal)
            .then(setGeometry)
            .catch(() => { if (!request.signal.aborted) setMapFailed(true); });
        return () => request.abort();
    }, []);

    useEffect(() => {
        const animate = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const map = L.map(canvas.current, {
            crs: L.CRS.EPSG4326,
            scrollWheelZoom: false,
            trackResize: false,
            zoomControl: !preview,
            attributionControl: !preview,
            minZoom: 1,
            maxZoom: 18,
            zoomSnap: 0,
            zoomAnimation: animate,
            fadeAnimation: animate,
            markerZoomAnimation: animate,
        });
        map.createPane('visitBasemap').style.zIndex = '250';
        const nationalBounds = L.latLngBounds(indonesiaBounds);
        const nationalCenter = nationalBounds.getCenter();
        map.fitBounds(nationalBounds, { animate: false });
        const points = L.featureGroup().addTo(map);
        state.current = { map, points, byId: new Map() };

        const resize = new ResizeObserver(() => {
            const isNationalView = map.getZoom() === map.getBoundsZoom(nationalBounds)
                && map.getCenter().equals(nationalCenter, 0.01);
            map.invalidateSize({ debounceMoveend: true });
            if (isNationalView) map.fitBounds(nationalBounds, { animate: false });
        });
        resize.observe(canvas.current);

        return () => {
            resize.disconnect();
            state.current = null;
            map.remove();
        };
    }, [preview]);

    useEffect(() => {
        if (!geometry) return;
        const layer = L.svgOverlay(basemap(geometry, network, visitedCounts), indonesiaBounds, {
            pane: 'visitBasemap',
            attribution: geographyAttribution,
        }).addTo(state.current.map);
        return () => layer.remove();
    }, [geometry, network, preview, visitedCounts]);

    useEffect(() => {
        const { map, points, byId } = state.current;
        points.clearLayers();
        byId.clear();
        for (const unit of visible) {
            const entry = marker(unit, preview, network);
            points.addLayer(entry.layer);
            byId.set(unit.id, entry.point);
        }

        const animate = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        map.stop();
        if (province && visible.length > 0) {
            map.fitBounds(points.getBounds(), { padding: [30, 30], maxZoom: preview ? 6 : 9, animate });
        } else {
            map.fitBounds(indonesiaBounds, { animate: false });
        }
    }, [visible, province, preview, network]);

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
        <section className={'monev-card monev-map map-card native-visit-map' + (preview ? ' map-preview' : '')} aria-labelledby="visit-map-title">
            <div className="monev-map-view">
                <header className="monev-map-top">
                    {canSwitch ? (
                        <>
                            <h2 id="visit-map-title" className="workspace-visually-hidden">Peta unit kerja</h2>
                            <div className="monev-map-tabs" role="group" aria-label="Tampilan peta">
                                <button type="button" aria-pressed={!network}
                                    onClick={() => { if (network) { setMode('visits'); setProvince(null); } }}>Peta kunjungan</button>
                                <button type="button" aria-pressed={network}
                                    onClick={() => { if (!network) { setMode('network'); setProvince(null); } }}>Jaringan kantor</button>
                            </div>
                        </>
                    ) : <h2 id="visit-map-title" className="map-mode-label">{network ? 'Jaringan kantor' : 'Peta kunjungan'}</h2>}
                    {available.length > 0 && <span>Pilih provinsi untuk memperbesar peta atau titik lokasi untuk melihat riwayat.</span>}
                    {preview && <a className="btn btn-light btn-sm" href={previewUrl}>Buka Peta <Icon name="arrow" size={14} /></a>}
                </header>
                <div className="map-canvas" ref={canvas} role="region" aria-label="Peta sebaran unit kerja di Indonesia" />
                {mapFailed && <p className="quiet-empty" role="status">Garis wilayah belum dapat dimuat.</p>}
                <div className={'map-legend monev-map-legend' + (network ? ' map-network-legend' : '')} aria-label="Legenda peta">
                    {visited.length > 0 && <span><i className="legend-dot visited" aria-hidden="true" />Ada riwayat kunjungan</span>}
                    {visited.length > 0 && <span><i className="legend-dot upcoming" aria-hidden="true" />Ada kunjungan mendatang</span>}
                    {network && <span><i className="legend-dot" aria-hidden="true" />Belum ada riwayat</span>}
                    {preview && <a className="map-source" href="https://www.naturalearthdata.com/" target="_blank" rel="noopener">Natural Earth</a>}
                </div>
            </div>

            <aside className="monev-map-aside" aria-label="Daftar lokasi kunjungan">
                <div className="monev-map-panel map-index">
                    {province && (
                        <button type="button" className="text-link map-reset" ref={reset} onClick={() => {
                            restoreRegion.current = province;
                            setProvince(null);
                        }}>← Semua provinsi</button>
                    )}
                    <header>
                        <h2>{province || 'Per provinsi'}</h2>
                        <span aria-live="polite">{visible.length} {network ? 'unit dengan koordinat' : 'unit dengan riwayat kunjungan'}</span>
                    </header>
                    <div className="map-index-list" key={province || network}>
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
                            <button className="monev-region-row map-region-button" type="button" key={name} ref={(button) => {
                                if (button) regionButtons.current.set(name, button);
                                else regionButtons.current.delete(name);
                            }} style={{ '--region-delay': (Math.min(index, 8) * 28) + 'ms' }}
                                aria-label={name + ', ' + count + ' unit. Lihat lokasi.'} onClick={() => setProvince(name)}>
                                <span className="monev-region-dot" aria-hidden="true" /><strong>{name}</strong>
                                <span className="monev-region-bar" aria-hidden="true"><span style={{ width: (count / regions[0][1] * 100) + '%' }} /></span>
                                <b>{count}</b>
                            </button>
                        ))}
                    </div>
                </div>
            </aside>
        </section>
    );
}

export function MapPage({ data, workspace }) {
    return (
        <>
            <PageHeader title="Peta Kunjungan" description="Telusuri sebaran kunjungan dan jaringan unit kerja di seluruh Indonesia.">
                <a className="btn btn-light" href={workspace.listUrl}>Buka Daftar</a>
            </PageHeader>
            <VisitMap markers={data.markers} />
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

import React, { useEffect, useId, useMemo, useState } from 'react';
import geometryUrl from './monev-map-data.json?url';
import { normalizeMonevName } from './monev-summary.js';
import { MonevIcon } from './monev-ui.jsx';

const regions = [
    { id: 'sumbagut', name: 'Sumbagut', lon: 98.67, lat: 3.59, color: '#7fb6df' },
    { id: 'sumbagsel', name: 'Sumbagsel', lon: 104.75, lat: -2.98, color: '#6aa8d6' },
    { id: 'dki', name: 'DKI Jakarta', lon: 107, lat: -5.8, city: [106.83, -6.18], color: '#4f93c9' },
    { id: 'jabar', name: 'Jawa Barat', lon: 107.8, lat: -7.05, city: [107.61, -6.91], color: '#8ec0e4' },
    { id: 'jateng', name: 'Jateng & DIY', lon: 110.42, lat: -6.97, color: '#5f9fd1' },
    { id: 'jatim', name: 'Jawa Timur', lon: 112.75, lat: -7.25, color: '#86bbe2' },
    { id: 'kalimantan', name: 'Kalimantan', lon: 116.83, lat: -1.24, color: '#78b2dc' },
    { id: 'sulama', name: 'Sulama', lon: 119.42, lat: -5.14, color: '#93c4e6' },
    { id: 'sumbarriau', name: 'Sumbarriau', lon: 101.45, lat: 0.51, color: '#9cc9e8' },
    { id: 'banten', name: 'Banten', lon: 105.85, lat: -6.55, city: [106.15, -6.12], color: '#6ea9d7' },
    { id: 'banuspa', name: 'Banuspa', lon: 115.22, lat: -8.65, color: '#8abde3' },
];
const regionIndex = new Map(regions.map(region => [region.id, region]));
const shades = ['#dbe9f4', '#a8d8e1', '#79c8d1', '#4cabbc', '#1986a8'];

function coordinates(lon, lat) {
    return [(lon - 94.5) * 1000 / 47, (6.5 - lat) * 1000 / 47];
}

function fillByCount(count) {
    if (count > 5) return shades[4];
    if (count > 3) return shades[3];
    if (count > 1) return shades[2];
    return shades[count ? 1 : 0];
}

function officeMatchKey(region, name) {
    return region + ':' + normalizeMonevName(name).replace(/^(?:kc|kantor cabang) /, '').replaceAll(' ', '');
}

export function MonevMap(props) {
    const [geometry, setGeometry] = useState(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        const request = new AbortController();
        fetch(geometryUrl, { signal: request.signal })
            .then(response => {
                if (!response.ok) throw new Error('Basemap unavailable');
                return response.json();
            })
            .then(setGeometry)
            .catch(() => { if (!request.signal.aborted) setFailed(true); });
        return () => request.abort();
    }, []);

    if (geometry) return <MonevMapContent {...props} geometry={geometry} />;
    return <section className="monev-card monev-map-loading" aria-label="Peta Monev">
        <p role="status">{failed ? 'Peta Monev belum dapat dimuat.' : 'Memuat peta Monev…'}</p>
    </section>;
}

function MonevMapContent({ visited, open, geometry }) {
    const [mode, setMode] = useState('visits');
    const [selection, setSelection] = useState(null);
    const [hover, setHover] = useState(null);
    const [branch, setBranch] = useState(null);
    const pattern = useId();
    const highlight = useId();
    const network = mode === 'network';

    const counts = useMemo(() => {
        const next = new Map();
        for (const office of visited) next.set(office.region, (next.get(office.region) || 0) + 1);
        return next;
    }, [visited]);

    const branches = useMemo(() => {
        const visitedBranches = new Map(visited.filter(office => office.type === 'kc').map(office => [officeMatchKey(office.region, office.id), office]));
        return geometry.branches.map(data => {
            const region = regionIndex.get(data.kw).name;
            return {
                ...data,
                name: 'Kantor Cabang ' + data.n,
                office: visitedBranches.get(officeMatchKey(region, data.n)) || (data.a && visitedBranches.get(officeMatchKey(region, data.a))),
            };
        });
    }, [geometry, visited]);

    const rows = network
        ? regions.map(region => ({ ...region, rows: branches.filter(item => item.kw === region.id) }))
        : regions.map(region => ({ ...region, count: counts.get(region.name) || 0 }))
            .sort((a, b) => b.count - a.count);
    const maximum = Math.max(1, ...counts.values());
    const selectedRegion = regionIndex.get(selection);
    const [centerX, centerY] = coordinates(106.83, -6.21);

    function selectRegion(id) {
        setSelection(id === selection ? null : id);
        setBranch(null);
    }

    function changeMode(next) {
        setMode(next);
        setSelection(null);
        setBranch(null);
        setHover(null);
    }

    return <section className="monev-map monev-card" aria-label="Peta Monev">
        <div className="monev-map-view">
            <div className="monev-map-top">
                <div className="monev-map-tabs" role="group" aria-label="Tampilan peta Monev">
                    <button type="button" aria-pressed={!network} onClick={() => changeMode('visits')}>Peta kunjungan</button>
                    <button type="button" aria-pressed={network} onClick={() => changeMode('network')}>Jaringan kantor</button>
                </div>
                <span>{network ? 'Titik kuning: kantor daerah yang sudah dikunjungi' : 'Klik wilayah untuk melihat kantor yang dikunjungi'}</span>
            </div>

            <div className="monev-map-stage">
                <svg className="monev-map-svg" viewBox="0 -12 1000 400" role="img"
                    aria-label={network ? 'Peta jaringan Kantor Wilayah dan Kantor Cabang BPJS Ketenagakerjaan' : 'Peta kunjungan Monev per Kantor Wilayah'}
                    onMouseLeave={() => setHover(null)}>
                    <defs>
                        <pattern id={pattern} width="14" height="14" patternUnits="userSpaceOnUse">
                            <circle cx="2" cy="2" r="1" fill="#1f6cb0" opacity=".1" />
                        </pattern>
                        <linearGradient id={highlight} x2="100%" y2="100%">
                            <stop stopColor="#fff1b8" /><stop offset="1" stopColor="#eab308" />
                        </linearGradient>
                    </defs>
                    <rect x="0" y="-12" width="1000" height="400" fill={'url(#' + pattern + ')'} />
                    <g className="monev-neighbors">{geometry.neighbors.map((path, index) => <path key={index} d={path} fillRule="evenodd" />)}</g>
                    <g className="monev-provinces">
                        {geometry.provinces.map(([id, path], index) => {
                            const region = regionIndex.get(id);
                            const color = network ? region.color : fillByCount(counts.get(region.name) || 0);
                            return <path key={index} d={path} fillRule="evenodd"
                                fill={selection === id ? 'url(#' + highlight + ')' : color}
                                opacity={hover && hover !== id ? .58 : 1}
                                onMouseEnter={() => setHover(id)} onClick={() => selectRegion(id)}>
                                <title>{region.name} · {counts.get(region.name) || 0} kantor dikunjungi</title>
                            </path>;
                        })}
                    </g>
                    {!network && <>
                        <g className="monev-map-arcs" aria-hidden="true">
                            {regions.filter(region => counts.get(region.name)).map(region => {
                                const [x, y] = coordinates(region.lon, region.lat);
                                const high = Math.min(y, centerY) - 25 - Math.abs(x - centerX) * .1;
                                return <path key={region.id} d={'M' + centerX + ',' + centerY + ' Q' + ((centerX + x) / 2) + ',' + high + ' ' + x + ',' + y} />;
                            })}
                        </g>
                        <circle className="monev-map-center" cx={centerX} cy={centerY} r="3.6" />
                    </>}
                    {network && branches.map((item, index) => {
                        const [x, y] = coordinates(item.lon, item.lat);
                        return <circle key={item.kw + index} className={'monev-network-pin' + (item.office ? ' is-visited' : '')}
                            cx={x} cy={y} r="2.8" onMouseEnter={() => setHover(item.kw)}
                            onClick={() => { setSelection(item.kw); setBranch(item); }}>
                            <title>{item.name}</title>
                        </circle>;
                    })}
                    {regions.map(region => {
                        const [x, y] = coordinates(...(network && region.city ? region.city : [region.lon, region.lat]));
                        const active = network ? visited.some(office => office.type === 'kw' && office.region === region.name) : counts.get(region.name) > 0;
                        return <g key={region.id} className={'monev-region-pin' + (active ? ' is-visited' : '')}
                            transform={'translate(' + x + ',' + y + ')'}
                            onMouseEnter={() => setHover(region.id)} onClick={() => selectRegion(region.id)}>
                            <title>Kantor Wilayah {region.name}</title>
                            {active && <circle className="monev-map-pulse" r={network ? 5 : 8} />}
                            {network ? <path className="monev-network-region" d="M0,-5.2L5.2,0 0,5.2 -5.2,0Z" /> : <>
                                <circle className="monev-map-pin-border" r="7.4" />
                                <circle className="monev-map-pin-core" r="3.7" />
                            </>}
                        </g>;
                    })}
                </svg>
            </div>

            {selectedRegion ? <div className="monev-map-selected">
                <div>
                    <strong>{branch?.name || 'Kantor Wilayah ' + selectedRegion.name}</strong>
                    <span>{branch ? (branch.office ? 'Dikunjungi' : 'Belum dikunjungi') : (counts.get(selectedRegion.name) || 0) + ' kantor dikunjungi'}</span>
                </div>
                {(!branch || branch.office) && <button type="button" className="monev-text-action" onClick={event => {
                    if (branch?.office) open(event, { type: 'office', office: branch.office });
                    else if (network) open(event, { type: 'network', region: selectedRegion.name, branches: branches.filter(item => item.kw === selection) });
                    else open(event, { type: 'region', region: selectedRegion.name });
                }}>Lihat rincian <MonevIcon name="arrow" size={15} /></button>}
                <button type="button" className="monev-map-clear" aria-label="Tutup rincian peta" onClick={() => selectRegion(null)}><MonevIcon name="close" size={17} /></button>
            </div> : <div className="monev-map-legend">
                <span>{network ? 'Jaringan Kantor Wilayah dan Kantor Cabang' : 'Jumlah kantor dikunjungi di wilayah ini'}</span>
                {!network && <div>{shades.map(color => <i key={color} style={{ background: color }} />)}<span>lebih banyak</span></div>}
            </div>}
        </div>

        <div className="monev-map-aside">
            <div className="monev-map-panel">
                <header><h2>{network ? 'Jaringan kantor' : 'Per wilayah'}</h2><span>{network ? 'per Kantor Wilayah' : 'jumlah kantor dikunjungi'}</span></header>
                {network && <div className="monev-network-counts">
                    <span>Kantor Wilayah <b>{regions.length}</b></span><span>Kantor Cabang <b>{branches.length}</b></span>
                </div>}
                {rows.map(region => network ? (
                    <button type="button" key={region.id} className={'monev-network-row' + (selection === region.id ? ' is-active' : '')}
                        onClick={event => { selectRegion(region.id); open(event, { type: 'network', region: region.name, branches: region.rows }); }}
                        aria-haspopup="dialog">
                        <span className="monev-network-diamond" /><strong>Kantor Wilayah {region.name}</strong>
                        <span>{region.rows.length} Kantor Cabang</span><MonevIcon name="chevron" size={14} />
                    </button>
                ) : (
                    <button type="button" key={region.id} className={'monev-region-row' + (selection === region.id ? ' is-active' : '')}
                        onMouseEnter={() => setHover(region.id)} onMouseLeave={() => setHover(null)}
                        aria-pressed={selection === region.id} onClick={() => selectRegion(region.id)}>
                        <span className="monev-region-dot" /><strong>{region.name}</strong>
                        <span className="monev-region-bar"><span style={{ width: region.count / maximum * 100 + '%' }} /></span>
                        <b>{region.count}</b>
                    </button>
                ))}
            </div>
        </div>
    </section>;
}

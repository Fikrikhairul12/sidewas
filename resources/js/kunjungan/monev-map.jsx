import React, { useEffect, useId, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { coordinates, fillByCount, indonesiaViewBox, loadMapGeometry, regionIndex, regions, regionViewBox, shades } from './map-geography.js';
import { normalizeMonevName } from './monev-summary.js';
import { MonevIcon } from './monev-ui.jsx';

function officeMatchKey(region, name) {
    return region + ':' + normalizeMonevName(name).replace(/^(?:kc|kantor cabang) /, '').replaceAll(' ', '');
}

export function MonevMap(props) {
    const [geometry, setGeometry] = useState(null);
    const [failed, setFailed] = useState(false);

    useEffect(() => {
        const request = new AbortController();
        loadMapGeometry(request.signal)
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
    const highlight = useId();
    const map = useRef(null);
    const currentViewBox = useRef(indonesiaViewBox);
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
    const targetViewBox = useMemo(() => regionViewBox(geometry.provinces, selection, network
        ? branches.filter(item => item.kw === selection).map(item => coordinates(item.lon, item.lat))
        : []), [geometry, selection, network, branches]);

    useLayoutEffect(() => {
        const initial = currentViewBox.current;
        if (initial.every((value, index) => value === targetViewBox[index])) return;

        const svg = map.current;
        const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
        let frame;
        let start;

        function draw(box) {
            currentViewBox.current = box;
            svg.setAttribute('viewBox', box.join(' '));
            svg.style.setProperty('--monev-pin-scale', box[2] / indonesiaViewBox[2]);
        }

        if (motion.matches) {
            draw(targetViewBox);
            return;
        }

        function zoom(time) {
            start ??= time;
            const progress = motion.matches ? 1 : Math.min((time - start) / 420, 1);
            const eased = 1 - (1 - progress) ** 3;
            draw(progress === 1 ? targetViewBox : initial.map((value, index) => value + (targetViewBox[index] - value) * eased));
            if (progress < 1) frame = requestAnimationFrame(zoom);
        }

        frame = requestAnimationFrame(zoom);
        return () => cancelAnimationFrame(frame);
    }, [targetViewBox]);

    function selectRegion(id) {
        setSelection(id);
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
                <span>{network ? 'Titik kuning: kantor daerah yang sudah dikunjungi' : 'Pilih wilayah untuk memperbesar peta dan melihat kunjungan'}</span>
            </div>

            <div className="monev-map-stage">
                <svg ref={map} className="monev-map-svg" viewBox={indonesiaViewBox.join(' ')} role="img"
                    aria-label={network ? 'Peta jaringan Kantor Wilayah dan Kantor Cabang BPJS Ketenagakerjaan' : 'Peta kunjungan Monev per Kantor Wilayah'}
                    onMouseLeave={() => setHover(null)}>
                    <defs>
                        <linearGradient id={highlight} x2="100%" y2="100%">
                            <stop stopColor="#fff1b8" /><stop offset="1" stopColor="#eab308" />
                        </linearGradient>
                    </defs>
                    <g className="monev-neighbors">{geometry.neighbors.map((path, index) => <path key={index} d={path} fillRule="evenodd" />)}</g>
                    <g className="monev-provinces">
                        {geometry.provinces.map(([id, path], index) => {
                            const region = regionIndex.get(id);
                            const color = network ? region.color : fillByCount(counts.get(region.name) || 0);
                            return <path key={index} d={path} fillRule="evenodd" data-map-region={id}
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
                        <g transform={'translate(' + centerX + ',' + centerY + ')'}>
                            <circle className="monev-map-center monev-map-glyph" r="3.6" />
                        </g>
                    </>}
                    {network && branches.map((item, index) => {
                        const [x, y] = coordinates(item.lon, item.lat);
                        return <g key={item.kw + index} transform={'translate(' + x + ',' + y + ')'}>
                            <circle className={'monev-network-pin monev-map-glyph' + (item.office ? ' is-visited' : '')}
                                r="2.8" onMouseEnter={() => setHover(item.kw)}
                                onClick={() => { setSelection(item.kw); setBranch(item); }}>
                                <title>{item.name}</title>
                            </circle>
                        </g>;
                    })}
                    {regions.map(region => {
                        const [x, y] = coordinates(...(network && region.city ? region.city : [region.lon, region.lat]));
                        const active = network ? visited.some(office => office.type === 'kw' && office.region === region.name) : counts.get(region.name) > 0;
                        return <g key={region.id} className={'monev-region-pin' + (active ? ' is-visited' : '')}
                            transform={'translate(' + x + ',' + y + ')'}
                            onMouseEnter={() => setHover(region.id)} onClick={() => selectRegion(region.id)}>
                            <title>Kantor Wilayah {region.name}</title>
                            <g className="monev-map-glyph">
                                {active && <circle className="monev-map-pulse" r={network ? 5 : 8} />}
                                {network ? <path className="monev-network-region" d="M0,-5.2L5.2,0 0,5.2 -5.2,0Z" /> : <>
                                    <circle className="monev-map-pin-border" r="7.4" />
                                    <circle className="monev-map-pin-core" r="3.7" />
                                </>}
                            </g>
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
                <button type="button" className="monev-map-clear" onClick={() => selectRegion(null)}>Seluruh Indonesia</button>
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
                        aria-pressed={selection === region.id} onClick={() => selectRegion(region.id)}>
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

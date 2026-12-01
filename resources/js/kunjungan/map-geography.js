import geometryUrl from './monev-map-data.json?url';

const westLongitude = 94.5;
const northLatitude = 6.5;
const scale = 1000 / 47;

export const indonesiaViewBox = [0, -12, 1000, 400];
const [mapX, mapY, mapWidth, mapHeight] = indonesiaViewBox;
export const indonesiaBounds = [
    [northLatitude - (mapY + mapHeight) / scale, westLongitude + mapX / scale],
    [northLatitude - mapY / scale, westLongitude + (mapX + mapWidth) / scale],
];

export const regions = [
    { id: 'sumbagut', code: '901', name: 'Sumbagut', lon: 98.67, lat: 3.59, color: '#7fb6df' },
    { id: 'sumbagsel', code: '902', name: 'Sumbagsel', lon: 104.75, lat: -2.98, color: '#6aa8d6' },
    { id: 'dki', code: '903', name: 'DKI Jakarta', lon: 107, lat: -5.8, city: [106.83, -6.18], color: '#4f93c9' },
    { id: 'jabar', code: '904', name: 'Jawa Barat', lon: 107.8, lat: -7.05, city: [107.61, -6.91], color: '#8ec0e4' },
    { id: 'jateng', code: '905', name: 'Jateng & DIY', lon: 110.42, lat: -6.97, color: '#5f9fd1' },
    { id: 'jatim', code: '906', name: 'Jawa Timur', lon: 112.75, lat: -7.25, color: '#86bbe2' },
    { id: 'kalimantan', code: '907', name: 'Kalimantan', lon: 116.83, lat: -1.24, color: '#78b2dc' },
    { id: 'sulama', code: '908', name: 'Sulama', lon: 119.42, lat: -5.14, color: '#93c4e6' },
    { id: 'sumbarriau', code: '909', name: 'Sumbarriau', lon: 101.45, lat: 0.51, color: '#9cc9e8' },
    { id: 'banten', code: '910', name: 'Banten', lon: 105.85, lat: -6.55, city: [106.15, -6.12], color: '#6ea9d7' },
    { id: 'banuspa', code: '911', name: 'Banuspa', lon: 115.22, lat: -8.65, color: '#8abde3' },
];
export const regionIndex = new Map(regions.map(region => [region.id, region]));
export const shades = ['#dbe9f4', '#a8d8e1', '#79c8d1', '#4cabbc', '#1986a8'];

export function coordinates(lon, lat) {
    return [(lon - westLongitude) * scale, (northLatitude - lat) * scale];
}

export function fillByCount(count) {
    if (count > 5) return shades[4];
    if (count > 3) return shades[3];
    if (count > 1) return shades[2];
    return shades[count ? 1 : 0];
}

const officeRegion = new Map(regions.map(region => [region.code, region.id]));

export function regionForOffice(code) {
    return officeRegion.get(String(code));
}

export async function loadMapGeometry(signal) {
    const response = await fetch(geometryUrl, { signal });
    if (!response.ok) throw new Error('Basemap unavailable');
    return response.json();
}

export function regionViewBox(provinces, regionId, points) {
    const region = regionIndex.get(regionId);
    if (!region) return indonesiaViewBox;

    let [left, top] = coordinates(region.lon, region.lat);
    let right = left;
    let bottom = top;
    function include(x, y) {
        left = Math.min(x, left);
        right = Math.max(x, right);
        top = Math.min(y, top);
        bottom = Math.max(y, bottom);
    }

    for (const [id, path] of provinces) {
        if (id !== regionId) continue;
        const values = path.match(/-?\d+(?:\.\d+)?/g) || [];
        for (let i = 0; i + 1 < values.length; i += 2) {
            include(Number(values[i]), Number(values[i + 1]));
        }
    }

    for (const point of points) include(...point);

    const ratio = mapWidth / mapHeight;
    const width = Math.min(mapWidth, Math.max(165, right - left + 34, (bottom - top + 34) * ratio));
    const height = width / ratio;
    const x = Math.max(mapX, Math.min(mapX + mapWidth - width, (left + right - width) / 2));
    const y = Math.max(mapY, Math.min(mapY + mapHeight - height, (top + bottom - height) / 2));
    return [x, y, width, height];
}

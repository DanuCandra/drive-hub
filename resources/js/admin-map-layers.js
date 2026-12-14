export const DEFAULT_MAP_MODE = 'satellite';

export const MAP_MODES = [
    { key: 'satellite', label: 'Satelit' },
    { key: 'terrain', label: 'Medan' },
];

export function googleMapsUrl(latitude, longitude) {
    const lat = Number(latitude);
    const lng = Number(longitude);
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) return null;
    return `https://www.google.com/maps?q=${encodeURIComponent(`${lat.toFixed(7)},${lng.toFixed(7)}`)}`;
}

export function geofenceCircleStyle(mode) {
    if (mode === 'satellite') {
        return {
            color: '#38bdf8',
            fillColor: '#38bdf8',
            fillOpacity: 0.22,
            weight: 2.5,
        };
    }

    const primary =
        typeof document !== 'undefined'
            ? getComputedStyle(document.documentElement).getPropertyValue('--bs-primary').trim() || '#183153'
            : '#183153';

    return {
        color: primary,
        fillColor: primary,
        fillOpacity: 0.14,
        weight: 2,
    };
}

export function attachAdminBaseMaps(L, map, { defaultMode = DEFAULT_MAP_MODE, onError, onModeChange } = {}) {
    const satelliteImagery = L.tileLayer(
        'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
        {
            maxNativeZoom: 18,
            maxZoom: 19,
            attribution: 'Citra &copy; Esri',
        },
    );
    const satelliteRoads = L.tileLayer(
        'https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Transportation/MapServer/tile/{z}/{y}/{x}',
        {
            maxNativeZoom: 18,
            maxZoom: 19,
            opacity: 0.85,
        },
    );
    const satelliteLabels = L.tileLayer(
        'https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}',
        {
            maxNativeZoom: 18,
            maxZoom: 19,
        },
    );
    const terrainLayer = L.tileLayer(
        'https://server.arcgisonline.com/ArcGIS/rest/services/World_Topo_Map/MapServer/tile/{z}/{y}/{x}',
        {
            maxNativeZoom: 18,
            maxZoom: 19,
            attribution: 'Peta Medan &copy; Esri',
        },
    );

    const groups = {
        satellite: L.layerGroup([satelliteImagery, satelliteRoads, satelliteLabels]),
        terrain: terrainLayer,
    };

    const primaryLayers = {
        satellite: [satelliteImagery, satelliteRoads, satelliteLabels],
        terrain: [terrainLayer],
    };

    let activeMode = groups[defaultMode] ? defaultMode : DEFAULT_MAP_MODE;
    const buttons = new Map();

    satelliteImagery.on('tileerror', () => {
        if (activeMode === 'satellite') onError?.();
    });
    terrainLayer.on('tileerror', () => {
        if (activeMode === 'terrain') onError?.();
    });

    function syncButtons() {
        for (const [key, button] of buttons.entries()) {
            button.setAttribute('aria-pressed', String(key === activeMode));
        }
    }

    function setMode(nextMode) {
        if (!groups[nextMode] || nextMode === activeMode) return;
        groups[activeMode].remove();
        activeMode = nextMode;
        groups[activeMode].addTo(map);
        syncButtons();
        onModeChange?.(activeMode);
    }

    const ModeControl = L.Control.extend({
        options: { position: 'topright' },
        onAdd() {
            const container = L.DomUtil.create('div', 'leaflet-control admin-map-mode-control');
            container.setAttribute('role', 'group');
            container.setAttribute('aria-label', 'Mode tampilan peta');
            L.DomEvent.disableClickPropagation(container);
            L.DomEvent.disableScrollPropagation(container);

            for (const { key, label } of MAP_MODES) {
                const button = L.DomUtil.create('button', 'admin-map-mode-btn', container);
                button.type = 'button';
                button.dataset.mapMode = key;
                button.textContent = label;
                button.setAttribute('aria-pressed', String(key === activeMode));
                button.addEventListener('click', () => setMode(key));
                buttons.set(key, button);
            }

            return container;
        },
    });

    groups[activeMode].addTo(map);
    const control = new ModeControl().addTo(map);

    return {
        getMode: () => activeMode,
        setMode,
        redraw() {
            for (const layer of primaryLayers[activeMode]) {
                layer.redraw();
            }
        },
        destroy() {
            control.remove();
            groups[activeMode]?.remove();
            buttons.clear();
        },
    };
}

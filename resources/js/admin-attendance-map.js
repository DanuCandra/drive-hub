import { escapeTableText as escape } from './admin-datatables';
import { attachAdminBaseMaps, googleMapsUrl } from './admin-map-layers';

export const coordinatesLabel = ({ latitude, longitude }) =>
    `${latitude.toFixed(7)}, ${longitude.toFixed(7)}`;

function visible(element, show) {
    element.hidden = !show;
    element.classList.toggle('d-none', !show);
}

export function initializeAttendanceMap(root, points, loadLibrary) {
    const panel = root.querySelector('[data-attendance-map-panel]');
    const container = panel.querySelector('[data-attendance-map]');
    const zoomHint = panel.querySelector('[data-map-zoom-hint]');
    const loading = panel.querySelector('[data-map-loading]');
    const empty = panel.querySelector('[data-map-empty]');
    const error = panel.querySelector('[data-map-error]');
    const retry = panel.querySelector('[data-map-retry]');
    const groups = new Map();
    const markers = new Map();
    let map;
    let baseMaps;
    let resizeObserver;
    let loadingMap = false;
    let disposed = false;

    for (const point of points) {
        const { latitude, longitude } = point;
        const key = `${latitude},${longitude}`;
        if (!groups.has(key)) groups.set(key, { position: [latitude, longitude], entries: [] });
        groups.get(key).entries.push(point);
    }
    visible(panel, true);
    visible(empty, !groups.size);
    visible(error, false);
    visible(container, false);
    visible(zoomHint, false);
    if (!groups.size) return;

    function openPoint(event) {
        const button = event.target.closest('[data-map-point]');
        const marker = markers.get(button?.dataset.mapPoint);
        if (!marker) return;
        container.scrollIntoView({ block: 'center' });
        map.panTo(marker.getLatLng());
        marker.openPopup();
        marker.getElement().focus({ preventScroll: true });
    }

    async function load() {
        if (disposed || loadingMap) return;
        visible(error, false);
        if (map) {
            baseMaps?.redraw();
            return;
        }

        loadingMap = true;
        panel.setAttribute('aria-busy', 'true');
        visible(loading, true);
        try {
            await loadLibrary();
            if (disposed) return;
            const L = window.L;
            visible(container, true);
            map = L.map(container, { scrollWheelZoom: true });
            map.fitBounds(
                [...groups.values()].map((group) => group.position),
                {
                    padding: [38, 38],
                    maxZoom: 17,
                },
            );
            baseMaps = attachAdminBaseMaps(L, map, {
                onError: () => {
                    if (!disposed) visible(error, true);
                },
                onModeChange: () => {
                    if (!disposed) visible(error, false);
                },
            });

            let markerNumber = 0;
            for (const { position, entries } of groups.values()) {
                const label = entries.map((entry) => entry.title).join(', ');
                const details = entries
                    .map(
                        (entry, index) => `
                    <div class="${index ? 'border-top pt-2 mt-2' : ''}">
                        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-1 fw-semibold">
                            <span>${escape(entry.title)}</span><span>${escape(entry.time)}</span>
                        </div>
                        ${entry.context ? `<div class="mt-1">${escape(entry.context)}</div>` : ''}
                        ${entry.evidence ? `<div class="small">${escape(entry.evidence)}</div>` : ''}
                    </div>`,
                    )
                    .join('');
                const externalHref = googleMapsUrl(entries[0].latitude, entries[0].longitude);
                const externalLink = externalHref
                    ? `<a href="${escape(externalHref)}" target="_blank" rel="noopener noreferrer" class="small ms-2 text-nowrap">Google Maps</a>`
                    : '';
                const content = `<div class="attendance-map-point-details">${details}
                    <div class="small border-top pt-2 mt-2 d-flex align-items-center justify-content-between gap-2"><span>${coordinatesLabel(entries[0])}</span>${externalLink}</div></div>`;
                const icon = L.divIcon({
                    className: '',
                    html: `<span class="badge rounded-pill bg-primary admin-map-marker-badge border border-white shadow-sm d-flex align-items-center justify-content-center w-100 h-100">${++markerNumber}</span>`,
                    iconSize: [28, 28],
                    iconAnchor: [14, 14],
                    popupAnchor: [0, -14],
                    tooltipAnchor: [0, -14],
                });
                const marker = L.marker(position, { icon, alt: label }).addTo(map);
                marker.getElement().setAttribute('aria-label', label);
                const preview = L.tooltip({ direction: 'auto', opacity: 1 }).setContent(content);
                marker.bindPopup(content, { maxWidth: 320, maxHeight: 300 });
                marker.on('mouseover', () => {
                    if (!marker.isPopupOpen()) preview.setLatLng(marker.getLatLng()).addTo(map);
                });
                marker.on('mouseout popupopen', () => preview.remove());
                entries.forEach((entry) => markers.set(String(entry.id), marker));
            }

            root.querySelectorAll('[data-map-point]').forEach((button) => {
                visible(button, markers.has(button.dataset.mapPoint));
            });
            visible(zoomHint, true);
            if (typeof ResizeObserver !== 'undefined') {
                resizeObserver = new ResizeObserver(() => map?.invalidateSize());
                resizeObserver.observe(container);
            }
            requestAnimationFrame(() => map?.invalidateSize());
        } catch {
            resizeObserver?.disconnect();
        resizeObserver = undefined;
        baseMaps?.destroy();
        baseMaps = undefined;
        map?.remove();
            map = undefined;
            markers.clear();
            visible(container, false);
            visible(error, true);
        } finally {
            loadingMap = false;
            if (!disposed) {
                visible(loading, false);
                panel.setAttribute('aria-busy', 'false');
            }
        }
    }

    root.addEventListener('click', openPoint);
    retry.addEventListener('click', load);
    void load();

    return () => {
        disposed = true;
        root.removeEventListener('click', openPoint);
        retry.removeEventListener('click', load);
        resizeObserver?.disconnect();
        resizeObserver = undefined;
        baseMaps?.destroy();
        baseMaps = undefined;
        map?.remove();
        visible(loading, false);
        panel.setAttribute('aria-busy', 'false');
    };
}

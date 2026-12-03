import { http, apiErrors, apiMessage } from './services/http';
import markerIcon from '../views/template/full-version/assets/vendor/libs/leaflet/images/marker-icon.png?url';
import markerRetina from '../views/template/full-version/assets/vendor/libs/leaflet/images/marker-icon-2x.png?url';
import markerShadow from '../views/template/full-version/assets/vendor/libs/leaflet/images/marker-shadow.png?url';
export async function initializeLocationEditor() {
    const root = document.getElementById('admin-location-editor'),
        form = document.getElementById('location-form');
    const readOnly = root.dataset.mode === 'view',
        creating = root.dataset.mode === 'create';
    const save = document.getElementById('location-save'),
        reload = document.getElementById('location-reload');
    const mapError = document.getElementById('location-map-error'),
        fit = document.getElementById('location-fit-radius');
    const fields = [
        'code',
        'name',
        'type',
        'clock_in_time',
        'clock_in_window_minutes',
        'return_late_tolerance_minutes',
        'radius_meters',
        'latitude',
        'longitude',
    ];
    const input = (key) => form.elements.namedItem(key);
    function describeReturnTolerance() {
        document.getElementById('location-return-tolerance-help').textContent =
            input('type').value === 'MESS'
                ? 'Jeda sejak User turun sampai Driver absen di MESS ini.'
                : 'Tambahan waktu yang diperbolehkan setelah target tiba di AST ini.';
    }
    const L = window.leaFlet ?? window.L;
    let data = null,
        busy = false,
        loading = false,
        dirty = false,
        map,
        tiles,
        marker,
        circle,
        baseline = '';
    function visible(el, show) {
        el.hidden = !show;
        el.classList.toggle('d-none', !show);
    }
    function state(value) {
        root.querySelectorAll('[data-location-state]').forEach((el) =>
            visible(el, el.dataset.locationState === value),
        );
    }
    function values() {
        return Object.fromEntries(fields.map((key) => [key, input(key).value]));
    }
    function track() {
        dirty = !readOnly && JSON.stringify(values()) !== baseline;
    }
    function clearErrors() {
        form.querySelectorAll('[data-field-error]').forEach((el) => {
            el.textContent = '';
            el.classList.add('d-none');
            input(el.dataset.fieldError).classList.remove('is-invalid');
            input(el.dataset.fieldError).removeAttribute('aria-invalid');
        });
        visible(document.getElementById('location-form-error'), false);
    }
    function coords() {
        const lat = input('latitude').value,
            lng = input('longitude').value;
        if (
            lat === '' ||
            lng === '' ||
            !Number.isFinite(Number(lat)) ||
            !Number.isFinite(Number(lng)) ||
            Math.abs(Number(lat)) > 90 ||
            Math.abs(Number(lng)) > 180
        )
            return null;
        return [Number(lat), Number(lng)];
    }
    function radius() {
        const value = Number(input('radius_meters').value);
        return Number.isInteger(value) && value > 0 && value <= 2147483647 ? value : null;
    }
    function updateMap(zoom = false) {
        if (!map) return;
        const point = coords(),
            meters = radius();
        if (!point) {
            if (marker) {
                marker.remove();
                marker = null;
            }
            if (circle) {
                circle.remove();
                circle = null;
            }
            fit.disabled = true;
            return;
        }
        if (!marker) {
            marker = L.marker(point, {
                draggable: !readOnly && !busy,
                icon: L.icon({
                    iconUrl: markerIcon,
                    iconRetinaUrl: markerRetina,
                    shadowUrl: markerShadow,
                    iconSize: [25, 41],
                    iconAnchor: [12, 41],
                    shadowSize: [41, 41],
                }),
            }).addTo(map);
            marker.on('drag', (event) => {
                const pos = event.target.getLatLng();
                input('latitude').value = pos.lat.toFixed(7);
                input('longitude').value = pos.lng.toFixed(7);
                circle?.setLatLng(pos);
                track();
            });
        } else marker.setLatLng(point);
        if (meters) {
            if (circle) circle.setLatLng(point).setRadius(meters);
            else
                circle = L.circle(point, {
                    radius: meters,
                    color:
                        getComputedStyle(document.documentElement)
                            .getPropertyValue('--bs-primary')
                            .trim() || '#183153',
                    fillOpacity: 0.12,
                    weight: 2,
                }).addTo(map);
        } else if (circle) {
            circle.remove();
            circle = null;
        }
        fit.disabled = !circle;
        if (zoom) {
            if (circle) map.fitBounds(circle.getBounds().pad(0.6), { maxZoom: 18 });
            else map.setView(point, 16);
        }
    }
    function initializeMap() {
        if (map) {
            map.invalidateSize();
            updateMap(true);
            return;
        }
        map = L.map('location-map', { scrollWheelZoom: false }).setView([-7, 110.4], 12);
        tiles = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution:
                '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
        }).addTo(map);
        tiles.on('tileerror', () => visible(mapError, true));
        map.getContainer().addEventListener(
            'wheel',
            (event) => {
                if (event.ctrlKey || event.metaKey) map.scrollWheelZoom.enable();
                else map.scrollWheelZoom.disable();
            },
            { capture: true, passive: true },
        );
        map.on('click', (event) => {
            if (readOnly || busy) return;
            input('latitude').value = event.latlng.lat.toFixed(7);
            input('longitude').value = event.latlng.lng.toFixed(7);
            updateMap();
            track();
        });
        updateMap(true);
    }
    function setBusy(value) {
        busy = value;
        form.setAttribute('aria-busy', String(value));
        fields.forEach((key) => (input(key).disabled = readOnly || value));
        if (save) save.disabled = value;
        if (marker) {
            if (readOnly || value) marker.dragging.disable();
            else marker.dragging.enable();
        }
    }
    async function load() {
        if (loading || busy) return;
        loading = true;
        root.setAttribute('aria-busy', 'true');
        state('loading');
        try {
            data = creating ? null : (await http.get(root.dataset.url)).data.data;
            for (const key of fields)
                input(key).value =
                    data?.[key] ??
                    {
                        type: 'AST',
                        clock_in_time: '05:30',
                        clock_in_window_minutes: 15,
                        radius_meters: 150,
                    }[key] ??
                    '';
            describeReturnTolerance();
            baseline = JSON.stringify(values());
            dirty = false;
            clearErrors();
            setBusy(false);
            state('ready');
            initializeMap();
        } catch (error) {
            document.getElementById('location-load-error').textContent = apiMessage(error);
            state('error');
        } finally {
            loading = false;
            root.setAttribute('aria-busy', 'false');
        }
    }
    form.addEventListener('input', (event) => {
        if (readOnly) return;
        if (['latitude', 'longitude', 'radius_meters'].includes(event.target.name)) updateMap();
        track();
    });
    input('type').addEventListener('change', () => {
        if (readOnly) return;
        input('clock_in_time').value = input('type').value === 'AST' ? '05:30' : '06:00';
        describeReturnTolerance();
        track();
    });
    for (const key of ['latitude', 'longitude'])
        input(key).addEventListener('change', () => updateMap(true));
    fit.addEventListener('click', () => {
        if (circle) map.fitBounds(circle.getBounds().pad(0.6), { maxZoom: 18 });
    });
    document.getElementById('location-map-retry').addEventListener('click', () => {
        visible(mapError, false);
        tiles?.redraw();
    });
    document.getElementById('location-load-retry').addEventListener('click', () => void load());
    reload.addEventListener('click', () => void load());
    window.addEventListener('beforeunload', (event) => {
        if (dirty) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (readOnly || busy || loading) return;
        clearErrors();
        const payload = values();
        if (data) payload.revision = data.revision;
        setBusy(true);
        save.textContent = 'Menyimpan...';
        let invalid;
        try {
            await http.get('/auth/csrf-cookie');
            if (creating) await http.post(root.dataset.url, payload);
            else await http.put(root.dataset.url, payload);
            dirty = false;
            window.location.assign(root.dataset.backUrl);
        } catch (error) {
            for (const [key, messages] of Object.entries(apiErrors(error))) {
                const control = form.elements.namedItem(key),
                    output = form.querySelector('[data-field-error="' + key + '"]');
                if (!control || !output) continue;
                control.classList.add('is-invalid');
                control.setAttribute('aria-invalid', 'true');
                output.textContent = messages[0];
                output.classList.remove('d-none');
                invalid ??= control;
            }
            if (!invalid) {
                document.getElementById('location-error-message').textContent = apiMessage(error);
                visible(reload, error.response?.status === 409);
                visible(document.getElementById('location-form-error'), true);
            }
            setBusy(false);
            save.textContent = 'Simpan';
            invalid?.focus();
        }
    });
    await load();
}

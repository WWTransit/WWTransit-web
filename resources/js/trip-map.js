import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { clipRoute, decodePolyline, isCoordinate, locateStops } from './trip-geometry';

document.querySelectorAll('[data-trip-map]').forEach((element) => {
    const canvas = element.querySelector('[data-map-canvas]');
    const status = element.querySelector('[data-map-status]');
    const controls = element.querySelector('[data-route-controls]');
    const form = element.querySelector('[data-route-form]');
    const origin = element.querySelector('[data-route-origin]');
    const destination = element.querySelector('[data-route-destination]');
    let data;
    let points;

    try {
        data = JSON.parse(element.dataset.tripMap);
        points = decodePolyline(data.geometry);
    } catch {
        canvas.hidden = true;
        status.textContent = 'Voor deze rit is geen bruikbare routegeometrie beschikbaar. De haltes en tijden staan hieronder.';
        return;
    }

    const map = L.map(canvas, { scrollWheelZoom: false });
    L.tileLayer(element.dataset.tileUrl, {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).on('tileerror', () => {
        status.textContent = 'De kaartachtergrond is niet beschikbaar. De route en haltes blijven zichtbaar.';
    }).addTo(map);

    const fullRoute = L.polyline(points, { color: '#b3bfbc', weight: 4 }).addTo(map);
    const selectedRoute = L.polyline([], { color: '#1c6266', weight: 6 }).addTo(map);
    const markers = data.stops.map((stop) => {
        if (!isCoordinate(stop.coordinates)) {
            return null;
        }

        const label = document.createElement('span');
        label.textContent = stop.name;

        return L.circleMarker(stop.coordinates, {
            radius: 5, color: '#64787b', fillColor: '#fff', fillOpacity: 1, weight: 2,
        }).bindPopup(label).addTo(map);
    });
    map.fitBounds(fullRoute.getBounds(), { padding: [24, 24], maxZoom: 14 });

    let positions;

    try {
        positions = locateStops(points, data.stops);
    } catch (error) {
        status.textContent = `${error.message} De volledige route blijft zichtbaar.`;
        return;
    }

    function showSelectedRoute() {
        const from = Number(origin.value);
        const to = Number(destination.value);

        try {
            const segment = clipRoute(points, positions, from, to);
            selectedRoute.setLatLngs(segment);
            markers.forEach((marker, index) => {
                marker?.setStyle({ color: index >= from && index <= to ? '#1c6266' : '#64787b' });
            });
            map.fitBounds(selectedRoute.getBounds(), { padding: [24, 24], maxZoom: 14 });
            status.textContent = `${data.stops[from].name} → ${data.stops[to].name}. Het gekozen traject is groen; de overige route is lichtgrijs.`;
        } catch (error) {
            selectedRoute.setLatLngs([]);
            markers.forEach((marker) => marker?.setStyle({ color: '#64787b' }));
            status.textContent = error.message;
        }
    }

    controls.disabled = false;
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        showSelectedRoute();
    });
    showSelectedRoute();
});

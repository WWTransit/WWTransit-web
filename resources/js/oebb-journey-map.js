import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

document.querySelectorAll('[data-journey-map]').forEach((element) => {
    const data = JSON.parse(element.dataset.journeyMap);
    const status = element.parentElement.querySelector('[data-map-status]');
    const map = L.map(element, { scrollWheelZoom: false });
    const layers = L.featureGroup().addTo(map);
    const colors = ['#1c6266', '#164c71', '#a34d08', '#68448c'];

    L.tileLayer(element.dataset.tileUrl, {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).on('tileerror', () => {
        status.textContent = 'De kaartachtergrond is niet beschikbaar. De route en haltes blijven zichtbaar.';
    }).addTo(map);

    data.segments.forEach((segment, index) => {
        const label = document.createElement('span');
        label.textContent = segment.label + (segment.approximate ? ' · schematisch' : '');
        L.polyline(segment.coordinates, {
            color: colors[index % colors.length],
            weight: 4,
            dashArray: segment.approximate || segment.walking ? '7 8' : null,
        }).bindPopup(label).addTo(layers);
    });

    data.stations.forEach((station) => {
        const label = document.createElement('span');
        label.textContent = (station.transfer ? 'Overstap: ' : '') + station.name;
        L.circleMarker(station.coordinates, {
            radius: station.transfer ? 8 : 5,
            color: station.transfer ? '#a34d08' : '#153c47',
            fillColor: '#fff', fillOpacity: 1, weight: 2,
        }).bindPopup(label).addTo(layers);
    });

    if (layers.getBounds().isValid()) {
        map.fitBounds(layers.getBounds(), { padding: [24, 24], maxZoom: 14 });
    }
});

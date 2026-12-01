(() => {
    'use strict';
    const root = document.getElementById('pilot-map-ui');
    if (!root) return;
    const container = document.getElementById('pilot-map');
    const status = document.getElementById('pilot-map-status');
    const controls = document.getElementById('pilot-controls');
    const styles = {
        unknown: { color: '#845500', weight: 3, dashArray: '5 5' },
        reported: { color: '#92322a', weight: 5, dashArray: '12 4' },
        review: { color: '#574682', weight: 5, dashArray: '2 5' },
        context: { color: '#a1aaa5', weight: 5, opacity: 0.8 },
    };
    let map;
    async function initialize() {
        try {
            if (!window.L) throw new Error('Map renderer unavailable');
            const labels = JSON.parse(root.dataset.labels);
            const response = await fetch(root.dataset.api, { credentials: 'same-origin', headers: { Accept: 'application/geo+json' } });
            if (!response.ok) throw new Error('Pilot data unavailable');
            const data = await response.json();
            if (data.type !== 'FeatureCollection' || !Array.isArray(data.features) || !Array.isArray(data.bbox)) {
                throw new Error('Invalid map response');
            }
            const [west, south, east, north] = data.bbox;
            const bounds = L.latLngBounds([south, west], [north, east]);
            container.hidden = false;
            map = L.map(container, {
                zoomControl: false, attributionControl: false,
                scrollWheelZoom: false, zoomAnimation: false,
                fadeAnimation: false, markerZoomAnimation: false,
                maxZoom: 19, minZoom: 12, maxBounds: bounds.pad(0.5),
                maxBoundsViscosity: 1,
            });
            const style = feature => ({ ...styles[feature.properties.state], lineCap: 'butt' });
            const ordered = [...data.features].sort((a, b) => {
                const rank = { road_context: 0, pedestrian: 1, point: 2 };
                return rank[a.properties.category] - rank[b.properties.category];
            });
            let selectedLayer;
            L.geoJSON({ type: 'FeatureCollection', features: ordered }, {
                style,
                pointToLayer: (feature, latlng) => L.circleMarker(latlng, {
                    ...style(feature), radius: 5, weight: 2, color: '#16463d',
                    fillColor: '#ffffff', fillOpacity: 1, dashArray: null,
                }),
                onEachFeature: (feature, layer) => {
                    // Render untrusted source data only as text. No raw HTML popups.
                    const content = document.createElement('div');
                    const title = document.createElement('strong');
                    title.textContent = labels['category.' + feature.properties.category] + ' · ' + feature.id;
                    const reason = document.createElement('p');
                    reason.textContent = labels['state.' + feature.properties.state] + '. ' + labels['reason.' + feature.properties.reason];
                    const link = document.createElement('a');
                    const detail = new URL(root.dataset.detailUrl, window.location.href);
                    detail.searchParams.set('feature', feature.id);
                    detail.hash = 'feature-details';
                    link.href = detail.href;
                    link.textContent = root.dataset.details + ' · ' + feature.id;
                    content.append(title, reason, link);
                    layer.bindPopup(content, { autoPan: false });
                    if (feature.id === root.dataset.selected) selectedLayer = layer;
                },
            }).addTo(map);
            function reset() { map.fitBounds(bounds, { padding: [12, 12], animate: false }); }
            reset();
            if (selectedLayer) {
                const center = selectedLayer.getBounds ? selectedLayer.getBounds().getCenter() : selectedLayer.getLatLng();
                map.setView(center, Math.max(map.getZoom(), 17), { animate: false });
                selectedLayer.openPopup();
            }
            document.getElementById('pilot-zoom-in').addEventListener('click', () => map.zoomIn(1, { animate: false }));
            document.getElementById('pilot-zoom-out').addEventListener('click', () => map.zoomOut(1, { animate: false }));
            document.getElementById('pilot-reset').addEventListener('click', reset);
            controls.hidden = false;
            map.invalidateSize({ animate: false, pan: false });
            status.textContent = root.dataset.ready;
            root.dataset.state = 'ready';
        } catch (error) {
            if (map) map.remove();
            container.hidden = true;
            controls.hidden = true;
            status.textContent = root.dataset.error;
            root.dataset.state = 'error';
        }
    }
    initialize();
})();

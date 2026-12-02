(() => {
    'use strict';
    const root = document.getElementById('pilot-map-ui');
    if (!root) return;
    const container = document.getElementById('pilot-map');
    const status = document.getElementById('pilot-map-status');
    const controls = document.getElementById('pilot-controls');
    const selection = document.getElementById('pilot-map-selection');
    const selectionLabel = document.getElementById('pilot-selection-label');
    const selectionLink = document.getElementById('pilot-selection-link');
    const styles = {
        unknown: { color: '#845500', weight: 3, dashArray: '5 5' },
        reported: { color: '#92322a', weight: 5, dashArray: '12 4' },
        review: { color: '#574682', weight: 5, dashArray: '2 5' },
        context: { color: '#8a958e', weight: 5, opacity: 0.8 },
    };
    let map;
    async function initialize() {
        try {
            if (!window.L) throw new Error('Map renderer unavailable');
            const labels = JSON.parse(root.dataset.labels);
            const response = await fetch(root.dataset.api, {
                credentials: 'same-origin',
                headers: { Accept: 'application/geo+json' },
            });
            if (!response.ok) throw new Error('Pilot data unavailable');
            const data = await response.json();
            if (data.type !== 'FeatureCollection' || !Array.isArray(data.features) || !Array.isArray(data.metadata?.query_bbox) || data.metadata.query_bbox.length !== 4) {
                throw new Error('Invalid map response');
            }
            const [west, south, east, north] = data.metadata.query_bbox;
            const bounds = L.latLngBounds([south, west], [north, east]);
            container.hidden = false;
            map = L.map(container, {
                zoomControl: false, attributionControl: false,
                scrollWheelZoom: false, zoomAnimation: false,
                fadeAnimation: false, markerZoomAnimation: false,
                zoomSnap: 0.25, maxZoom: 19, minZoom: 12, maxBounds: bounds.pad(0.5),
                maxBoundsViscosity: 1,
            });
            L.control.scale({ imperial: false, updateWhenIdle: true }).addTo(map);
            const style = feature => ({ ...styles[feature.properties.state], lineCap: 'butt' });
            const ordered = [...data.features].sort((a, b) => {
                const rank = { road_context: 0, pedestrian: 1, point: 2 };
                return rank[a.properties.category] - rank[b.properties.category];
            });
            let initialFeature;
            let highlight;

            function clearSelection() {
                if (highlight) {
                    highlight.remove();
                    highlight = undefined;
                }
                selection.hidden = true;
            }

            function select(feature) {
                clearSelection();
                // One persistent details panel instead of thousands of popups.
                selectionLabel.textContent = [
                    labels['category.' + feature.properties.category] + ' · ' + feature.id,
                    labels['state.' + feature.properties.state],
                    labels['reason.' + feature.properties.reason],
                ].join('. ');
                const detail = new URL(root.dataset.detailUrl, window.location.href);
                detail.searchParams.set('feature', feature.id);
                detail.hash = 'feature-details';
                selectionLink.href = detail.href;
                selectionLink.textContent = root.dataset.details + ' · ' + feature.id;
                selection.hidden = false;
                const outline = { color: '#142d40', weight: 7, opacity: 0.6, fill: false, interactive: false };
                highlight = L.geoJSON(feature, {
                    interactive: false,
                    style: () => outline,
                    pointToLayer: (_, latlng) => L.circleMarker(latlng, { ...outline, radius: 10, weight: 3 }),
                }).addTo(map);
            }

            L.geoJSON({ type: 'FeatureCollection', features: ordered }, {
                style,
                pointToLayer: (feature, latlng) => L.circleMarker(latlng, {
                    ...style(feature), radius: 5, weight: 2,
                    fillColor: '#ffffff', fillOpacity: 1,
                }),
                onEachFeature: (feature, path) => {
                    path.on('click', () => select(feature));
                    if (feature.id === root.dataset.selected) initialFeature = { feature, path };
                },
            }).addTo(map);
            function reset() { map.fitBounds(bounds, { padding: [12, 12], animate: false }); }
            reset();
            if (initialFeature) {
                const center = initialFeature.path.getBounds ? initialFeature.path.getBounds().getCenter() : initialFeature.path.getLatLng();
                map.setView(center, Math.max(map.getZoom(), 17), { animate: false });
                select(initialFeature.feature);
            }
            document.getElementById('pilot-zoom-in').addEventListener('click', () => map.zoomIn(1, { animate: false }));
            document.getElementById('pilot-zoom-out').addEventListener('click', () => map.zoomOut(1, { animate: false }));
            document.getElementById('pilot-reset').addEventListener('click', reset);
            document.getElementById('pilot-selection-clear').addEventListener('click', () => {
                clearSelection();
                container.focus();
            });
            controls.hidden = false;
            map.invalidateSize({ animate: false, pan: false });
            status.textContent = root.dataset.ready;
            root.dataset.state = 'ready';
        } catch (error) {
            if (map) map.remove();
            container.hidden = true;
            controls.hidden = true;
            selection.hidden = true;
            status.textContent = root.dataset.error;
            root.dataset.state = 'error';
        }
    }
    initialize();
})();

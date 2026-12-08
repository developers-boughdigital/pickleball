// Location page map. config: pins ({ lat, lng, name, suburb, url, club, no }; no is the
// venue's number in the table, or null), ring (suburb radius, { lat, lng, km }) and trim
// (leave stray coordinates out of the first view; off on Australia and state pages).
//
// Same pins as the venue page: teardrop pickleball pins, grouped into numbered bubbles
// where they crowd. Clicking a bubble zooms this map into it and clicking a pin opens
// its card here, so nobody has to leave the page to see what's in an area.
import { clusterIcon, coreBounds, escape, loadLeaflet, pinIcon } from './map';

function popup(pin) {
    return `<a href="${escape(pin.url)}" class="map-popup">
        <strong>${escape(pin.name)}</strong>
        ${pin.suburb ? `<span>${escape(pin.suburb)}</span>` : ''}
        <em>${pin.club ? 'A club plays here · ' : ''}View venue →</em>
    </a>`;
}

export default (config = {}) => {
    const pins = config.pins ?? [];

    // Outside the component: Leaflet objects break when Alpine proxies them.
    let map = null;
    let group = null;
    let observer = null;
    let hot = null;
    const numbered = new Map();

    return {
        ready: false,
        failed: false,
        big: false,

        init() {
            if (!pins.length) return;

            observer = new IntersectionObserver((entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    observer.disconnect();
                    this.draw();
                }
            }, { rootMargin: '200px' });
            observer.observe(this.$el);

            // Leaflet doesn't notice the container resizing on its own.
            this.$watch('big', (big) => {
                document.documentElement.classList.toggle('overflow-hidden', big);
                this.$nextTick(() => map?.invalidateSize());
            });
        },

        async draw() {
            let L;
            try {
                L = await loadLeaflet();
            } catch {
                this.failed = true;
                return;
            }
            if (!this.$refs.map?.isConnected) return;

            // Zoom goes top right because the map's title sits top left.
            map = L.map(this.$refs.map, { scrollWheelZoom: false, zoomControl: false });
            L.control.zoom({ position: 'topright' }).addTo(map);
            map.on('click focus', () => map.scrollWheelZoom.enable());
            map.on('mouseout', () => map.scrollWheelZoom.disable());

            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors',
            }).addTo(map);
            map.attributionControl.setPrefix(false);

            let bounds = config.trim === false ? L.latLngBounds(pins.map((pin) => [pin.lat, pin.lng])) : coreBounds(L, pins);

            if (config.ring) {
                L.circle([config.ring.lat, config.ring.lng], {
                    radius: config.ring.km * 1000,
                    color: '#1f4fa3',
                    weight: 2,
                    dashArray: '6 6',
                    fillColor: '#1f4fa3',
                    fillOpacity: 0.06,
                    interactive: false,
                }).addTo(map);
                bounds = bounds.extend(L.latLng(config.ring.lat, config.ring.lng).toBounds(config.ring.km * 2000));
            }

            const markers = pins.map((pin) => {
                const marker = L.marker([pin.lat, pin.lng], { icon: pinIcon(L, pin.club), title: pin.name, riseOnHover: true })
                    .bindPopup(popup(pin));
                if (pin.no) numbered.set(String(pin.no), marker);
                return marker;
            });

            // A bubble's click zooms in to the venues inside it (the cluster plugin's default);
            // venues sharing one spot fan out once the map can't zoom any closer.
            group = L.markerClusterGroup({
                showCoverageOnHover: false,
                maxClusterRadius: 48,
                spiderfyOnMaxZoom: true,
                iconCreateFunction: (cluster) => clusterIcon(L, cluster),
            });
            group.addLayers(markers);
            map.addLayer(group);

            if (pins.length === 1 && !config.ring) {
                map.setView([pins[0].lat, pins[0].lng], 14);
            } else {
                map.fitBounds(bounds, { padding: [28, 28], maxZoom: 15 });
            }

            this.ready = true;
        },

        // Hovering a venue table row lights up its pin, or the bubble it's grouped into.
        highlight(no, on) {
            hot?.classList.remove('is-hot');
            hot = null;

            const marker = numbered.get(String(no));
            if (!on || !marker || !group) return;

            hot = group.getVisibleParent(marker)?.getElement() ?? null;
            hot?.classList.add('is-hot');
        },

        destroy() {
            observer?.disconnect();
            map?.remove();
            map = group = observer = hot = null;
            numbered.clear();
            document.documentElement.classList.remove('overflow-hidden');
        },
    };
};

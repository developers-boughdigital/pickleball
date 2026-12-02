// Location page map. config: pins (numbered like the venue table), dots (other venues),
// areas (one circle per area, sized by venue count), ring (suburb radius, { lat, lng, km }).
import { escape, loadLeaflet } from './map';

const DOT = { indoor: '#1f4fa3', outdoor: '#1e6b49', both: '#b45309' };

function popup(item, action = 'View venue') {
    return `<a href="${escape(item.url)}" class="map-popup">
        <strong>${escape(item.name)}</strong>
        ${item.suburb ? `<span>${escape(item.suburb)}</span>` : ''}
        <em>${escape(action)} →</em>
    </a>`;
}

export default (config = {}) => {
    const pins = config.pins ?? [];
    const dots = config.dots ?? [];
    const areas = config.areas ?? [];

    // Outside the component: Leaflet objects break when Alpine proxies them.
    let map = null;
    let observer = null;
    const numbered = new Map();

    return {
        ready: false,
        failed: false,
        big: false,

        get empty() {
            return !pins.length && !dots.length && !areas.length;
        },

        init() {
            if (this.empty) return;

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

            const bounds = [];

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
                bounds.push(L.latLng(config.ring.lat, config.ring.lng).toBounds(config.ring.km * 2000));
            }

            dots.forEach((dot) => {
                L.circleMarker([dot.lat, dot.lng], { radius: 5, weight: 1, color: '#fff', fillColor: DOT[dot.io] ?? '#6f81a0', fillOpacity: 0.7 })
                    .bindPopup(popup(dot))
                    .addTo(map);
            });

            // Square root so small areas still get a visible circle.
            const most = Math.max(1, ...areas.map((area) => area.venues));
            areas.forEach((area) => {
                const size = Math.round(30 + Math.sqrt(area.venues / most) * 46);
                L.marker([area.lat, area.lng], {
                    title: area.name,
                    riseOnHover: true,
                    icon: L.divIcon({ className: 'map-area', iconSize: [size, size], html: `<span>${escape(area.label)}</span>` }),
                })
                    .bindPopup(popup({ ...area, suburb: `${area.venues} ${area.venues === 1 ? 'venue' : 'venues'}` }, 'See this area'))
                    .addTo(map);
                bounds.push(L.latLng(area.lat, area.lng));
            });

            pins.forEach((pin) => {
                const marker = L.marker([pin.lat, pin.lng], {
                    title: pin.name,
                    riseOnHover: true,
                    icon: L.divIcon({ className: pin.here ? 'map-num map-num-here' : 'map-num', iconSize: [36, 36], html: `<span>${escape(pin.no)}</span>` }),
                })
                    .bindPopup(popup(pin))
                    .addTo(map);
                numbered.set(String(pin.no), marker);
                bounds.push(L.latLng(pin.lat, pin.lng));
            });

            if (!bounds.length) dots.forEach((dot) => bounds.push(L.latLng(dot.lat, dot.lng)));

            const box = L.latLngBounds(bounds);
            if (bounds.length === 1 && !config.ring) {
                map.setView(box.getCenter(), 14);
            } else {
                map.fitBounds(box, { padding: [28, 28], maxZoom: 15 });
            }

            this.ready = true;
        },

        // Called on hover over a venue table row.
        highlight(no, on) {
            const marker = numbered.get(String(no));
            if (!marker) return;
            marker.getElement()?.classList.toggle('is-hot', on);
            marker.setZIndexOffset(on ? 1000 : 0);
        },

        destroy() {
            observer?.disconnect();
            map?.remove();
            map = observer = null;
            numbered.clear();
            document.documentElement.classList.remove('overflow-hidden');
        },
    };
};

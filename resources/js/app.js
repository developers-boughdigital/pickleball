import './bootstrap';
import Alpine from 'alpinejs';
import { start as startRouter, visit } from './router';
import installer from './installer';
import venueMap from './map';
import areaMap from './area-map';
import { aiSettings, permissionForm, permissionPicker, settingsForm, userForm } from './forms';
import { articleEditor, articleLibrary, categoryOrder, draftWriter } from './articles';

Alpine.store('nav', { loading: false });
Alpine.magic('visit', () => visit);
Alpine.data('installer', installer);
Alpine.data('venueMap', venueMap);
Alpine.data('areaMap', areaMap);
Alpine.data('userForm', userForm);
Alpine.data('permissionForm', permissionForm);
Alpine.data('permissionPicker', permissionPicker);
Alpine.data('settingsForm', settingsForm);
Alpine.data('aiSettings', aiSettings);
Alpine.data('articleEditor', articleEditor);
Alpine.data('draftWriter', draftWriter);
Alpine.data('articleLibrary', articleLibrary);
Alpine.data('categoryOrder', categoryOrder);

// "all" means every row matching the filters, not just this page.
Alpine.data('publishing', (page) => ({
    selected: [],
    all: false,
    page,

    init() {
        this.$watch('selected', (ids) => ids.length < this.page.length && (this.all = false));
    },

    togglePage(checked) {
        this.selected = checked ? [...this.page] : [];
    },
}));

// The article list's "Load more": appends the next page's cards in place. The link
// is a real next-page link, so it still works if this fails or JS is off.
Alpine.data('loadMore', () => ({
    loading: false,

    async more() {
        const link = this.$refs.next;
        if (this.loading) return;
        this.loading = true;
        try {
            const response = await fetch(link.href, { headers: { Accept: 'text/html' } });
            if (!response.ok) throw new Error(response.statusText);
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            document.getElementById('article-grid').append(...page.querySelectorAll('#article-grid > *'));
            this.$refs.count.textContent = page.querySelector('#article-more [x-ref="count"]')?.textContent ?? '';
            const next = page.querySelector('#article-more [x-ref="next"]');
            next ? (link.href = next.getAttribute('href')) : link.remove();
        } catch {
            window.location.href = link.href;
        } finally {
            this.loading = false;
        }
    },
}));

// Goes on the <form>, which needs hidden inputs with x-ref="lat" and x-ref="lng".
Alpine.data('nearMe', (fallback = 'Try a suburb or postcode instead.') => ({
    locating: false,
    problem: '',

    locate() {
        this.problem = '';
        if (!window.isSecureContext) {
            this.problem = `Your browser only shares your location with sites on https. ${fallback}`;
            return;
        }
        if (!navigator.geolocation) {
            this.problem = `Your browser can’t share your location. ${fallback}`;
            return;
        }

        this.locating = true;
        navigator.geolocation.getCurrentPosition(
            (spot) => {
                for (const [ref, value] of [['lat', spot.coords.latitude], ['lng', spot.coords.longitude]]) {
                    this.$refs[ref].value = value.toFixed(4);
                    this.$refs[ref].disabled = false;
                }
                // $root, not $el: $el is the button that was clicked.
                this.$root.requestSubmit();
            },
            (error) => {
                this.locating = false;
                this.problem = error.code === error.PERMISSION_DENIED
                    ? `Location is blocked for this site. Allow it in your browser’s address bar, or ${fallback.charAt(0).toLowerCase()}${fallback.slice(1)}`
                    : error.code === error.POSITION_UNAVAILABLE
                        // Usually location is off in the OS, or there's no Wi-Fi to place the device.
                        ? `Your device couldn’t find where you are. Check that location is turned on in your device settings, or ${fallback.charAt(0).toLowerCase()}${fallback.slice(1)}`
                        : `We couldn’t get your location in time. ${fallback}`;
            },
            { timeout: 10000, maximumAge: 300000 },
        );
    },
}));

// Desktop collapses the sidebar to icons (remembered); smaller screens open it as a drawer.
Alpine.data('adminLayout', () => ({
    sidebarOpen: false,
    collapsed: document.documentElement.classList.contains('sidebar-collapsed'),

    toggleSidebar() {
        if (window.matchMedia('(min-width: 1024px)').matches) {
            this.collapsed = !this.collapsed;
            document.documentElement.classList.toggle('sidebar-collapsed', this.collapsed);
            localStorage.setItem('sidebar-collapsed', this.collapsed ? '1' : '0');
        } else {
            this.sidebarOpen = !this.sidebarOpen;
        }
    },
}));

window.Alpine = Alpine;
Alpine.start();

startRouter();

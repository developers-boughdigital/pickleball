// Swaps each [data-swap] region for the element with the same id in the fetched page.
// Crossing layouts (<body data-layout>) does a full load, since they share no regions.
import Alpine from 'alpinejs';

let controller = null;

// url: { at, page: Promise<{ html, url, redirected } | null> }
const prefetched = new Map();
const PREFETCH_FOR = 30_000;

function load(url, options = {}, headers = {}) {
    return fetch(url, { ...options, headers: { Accept: 'text/html', ...headers } }).then(async (response) => ({
        html: await response.text(),
        url: response.url,
        redirected: response.redirected,
    }));
}

export function prefetch(url) {
    const key = new URL(url, location.href).href;
    const hit = prefetched.get(key);
    if (hit && Date.now() - hit.at < PREFETCH_FOR) return;

    for (const [old, { at }] of prefetched) {
        if (Date.now() - at >= PREFETCH_FOR) prefetched.delete(old);
    }

    // "Purpose: prefetch" stops Laravel's StartSession from saving it as the previous URL.
    prefetched.set(key, { at: Date.now(), page: load(key, {}, { Purpose: 'prefetch' }).catch(() => null) });
}

function prefetchable(link) {
    if (!link || link.origin !== location.origin || !/^https?:$/.test(link.protocol)) return false;
    if (link.target === '_blank' || link.hasAttribute('download') || link.hasAttribute('data-reload') || link.hasAttribute('data-no-prefetch')) return false;
    // Google sign-in leaves the site, and prefetching a guarded page would set Laravel's intended URL.
    if (/^\/(auth|claim|manage|account|dashboard|admin)(\/|$)/.test(link.pathname)) return false;
    if (link.pathname === location.pathname && link.search === location.search) return false;

    return document.body.dataset.layout === 'site' || link.hasAttribute('data-prefetch');
}

function takePrefetched(url) {
    const hit = prefetched.get(url.href);
    prefetched.delete(url.href);

    return hit && Date.now() - hit.at < PREFETCH_FOR ? hit.page : null;
}

/**
 * @param {string|URL} url
 * @param {{ push?: boolean, method?: string, body?: FormData, fallback?: () => void }} options
 *   fallback submits the form for real when a non-GET response can't be swapped in (e.g. a 419).
 */
export async function visit(url, { push = true, method = 'GET', body = null, fallback = null, keepInView = null, instant = false } = {}) {
    controller?.abort();
    const current = (controller = new AbortController());

    const target = new URL(url, location.href);
    const fullLoad = fallback ?? (() => location.assign(target));

    // Fast responses shouldn't flash the progress bar.
    const showLoading = setTimeout(() => (Alpine.store('nav').loading = true), instant ? 0 : 150);

    // Saving something can change any page, so pages fetched ahead are out of date.
    if (method !== 'GET') prefetched.clear();

    try {
        const ready = method === 'GET' ? await takePrefetched(target) : null;
        const response = ready ?? (await load(target, { method, body, signal: current.signal }));
        // A newer click started while this page was on its way.
        if (current !== controller) return;
        const doc = new DOMParser().parseFromString(response.html, 'text/html');

        // Another layout (e.g. the session expired and we got the login page) or a newer build:
        // load it for real. Only a GET or a redirect is safe to repeat as a GET.
        if (!doc.querySelector('[data-swap]') || doc.body.dataset.layout !== document.body.dataset.layout || isNewBuild(doc)) {
            if (method === 'GET' || response.redirected) location.assign(response.url);
            else fullLoad();
            return;
        }

        const samePath = new URL(response.url).pathname === location.pathname;

        // Keep this element at the same spot on screen (used by tabs).
        const anchor = keepInView && document.getElementById(keepInView);
        const anchorTop = anchor?.getBoundingClientRect().top;

        const focused = rememberFocus();

        document.querySelectorAll('[data-swap]').forEach((region) => {
            const fresh = doc.getElementById(region.id);
            if (fresh) region.replaceWith(fresh);
        });
        document.title = doc.title;

        if (push) history.pushState({}, '', response.url);
        const fresh = anchor && document.getElementById(keepInView);
        if (fresh) window.scrollBy({ top: fresh.getBoundingClientRect().top - anchorTop, behavior: 'instant' });
        else if (!samePath) window.scrollTo({ top: 0 });

        restoreFocus(focused);
        window.dispatchEvent(new CustomEvent('spa-navigated'));
    } catch (error) {
        if (error.name !== 'AbortError') fullLoad();
    } finally {
        clearTimeout(showLoading);
        if (controller === current) {
            Alpine.store('nav').loading = false;
            // Links outside the swapped regions (the footer) keep their mark otherwise.
            document.querySelectorAll('[data-pending]').forEach((el) => el.removeAttribute('data-pending'));
        }
    }
}

export function start() {
    if (!document.querySelector('[data-swap]')) return;

    history.replaceState({}, '', location.href);

    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!link || !shouldHandle(link, event)) return;

        event.preventDefault();
        // [data-pending] shows the click registered until the new page arrives.
        link.setAttribute('data-pending', '');
        visit(link.href, { keepInView: link.dataset.keepScroll || null, instant: true });
    });

    // A short delay on mouse hover so we don't fetch every link the pointer crosses.
    let resting = null;
    const ahead = (event, wait) => {
        const link = event.target.closest?.('a[href]');
        if (!prefetchable(link)) return;
        clearTimeout(resting);
        resting = setTimeout(() => prefetch(link.href), wait);
    };
    document.addEventListener('pointerover', (event) => ahead(event, event.pointerType === 'mouse' ? 65 : 0));
    document.addEventListener('pointerdown', (event) => ahead(event, 0));
    document.addEventListener('touchstart', (event) => ahead(event, 0), { passive: true });
    document.addEventListener('focusin', (event) => ahead(event, 0));
    document.addEventListener('pointerout', () => clearTimeout(resting));

    document.addEventListener('submit', (event) => {
        const form = event.target;

        // A handler already cancelled it (e.g. a "Delete?" confirm was dismissed).
        if (event.defaultPrevented || form.hasAttribute('data-reload')) return;

        event.preventDefault();

        if (form.method.toLowerCase() === 'get') {
            visit(formUrl(form), { instant: true });
            return;
        }

        // _method carries PUT/DELETE, and fetch follows Laravel's redirect.
        // getAttribute, not form.action: a field named "action" would shadow the property.
        visit(form.getAttribute('action') || location.href, {
            method: 'POST',
            body: new FormData(form, event.submitter),
            fallback: () => HTMLFormElement.prototype.submit.call(form),
        });
    });

    window.addEventListener('popstate', () => visit(location.href, { push: false }));
}

function shouldHandle(link, event) {
    const href = link.getAttribute('href');

    return (
        !event.defaultPrevented &&
        event.button === 0 &&
        !(event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) &&
        link.origin === location.origin &&
        link.target !== '_blank' &&
        !link.hasAttribute('download') &&
        !link.hasAttribute('data-reload') &&
        !href.startsWith('#')
    );
}

// Built file names change with every build.
function assets(doc) {
    return [...doc.head.querySelectorAll('script[src], link[rel="stylesheet"]')]
        .map((el) => new URL(el.getAttribute('src') ?? el.getAttribute('href'), location.href).pathname)
        .filter((path) => path.includes('/build/'));
}

// One-way check: this tab can have extra files loaded on demand (the map's CSS).
function isNewBuild(doc) {
    const loaded = assets(document);

    return assets(doc).some((path) => !loaded.includes(path));
}

function formUrl(form) {
    const url = new URL(form.action);
    const params = new URLSearchParams();

    // Leave out empty filters so the URL stays readable.
    for (const [key, value] of new FormData(form)) {
        if (value !== '') params.append(key, value);
    }

    url.search = params.toString();
    return url;
}

// Live search re-renders the form, so put the cursor back where it was.
function rememberFocus() {
    const el = document.activeElement;
    if (!el?.form || !el.name) return null;

    return { name: el.name, start: el.selectionStart, end: el.selectionEnd };
}

function restoreFocus(focused) {
    if (!focused) return;

    const el = document.querySelector(`[data-swap] [name="${focused.name}"]`);
    if (!el) return;

    el.focus();
    if (focused.start != null && typeof el.setSelectionRange === 'function') {
        el.setSelectionRange(focused.start, focused.end);
    }
}

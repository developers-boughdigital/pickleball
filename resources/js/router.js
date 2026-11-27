/**
 * Small client-side navigation for the admin area and the public site.
 *
 * Links and GET forms are fetched in the background, and every element marked
 * with [data-swap] is replaced by the element with the same id in the response.
 * The rest of the layout (sidebar shell, header, open dropdowns) stays put.
 * Moving between layouts (<body data-layout>, e.g. site → admin) loads the page
 * normally, since the two share no regions.
 */
import Alpine from 'alpinejs';

let controller = null;

/*
 * Pages fetched ahead, when the pointer rests on a link, a finger touches it or the
 * mouse button goes down, so the click usually finds the page already here.
 * Every page link on the public site, and links marked [data-prefetch] elsewhere.
 * URL => { at, page: Promise<{ html, url, redirected } | null> }. Kept 30 seconds.
 */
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

    // "Purpose: prefetch" tells Laravel not to note it as the last page visited (StartSession).
    // A failed prefetch just means the click fetches it again.
    prefetched.set(key, { at: Date.now(), page: load(key, {}, { Purpose: 'prefetch' }).catch(() => null) });
}

/** Links worth fetching ahead: a page on this site, opened in place by visit(). */
function prefetchable(link) {
    if (!link || link.origin !== location.origin || !/^https?:$/.test(link.protocol)) return false;
    if (link.target === '_blank' || link.hasAttribute('download') || link.hasAttribute('data-reload') || link.hasAttribute('data-no-prefetch')) return false;
    // Signing in with Google leaves the site. Pages behind a login would make Laravel remember
    // them as where to go after signing in, even if the visitor never clicked. The page you're on is already here.
    if (/^\/(auth|claim|manage|account|dashboard|admin)(\/|$)/.test(link.pathname)) return false;
    if (link.pathname === location.pathname && link.search === location.search) return false;

    return document.body.dataset.layout === 'site' || link.hasAttribute('data-prefetch');
}

/** The prefetched page for a GET, if there's a fresh one. */
function takePrefetched(url) {
    const hit = prefetched.get(url.href);
    prefetched.delete(url.href);

    return hit && Date.now() - hit.at < PREFETCH_FOR ? hit.page : null;
}

/**
 * @param {string|URL} url
 * @param {{ push?: boolean, method?: string, body?: FormData, fallback?: () => void }} options
 *   fallback runs when a non-GET request can't be shown in place (e.g. a 419
 *   or 500 page), so the browser can submit the form for real instead.
 */
export async function visit(url, { push = true, method = 'GET', body = null, fallback = null, keepInView = null, instant = false } = {}) {
    controller?.abort();
    const current = (controller = new AbortController());

    const target = new URL(url, location.href);
    const fullLoad = fallback ?? (() => location.assign(target));

    // Only show the progress bar if the request is noticeably slow, or straight away
    // for a click that should feel instant (the place tabs).
    const showLoading = setTimeout(() => (Alpine.store('nav').loading = true), instant ? 0 : 150);

    // Saving something can change any page, so pages fetched ahead are out of date.
    if (method !== 'GET') prefetched.clear();

    try {
        const ready = method === 'GET' ? await takePrefetched(target) : null;
        const response = ready ?? (await load(target, { method, body, signal: current.signal }));
        // A newer click started while this page was on its way.
        if (current !== controller) return;
        const doc = new DOMParser().parseFromString(response.html, 'text/html');

        // We ended up in another layout (e.g. logged out, or the session
        // expired and we got the login page), so load that page normally. A
        // GET or a redirect is safe to repeat as a GET; anything else isn't.
        // Also when the page comes with a newer build of the scripts and styles
        // (after an `npm run build` or a deploy), so an open tab doesn't keep running old code.
        if (!doc.querySelector('[data-swap]') || doc.body.dataset.layout !== document.body.dataset.layout || isNewBuild(doc)) {
            if (method === 'GET' || response.redirected) location.assign(response.url);
            else fullLoad();
            return;
        }

        const samePath = new URL(response.url).pathname === location.pathname;

        // Tabs and the like: note where the element is on screen, to put it back there.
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
        // Show the click took at once (styled by [data-pending]) and start the loading bar;
        // the fresh page clears it.
        link.setAttribute('data-pending', '');
        visit(link.href, { keepInView: link.dataset.keepScroll || null, instant: true });
    });

    // Fetch ahead: after a short rest of the pointer (not every link it crosses),
    // at once when a button goes down, on touch or on keyboard focus.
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
            // Filters: the loading bar starts at once, so a change is seen to be working.
            visit(formUrl(form), { instant: true });
            return;
        }

        // POST, with Laravel's _method field carrying PUT/DELETE. Laravel answers
        // with a redirect, which fetch follows, so we swap in the page it lands on.
        // getAttribute, not form.action: a field named "action" in the form would shadow the property.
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

// The built files in <head>; their names change with every build.
function assets(doc) {
    return [...doc.head.querySelectorAll('script[src], link[rel="stylesheet"]')]
        .map((el) => new URL(el.getAttribute('src') ?? el.getAttribute('href'), location.href).pathname)
        .filter((path) => path.includes('/build/'));
}

// A file the new page asks for that this tab doesn't have. Only that way round:
// this tab can have more, from code loaded on demand (the map adds its own styles).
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

// What can be dragged onto a page, grouped the way people look for things:
// Basic pieces, whole ready-made Sections, Columns, Media, the site's own Features
// (contact form, venue finder...), and this page's live parts.
// The classes come from resources/css/app.css and Tailwind, so blocks look like the rest of the site.
import { columnBlocks } from './columns';
import { icons } from './icons';

// Categories in the order they show. "open" is whether the group starts unfolded.
export const categories = {
    basic: { id: 'basic', label: 'Basic', order: 1, open: true },
    sections: { id: 'sections', label: 'Ready-made sections', order: 2, open: true },
    columns: { id: 'columns', label: 'Columns', order: 3, open: false },
    media: { id: 'media', label: 'Pictures, video and maps', order: 4, open: false },
    features: { id: 'features', label: 'Site features', order: 5, open: true },
    live: { id: 'live', label: 'This page’s parts', order: 6, open: true },
};

// [id, label, category, icon, content, extra block options]
const siteBlocks = [
    // Basic
    ['heading', 'Big heading', 'basic', 'pageTitle', `<h1 class="site-wrap pt-10 font-display text-5xl leading-[52px] font-bold text-court">Page heading</h1>`],
    ['subheading', 'Heading', 'basic', 'heading', `<h2 class="site-h2">Heading</h2>`],
    ['small-heading', 'Small heading', 'basic', 'smallHeading', `<h3 class="site-h3">Small heading</h3>`],
    ['paragraph', 'Text', 'basic', 'text', `<p class="text-lg leading-7">A paragraph of text. Double-click to change it.</p>`],
    ['list', 'List with ticks', 'basic', 'list', `<ul class="flex flex-col gap-3 text-lg">
        <li class="flex gap-3"><span class="font-bold text-gum-text">✓</span><span>First point</span></li>
        <li class="flex gap-3"><span class="font-bold text-gum-text">✓</span><span>Second point</span></li>
        <li class="flex gap-3"><span class="font-bold text-gum-text">✓</span><span>Third point</span></li>
    </ul>`],
    ['quote', 'Quote', 'basic', 'quote', `<blockquote class="border-l-4 border-ball pl-5 text-xl leading-8">“Words someone said, in their own voice.”<footer class="mt-2 text-base text-muted">Their name, their club</footer></blockquote>`],
    ['button', 'Blue button', 'basic', 'button', `<a href="/play" class="site-btn-primary min-h-14 px-6 text-lg">Find play near you</a>`],
    ['ball-button', 'Yellow button', 'basic', 'button', `<a href="/play" class="site-btn-ball min-h-14 px-6 text-lg">Find a game near you</a>`],
    ['outline-button', 'White button', 'basic', 'button', `<a href="/clubs" class="site-btn-outline min-h-14 px-6 text-lg">Browse clubs</a>`],
    ['picture', 'Picture', 'basic', 'picture', { type: 'image', classes: ['w-full', 'rounded-[20px]'], attributes: { alt: '' } }, { activate: true }],
    ['card', 'Card', 'basic', 'card', `<div class="site-card p-6"><h3 class="site-h3 text-court">Card title</h3><p class="mt-2 text-muted">A line or two about it.</p></div>`],
    ['divider', 'Divider', 'basic', 'divider', `<hr class="site-wrap my-8 border-line">`],
    ['spacer', 'Space', 'basic', 'space', `<div style="height:48px"></div>`],

    // Ready-made sections
    ['section', 'Plain section', 'sections', 'section', `<section class="site-wrap py-12"><h2 class="site-h2">Section heading</h2><p class="mt-3 text-lg leading-7">Write something here. Double-click any text to change it.</p></section>`],
    ['banner', 'Banner', 'sections', 'banner', `<section class="bg-navy text-white">
        <div class="site-wrap flex flex-col items-start gap-5 py-16 sm:py-20">
            <p class="font-bold tracking-wide text-ball uppercase">Pickleball near you</p>
            <h1 class="max-w-3xl font-display text-5xl leading-[52px] font-bold sm:text-6xl sm:leading-[64px]">Find a game, a club or a coach</h1>
            <p class="max-w-2xl text-lg leading-7 text-white/85">Every club, court and coach in one place, kept up to date.</p>
            <div class="flex flex-wrap gap-3"><a href="/play" class="site-btn-ball min-h-14 px-6 text-lg">Find play near you</a><a href="/clubs" class="site-btn-outline min-h-14 px-6 text-lg">Browse clubs</a></div>
        </div>
    </section>`],
    ['picture-text', 'Picture and text', 'sections', 'pictureText', `<section class="site-wrap py-12">
        <div class="pb-cols items-center gap-8">
            <div class="pb-col"><img class="w-full rounded-[20px]" alt=""></div>
            <div class="pb-col flex flex-col items-start gap-4">
                <h2 class="site-h2">A heading for this part</h2>
                <p class="text-lg leading-7 text-muted">Say what it’s about in a sentence or two. Double-click the picture to choose your own.</p>
                <a href="/play" class="site-btn-primary min-h-12 px-6">Find out more</a>
            </div>
        </div>
    </section>`],
    ['three-cards', 'Three cards', 'sections', 'cards', `<section class="site-wrap py-12">
        <h2 class="site-h2">Why play with us</h2>
        <div class="mt-6 grid gap-5 sm:grid-cols-3">
            <div class="site-card p-6"><h3 class="site-h3 text-court">Friendly sessions</h3><p class="mt-2 text-muted">New players welcome every week.</p></div>
            <div class="site-card p-6"><h3 class="site-h3 text-court">Coaching</h3><p class="mt-2 text-muted">Lessons for every level.</p></div>
            <div class="site-card p-6"><h3 class="site-h3 text-court">Gear to borrow</h3><p class="mt-2 text-muted">Paddles and balls at the court.</p></div>
        </div>
    </section>`],
    ['numbers', 'Numbers', 'sections', 'numbers', `<section class="site-wrap py-12">
        <div class="grid gap-6 text-center sm:grid-cols-3">
            <div class="site-card p-6"><p class="font-display text-5xl leading-[52px] font-bold text-court">180</p><p class="mt-1 text-muted">Clubs listed</p></div>
            <div class="site-card p-6"><p class="font-display text-5xl leading-[52px] font-bold text-court">600</p><p class="mt-1 text-muted">Weekly sessions</p></div>
            <div class="site-card p-6"><p class="font-display text-5xl leading-[52px] font-bold text-court">8</p><p class="mt-1 text-muted">States and territories</p></div>
        </div>
    </section>`],
    ['steps', 'Steps 1, 2, 3', 'sections', 'steps', `<section class="site-wrap py-12">
        <h2 class="site-h2">How it works</h2>
        <ol class="mt-6 grid gap-5 sm:grid-cols-3">
            <li class="flex flex-col gap-2"><span class="grid size-12 place-items-center rounded-full bg-court font-display text-2xl font-bold text-white">1</span><h3 class="site-h3">Find a session</h3><p class="text-muted">Search by suburb or postcode.</p></li>
            <li class="flex flex-col gap-2"><span class="grid size-12 place-items-center rounded-full bg-court font-display text-2xl font-bold text-white">2</span><h3 class="site-h3">Turn up</h3><p class="text-muted">Bring water and court shoes.</p></li>
            <li class="flex flex-col gap-2"><span class="grid size-12 place-items-center rounded-full bg-court font-display text-2xl font-bold text-white">3</span><h3 class="site-h3">Play</h3><p class="text-muted">Someone will show you the basics.</p></li>
        </ol>
    </section>`],
    ['call-to-action', 'Call to action', 'sections', 'callToAction', `<section class="site-wrap py-12">
        <div class="flex flex-col items-start gap-4 rounded-[20px] bg-court p-8 text-white sm:flex-row sm:items-center sm:justify-between sm:p-10">
            <div><p class="font-display text-3xl leading-9 font-bold">Ready to play?</p><p class="mt-1 text-lg text-white/85">Find a session near you this week.</p></div>
            <a href="/play" class="site-btn-ball min-h-14 shrink-0 px-6 text-lg">Find play near you</a>
        </div>
    </section>`],
    ['band', 'Dark band', 'sections', 'band', `<section class="site-wrap py-10"><div class="rounded-[20px] bg-navy p-8 text-white"><p class="font-display text-3xl leading-9 font-bold">A message that stands out</p><p class="mt-2 text-lg">Say a bit more here.</p></div></section>`],
    ['text-columns', 'Two columns of text', 'sections', 'textColumns', `<section class="site-wrap py-12">
        <div class="pb-cols gap-8">
            <div class="pb-col"><h2 class="site-h2">Left heading</h2><p class="mt-3 text-lg leading-7">Text for the left column.</p></div>
            <div class="pb-col"><h2 class="site-h2">Right heading</h2><p class="mt-3 text-lg leading-7">Text for the right column.</p></div>
        </div>
    </section>`],
    ['testimonial', 'What people say', 'sections', 'quote', `<section class="site-wrap py-12">
        <figure class="site-card mx-auto max-w-3xl p-8 text-center">
            <blockquote class="text-2xl leading-9">“A sentence from a player about why they love coming along.”</blockquote>
            <figcaption class="mt-4 font-bold">Their name <span class="font-normal text-muted">· their club</span></figcaption>
        </figure>
    </section>`],
];

// grapesjs-blocks-basic adds these; we give them our names, icons and groups.
// (Its columns are replaced by our own, which can be any width: see columns.js.)
const basicPlugin = {
    video: ['Video (YouTube or Vimeo)', 'media', 'video'],
    map: ['Google map', 'media', 'map'],
};
export const basicPluginBlocks = Object.keys(basicPlugin);

export function addBlocks(editor, live, features) {
    for (const [id, label, category, icon, content, extra = {}] of siteBlocks) {
        editor.Blocks.add(`site-${id}`, { label, category: categories[category], media: icons[icon], content, ...extra });
    }
    for (const { id, ...block } of columnBlocks) {
        editor.Blocks.add(id, { ...block, category: categories.columns, select: true });
    }
    for (const feature of features) {
        const values = Object.fromEntries(feature.settings.map((setting) => [setting.name, setting.default ?? '']));
        editor.Blocks.add(`feature-${feature.name}`, {
            label: feature.label,
            category: categories.features,
            media: icons[feature.name] ?? icons.feature,
            attributes: { title: feature.about },
            content: { type: 'feature', code: featureCode(feature.name, values) },
            // Dropped, it's selected, so its settings open straight away.
            select: true,
        });
    }
    for (const [name, block] of Object.entries(live)) {
        editor.Blocks.add(`live-${name}`, {
            label: block.label,
            category: categories.live,
            media: icons.live,
            attributes: { title: block.live ? `Shows ${block.live}` : 'A part of this page' },
            content: { type: 'live-block', block: name },
        });
    }
}

/** Called once the basic plugin has added its blocks. */
export function tidyPluginBlocks(editor) {
    for (const [id, [label, category, icon]] of Object.entries(basicPlugin)) {
        editor.Blocks.get(id)?.set({ label, category: categories[category], media: icons[icon] });
    }
    // The panel draws groups in the order of their first block, so sort the blocks by group
    // (a stable sort: blocks keep their order within a group).
    const blocks = editor.Blocks.getAll();
    blocks.comparator = (block) => {
        const group = block.get('category');

        return (group?.get ? group.get('order') : group?.order) ?? 99;
    };
    blocks.sort();
}

// ---- Site features: shortcodes as blocks with settings ------------------------------------

export const featureCode = (name, values) => `[${name}${Object.entries(values)
    .filter(([, value]) => value !== '' && value !== null && value !== undefined)
    .map(([key, value]) => ` ${key}="${String(value).replace(/["\]]/g, '')}"`)
    .join('')}]`;

const parseCode = (code) => {
    const match = /^\[([a-z-]+)(.*)\]$/s.exec((code ?? '').trim());
    if (!match) return null;
    const values = {};
    for (const [, key, value] of match[2].matchAll(/([a-z_]+)\s*=\s*"([^"]*)"/g)) values[key] = value;

    return { name: match[1], values };
};

const escapeHtml = (text) => String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

/**
 * A site feature on the page: saved as <div data-feature="contact-form">[contact-form id="contact"]</div>,
 * which the server swaps for the real thing (App\Support\Articles\Shortcodes). In the editor it shows
 * the real thing too, and its settings (which form, which level...) are in the Settings tab.
 */
export function featureType(editor, features, previewUrl) {
    const byName = Object.fromEntries(features.map((feature) => [feature.name, feature]));
    const previews = new Map();
    const preview = (code) => {
        if (!previews.has(code)) {
            previews.set(code, fetch(`${previewUrl}?code=${encodeURIComponent(code)}`, { credentials: 'same-origin', headers: { Accept: 'text/html' } })
                .then((response) => (response.ok ? response.text() : ''))
                .catch(() => ''));
        }

        return previews.get(code);
    };

    editor.Components.addType('feature', {
        isComponent: (el) => (el?.dataset?.feature ? { type: 'feature', code: el.textContent.trim(), components: [] } : false),
        model: {
            defaults: {
                code: '',
                droppable: false,
                editable: false,
                traits: [],
            },
            init() {
                const parsed = parseCode(this.get('code'));
                const feature = byName[parsed?.name];
                this.set('name', `Feature: ${feature?.label ?? parsed?.name ?? 'unknown'}`);
                if (!feature) return;

                // Each setting is a property the Settings tab changes; any change rebuilds the code.
                for (const setting of feature.settings) {
                    this.set(`setting_${setting.name}`, parsed.values[setting.name] ?? '', { silent: true });
                    this.on(`change:setting_${setting.name}`, () => this.set('code', featureCode(feature.name, Object.fromEntries(
                        feature.settings.map((other) => [other.name, this.get(`setting_${other.name}`)]),
                    ))));
                }
                this.set('traits', feature.settings.map((setting) => setting.type === 'select'
                    ? { type: 'select', name: `setting_${setting.name}`, label: setting.label, changeProp: true, options: Object.entries(setting.options ?? {}).map(([id, label]) => ({ id, label })) }
                    : { type: 'text', name: `setting_${setting.name}`, label: setting.label, changeProp: true }));
            },
            toHTML() {
                const parsed = parseCode(this.get('code'));

                return parsed ? `<div data-feature="${parsed.name}">${escapeHtml(this.get('code'))}</div>` : '';
            },
        },
        view: {
            init() {
                this.listenTo(this.model, 'change:code', this.onRender);
            },
            onRender() {
                const code = this.model.get('code');
                const feature = byName[parseCode(code)?.name];
                const label = escapeHtml(feature?.label ?? 'Feature');
                this.el.innerHTML = `<span class="pb-live-badge">${label} · click, then Settings to change it</span><div class="pb-feature-body"><p class="pb-live-empty">Loading ${label.toLowerCase()}…</p></div>`;
                const body = this.el.querySelector('.pb-feature-body');

                if (!feature) {
                    body.innerHTML = '<p class="pb-live-empty">This feature is switched off in Article studio › Settings, so it shows nothing. You can delete it.</p>';

                    return;
                }
                preview(code).then((html) => {
                    if (this.model.get('code') === code) {
                        body.innerHTML = html.trim() || '<p class="pb-live-empty">Nothing to show with these settings. Pick another option in Settings.</p>';
                    }
                });
            },
        },
    });
}

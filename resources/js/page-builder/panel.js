// The builder's side panel, made for people who've never used a page builder:
// tabs with words under the icons, a search above the blocks, and the right tab opening by itself
// when something on the page is clicked (Settings for links, pictures and features; Design for the rest).
import { icons } from './icons';
import { showRealValues } from './real-values';

// The site's colours first in every colour picker, so pages stay on brand.
export const palette = ['#0f1b2d', '#1f4fa3', '#163b7a', '#e6eefb', '#ffc93c', '#fff4d1', '#5dc293', '#e3f4eb', '#4a5872', '#f5f8fc', '#ffffff'];

// Fewer, plainer design controls than GrapesJS shows by default. The four-sided ones are detached:
// changing one side saves only that side, so the others keep the site's own (responsive) values.
export const styleSectors = [
    { id: 'text', name: 'Text', open: true, properties: [
        { extend: 'font-size', label: 'Size' },
        { extend: 'font-weight', label: 'Thickness' },
        { extend: 'color', label: 'Colour' },
        { extend: 'text-align', label: 'Line up' },
        { extend: 'line-height', label: 'Line spacing' },
        { extend: 'letter-spacing', label: 'Letter spacing' },
    ] },
    { id: 'background', name: 'Background', open: false, properties: [
        { extend: 'background-color', label: 'Colour' },
        { extend: 'background', label: 'Picture' },
    ] },
    { id: 'spacing', name: 'Spacing', open: false, properties: [
        { extend: 'padding', label: 'Space inside', detached: true },
        { extend: 'margin', label: 'Space outside', detached: true },
    ] },
    { id: 'size', name: 'Size', open: false, properties: [
        { extend: 'width', label: 'Width' },
        { extend: 'max-width', label: 'No wider than' },
        { extend: 'min-height', label: 'At least this tall' },
    ] },
    { id: 'border', name: 'Corners, border and shadow', open: false, properties: [
        { extend: 'border-radius', label: 'Round corners', detached: true },
        { extend: 'border', label: 'Border', detached: true },
        { extend: 'box-shadow', label: 'Shadow' },
    ] },
    { id: 'arrange', name: 'Arrange what’s inside', open: false, properties: [
        { extend: 'display', label: 'Show as' },
        { extend: 'flex-direction', label: 'Direction' },
        { extend: 'justify-content', label: 'Spread' },
        { extend: 'align-items', label: 'Line up' },
        { property: 'gap', label: 'Gap between', type: 'number', units: ['px', 'rem'], default: '0', min: 0 },
    ] },
    { id: 'effects', name: 'Effects', open: false, properties: [
        { extend: 'opacity', label: 'See-through' },
    ] },
];

const tabs = {
    'open-blocks': ['Add', 'Add blocks: click one to add it, or drag it onto the page'],
    'open-sm': ['Design', 'Design: colours, sizes and spacing of what you clicked'],
    'open-tm': ['Settings', 'Settings: links, picture descriptions and feature options'],
    'open-layers': ['Layers', 'Layers: everything on the page, in order'],
};

const options = {
    'sw-visibility': 'Show the outline of every box',
    preview: 'Preview without the editor',
    fullscreen: 'Full screen',
    'export-template': 'See the code',
};

/** Words under the tab icons and plain tooltips on the top buttons. */
function labelButtons(editor) {
    for (const [id, [label, title]] of Object.entries(tabs)) {
        editor.Panels.getButton('views', id)?.set('attributes', { title, 'data-label': label });
    }
    for (const [id, title] of Object.entries(options)) {
        editor.Panels.getButton('options', id)?.set('attributes', { title });
    }
}

/** A search box above the blocks: type "button" or "form" and only matching blocks show. */
function blockSearch(editor) {
    const box = document.createElement('div');
    box.className = 'pb-search';
    box.innerHTML = `<label class="pb-search-field">${icons.search}<input type="search" placeholder="Search blocks" aria-label="Search blocks"></label>
        <p class="pb-search-tip">Click a block to add it after what you’ve selected, or drag it to any spot on the page. Double-click text to change it.</p>
        <p class="pb-search-none" hidden>No blocks match. Try another word.</p>`;
    const input = box.querySelector('input');
    const none = box.querySelector('.pb-search-none');

    const filter = () => {
        const words = input.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        const all = editor.Blocks.getAll();
        if (!words.length) {
            editor.Blocks.render();
            none.hidden = true;

            return;
        }
        const found = all.filter((block) => {
            const category = block.get('category');
            const text = `${block.get('label')} ${typeof category === 'object' ? category?.label : category ?? ''} ${block.get('attributes')?.title ?? ''}`.toLowerCase();

            return words.every((word) => text.includes(word));
        });
        // Every group with a match is unfolded, so nothing found is hidden away.
        editor.Blocks.getCategories().forEach((category) => category.set('open', true));
        editor.Blocks.render(found);
        none.hidden = found.length > 0;
    };
    input.addEventListener('input', filter);
    // Escape clears the search; the editor's own shortcuts stay out of the box.
    input.addEventListener('keydown', (event) => {
        event.stopPropagation();
        if (event.key === 'Escape') {
            input.value = '';
            filter();
        }
    });

    const place = () => {
        const list = editor.Blocks.getContainer();
        if (list && !box.isConnected) list.parentNode.insertBefore(box, list);
        box.hidden = false;
    };
    editor.on('run:open-blocks', place);
    editor.on('stop:open-blocks', () => (box.hidden = true));
    place();
}

/** Clicking something on the page opens the tab you'd want for it, the way WordPress builders do. */
function openTheRightTab(editor, more = []) {
    const settingsFirst = ['link', 'image', 'feature', 'video', 'map', 'columns', 'column', ...more];
    editor.on('component:selected', (component) => {
        // Live parts have nothing to design or set: their toolbar has "Edit this part" instead.
        if (!component || ['wrapper', 'live-block'].includes(component.get('type'))) return;
        const tab = settingsFirst.includes(component.get('type')) ? 'open-tm' : 'open-sm';
        editor.Panels.getButton('views', tab)?.set('active', true);
    });
}

/** Plain names for the settings GrapesJS gives links and pictures. */
export function friendlierTraits(editor) {
    editor.Components.addType('link', {
        model: {
            defaults: {
                traits: [
                    { name: 'href', label: 'Goes to', placeholder: '/play or https://…' },
                    { type: 'select', name: 'target', label: 'Opens in', options: [{ id: '', label: 'The same tab' }, { id: '_blank', label: 'A new tab' }] },
                ],
            },
        },
    });
    editor.Components.addType('image', {
        model: {
            defaults: {
                traits: [{ name: 'alt', label: 'Describe the picture', placeholder: 'For people who can’t see it, and for search' }],
            },
        },
    });
}

/** settingsFirst: more component types that open on the Settings tab (the email builder's own). */
export function setUpPanel(editor, { settingsFirst = [] } = {}) {
    labelButtons(editor);
    blockSearch(editor);
    openTheRightTab(editor, settingsFirst);
    showRealValues(editor);
}

// GrapesJS's own wording, in plain words (and without "eg." placeholders).
export const messages = {
    assetManager: {
        addButton: 'Add from a web address',
        inputPlh: 'Paste a picture’s web address',
        modalTitle: 'Choose a picture',
        uploadTitle: 'Drop pictures here, or click to choose them from your computer',
    },
    domComponents: {
        names: { columns: 'Columns', column: 'Column', '': 'Box', wrapper: 'Page', text: 'Text', image: 'Picture', video: 'Video', link: 'Link', map: 'Map', row: 'Row', cell: 'Column', label: 'Label' },
    },
    panels: {
        buttons: {
            titles: {
                preview: options.preview,
                fullscreen: options.fullscreen,
                'sw-visibility': options['sw-visibility'],
                'export-template': options['export-template'],
                ...Object.fromEntries(Object.entries(tabs).map(([id, [, title]]) => [id, title])),
            },
        },
    },
    styleManager: {
        empty: 'Click something on the page to change how it looks.',
        properties: {
            'box-shadow-h': 'Across', 'box-shadow-v': 'Down', 'box-shadow-blur': 'Blur', 'box-shadow-spread': 'Spread', 'box-shadow-color': 'Colour', 'box-shadow-type': 'Inside or outside',
            'margin-top-sub': 'Top', 'margin-right-sub': 'Right', 'margin-bottom-sub': 'Bottom', 'margin-left-sub': 'Left',
            'padding-top-sub': 'Top', 'padding-right-sub': 'Right', 'padding-bottom-sub': 'Bottom', 'padding-left-sub': 'Left',
            'border-width-sub': 'Thickness', 'border-style-sub': 'Style', 'border-color-sub': 'Colour',
            'border-top-left-radius-sub': 'Top left', 'border-top-right-radius-sub': 'Top right', 'border-bottom-right-radius-sub': 'Bottom right', 'border-bottom-left-radius-sub': 'Bottom left',
            'background-image-sub': 'Picture', 'background-repeat-sub': 'Repeat', 'background-position-sub': 'Position', 'background-attachment-sub': 'When scrolling', 'background-size-sub': 'Size',
        },
    },
    traitManager: {
        empty: 'Click something on the page to see its settings.',
        label: 'Settings for what you clicked',
        traits: {
            labels: { id: 'Id', title: 'Tooltip', href: 'Goes to', alt: 'Describe the picture', target: 'Opens in' },
            attributes: {
                id: { placeholder: '' },
                title: { placeholder: 'Shows when the mouse rests on it' },
                alt: { placeholder: 'For people who can’t see it, and for search' },
                href: { placeholder: '/play or https://…' },
                // GrapesJS's own video and map settings come with "eg." hints.
                address: { placeholder: 'A street address or place name' },
                src: { placeholder: 'The video file’s web address' },
                poster: { placeholder: 'A picture’s web address, shown before it plays' },
                videoId: { placeholder: 'The code at the end of the video’s web address' },
                color: { placeholder: 'A six-letter colour code: 1F4FA3 is the site’s blue' },
            },
            options: { target: { false: 'The same tab', _blank: 'A new tab' } },
        },
    },
};

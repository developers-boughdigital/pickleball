// The drag and drop page builder (Content > Pages > Build), using GrapesJS.
//
// A page is made of the editor's own content (sections, columns, text, pictures...) plus
// "live blocks": parts of the real page, such as this week's sessions or the state map,
// that the server fills in on every visit. In the saved HTML a live block is only
// <div data-live-block="name"></div>; see app/Support/PageBuilder/Layout.php.
import grapesjs from 'grapesjs';
import 'grapesjs/dist/css/grapes.min.css';
import '../css/page-builder.css';
import basicBlocks from 'grapesjs-blocks-basic';
import { addBlocks, basicPluginBlocks, categories, featureType, tidyPluginBlocks } from './page-builder/blocks';
import { addSections } from './page-builder/add-section';
import { columnsType } from './page-builder/columns';
import { friendlierTraits, messages, palette, setUpPanel, styleSectors } from './page-builder/panel';

const config = JSON.parse(document.getElementById('builder-config').textContent);
const csrf = document.querySelector('meta[name="csrf-token"]').content;
const statusBar = document.querySelector('[data-status]');

let statusTimer;
const say = (message, { error = false, stay = false } = {}) => {
    clearTimeout(statusTimer);
    statusBar.textContent = message;
    statusBar.classList.remove('hidden');
    statusBar.classList.toggle('bg-court', !error);
    statusBar.classList.toggle('bg-[#b42318]', error);
    if (!stay) statusTimer = setTimeout(() => statusBar.classList.add('hidden'), 5000);
};

const escapeHtml = (text) => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

// Marker text comes HTML-escaped from Blade ("Club Night &amp; more").
const decode = (html) => new DOMParser().parseFromString(html, 'text/html').documentElement.textContent;

// The page marks its movable parts <!--block:name|Label|what it depends on-->...<!--/block:name-->.
// Opening the real page with ?builder=blocks keeps the marks, so each live block shows real content here.
async function readLiveBlocks() {
    if (!config.blocksUrl) return {};

    try {
        const response = await fetch(config.blocksUrl, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
        if (!response.ok) throw new Error(`The page answered ${response.status}.`);

        const html = await response.text();
        const blocks = {};
        for (const [, name, about, content] of html.matchAll(/<!--block:([a-z0-9][a-z0-9.-]*)\|(.*?)-->([\s\S]*?)<!--\/block:\1-->/g)) {
            const [label, live = null] = decode(about).split('|');
            blocks[name] = { label, live, html: content };
        }

        return blocks;
    } catch (error) {
        say(`Couldn’t load the live blocks from the page (${error.message}). They still work on the site.`, { error: true, stay: true });

        return {};
    }
}

// A new page starts with one plain section to write in.
const firstSection = `<section class="site-wrap py-12"><h2 class="site-h2">Section heading</h2><p class="mt-3 text-lg leading-7">Write something here. Double-click any text to change it, or use “Add a section” for more.</p></section>`;

const canvasCss = `
    body { background: #f5f8fc; color: #0f1b2d; font-family: 'Atkinson Hyperlegible', ui-sans-serif, system-ui, sans-serif; }
    [data-gjs-type="live-block"] { position: relative; min-height: 56px; outline: 2px dashed #9db8ea; outline-offset: -2px; }
    [data-gjs-type="live-block"] > * { pointer-events: none; }
    .pb-live-badge { position: absolute; z-index: 30; top: 8px; left: 8px; padding: 6px 8px; border-radius: 6px; background: #1f4fa3; color: #fff; font: 700 12px/1 sans-serif; }
    .pb-live-empty { padding: 32px 16px 16px; color: #4a5872; }
    [data-gjs-type="feature"] { position: relative; min-height: 56px; outline: 2px dashed #5dc293; outline-offset: -2px; }
    [data-gjs-type="feature"] .pb-live-badge { background: #1e6b49; }
    [data-gjs-type="feature"] .pb-feature-body { padding-top: 28px; }
    [data-gjs-type="feature"] .pb-feature-body * { pointer-events: none; }
    .pb-col { min-height: 72px; outline: 1px dashed #b9c8e0; outline-offset: 4px; }
`;

// What the page's own code needs and the saved layout won't keep: Alpine attributes
// (the server strips them anyway) and links to this server written out in full.
function editableCopy(html) {
    const doc = new DOMParser().parseFromString(`<body>${html.split(location.origin).join('')}</body>`, 'text/html');
    // x-cloak marks what's hidden until the page's code shows it ("Nothing at this level"...).
    // Without that code it would always show, so it's left out of the copy.
    doc.body.querySelectorAll('[x-cloak]').forEach((element) => element.remove());
    doc.body.querySelectorAll('*').forEach((element) => {
        [...element.attributes].filter((attribute) => /^(x-|@|:)/.test(attribute.name)).forEach((attribute) => element.removeAttribute(attribute.name));
    });

    return doc.body.innerHTML.trim() || '<p>Write something here.</p>';
}

// Turns a live block into ordinary content the editor can change: every heading, picture and button.
function unlock(editor, component, live) {
    const block = live[component.get('block')];

    if (config.shared) {
        say(`This layout is shared: ${config.sharedNote} Its parts can be moved or removed, and you can add your own blocks around them. To change their wording, use the Wording section in Content › Pages.`, { stay: true });

        return;
    }
    if (!block) {
        say('This part isn’t on the page any more, so there’s nothing to edit. You can delete it.', { error: true });

        return;
    }
    if (block.live && !confirm(`“${block.label}” shows ${block.live}.\n\nEditing it makes a fixed copy: that part stops updating or working on its own. You can drag the live version back in from “Live blocks” at any time.\n\nEdit it anyway?`)) {
        return;
    }

    const [first] = component.replaceWith(editableCopy(block.html));
    if (first) editor.select(first);
    say(`“${block.label}” is now yours to edit. Click any text, picture or button to change it.`);
}

function liveBlockType(editor, live) {
    const defaultModel = editor.Components.getType('default').model;

    editor.Commands.add('live-block:unlock', (ed) => {
        const selected = ed.getSelected();
        if (selected?.get('type') === 'live-block') unlock(ed, selected, live);
    });

    editor.Components.addType('live-block', {
        isComponent: (el) => (el?.dataset?.liveBlock ? { type: 'live-block', block: el.dataset.liveBlock } : false),
        model: {
            defaults: {
                block: '',
                droppable: false,
                editable: false,
                stylable: false,
                // The same part twice would repeat its ids and forms on the page.
                copyable: false,
                traits: [],
            },
            init() {
                this.set('name', `Live: ${live[this.get('block')]?.label ?? this.get('block')}`);
            },
            // The usual move and delete buttons, with "Edit this part" in front.
            initToolbar() {
                defaultModel.prototype.initToolbar.call(this);
                const toolbar = this.get('toolbar');
                if (!config.shared && !toolbar.some((button) => button.command === 'live-block:unlock')) {
                    toolbar.unshift({ label: '<span class="pb-toolbar-text">Edit this part</span>', command: 'live-block:unlock' });
                }
            },
            toHTML() {
                return `<div data-live-block="${this.get('block')}"></div>`;
            },
        },
        view: {
            events: {
                dblclick: 'unlock',
            },
            unlock() {
                unlock(editor, this.model, live);
            },
            onRender() {
                const block = live[this.model.get('block')];
                const label = escapeHtml(block?.label ?? this.model.get('block'));
                const hint = config.shared ? 'shared layout' : 'double-click to edit';
                const body = block
                    ? block.html.trim() || '<p class="pb-live-empty">Nothing to show here right now. It appears on the page when there is.</p>'
                    : '<p class="pb-live-empty">This part isn’t on the page any more. You can delete this block.</p>';
                this.el.innerHTML = `<span class="pb-live-badge">Live · ${label} · ${hint}</span>${body}`;
            },
        },
    });

    // Each live block once per page. Watched from when the editor is ready, not while it loads the page.
    editor.onReady(() => editor.on('component:add', (component) => {
        if (component.get('type') !== 'live-block') return;
        const same = editor.getWrapper().findType('live-block').filter((other) => other.get('block') === component.get('block'));
        if (same.length > 1) {
            setTimeout(() => component.remove(), 0);
            say('That live block is already on the page. Drag the one that’s there instead.', { error: true });
        }
    }));
}

async function upload(event) {
    const files = event.dataTransfer ? event.dataTransfer.files : event.target.files;

    for (const file of files) {
        const form = new FormData();
        form.append('image', file);
        const response = await fetch(config.uploadUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, body: form });
        const answer = await response.json().catch(() => ({}));

        if (response.ok) {
            window.pageBuilder.AssetManager.add(answer.data);
        } else {
            say(answer.message ?? answer.errors?.image?.[0] ?? 'That picture couldn’t be uploaded.', { error: true });
        }
    }
}

async function start() {
    const live = await readLiveBlocks();
    const liveNames = Object.keys(live);
    document.getElementById('builder').innerHTML = '';

    // A first visit starts from the page as it is today: its live blocks in page order.
    const firstLayout = config.isNewPage
        ? firstSection
        : liveNames.map((name) => ({ type: 'live-block', block: name }));

    const editor = grapesjs.init({
        container: '#builder',
        height: '100%',
        storageManager: false,
        undoManager: { trackSelection: false },
        ...(config.project ? { projectData: config.project } : { components: firstLayout }),
        // Clicking a block adds it, as well as dragging (page-builder/add-section.js).
        blockManager: { appendOnClick: (block) => sections?.insert(block) },
        plugins: [
            (editor) => liveBlockType(editor, live),
            columnsType,
            (editor) => featureType(editor, config.features ?? [], config.previewUrl),
            friendlierTraits,
            (editor) => addBlocks(editor, live, config.features ?? []),
            basicBlocks,
        ],
        // The header bar has its own Desktop / Tablet / Phone buttons.
        showDevices: false,
        // Only the columns, video and map: our own Basic blocks cover text, links and pictures.
        pluginsOpts: { [basicBlocks]: { flexGrid: true, blocks: basicPluginBlocks, category: categories.columns } },
        // Design changes go on what was clicked, not on every element sharing its class.
        selectorManager: { componentFirst: true },
        styleManager: { sectors: styleSectors },
        colorPicker: { showPalette: true, palette: [palette], preferredFormat: 'hex', showInput: true },
        i18n: { messagesAdd: { en: messages } },
        canvas: { styles: config.canvasStyles },
        canvasCss,
        // GrapesJS adds "* { box-sizing } body { margin: 0 }" to its output by default; the site has its own.
        protectedCss: '',
        deviceManager: {
            devices: [
                { id: 'Desktop', name: 'Desktop', width: '' },
                { id: 'Tablet', name: 'Tablet', width: '768px', widthMedia: '1024px' },
                { id: 'Mobile portrait', name: 'Phone', width: '390px', widthMedia: '640px' },
            ],
        },
        assetManager: { uploadFile: upload, autoAdd: false },
    });
    window.pageBuilder = editor;

    let sections;
    let dirty = false;
    editor.on('load', () => {
        tidyPluginBlocks(editor);
        editor.Blocks.render();
        editor.Panels.getButton('views', 'open-blocks')?.set('active', true);
        setUpPanel(editor);
        sections = addSections(editor, { canEdit: config.canEdit, say });
        editor.on('update', () => (dirty = true));
    });
    window.addEventListener('beforeunload', (event) => {
        if (dirty && config.canEdit) event.preventDefault();
    });

    async function save(publish = false) {
        const response = await fetch(config.saveUrl, {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
                project: editor.getProjectData(),
                html: editor.getWrapper().getInnerHTML(),
                css: editor.getCss({ avoidProtected: true }),
                publish,
            }),
        });
        const answer = await response.json().catch(() => ({}));

        if (!response.ok) {
            say(answer.message ?? 'Couldn’t save. Check you’re still signed in and try again.', { error: true, stay: true });

            return false;
        }

        dirty = false;
        say(answer.message);

        return true;
    }

    document.querySelector('[data-save]')?.addEventListener('click', () => save());
    document.querySelector('[data-publish]')?.addEventListener('click', () => {
        if (confirm('Publish this layout? Visitors see it straight away.')) save(true);
    });

    // The preview shows the saved draft, so save first. The tab opens now, before the save,
    // or the browser would block it as a pop-up.
    document.querySelector('[data-preview]')?.addEventListener('click', async (event) => {
        if (!dirty || !config.canEdit) return;
        event.preventDefault();
        const tab = window.open('about:blank', '_blank');
        if (await save()) tab.location = event.currentTarget.href;
        else tab.close();
    });

    document.querySelectorAll('[data-device]').forEach((button) => button.addEventListener('click', () => {
        editor.setDevice(button.dataset.device);
        document.querySelectorAll('[data-device]').forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
    }));
    document.querySelectorAll('[data-command]').forEach((button) => button.addEventListener('click', () => editor.runCommand(button.dataset.command)));
}

document.querySelectorAll('form[data-confirm]').forEach((form) => form.addEventListener('submit', (event) => {
    if (!confirm(form.dataset.confirm)) event.preventDefault();
}));

start();

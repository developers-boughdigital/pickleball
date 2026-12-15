// The drag and drop email builder (Contact > Email templates), using GrapesJS like the page builder.
//
// An email is a grey page holding a white sheet, 600px wide, with sections in it. Each section is a
// one-row table and its columns are the cells: email apps keep tables together where they mangle
// newer layouts. On phones the columns go one under another. The look shared by every email is
// resources/css/email-base.css; App\Support\Email\EmailDesign fills in the tags and inlines the
// styles when an email is sent.
import grapesjs from 'grapesjs';
import 'grapesjs/dist/css/grapes.min.css';
import '../css/page-builder.css';
import baseCss from '../css/email-base.css?raw';
import { dragLines, emailBlocks, emailTypes, insertBlock } from './email-builder/parts';
import { messages, palette, setUpPanel } from './page-builder/panel';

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
    if (!stay) statusTimer = setTimeout(() => statusBar.classList.add('hidden'), 6000);
};

const escapeHtml = (text) => String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

// Fonts every email app has. A web font would show as one of these in Outlook and Gmail anyway.
const fonts = [
    ['Arial, Helvetica, sans-serif', 'Arial'],
    ['Verdana, Geneva, sans-serif', 'Verdana'],
    ['Tahoma, Geneva, sans-serif', 'Tahoma'],
    ["'Trebuchet MS', Helvetica, sans-serif", 'Trebuchet'],
    ['Georgia, serif', 'Georgia'],
    ["'Times New Roman', Times, serif", 'Times New Roman'],
    ["'Courier New', Courier, monospace", 'Courier'],
];

// Only what email apps understand: no flex, shadows or see-through effects.
const styleSectors = [
    { id: 'text', name: 'Text', open: true, properties: [
        { extend: 'font-family', label: 'Font', options: fonts.map(([id, label]) => ({ id, label })) },
        { extend: 'font-size', label: 'Size' },
        { extend: 'font-weight', label: 'Thickness' },
        { extend: 'color', label: 'Colour' },
        { extend: 'text-align', label: 'Line up' },
        { extend: 'line-height', label: 'Line spacing' },
        { extend: 'letter-spacing', label: 'Letter spacing' },
        { extend: 'text-decoration', label: 'Underline' },
    ] },
    { id: 'background', name: 'Background', open: false, properties: [
        { extend: 'background-color', label: 'Colour' },
    ] },
    { id: 'spacing', name: 'Spacing', open: false, properties: [
        { extend: 'padding', label: 'Space inside', detached: true },
        { extend: 'margin', label: 'Space outside', detached: true },
    ] },
    { id: 'size', name: 'Size', open: false, properties: [
        { extend: 'width', label: 'Width' },
        { extend: 'max-width', label: 'No wider than' },
        { extend: 'height', label: 'Height' },
    ] },
    { id: 'border', name: 'Corners and border', open: false, properties: [
        { extend: 'border-radius', label: 'Round corners', detached: true },
        { extend: 'border', label: 'Border', detached: true },
    ] },
];

// Editor-only help in the canvas: the base look, outlines for columns, and a badge on tags.
const canvasCss = `
    ${baseCss}
    body { margin: 0; background: #f4f6f8; }
    .em-page { min-height: 100vh; box-sizing: border-box; }
    .em-col { outline: 1px dashed #c9d5e8; outline-offset: -1px; }
    .em-col:empty { height: 64px; }
    .em-tag { position: relative; padding-top: 30px; outline: 2px dashed #5dc293; outline-offset: 2px; }
    .em-tag > * { pointer-events: none; }
    .em-tag-badge { position: absolute; top: 4px; left: 4px; padding: 5px 8px; border-radius: 6px; background: #1e6b49; color: #fff; font: 700 12px/1 sans-serif; }
    .em-sheet:empty::after { content: 'Add a section from the left to start.'; display: block; padding: 48px 24px; color: #4a5872; text-align: center; font: 16px/24px sans-serif; }
`;

// The text toolbar's "Insert a tag" list.
function tagPicker(editor) {
    const options = Object.entries(config.tags)
        .filter(([tag]) => !['[all-fields]', '[email-text]'].includes(tag))
        .map(([tag, meaning]) => `<option value="${escapeHtml(tag)}">${escapeHtml(tag)} · ${escapeHtml(meaning)}</option>`)
        .join('');

    editor.RichTextEditor.add('tags', {
        icon: `<select class="pb-rte-tags" title="Swapped for the real answer when the email is sent"><option value="">Insert a tag</option>${options}</select>`,
        event: 'change',
        result: (rte, action) => {
            const select = action.btn.querySelector('select');
            if (select.value) rte.insertHTML(select.value);
            select.value = '';
        },
    });
}

/** A list of the tags under the blocks: clicking one puts it where you're typing. */
function tagList(editor) {
    const box = document.createElement('div');
    box.className = 'pb-tag-list';
    box.innerHTML = `<p class="pb-tag-list-title">Tags</p>
        <p class="pb-search-tip">Double-click some text, then click a tag to put it there. Each is swapped for the real answer when the email is sent.</p>
        <ul>${Object.entries(config.tags).map(([tag, meaning]) => `<li><button type="button" data-tag="${escapeHtml(tag)}">${escapeHtml(tag)}</button><span>${escapeHtml(meaning)}</span></li>`).join('')}</ul>`;
    box.addEventListener('mousedown', (event) => event.target.closest('[data-tag]') && event.preventDefault());
    box.addEventListener('click', (event) => {
        const tag = event.target.closest('[data-tag]')?.dataset.tag;
        if (!tag) return;
        const rte = editor.RichTextEditor.globalRte;
        if (editor.getEditing() && rte) {
            rte.insertHTML(tag);
        } else {
            navigator.clipboard?.writeText(tag);
            say(`Copied ${tag}. Double-click some text and paste it, or click the tag while you’re typing.`);
        }
    });

    const place = () => {
        const list = editor.Blocks.getContainer();
        if (list && !box.isConnected) list.parentNode.appendChild(box);
        box.hidden = false;
    };
    editor.on('run:open-blocks', place);
    editor.on('stop:open-blocks', () => (box.hidden = true));
    place();
}

async function upload(event) {
    const files = event.dataTransfer ? event.dataTransfer.files : event.target.files;

    for (const file of files) {
        const form = new FormData();
        form.append('image', file);
        const response = await fetch(config.uploadUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, body: form });
        const answer = await response.json().catch(() => ({}));

        if (response.ok) {
            window.emailBuilder.AssetManager.add(answer.data);
        } else {
            say(answer.message ?? answer.errors?.image?.[0] ?? 'That picture couldn’t be uploaded.', { error: true });
        }
    }
}

document.getElementById('builder').innerHTML = '';
const editor = grapesjs.init({
    container: '#builder',
    height: '100%',
    storageManager: false,
    undoManager: { trackSelection: false },
    ...(config.project ? { projectData: config.project } : { components: config.html, style: config.css ?? '' }),
    blockManager: { appendOnClick: (block) => insertBlock(editor, block, say) },
    plugins: [(ed) => emailTypes(ed, { answers: config.answers, formText: config.formText, siteLogo: config.siteLogo })],
    showDevices: false,
    selectorManager: { componentFirst: true },
    styleManager: { sectors: styleSectors },
    colorPicker: { showPalette: true, palette: [palette], preferredFormat: 'hex', showInput: true },
    i18n: { messagesAdd: { en: {
        ...messages,
        domComponents: { names: { ...messages.domComponents.names, wrapper: 'Email', 'em-page': 'Email background', 'em-sheet': 'Email', 'em-section': 'Section', 'em-col': 'Column' } },
        styleManager: { ...messages.styleManager, empty: 'Click something in the email to change how it looks.' },
        traitManager: { ...messages.traitManager, empty: 'Click something in the email to see its settings.' },
    } } },
    canvasCss,
    protectedCss: '',
    deviceManager: {
        devices: [
            { id: 'Desktop', name: 'Computer', width: '' },
            // A tablet shows the computer layout: the email is 600px wide and fits.
            { id: 'Tablet', name: 'Tablet', width: '768px', widthMedia: '' },
            // Styles set here only apply to phones, like the stacking columns in email-base.css.
            { id: 'Mobile portrait', name: 'Phone', width: '375px', widthMedia: '480px' },
        ],
    },
    assetManager: { uploadFile: upload, autoAdd: false },
});
window.emailBuilder = editor;

let dirty = false;
editor.on('load', () => {
    for (const [id, block] of emailBlocks(config.pieces)) editor.Blocks.add(id, block);
    editor.Blocks.render();
    editor.Panels.getButton('views', 'open-blocks')?.set('active', true);
    setUpPanel(editor, { settingsFirst: ['em-section', 'em-col', 'em-button', 'em-logo'] });
    tagPicker(editor);
    tagList(editor);
    dragLines(editor);

    // The page itself takes nothing: everything goes in the white sheet.
    editor.getWrapper().set({ selectable: false, hoverable: false, droppable: false, stylable: false });

    if (!config.canEdit) say('You can look, but not save: changing email templates needs the Contact “update” permission.', { stay: true });
    editor.on('update', () => (dirty = true));
});
window.addEventListener('beforeunload', (event) => {
    if (dirty && config.canEdit) event.preventDefault();
});

const nameInput = document.querySelector('[data-name]');
const preheaderInput = document.querySelector('[data-preheader]');
const previewAs = document.querySelector('[data-preview-as]');
[nameInput, preheaderInput].forEach((input) => input?.addEventListener('input', () => (dirty = true)));

const previewChoice = () => {
    const [form, which] = (previewAs?.value ?? '').split('|');

    return { form, which };
};

async function save() {
    if (!nameInput.value.trim()) {
        say('Give the template a name first (top left).', { error: true });
        nameInput.focus();

        return false;
    }

    const response = await fetch(config.saveUrl, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({
            name: nameInput.value.trim(),
            preheader: preheaderInput?.value.trim() || null,
            project: editor.getProjectData(),
            html: editor.getWrapper().getInnerHTML(),
            css: editor.getCss({ avoidProtected: true }),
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

// The preview is built from the saved template, so save first. The tab opens now, before the
// save, or the browser would block it as a pop-up.
const previewLink = document.querySelector('[data-preview]');
const previewUrl = () => {
    const { form, which } = previewChoice();
    const url = new URL(config.previewUrl, location.origin);
    if (form) url.searchParams.set('form', form);
    if (which) url.searchParams.set('which', which);

    return url.toString();
};
previewAs?.addEventListener('change', () => (previewLink.href = previewUrl()));
previewLink?.addEventListener('click', async (event) => {
    previewLink.href = previewUrl();
    if (!dirty || !config.canEdit) return;
    event.preventDefault();
    const tab = window.open('about:blank', '_blank');
    if (await save()) tab.location = previewLink.href;
    else tab.close();
});

document.querySelector('[data-send]')?.addEventListener('click', async (event) => {
    const button = event.currentTarget;
    button.disabled = true;
    try {
        if (dirty && !(await save())) return;
        say('Sending…', { stay: true });
        const response = await fetch(config.sendUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(previewChoice()),
        });
        const answer = await response.json().catch(() => ({}));
        say(answer.message ?? (response.ok ? 'Sent.' : 'The email couldn’t be sent.'), { error: !response.ok, stay: !response.ok });
    } finally {
        button.disabled = false;
    }
});

document.querySelectorAll('[data-device]').forEach((button) => button.addEventListener('click', () => {
    editor.setDevice(button.dataset.device);
    document.querySelectorAll('[data-device]').forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
}));
document.querySelectorAll('[data-command]').forEach((button) => button.addEventListener('click', () => editor.runCommand(button.dataset.command)));

document.querySelectorAll('form[data-confirm]').forEach((form) => form.addEventListener('submit', (event) => {
    if (!confirm(form.dataset.confirm)) event.preventDefault();
}));

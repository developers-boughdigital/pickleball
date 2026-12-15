// The email builder's parts: sections (one-row tables, the way emails stay together in every
// email app), columns with widths you can drag, buttons, pictures, and the form's answers.
// The base look is resources/css/email-base.css; the server inlines it when the email is sent.
import { icons } from '../page-builder/icons';

const MIN = 10;
const MAX_COLUMNS = 4;

// Ready-made widths for each number of columns, in percent.
const SPLITS = {
    1: [[100]],
    2: [[50, 50], [33, 67], [67, 33], [25, 75], [75, 25], [40, 60], [60, 40]],
    3: [[33.33, 33.34, 33.33], [25, 50, 25], [50, 25, 25], [25, 25, 50]],
    4: [[25, 25, 25, 25]],
};

const round = (value) => Math.round(value * 100) / 100;
const splitName = (widths) => widths.map((width) => Math.round(width)).join(' / ');
const sameWidths = (a, b) => a.length === b.length && a.every((width, index) => Math.abs(width - b[index]) < 0.6);

/** Widths that add up to 100, keeping their proportions. */
function toHundred(widths) {
    const total = widths.reduce((sum, width) => sum + width, 0) || 1;
    const scaled = widths.map((width) => round((width / total) * 100));
    scaled[scaled.length - 1] = round(100 - scaled.slice(0, -1).reduce((sum, width) => sum + width, 0));

    return scaled;
}

const even = (count) => toHundred(Array(count).fill(1));

// ---- HTML for the blocks -------------------------------------------------------------------

const column = (content, width, split) => `<td class="em-col${split ? ' em-col-split' : ''}" width="${width}%" valign="top">${content}</td>`;

/** A section of one or more columns. Two or more get the narrower gap (em-split). */
export function sectionHtml(contents, { widths = even(contents.length), style = '' } = {}) {
    const split = contents.length > 1;

    return `<table class="em-section em-stack${split ? ' em-split' : ''}" role="presentation" width="100%" cellpadding="0" cellspacing="0"${style ? ` style="${style}"` : ''}><tbody><tr>${contents.map((content, index) => column(content, widths[index], split)).join('')}</tr></tbody></table>`;
}

const heading = (text = 'Heading') => `<h1 class="em-title">${text}</h1>`;
const subheading = (text = 'Subheading') => `<h2 class="em-subtitle">${text}</h2>`;
const text = (words = 'Write something here. Double-click to change it, and use “Insert a tag” in the text toolbar to add the sender’s name or answers.') => `<p class="em-text">${words}</p>`;
const button = (label = 'Visit the website', href = '/') => `<div class="em-actions"><a class="em-button" href="${href}">${label}</a></div>`;
// Until a real picture is chosen (the picture library opens when it's added).
const picture = '<img class="em-img" src="/images/email-picture.png" alt="" width="100%">';

const LOGO = '/images/email-logo.png';

export const categories = {
    ready: { id: 'ready', label: 'Ready-made sections', open: true },
    sections: { id: 'sections', label: 'Plain sections', open: false },
    content: { id: 'content', label: 'Text, buttons and pictures', open: true },
    answers: { id: 'answers', label: 'From the form', open: true },
};

/**
 * @param {Record<string, string>} pieces the colourful sections from the server (EmailTemplate::pieces()),
 *   so the blocks match the ready-made templates exactly
 * @return {Array<[string, object]>} block id and its settings
 */
export function emailBlocks(pieces = {}) {
    const block = (category, label, media, content, more = {}) => ({ category: categories[category], label, media, content, ...more });
    const ready = [
        ['header', 'Logo and name', icons.band, 'Your logo, the site’s name and a line about it, on a colour'],
        ['stripe', 'Colour stripe', icons.divider, 'A thin strip of colour under the header'],
        ['welcome', 'Big welcome', icons.pageTitle, 'A large greeting on a warm colour, with a label above it'],
        ['steps', 'Three steps', icons.steps, 'Numbered steps side by side: what happens next'],
        ['answers', 'Their answers', icons.list, 'A heading and every answer from the form, in a box'],
        ['cta', 'Call to action', icons.callToAction, 'A heading, a line and a bright button on blue'],
        ['highlight', 'Highlight box', icons.quote, 'A tinted box for something people should notice'],
        ['footer', 'Dark footer', icons.section, 'The site’s name, links and why the email came, on navy'],
    ].filter(([key]) => pieces[key]).map(([key, label, media, title]) => [`em-ready-${key}`, block('ready', label, media, pieces[key], { attributes: { title } })]);

    return [
        ...ready,
        ['em-text-section', block('sections', 'Heading and text', icons.section, sectionHtml([heading() + text()]))],
        ['em-band', block('sections', 'Coloured band', icons.band, sectionHtml(['<p class="em-text" style="margin:0;color:#ffffff;font-size:20px;line-height:26px;font-weight:700;">[site-name]</p>'], { style: 'background-color:#0f1b2d;' }), { attributes: { title: 'A strip of colour with a line of text, for the top of an email' } })],
        ['em-picture-section', block('sections', 'Picture, full width', icons.banner, sectionHtml([picture]).replace('<td class="em-col"', '<td class="em-col" style="padding:0;"'), { activate: true })],
        ['em-columns-2', block('sections', 'Two columns', icons.column2, sectionHtml([subheading() + text('Some words for this side.'), subheading() + text('Some words for this side.')]))],
        ['em-picture-text', block('sections', 'Picture and text', icons.pictureText, sectionHtml([picture, subheading() + text('Say what the picture shows.') + button('Find out more')], { widths: [40, 60] }))],
        ['em-columns-3', block('sections', 'Three columns', icons.column3, sectionHtml([0, 1, 2].map(() => subheading('Title') + text('A few words.'))))],
        ['em-footer', block('sections', 'Footer', icons.smallHeading, sectionHtml(['<div class="em-divider" style="margin-top:0;">&nbsp;</div><p class="em-small">[site-name] ·&nbsp;<a href="/">Visit the website</a></p>'], { style: '' }))],

        ['em-heading', block('content', 'Heading', icons.heading, heading())],
        ['em-subheading', block('content', 'Subheading', icons.smallHeading, subheading())],
        ['em-paragraph', block('content', 'Text', icons.text, text())],
        ['em-small', block('content', 'Small text', icons.text, '<p class="em-small">Small print, like how to get in touch.</p>')],
        ['em-button', block('content', 'Button', icons.button, button())],
        ['em-button-gold', block('content', 'Bright button', icons.button, '<div class="em-actions"><a class="em-button em-button-gold" href="/play">Find a game near you</a></div>')],
        ['em-logo', block('content', 'Logo', icons.feature, `<a href="/"><img class="em-logo" src="${LOGO}" alt="[site-name]" width="64"></a>`, { attributes: { title: 'The site’s logo: the one from Settings, once uploaded' } })],
        ['em-label', block('content', 'Label', icons.smallHeading, '<p class="em-text" style="margin:0 0 12px;"><span class="em-label">Good news</span></p>', { attributes: { title: 'A small coloured tag above a heading' } })],
        ['em-number', block('content', 'Number', icons.numbers, '<div class="em-step">1</div>', { attributes: { title: 'A number in a circle, for steps' } })],
        ['em-picture', block('content', 'Picture', icons.picture, picture, { activate: true })],
        ['em-line', block('content', 'Line', icons.divider, '<div class="em-divider">&nbsp;</div>')],
        ['em-space', block('content', 'Space', icons.space, '<div class="em-space">&nbsp;</div>')],

        ['em-all-fields', block('answers', 'All answers', icons.list, '<div class="em-tag" data-tag="all-fields">[all-fields]</div>', { attributes: { title: 'Every answer, with its question' } })],
        ['em-email-text', block('answers', 'The form’s email text', icons.textColumns, '<div class="em-tag" data-tag="email-text">[email-text]</div>', { attributes: { title: 'The words written on the form’s Emails tab, so one design can serve every form' } })],
    ];
}

// ---- Component types -----------------------------------------------------------------------

const escapeHtml = (value) => String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

export const rowOf = (section) => section.components().at(0)?.components().at(0);
export const columnsOf = (section) => rowOf(section)?.components().filter((part) => part.get('type') === 'em-col') ?? [];
const widthOf = (column) => parseFloat(column.getAttributes().width) || 0;

export function widthsOf(section) {
    const columns = columnsOf(section);
    const widths = columns.map(widthOf);

    return widths.every((width) => width > 0) ? toHundred(widths) : even(columns.length);
}

/** Every column's width attribute (email apps read it), as one undo step. */
export function setWidths(editor, section, widths) {
    const exact = toHundred(widths);
    columnsOf(section).forEach((column, index) => column.addAttributes({ width: `${exact[index]}%` }));
    section.set('split', splitKey(exact), { fromWidths: true });
    section.updateTraits?.();
    showColumnWidths(section);
}

function splitKey(widths) {
    const ready = (SPLITS[widths.length] ?? []).find((split) => sameWidths(split, widths));

    return ready ? ready.join('-') : 'own';
}

function splitOptions(count, widths) {
    const options = (SPLITS[count] ?? []).map((split) => ({ id: split.join('-'), label: splitName(split) }));
    if (splitKey(widths) === 'own') options.push({ id: 'own', label: `Your own: ${splitName(widths)}` });

    return options;
}

function showColumnWidths(section) {
    const widths = widthsOf(section);
    columnsOf(section).forEach((column, index) => column.set('colWidth', Math.round(widths[index]), { fromSection: true }));
}

export function emailTypes(editor, { answers = [], formText = '', siteLogo = null } = {}) {
    const dc = editor.Components;
    const fixed = { removable: false, draggable: false, copyable: false };

    // The grey background and the white 600px sheet: always there, styled but never moved.
    dc.addType('em-page', {
        isComponent: (el) => el?.classList?.contains('em-page'),
        model: { defaults: { ...fixed, droppable: false, name: 'Email background', traits: [] } },
    });
    dc.addType('em-sheet', {
        isComponent: (el) => el?.classList?.contains('em-sheet'),
        model: { defaults: { ...fixed, droppable: '.em-section', name: 'Email', traits: [] } },
    });

    // The table's inner parts are plumbing: clicks go to the section or the column.
    for (const type of ['tbody', 'row']) {
        dc.addType(type, { model: { defaults: { ...fixed, selectable: false, hoverable: false, highlightable: false, droppable: false } } });
    }

    dc.addType('em-section', {
        extend: 'table',
        isComponent: (el) => el?.tagName === 'TABLE' && el.classList.contains('em-section'),
        model: {
            defaults: {
                name: 'Section',
                draggable: '.em-sheet',
                droppable: false,
                split: '50-50',
                phones: 'stack',
                traits: [],
            },
            init() {
                this.set('phones', this.getClasses().includes('em-stack') ? 'stack' : 'side');
                this.set('split', splitKey(widthsOf(this)));
                this.updateTraits();
                this.on('change:split', this.splitChanged);
                this.on('change:phones', this.phonesChanged);
                const row = rowOf(this);
                if (row) this.listenTo(row.components(), 'add remove reset', this.columnsChanged);
            },
            updateTraits() {
                const count = columnsOf(this).length;
                const traits = [];
                if (count > 1) {
                    traits.push({ type: 'select', name: 'split', label: 'Widths', changeProp: true, options: splitOptions(count, widthsOf(this)) });
                    traits.push({ type: 'select', name: 'phones', label: 'On phones', changeProp: true, options: [
                        { id: 'stack', label: 'One under another' },
                        { id: 'side', label: 'Side by side' },
                    ] });
                }
                if (count < MAX_COLUMNS) {
                    traits.push({ type: 'button', name: 'add-column', label: ' ', text: 'Add a column', full: true, command: () => addColumn(editor, this) });
                }
                this.set('traits', traits);
            },
            splitChanged(model, value, options = {}) {
                if (options.fromWidths || value === 'own') return;
                setWidths(editor, this, value.split('-').map(Number));
            },
            phonesChanged(model, value) {
                if (value === 'stack') this.addClass('em-stack');
                else this.removeClass('em-stack');
            },
            columnsChanged() {
                const columns = columnsOf(this);
                if (!columns.length) return;
                // A new column, or one fewer: the rest keep their proportions, a new one gets an even share.
                const widths = columns.map(widthOf);
                const fresh = widths.map((width) => (width > 0 ? width : 100 / columns.length));
                const split = columns.length > 1;
                if (split) this.addClass('em-split');
                else this.removeClass('em-split');
                columns.forEach((column) => {
                    if (split) column.addClass('em-col-split');
                    else column.removeClass('em-col-split');
                    column.set('removable', columns.length > 1);
                });
                setWidths(editor, this, fresh);
                this.updateTraits();
            },
        },
    });

    dc.addType('em-col', {
        extend: 'cell',
        isComponent: (el) => el?.tagName === 'TD' && el.classList.contains('em-col'),
        model: {
            defaults: {
                name: 'Column',
                draggable: false,
                copyable: false,
                droppable: true,
                colWidth: 100,
                traits: [{ type: 'number', name: 'colWidth', label: 'Width (%)', min: MIN, max: 100 - MIN, changeProp: true }],
            },
            init() {
                this.on('change:colWidth', this.widthChanged);
            },
            section() {
                return this.closestType('em-section');
            },
            widthChanged(model, value, options = {}) {
                const section = this.section();
                if (options.fromSection || !section) return;
                const columns = columnsOf(section);
                const index = columns.indexOf(this);
                if (columns.length < 2) {
                    this.set('colWidth', 100, { fromSection: true });

                    return;
                }
                // The column next to it gives or takes the difference.
                const widths = widthsOf(section);
                const neighbour = index < columns.length - 1 ? index + 1 : index - 1;
                const pair = widths[index] + widths[neighbour];
                const wanted = Math.min(Math.max(Number(value) || MIN, MIN), pair - MIN);
                widths[index] = wanted;
                widths[neighbour] = pair - wanted;
                setWidths(editor, section, widths);
            },
        },
    });

    // The button: a link styled as one, in a box that lines it up.
    dc.addType('em-actions', {
        isComponent: (el) => el?.classList?.contains('em-actions'),
        model: { defaults: { name: 'Button', droppable: '.em-button', traits: [] } },
    });
    dc.addType('em-button', {
        extend: 'link',
        isComponent: (el) => el?.tagName === 'A' && el.classList.contains('em-button'),
        model: {
            defaults: {
                name: 'Button',
                draggable: '.em-actions',
                copyable: false,
                lineUp: 'left',
                look: 'blue',
                traits: [
                    { type: 'select', name: 'look', label: 'Colour', changeProp: true, options: [
                        { id: 'blue', label: 'Blue' }, { id: 'gold', label: 'Yellow' }, { id: 'light', label: 'White' },
                    ] },
                    { name: 'href', label: 'Goes to', placeholder: '/play, https://… or mailto:[email]' },
                    { type: 'select', name: 'lineUp', label: 'Line up', changeProp: true, options: [
                        { id: 'left', label: 'Left' }, { id: 'center', label: 'Centre' }, { id: 'right', label: 'Right' },
                    ] },
                ],
            },
            init() {
                const box = this.parent();
                const align = box?.getStyle()['text-align'];
                if (align) this.set('lineUp', align, { silent: true });
                const classes = this.getClasses();
                this.set('look', classes.includes('em-button-gold') ? 'gold' : classes.includes('em-button-light') ? 'light' : 'blue', { silent: true });
                this.on('change:look', (model, value) => {
                    this.removeClass(['em-button-gold', 'em-button-light']);
                    if (value !== 'blue') this.addClass(`em-button-${value}`);
                });
                this.on('change:lineUp', (model, value) => this.parent()?.addStyle({ 'text-align': value }));
            },
        },
    });

    // Lines and spaces hold a non-breaking space, so email apps don't fold them to nothing.
    for (const [type, name] of [['em-divider', 'Line'], ['em-space', 'Space']]) {
        dc.addType(type, {
            isComponent: (el) => el?.classList?.contains(type),
            model: { defaults: { name, droppable: false, editable: false, traits: [] } },
        });
    }

    dc.addType('em-logo', {
        extend: 'image',
        isComponent: (el) => el?.tagName === 'IMG' && el.classList.contains('em-logo'),
        model: { defaults: { name: 'Logo', traits: [{ name: 'alt', label: 'Describe the picture', placeholder: 'The site’s name' }] } },
        view: {
            onRender() {
                if (siteLogo && this.model.get('src') === LOGO) this.el.src = siteLogo;
            },
        },
    });

    dc.addType('image', { model: { defaults: { traits: [{ name: 'alt', label: 'Describe the picture', placeholder: 'For people whose email hides pictures' }] } } });

    // [all-fields] and [email-text]: filled in when the email is sent. Here they show what that looks like.
    dc.addType('em-tag', {
        isComponent: (el) => (el?.classList?.contains('em-tag') ? { type: 'em-tag', tag: el.dataset.tag || 'all-fields' } : false),
        model: {
            defaults: { tag: 'all-fields', droppable: false, editable: false, traits: [] },
            init() {
                const tag = this.get('tag');
                this.set('name', tag === 'email-text' ? 'The form’s email text' : 'All answers');
                this.addAttributes({ 'data-tag': tag });
                this.components(`[${tag}]`);
            },
        },
        view: {
            onRender() {
                const tag = this.model.get('tag');
                const body = tag === 'email-text'
                    ? (formText || 'The form’s own email text goes here.').split(/\n{2,}/).map((paragraph) => `<p class="em-text">${escapeHtml(paragraph).replace(/\n/g, '<br>')}</p>`).join('')
                    : `<table class="em-answers-table" role="presentation" width="100%">${answers.map((answer) => `<tr><td class="em-answer-q">${escapeHtml(answer.label)}</td></tr><tr><td class="em-answer-a">${escapeHtml(answer.value || '(left blank)').replace(/\n/g, '<br>')}</td></tr>`).join('')}</table>`;
                const label = tag === 'email-text' ? 'The form’s email text' : 'All answers';
                this.el.innerHTML = `<span class="em-tag-badge">${label} · filled in when sent</span>${body}`;
            },
        },
    });

    // A deleted button takes its empty box with it.
    editor.on('component:remove:before', (component) => {
        const box = component.get('type') === 'em-button' ? component.parent() : null;
        if (box?.get('type') === 'em-actions') setTimeout(() => !box.components().length && box.remove(), 0);
    });

    editor.on('component:selected', (component) => {
        if (component?.get('type') === 'em-section') {
            component.updateTraits();
        }
        if (component?.get('type') === 'em-col') {
            const section = component.closestType('em-section');
            if (section) showColumnWidths(section);
        }
    });
}

export function addColumn(editor, section) {
    const row = rowOf(section);
    const count = columnsOf(section).length;
    if (!row || count >= MAX_COLUMNS) return;

    // Every column gets an even share once the new one is in.
    columnsOf(section).forEach((one) => one.addAttributes({ width: `${100 / (count + 1)}%` }));
    // As a component, not HTML: a lone <td> can't be read as HTML outside its table.
    const [added] = row.append({
        type: 'em-col',
        classes: ['em-col', 'em-col-split'],
        attributes: { width: `${round(100 / (count + 1))}%`, valign: 'top' },
        components: '<p class="em-text">Some words for this column.</p>',
    });
    editor.select(added);
}

/** Lines between side-by-side columns: drag one to change the two widths either side of it. */
export function dragLines(editor) {
    const canvas = editor.Canvas.getElement();
    const layer = document.createElement('div');
    layer.className = 'pb-col-lines';
    canvas.appendChild(layer);
    const bubble = document.createElement('div');
    bubble.className = 'pb-col-bubble';
    bubble.hidden = true;
    canvas.appendChild(bubble);

    let section = null;
    let dragging = null;
    let paused = false;

    const toCanvas = (box) => {
        const frameBox = editor.Canvas.getFrameEl().getBoundingClientRect();
        const canvasBox = canvas.getBoundingClientRect();

        return { left: frameBox.left - canvasBox.left + box.left, top: frameBox.top - canvasBox.top + box.top, right: frameBox.left - canvasBox.left + box.right, height: box.height };
    };

    // Columns shown one under another (a phone, with "One under another") have nothing to drag.
    const sideBySide = (cells) => cells.length > 1 && cells.every((cell, index) => index === 0 || Math.abs(cell.getBoundingClientRect().top - cells[0].getBoundingClientRect().top) < 2);

    function draw() {
        layer.replaceChildren();
        const el = section?.getEl();
        if (paused || !el || !el.isConnected) return;
        const cells = columnsOf(section).map((one) => one.getEl()).filter(Boolean);
        if (!sideBySide(cells)) return;

        for (let index = 0; index < cells.length - 1; index += 1) {
            const left = toCanvas(cells[index].getBoundingClientRect());
            const right = toCanvas(cells[index + 1].getBoundingClientRect());
            const handle = document.createElement('div');
            handle.className = 'pb-col-line';
            handle.title = 'Drag to change the widths';
            handle.style.left = `${(left.right + right.left) / 2}px`;
            handle.style.top = `${left.top}px`;
            handle.style.height = `${Math.max(left.height, right.height)}px`;
            handle.addEventListener('pointerdown', (event) => startDrag(event, index, handle));
            layer.appendChild(handle);
        }
    }

    let frameRequest;
    const drawSoon = () => {
        if (dragging) return;
        cancelAnimationFrame(frameRequest);
        frameRequest = requestAnimationFrame(draw);
    };

    function startDrag(event, index, handle) {
        event.preventDefault();
        handle.setPointerCapture(event.pointerId);
        const cells = columnsOf(section).map((one) => one.getEl());
        const widths = widthsOf(section);
        dragging = {
            index,
            widths,
            cells,
            startX: event.clientX,
            pixels: cells[index].getBoundingClientRect().width + cells[index + 1].getBoundingClientRect().width,
            handleLeft: parseFloat(handle.style.left),
        };
        handle.classList.add('is-dragging');
        showBubble(widths, handle);

        const move = (moveEvent) => {
            const { index: at, widths: start, startX, pixels } = dragging;
            const pair = start[at] + start[at + 1];
            const moved = ((moveEvent.clientX - startX) / pixels) * pair;
            const left = Math.min(Math.max(Math.round(start[at] + moved), MIN), pair - MIN);
            const next = [...start];
            next[at] = left;
            next[at + 1] = round(pair - left);
            dragging.now = next;
            // Shown straight away; saved on the columns when the mouse is let go.
            dragging.cells.forEach((cell, cellIndex) => cell.setAttribute('width', `${next[cellIndex]}%`));
            handle.style.left = `${dragging.handleLeft + ((left - start[at]) / pair) * pixels}px`;
            showBubble(next, handle);
        };
        const stop = () => {
            handle.removeEventListener('pointermove', move);
            handle.removeEventListener('pointerup', stop);
            handle.removeEventListener('pointercancel', stop);
            const done = dragging.now;
            dragging = null;
            bubble.hidden = true;
            if (done) setWidths(editor, section, done);
            drawSoon();
        };
        handle.addEventListener('pointermove', move);
        handle.addEventListener('pointerup', stop);
        handle.addEventListener('pointercancel', stop);
    }

    function showBubble(widths, handle) {
        bubble.textContent = widths.map((width) => `${Math.round(width)}%`).join('  ·  ');
        bubble.style.left = handle.style.left;
        bubble.style.top = `${parseFloat(handle.style.top) + 8}px`;
        bubble.hidden = false;
    }

    const follow = (component) => {
        const found = component && (component.get('type') === 'em-section' ? component : component.closestType?.('em-section'));
        if (found) {
            section = found;
            drawSoon();
        }
    };
    editor.on('component:selected component:hover', follow);
    editor.on('frame:scroll canvas:update frame:updated component:update component:add component:remove change:device styleable:change undo redo', drawSoon);
    window.addEventListener('resize', drawSoon);
    editor.on('run:preview block:drag:start component:drag:start', () => {
        paused = true;
        drawSoon();
    });
    editor.on('stop:preview block:drag:stop component:drag:end', () => {
        paused = false;
        drawSoon();
    });
}

/**
 * Clicking a block adds it: a section after the selected one (or at the end), anything else
 * after what's selected in a column, or at the end of the column that's selected.
 */
export function insertBlock(editor, block, say) {
    const sheet = editor.getWrapper().find('.em-sheet')[0];
    if (!sheet) return;
    const content = block.get('content');
    const category = block.get('category');
    const isSection = ['sections', 'ready'].includes(category?.id ?? category?.get?.('id') ?? category);
    const selected = editor.getSelected();
    let added;

    if (isSection) {
        const current = selected?.get('type') === 'em-section' ? selected : selected?.closestType?.('em-section');
        const at = current && current.parent() === sheet ? sheet.components().indexOf(current) + 1 : sheet.components().length;
        [added] = sheet.append(content, { at });
    } else {
        const inColumn = selected?.get('type') === 'em-col' ? selected : selected?.closestType?.('em-col');
        if (inColumn && selected !== inColumn) {
            // After the selected part, at the column's own level.
            let part = selected;
            while (part.parent() && part.parent() !== inColumn) part = part.parent();
            [added] = inColumn.append(content, { at: inColumn.components().indexOf(part) + 1 });
        } else if (inColumn) {
            [added] = inColumn.append(content);
        } else {
            // Nothing picked: a new section at the end holds it.
            const sections = sheet.components().filter((part) => part.get('type') === 'em-section');
            const last = sections[sections.length - 1];
            const lastColumn = last && columnsOf(last)[0];
            if (lastColumn) [added] = lastColumn.append(content);
            else [added] = columnsOf(sheet.append(sectionHtml(['']))[0])[0].append(content);
            say('Added to the last section. Click a section first to put things there instead.');
        }
    }

    if (!added) return;
    editor.select(added);
    added.getEl()?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    if (block.get('activate')) added.trigger('active');
}

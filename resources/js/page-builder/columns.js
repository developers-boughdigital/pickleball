// Columns that can be any width. Drag the line between two columns, or type the split in Settings
// (30/70, 45/55...). On phones they stack, one under another, unless set to stay side by side.
//
// Saved as <div class="pb-cols"><div class="pb-col">...</div>...</div>. The widths are one value on
// the row, --pb-cols: minmax(0,30fr) minmax(0,70fr), which the .pb-cols rule in resources/css/app.css
// uses as its grid. One value means one change: a single Undo puts a whole drag back.
import { icons } from './icons';

const MIN = 10; // no column narrower than 10%
const VAR = '--pb-cols';

// Splits offered in Settings, by number of columns.
const SPLITS = {
    2: ['50/50', '40/60', '60/40', '30/70', '70/30', '25/75', '75/25'],
    3: ['33/33/33', '25/50/25', '50/25/25', '25/25/50', '40/30/30', '30/30/40'],
    4: ['25/25/25/25', '40/20/20/20', '20/20/20/40'],
};

/** Widths that add up to 100, to one decimal place. */
function toHundred(widths) {
    const total = widths.reduce((sum, width) => sum + width, 0) || 1;
    const scaled = widths.map((width) => Math.round((width / total) * 1000) / 10);
    scaled[scaled.length - 1] = Math.round((100 - scaled.slice(0, -1).reduce((sum, width) => sum + width, 0)) * 10) / 10;

    return scaled;
}

const template = (widths) => toHundred(widths).map((width) => `minmax(0,${width}fr)`).join(' ');
const parseTemplate = (value) => [...String(value ?? '').matchAll(/([\d.]+)fr/g)].map((match) => parseFloat(match[1]));
const splitName = (widths) => toHundred(widths).map((width) => Math.round(width)).join('/');

const columnContent = (text) => ({ type: 'column', components: `<p class="text-lg leading-7">${text}</p>` });

/** The column blocks: [id, label, icon, widths]. */
export const columnBlocks = [
    ['columns-2', '2 columns', 'column2', [50, 50]],
    ['columns-30-70', '2 columns, wide right', 'column37', [30, 70]],
    ['columns-70-30', '2 columns, wide left', 'column73', [70, 30]],
    ['columns-3', '3 columns', 'column3', [1, 1, 1]],
    ['columns-4', '4 columns', 'column4', [1, 1, 1, 1]],
].map(([id, label, icon, widths]) => ({
    id,
    label,
    media: icons[icon],
    attributes: { title: 'Drag the line between columns to change their widths' },
    content: {
        tagName: 'section',
        classes: ['site-wrap', 'py-10'],
        components: [{
            type: 'columns',
            startWidths: widths,
            components: widths.map((_, index) => columnContent(`Text for column ${index + 1}. Double-click to change it, or drop blocks in.`)),
        }],
    },
}));

export function columnsType(editor) {
    const css = editor.Css;
    const base = { state: '', mediaText: '' };
    // The widths go in the rule for every screen size: on phones the columns stack anyway.
    const rowRule = (row) => css.getIdRule(row.getId(), base) ?? css.setIdRule(row.getId(), {}, base);
    const columnsOf = (row) => row.components().filter((part) => part.get('type') === 'column');

    /** The row's widths, one per column, adding up to 100. */
    function widthsOf(row) {
        const columns = columnsOf(row);
        const saved = parseTemplate(css.getIdRule(row.getId(), base)?.getStyle()[VAR]);
        if (saved.length === columns.length) return toHundred(saved);
        // Columns added or removed since: each keeps its own width, a new one gets an even share.
        const known = columns.map((column) => column.get('colWidth'));
        const even = 100 / columns.length;

        return toHundred(known.map((width) => width || even));
    }

    editor.Components.addType('column', {
        isComponent: (el) => el?.classList?.contains('pb-col') ?? false,
        model: {
            defaults: {
                name: 'Column',
                classes: ['pb-col'],
                draggable: '.pb-cols',
                colWidth: 0,
                traits: [{ type: 'number', name: 'colWidth', label: 'Width (%)', changeProp: true, min: MIN, max: 100 - MIN, step: 1 }],
            },
            init() {
                // Typing a width: the column next to it gives or takes the difference.
                this.on('change:colWidth', (_, width, options) => {
                    const row = this.parent();
                    if (options.fromRow || !row || row.get('type') !== 'columns') return;
                    const columns = columnsOf(row);
                    const index = columns.indexOf(this);
                    const other = index < columns.length - 1 ? index + 1 : index - 1;
                    if (other < 0) return;
                    const widths = widthsOf(row);
                    const pair = widths[index] + widths[other];
                    widths[index] = Math.min(Math.max(Number(width) || 0, MIN), pair - MIN);
                    widths[other] = pair - widths[index];
                    setWidthsFromRow(row, widths);
                });
            },
        },
    });

    // The row tells its columns their widths without them reacting to it.
    function setWidthsFromRow(row, widths) {
        const columns = columnsOf(row);
        const exact = toHundred(widths.slice(0, columns.length));
        rowRule(row).addStyle({ [VAR]: template(exact) });
        columns.forEach((column, index) => column.set('colWidth', exact[index], { fromRow: true }));
        row.set('split', splitName(exact), { fromRow: true });
    }

    editor.Components.addType('columns', {
        isComponent: (el) => el?.classList?.contains('pb-cols') ?? false,
        model: {
            defaults: {
                name: 'Columns',
                classes: ['pb-cols'],
                droppable: '.pb-col',
                split: '',
                phones: 'stack',
                traits: [],
            },
            init() {
                this.set('phones', this.getClasses().includes('pb-cols-side') ? 'side' : 'stack', { silent: true });
                this.on('change:split', (_, split, options) => {
                    if (!options.fromRow && split && split !== 'own') setWidthsFromRow(this, split.split('/').map(Number));
                });
                this.on('change:phones', (_, phones) => {
                    if (phones === 'side') this.addClass('pb-cols-side');
                    else this.removeClass('pb-cols-side');
                });
                this.listenTo(this.components(), 'add remove reset', () => this.columnsChanged());
                this.updateTraits();
            },
            columnsChanged() {
                if (!editor.getModel().get('ready')) return;
                clearTimeout(this.fitTimer);
                // After a copy or delete has finished: widths for the columns there are now.
                this.fitTimer = setTimeout(() => {
                    setWidthsFromRow(this, widthsOf(this));
                    this.updateTraits();
                }, 0);
            },
            updateTraits() {
                const count = columnsOf(this).length;
                const current = count ? splitName(widthsOf(this)) : '';
                const splits = SPLITS[count] ?? [];
                this.set('split', splits.includes(current) ? current : 'own', { fromRow: true });
                this.set('traits', [
                    ...(splits.length ? [{
                        type: 'select',
                        name: 'split',
                        label: 'Widths',
                        changeProp: true,
                        options: [...splits.map((split) => ({ id: split, label: split.replace(/\//g, ' / ') })), { id: 'own', label: 'Your own (drag the lines)' }],
                    }] : []),
                    {
                        type: 'select',
                        name: 'phones',
                        label: 'On phones',
                        changeProp: true,
                        options: [{ id: 'stack', label: 'One under another' }, { id: 'side', label: 'Side by side' }],
                    },
                    { type: 'button', name: 'add-column', label: ' ', text: 'Add a column', full: true, command: () => addColumn(this) },
                ]);
            },
        },
    });

    function addColumn(row) {
        const widths = widthsOf(row);
        const [added] = row.append(columnContent('Text for the new column.'));
        setWidthsFromRow(row, [...widths, 100 / (widths.length + 1)]);
        row.updateTraits();
        editor.select(added);
    }

    // Blocks start with their widths (30/70...), set once they are really on the page.
    editor.on('component:add', (component) => {
        const rows = component.get('type') === 'columns' ? [component] : component.findType?.('columns') ?? [];
        rows.forEach((row) => {
            const start = row.get('startWidths');
            if (!start) return;
            row.unset('startWidths');
            setWidthsFromRow(row, start);
            row.updateTraits();
        });
    });

    // The Settings tab shows the widths a row has now.
    editor.on('component:selected', (component) => {
        const row = component?.get('type') === 'column' ? component.parent() : component;
        if (row?.get('type') !== 'columns') return;
        const widths = widthsOf(row);
        columnsOf(row).forEach((column, index) => column.set('colWidth', widths[index], { fromRow: true }));
        row.updateTraits();
    });

    editor.onReady(() => dragLines(editor, { widthsOf, setWidthsFromRow, columnsOf }));
}

/** Handles on the lines between columns, to drag them wider or narrower. */
function dragLines(editor, { widthsOf, setWidthsFromRow, columnsOf }) {
    const canvas = editor.Canvas.getElement();
    const layer = document.createElement('div');
    layer.className = 'pb-col-lines';
    canvas.appendChild(layer);
    const bubble = document.createElement('div');
    bubble.className = 'pb-col-bubble';
    bubble.hidden = true;
    canvas.appendChild(bubble);

    let row = null; // the row whose lines show
    let dragging = null;
    let paused = false;

    const rowOf = (component) => {
        let part = component;
        while (part && part.get('type') !== 'columns') part = part.parent();

        return part;
    };

    const toCanvas = (box) => {
        const frameBox = editor.Canvas.getFrameEl().getBoundingClientRect();
        const canvasBox = canvas.getBoundingClientRect();

        return { left: frameBox.left - canvasBox.left + box.left, top: frameBox.top - canvasBox.top + box.top, right: frameBox.left - canvasBox.left + box.right, height: box.height };
    };

    const percentages = (widths) => widths.map((width) => `${Math.round(width)}%`).join('  ·  ');

    function draw() {
        layer.replaceChildren();
        const el = row?.getEl();
        if (paused || !el || !el.isConnected) return;
        const view = el.ownerDocument.defaultView;
        // Stacked on a phone: there are no lines between columns to drag.
        if (view.getComputedStyle(el).gridAutoFlow.startsWith('row')) return;

        const columns = columnsOf(row).map((column) => column.getEl()).filter(Boolean);
        for (let index = 0; index < columns.length - 1; index += 1) {
            const left = toCanvas(columns[index].getBoundingClientRect());
            const right = toCanvas(columns[index + 1].getBoundingClientRect());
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
        const columns = columnsOf(row).map((column) => column.getEl());
        const widths = widthsOf(row);
        dragging = {
            index,
            widths,
            startX: event.clientX,
            // The two columns' drawn widths: moving the mouse this far moves their whole share.
            pixels: columns[index].getBoundingClientRect().width + columns[index + 1].getBoundingClientRect().width,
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
            next[at + 1] = pair - left;
            dragging.now = next;
            // Shown straight away on the page; saved when the mouse is let go.
            row.getEl().style.setProperty(VAR, template(next));
            handle.style.left = `${dragging.handleLeft + ((left - start[at]) / pair) * pixels}px`;
            showBubble(next, handle);
        };
        const stop = () => {
            handle.removeEventListener('pointermove', move);
            handle.removeEventListener('pointerup', stop);
            handle.removeEventListener('pointercancel', stop);
            row.getEl().style.removeProperty(VAR);
            const done = dragging.now;
            dragging = null;
            bubble.hidden = true;
            if (done) setWidthsFromRow(row, done);
            drawSoon();
        };
        handle.addEventListener('pointermove', move);
        handle.addEventListener('pointerup', stop);
        handle.addEventListener('pointercancel', stop);
    }

    function showBubble(widths, handle) {
        bubble.textContent = percentages(widths);
        bubble.style.left = handle.style.left;
        bubble.style.top = `${parseFloat(handle.style.top) + 8}px`;
        bubble.hidden = false;
    }

    const follow = (component) => {
        const found = component && rowOf(component);
        if (found) {
            row = found;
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

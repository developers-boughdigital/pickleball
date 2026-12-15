// Columns that can be any width, set separately for computers, tablets and phones.
// Drag the line between two columns, or choose the split in Settings (30/70, 45/55...). Whichever
// screen size the builder shows (Desktop, Tablet, Phone in the top bar) is the one being set.
//
// Saved as <div class="pb-cols"><div class="pb-col">...</div>...</div>, with the widths as values
// on the row, which the .pb-cols rules in resources/css/app.css use as the grid:
//   --pb-cols         on a computer, e.g. minmax(0,30fr) minmax(0,70fr)
//   --pb-cols-tablet  on a tablet; without it, the computer's widths
//   --pb-cols-phone   on a phone, as columns per row; without it, one under another
// They all sit in one rule, so a change is one change: a single Undo puts a whole drag back.
import { icons } from './icons';

const MIN = 10; // no column narrower than 10%
const VARS = { computer: '--pb-cols', tablet: '--pb-cols-tablet', phone: '--pb-cols-phone' };
const ON = { computer: 'a computer', tablet: 'a tablet', phone: 'a phone' };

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
const even = (count) => Array(count).fill(100 / count);

const columnContent = (text) => ({ type: 'column', components: `<p class="text-lg leading-7">${text}</p>` });

/** The column blocks: [id, label, icon, widths on a computer]. */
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
    const columnsOf = (row) => row.components().filter((part) => part.get('type') === 'column');

    /** The screen size the builder shows. */
    const screen = () => ({ Tablet: 'tablet', 'Mobile portrait': 'phone' })[editor.Devices.getSelected()?.id] ?? 'computer';

    // Every screen size's widths go in the row's rule for all sizes; the stylesheet picks one.
    const ruleOf = (row) => css.getIdRule(row.getId(), base);
    const saved = (row, size) => parseTemplate(ruleOf(row)?.getStyle()[VARS[size]]);

    function save(row, size, widths) {
        const rule = ruleOf(row) ?? css.setIdRule(row.getId(), {}, base);
        const style = { ...rule.getStyle() };
        if (widths) style[VARS[size]] = template(widths);
        else delete style[VARS[size]];
        rule.setStyle(style);
    }

    /** How the columns sit on this screen size: all side by side, two per row, or one under another. */
    function arrangement(row, size = screen()) {
        const count = columnsOf(row).length;
        const own = saved(row, size);
        if (size === 'phone') {
            if (own.length === count && count > 1) return 'side';
            return own.length === 2 ? 'pairs' : 'stack';
        }
        if (size === 'tablet' && !own.length) return 'same';

        return 'side';
    }

    /** The widths, one per column and adding up to 100, on this screen size. */
    function widthsOf(row, size = screen()) {
        const columns = columnsOf(row);
        const own = saved(row, size);
        if (own.length === columns.length) return toHundred(own);
        if (size === 'tablet' && !own.length) return widthsOf(row, 'computer');
        if (size === 'computer' && columns.some((column) => column.get('colWidth'))) {
            // Columns copied or deleted since: each keeps its own width, a new one gets an even share.
            return toHundred(columns.map((column) => column.get('colWidth') || 100 / columns.length));
        }

        return toHundred(even(columns.length));
    }

    /** Saves widths for this screen size and shows them in Settings. */
    function setWidths(row, widths, size = screen()) {
        const columns = columnsOf(row);
        if (!columns.length) return;
        const exact = toHundred(widths.slice(0, columns.length));
        save(row, size, exact);
        if (size === screen()) showInSettings(row);
    }

    function showInSettings(row) {
        const widths = widthsOf(row);
        const lined = arrangement(row) === 'side' || arrangement(row) === 'same';
        columnsOf(row).forEach((column, index) => column.set('colWidth', lined ? widths[index] : '', { fromRow: true }));
        row.updateTraits();
    }

    editor.Components.addType('column', {
        isComponent: (el) => el?.classList?.contains('pb-col') ?? false,
        model: {
            defaults: {
                name: 'Column',
                classes: ['pb-col'],
                draggable: '.pb-cols',
                colWidth: '',
                traits: [{ type: 'number', name: 'colWidth', label: 'Width (%)', changeProp: true, min: MIN, max: 100 - MIN, step: 1 }],
            },
            init() {
                // Typing a width: the column next to it gives or takes the difference.
                this.on('change:colWidth', (_, width, options) => {
                    const row = this.parent();
                    if (options.fromRow || !row || row.get('type') !== 'columns' || width === '') return;
                    const columns = columnsOf(row);
                    const index = columns.indexOf(this);
                    const other = index < columns.length - 1 ? index + 1 : index - 1;
                    if (other < 0) return;
                    // On a phone set to one under another, a width puts them side by side.
                    const widths = widthsOf(row);
                    const pair = widths[index] + widths[other];
                    widths[index] = Math.min(Math.max(Number(width) || 0, MIN), pair - MIN);
                    widths[other] = pair - widths[index];
                    setWidths(row, widths);
                });
            },
        },
    });

    editor.Components.addType('columns', {
        isComponent: (el) => el?.classList?.contains('pb-cols') ?? false,
        model: {
            defaults: {
                name: 'Columns',
                classes: ['pb-cols'],
                droppable: '.pb-col',
                split: '',
                traits: [],
            },
            init() {
                this.on('change:split', (_, split, options) => {
                    if (options.fromRow || !split || split === 'own') return;
                    const size = screen();
                    if (split === 'stack' || split === 'same') save(this, size, null);
                    else if (split === 'pairs') save(this, size, [50, 50]);
                    else if (split === 'side') save(this, size, even(columnsOf(this).length));
                    else save(this, size, split.split('/').map(Number));
                    showInSettings(this);
                });
                this.listenTo(this.components(), 'add remove reset', () => this.columnsChanged());
                this.updateTraits();
            },
            columnsChanged() {
                if (!editor.getModel().get('ready')) return;
                clearTimeout(this.fitTimer);
                // After a copy or delete has finished: widths for the columns there are now.
                this.fitTimer = setTimeout(() => {
                    const count = columnsOf(this).length;
                    if (!count) return;
                    save(this, 'computer', widthsOf(this, 'computer'));
                    // A tablet or phone with every column side by side gets them evenly again.
                    for (const size of ['tablet', 'phone']) {
                        const own = saved(this, size);
                        const pairs = size === 'phone' && own.length === 2 && count > 2;
                        if (own.length > 1 && own.length !== count && !pairs) save(this, size, even(count));
                    }
                    showInSettings(this);
                }, 0);
            },
            updateTraits() {
                const count = columnsOf(this).length;
                const size = screen();
                const now = arrangement(this, size);
                const widths = count ? splitName(widthsOf(this, size)) : '';
                const splits = SPLITS[count] ?? [];
                const options = [];

                if (size === 'phone') {
                    options.push({ id: 'stack', label: 'One under another' });
                    if (count > 2) options.push({ id: 'pairs', label: 'Two per row' });
                    if (count > 1) options.push({ id: 'side', label: 'Side by side' });
                }
                if (size === 'tablet') options.push({ id: 'same', label: 'Same as on a computer' });
                const sideBySide = size === 'phone' ? now === 'side' : now !== 'same';
                options.push(...splits.map((split) => ({ id: split, label: `${size === 'phone' ? 'Side by side, ' : ''}${split.replace(/\//g, ' / ')}` })));
                options.push({ id: 'own', label: 'Your own (drag the lines)' });

                let current = now;
                if (sideBySide) current = splits.includes(widths) ? widths : 'own';
                this.set('split', current, { fromRow: true });
                this.set('traits', [
                    { type: 'select', name: 'split', label: `On ${ON[size]}`, changeProp: true, options },
                    { type: 'button', name: 'add-column', label: ' ', text: 'Add a column', full: true, command: () => addColumn(this) },
                ]);
            },
        },
    });

    function addColumn(row) {
        const widths = widthsOf(row, 'computer');
        const [added] = row.append(columnContent('Text for the new column.'));
        save(row, 'computer', [...widths, 100 / (widths.length + 1)]);
        editor.select(added);
    }

    // Blocks start with their widths (30/70...), set once they are really on the page.
    editor.on('component:add', (component) => {
        const rows = component.get('type') === 'columns' ? [component] : component.findType?.('columns') ?? [];
        rows.forEach((row) => {
            const start = row.get('startWidths');
            if (!start) return;
            row.unset('startWidths');
            setWidths(row, start, 'computer');
            showInSettings(row);
        });
    });

    const rowOf = (component) => {
        let part = component;
        while (part && part.get('type') !== 'columns') part = part.parent();

        return part;
    };

    // Settings show the widths of the screen size on show.
    editor.on('component:selected', (component) => {
        const row = component?.get('type') === 'column' ? component.parent() : component;
        if (row?.get('type') === 'columns') showInSettings(row);
    });
    editor.on('change:device', () => {
        const row = editor.getSelected() && rowOf(editor.getSelected());
        if (row) showInSettings(row);
    });

    editor.onReady(() => dragLines(editor, { widthsOf, setWidths, columnsOf, arrangement, screen, rowOf }));
}

/** Handles on the lines between columns, to drag them wider or narrower. */
function dragLines(editor, { widthsOf, setWidths, columnsOf, arrangement, screen, rowOf }) {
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

    const toCanvas = (box) => {
        const frameBox = editor.Canvas.getFrameEl().getBoundingClientRect();
        const canvasBox = canvas.getBoundingClientRect();

        return { left: frameBox.left - canvasBox.left + box.left, top: frameBox.top - canvasBox.top + box.top, right: frameBox.left - canvasBox.left + box.right, height: box.height };
    };

    const percentages = (widths) => widths.map((width) => `${Math.round(width)}%`).join('  ·  ');

    function draw() {
        layer.replaceChildren();
        const el = row?.getEl();
        // Lines only where every column is side by side (not one under another, or two per row).
        if (paused || !el || !el.isConnected || !['side', 'same'].includes(arrangement(row))) return;

        const columns = columnsOf(row).map((column) => column.getEl()).filter(Boolean);
        for (let index = 0; index < columns.length - 1; index += 1) {
            const left = toCanvas(columns[index].getBoundingClientRect());
            const right = toCanvas(columns[index + 1].getBoundingClientRect());
            const handle = document.createElement('div');
            handle.className = 'pb-col-line';
            handle.title = `Drag to change the widths on ${{ computer: 'a computer', tablet: 'a tablet', phone: 'a phone' }[screen()]}`;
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
        const size = screen();
        // Shown straight away with the value the stylesheet reads for this screen size.
        const shownVar = { computer: '--pb-cols', tablet: '--pb-cols-tablet', phone: '--pb-cols-phone' }[size];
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
            row.getEl().style.setProperty(shownVar, next.map((width) => `minmax(0,${width}fr)`).join(' '));
            handle.style.left = `${dragging.handleLeft + ((left - start[at]) / pair) * pixels}px`;
            showBubble(next, handle);
        };
        const stop = () => {
            handle.removeEventListener('pointermove', move);
            handle.removeEventListener('pointerup', stop);
            handle.removeEventListener('pointercancel', stop);
            row.getEl().style.removeProperty(shownVar);
            const done = dragging.now;
            dragging = null;
            bubble.hidden = true;
            // Saved when the mouse is let go, for the screen size being shown.
            if (done) setWidths(row, done, size);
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

// Adding things without dragging, the way WordPress page builders do it:
// - a "+ Add a section" button under the part of the page the mouse is over, and one in the top bar,
//   both opening a picker of whole sections; the one picked goes in exactly there;
// - clicking a block in the Add tab adds it: whole sections after the part that's selected,
//   small pieces (a heading, a button...) inside or after what's selected.
import { categories } from './blocks';
import { icons } from './icons';

// The groups offered when adding a section. Small pieces stay in the Add tab, to go inside one.
const SECTION_GROUPS = ['sections', 'columns', 'features', 'media', 'live'];

// Boxes a small piece can go inside, rather than next to.
const HOLDS_PIECES = ['section', 'div', 'article', 'aside', 'header', 'footer', 'main', 'figure', 'li'];

const escapeHtml = (text) => String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

const groupOf = (block) => {
    const category = block.get('category');

    return category?.get ? category.get('id') : (category?.id ?? category);
};

/** The part of the page (a direct child of the page) that a component sits in. */
function partOf(component, wrapper) {
    let part = component;
    while (part && part.parent() && part.parent() !== wrapper) part = part.parent();

    return part?.parent() === wrapper ? part : null;
}

export function addSections(editor, { canEdit, say }) {
    const wrapper = () => editor.getWrapper();

    // Where a new section goes when no place was picked: after the selected part, or at the end.
    const afterSelected = () => {
        const parts = wrapper().components();
        const part = editor.getSelected() && partOf(editor.getSelected(), wrapper());

        return part ? parts.indexOf(part) + 1 : parts.length;
    };

    const isOnPage = (block) => {
        const content = block.get('content');

        return content?.type === 'live-block' && wrapper().findType('live-block').some((part) => part.get('block') === content.block);
    };

    /** Puts a block on the page and selects it. `at` is a place among the page's parts. */
    function insert(block, { at } = {}) {
        if (isOnPage(block)) {
            say(`“${block.getLabel()}” is already on the page. Drag the one that’s there to move it.`, { error: true });

            return;
        }

        let content = block.get('content');
        let target = wrapper();
        let index = at ?? afterSelected();

        const selected = editor.getSelected();
        if (at === undefined && groupOf(block) === 'basic' && selected && selected !== wrapper()) {
            // A heading, button or picture goes inside the selected box, or just after what's selected.
            const holds = selected.get('droppable') !== false && HOLDS_PIECES.includes(selected.get('tagName')) && selected.get('type') !== 'text';
            target = holds ? selected : selected.parent();
            index = holds ? selected.components().length : target.components().indexOf(selected) + 1;
        }
        // A small piece on its own between sections would touch the screen's edges: give it a section.
        if (target === wrapper() && groupOf(block) === 'basic' && !(typeof content === 'string' && /^\s*<[^>]*class="[^"]*\bsite-wrap\b/.test(content))) {
            content = { tagName: 'section', classes: ['site-wrap', 'py-8'], components: content };
        }

        const [added] = target.append(content, { at: index });
        if (!added) return;
        editor.select(added);
        added.getEl()?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        // A picture asks for its picture straight away.
        if (block.get('activate')) added.trigger('active');
    }

    /** The picker: every whole section, grouped, as big buttons. */
    function openPicker(at) {
        const groups = SECTION_GROUPS
            .map((id) => ({ label: categories[id].label, blocks: editor.Blocks.getAll().filter((block) => groupOf(block) === id) }))
            .filter((group) => group.blocks.length);

        const picker = document.createElement('div');
        picker.className = 'pb-picker';
        picker.innerHTML = `<p class="pb-picker-tip">Click one to put it here. You can change its words, pictures and colours afterwards.</p>${groups.map((group) => `
            <h3 class="pb-picker-group">${escapeHtml(group.label)}</h3>
            <div class="pb-picker-grid">${group.blocks.map((block) => {
                const onPage = isOnPage(block);

                return `<button type="button" class="pb-picker-item" data-block="${escapeHtml(block.getId())}"${onPage ? ' disabled' : ''}>
                    ${block.get('media') ?? ''}<span>${escapeHtml(block.getLabel())}</span>${onPage ? '<small>Already on the page</small>' : ''}
                </button>`;
            }).join('')}</div>`).join('')}`;

        picker.addEventListener('click', (event) => {
            const button = event.target.closest('[data-block]');
            if (!button || button.disabled) return;
            editor.Modal.close();
            insert(editor.Blocks.get(button.dataset.block), { at });
        });

        editor.Modal.open({ title: 'Add a section', content: picker, attributes: { class: 'pb-picker-modal' } });
    }

    // The top bar's "Add a section" button.
    document.querySelector('[data-add-section]')?.addEventListener('click', () => openPicker(afterSelected()));

    if (canEdit) addButtonOnPage(editor, openPicker);

    return { openPicker, insert };
}

/** "+ Add a section" on the page, at the bottom edge of the part the mouse is over. */
function addButtonOnPage(editor, openPicker) {
    const canvas = editor.Canvas.getElement();
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'pb-add-here';
    button.hidden = true;
    button.innerHTML = `${icons.plus}<span>Add a section</span>`;
    canvas.appendChild(button);

    let part = null; // the part the button is under; null on an empty page
    let paused = false; // while dragging or previewing

    const place = () => {
        const parts = editor.getWrapper().components();
        const frame = editor.Canvas.getFrameEl();
        if (paused || !frame || (part && !parts.includes(part))) {
            button.hidden = true;

            return;
        }

        const frameBox = frame.getBoundingClientRect();
        const canvasBox = canvas.getBoundingClientRect();
        // How much of the page is on screen (the browser window can end before the canvas does).
        const shown = Math.min(frameBox.height, window.innerHeight - frameBox.top);
        let edge, centre;
        if (!parts.length) {
            // An empty page: the button sits near the top, in the middle.
            edge = 60;
            centre = frameBox.width / 2;
        } else {
            const box = part?.getEl()?.getBoundingClientRect();
            // Its bottom edge must be on screen, or the button would float over another part.
            if (!box || box.bottom < 0 || box.bottom > shown) {
                button.hidden = true;

                return;
            }
            edge = box.bottom;
            centre = box.left + box.width / 2;
        }
        // The button is centred on the edge; near the top or bottom of the screen it moves in
        // so none of it is cut off.
        button.hidden = false;
        const half = button.offsetHeight / 2 + 8;
        edge = Math.max(half, Math.min(edge, shown - half));
        button.style.top = `${frameBox.top - canvasBox.top + edge}px`;
        button.style.left = `${frameBox.left - canvasBox.left + centre}px`;
    };

    let frameRequest;
    const placeSoon = () => {
        cancelAnimationFrame(frameRequest);
        frameRequest = requestAnimationFrame(place);
    };

    const follow = (component) => {
        const found = component && partOf(component, editor.getWrapper());
        // Leaving the page for the button itself fires a hover on nothing: keep the button where it is.
        if (!found) return;
        part = found;
        placeSoon();
    };

    button.addEventListener('click', () => {
        const parts = editor.getWrapper().components();
        openPicker(part && parts.includes(part) ? parts.indexOf(part) + 1 : parts.length);
    });

    editor.on('component:hover', follow);
    editor.on('component:selected', follow);
    editor.on('frame:scroll canvas:update frame:updated component:add component:remove component:update change:device', placeSoon);
    window.addEventListener('resize', placeSoon);

    const pause = () => {
        paused = true;
        placeSoon();
    };
    const resume = () => {
        paused = false;
        placeSoon();
    };
    editor.on('run:preview block:drag:start component:drag:start', pause);
    editor.on('stop:preview block:drag:stop component:drag:end', resume);

    placeSoon();
}

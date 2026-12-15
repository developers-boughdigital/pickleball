// The Design tab only knows styles set in the builder. Parts copied from the site, and the builder's
// own blocks, get their look from the site's stylesheet instead, so GrapesJS would show "none",
// "medium" and "black" for a box that is really pale blue with 60px text. This puts the value the
// page really has in every empty field (greyed, as a hint), and says when a box has a pattern or
// picture from the site's design, with a button to remove it.
//
// The real values are only shown, never saved: the four-sided controls are detached (see
// styleSectors in panel.js), so changing one side saves that side alone.

// The drawn size of a box isn't a setting; showing "1188px" as its width would mislead.
const NOT_SHOWN = ['width', 'height'];

// What an own background-image looks like once the site's pattern has been taken away
// ("unset" is what GrapesJS saves when the last layer under Picture is deleted).
const REMOVED = ['none', 'unset', 'initial'];

const optionIds = (property) => (property.getOptions?.() ?? []).map((option) => property.getOptionId(option));

// The value as someone would type it, or '' when it can't go in the field as it is.
function readValue(el, style, name) {
    if (NOT_SHOWN.includes(name)) return '';

    // Space uses the computed value where the browser has it, so "auto" (centred boxes) stays
    // "auto" instead of the pixels it works out to at this screen width.
    let value = /^(margin|padding)-/.test(name) && el.computedStyleMap
        ? String(el.computedStyleMap().get(name) ?? '')
        : style.getPropertyValue(name);
    value = value.trim();

    // A border on one side only gives "0px 0px 1px": not one value, so it can't fill one field.
    if (/\s/.test(value.replace(/\([^)]*\)/g, ''))) return '';
    // Pill shapes are written as an endless radius, which the browser gives as "3.35544e+07px".
    if (/px$/.test(value) && parseFloat(value) >= 9999) return '9999px';
    if (value === 'rgba(0, 0, 0, 0)') return name === 'background-color' ? 'none' : 'transparent';

    return value;
}

function eachField(editor, callback) {
    const visit = (property) => {
        const type = property.getType();
        if (type === 'stack') return; // Picture and Shadow: layers, handled by the note below
        if (type === 'composite') return property.getProperties().forEach(visit);
        callback(property);
    };
    editor.StyleManager.getSectors().forEach((sector) => sector.getProperties().forEach(visit));
}

function setDefault(property, value) {
    if (!property.has('builtInDefault')) property.set('builtInDefault', property.get('default'), { silent: true });
    // Silent: a default is only shown, never saved into the page.
    property.set('default', value || property.get('builtInDefault'), { silent: true });
    if (!property.hasValue({ noParent: true })) property.trigger('change:value', property, property.get('value'), {});
}

// GrapesJS writes a field's grey hint once, when it draws the field, so it would keep saying
// "none" or "medium". Put the real value there, and in the colour swatch.
function showInField(property) {
    const view = property.view;
    if (!view?.el) return;
    startArrowsFromHint(property, view);
    if (property.hasValue({ noParent: true })) return;

    const value = property.getDefaultValue();
    view.el.querySelectorAll('input:not([type=radio]):not([type=checkbox])').forEach((input) => {
        input.placeholder = value;
    });
    const swatch = view.inputInst?.getColorEl?.()?.get(0);
    if (swatch) swatch.style.backgroundColor = value === 'none' ? '' : value;
}

// The ▲▼ arrows, the arrow keys and dragging start from the field's value, which is empty when the
// field only shows a hint, so ▲ on "18px" would give 0px. Put the hint in just before they run.
function startArrowsFromHint(property, view) {
    const input = property.input; // GrapesJS's number field, on number properties only
    if (view.startsFromHint || !input?.getInputEl) return;
    view.startsFromHint = true;

    const hint = () => {
        if (property.hasValue({ noParent: true })) return null;
        const [, number, unit = ''] = String(property.getDefaultValue()).match(/^(-?[\d.]+)([a-z%]*)$/) ?? [];
        const units = property.get('units') ?? [];

        return number !== undefined && (units.includes(unit) || (!unit && !units.length)) ? { number, unit } : null;
    };
    const seed = ({ number, unit }) => {
        input.getInputEl().value = number;
        property.attributes.unit = unit;
    };

    view.el.addEventListener('keydown', (event) => {
        const start = ['ArrowUp', 'ArrowDown'].includes(event.key) && hint();
        if (start) seed(start);
    }, true);

    view.el.addEventListener('mousedown', (event) => {
        const start = event.target.closest('[data-arrows]') && hint();
        if (!start) return;
        seed(start);
        // Dragging reads the stored value rather than the field.
        property.attributes.value = start.number;
        // A press that neither clicked an arrow nor dragged leaves the field as it was.
        document.addEventListener('mouseup', () => setTimeout(() => {
            if (input.moved || property.attributes.value !== start.number) return;
            property.attributes.value = '';
            property.attributes.unit = '';
            input.getInputEl().value = '';
        }, 0), { once: true });
    }, true);
}

export function showRealValues(editor) {
    const note = document.createElement('div');
    note.className = 'pb-bg-note';
    note.hidden = true;

    const refresh = ({ open = false } = {}) => {
        const component = editor.getSelected();
        const el = component?.getEl();
        const fields = [];

        if (!component || !el || component.get('type') === 'wrapper') {
            // Nothing to read from: go back to GrapesJS's own defaults.
            eachField(editor, (property) => {
                if (property.has('builtInDefault')) setDefault(property, '');
                fields.push(property);
            });
            note.hidden = true;
        } else {
            const style = el.ownerDocument.defaultView.getComputedStyle(el);
            eachField(editor, (property) => {
                const value = readValue(el, style, property.getName());
                // A list of choices can only show one of its own choices ("start" isn't Left, Centre or Right).
                const fits = !['select', 'radio'].includes(property.getType()) || optionIds(property).includes(value);
                setDefault(property, fits ? value : '');
                fields.push(property);
            });
            updateNote(component, style, open);
        }

        // After the fields redraw themselves (they wait 10ms after a change).
        setTimeout(() => fields.forEach(showInField), 30);
    };

    // Selecting fires several events at once; they make one refresh, which still opens the
    // background if any of them asked for it.
    let timer;
    let openWhenDone = false;
    const refreshSoon = (wait, { open = false } = {}) => {
        openWhenDone ||= open;
        clearTimeout(timer);
        timer = setTimeout(() => {
            const options = { open: openWhenDone };
            openWhenDone = false;
            refresh(options);
        }, wait);
    };

    // "This box has a pattern or picture from the site's design", with Remove it / Bring it back.
    // This looks at the box's own rules for every screen size and state, and the buttons change the
    // rule for all screen sizes, as the note talks about "this box".
    function updateNote(component, style, open) {
        const css = editor.Css;
        const rules = css.getComponentRules(component);
        const base = rules.find((rule) => !rule.get('state') && !rule.get('mediaText'));
        const removed = REMOVED.includes(base?.getStyle()['background-image']);
        const ownPicture = rules.some((rule) => {
            const value = rule.getStyle()['background-image'];

            return value && !REMOVED.includes(value);
        });
        const fromDesign = !removed && !ownPicture && style.backgroundImage !== 'none';

        const list = document.querySelector('.gjs-sm-sector__background .gjs-sm-properties');
        if (list && note.parentNode !== list) list.prepend(note);

        note.hidden = !(fromDesign || removed);
        if (note.hidden) return;

        const mode = fromDesign ? 'remove' : 'restore';
        if (note.dataset.mode !== mode) {
            note.dataset.mode = mode;
            note.innerHTML = fromDesign
                ? '<p>This box has a <b>pattern or picture from the site’s design</b> (the lines and shapes you see). Change the colour under it below, or remove it.</p><button type="button">Remove the pattern or picture</button>'
                : '<p>The pattern or picture from the site’s design is removed from this box.</p><button type="button">Bring it back</button>';
        }
        note.querySelector('button').onclick = () => {
            const rule = base ?? css.setIdRule(component.getId(), {}, { state: '', mediaText: '' });
            if (fromDesign) {
                rule.addStyle({ 'background-image': 'none' });
            } else {
                // Also clears what GrapesJS leaves behind when the last layer under Picture is deleted.
                const own = { ...rule.getStyle() };
                Object.keys(own).forEach((name) => {
                    if (name.startsWith('background-') && name !== 'background-color' && REMOVED.includes(own[name])) delete own[name];
                });
                rule.setStyle(own);
            }
            refreshSoon(50);
        };

        // Someone who has just clicked a patterned box most likely wants its background.
        if (fromDesign && open) editor.StyleManager.getSector('background')?.setOpen(true);
    }

    editor.on('component:selected', () => refreshSoon(0, { open: true }));
    // Another state (hover) or screen size: the fields follow it.
    editor.on('style:target', () => refreshSoon(0));
    // Another screen size can have other values (sm:, lg:). The canvas takes 350ms to resize, and
    // reading it before then would give the values of a size in between.
    editor.on('change:device', () => setTimeout(refresh, 400));
    editor.on('frame:updated', () => refreshSoon(0));
    // A change, Clear, Undo or Redo changes what the page really has.
    editor.on('styleable:change undo redo', () => refreshSoon(150));
}

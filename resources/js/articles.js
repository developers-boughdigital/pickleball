import { visit } from './router';

/**
 * The article editor form: the rich-text body with its toolbar, the HTML
 * view, the FAQ and sources lists, live counters, and the image preview.
 * The body's saved HTML lives in a <textarea x-ref="body">; if the editor
 * can't load, that textarea stays on screen and the article can still be edited.
 */
export const articleEditor = ({ title, metaTitle, metaText, image, faq, sources, uploadUrl, token }) => {
    // Kept out of the component on purpose: Alpine would wrap the editor in proxies and break it.
    let editor = null;

    const upload = async (file) => {
        const body = new FormData();
        body.append('image', file);
        const response = await fetch(uploadUrl, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.message || data.errors?.image?.[0] || 'That image couldn’t be uploaded.');
        return data.url;
    };

    return {
        dirty: false,
        ready: false,
        mode: 'visual', // or 'html', the code view for embeds
        html: '',
        title: title ?? '',
        metaTitle: metaTitle ?? '',
        metaText: metaText ?? '',
        image,
        removeImage: false,
        words: 0,
        active: {},
        tagFilter: '',
        picker: false,
        faq: faq?.length ? faq : [],
        sources: sources?.length ? sources : [],

        async init() {
            try {
                const { mountEditor } = await import('./editor');
                const body = this.$refs.body;

                editor = mountEditor(this.$refs.editor, body.value, {
                    onChange: (html, words) => {
                        body.value = html;
                        this.words = words;
                        this.dirty = true;
                    },
                    onMove: () => editor && (this.active = editor.active()),
                    upload,
                });
                this.words = editor.words();
                this.ready = true;
                // Loading the editor tidies the HTML, which counts as an edit; it isn't one.
                this.$nextTick(() => (this.dirty = false));
            } catch {
                // Leave the plain textarea in place.
            }
        },

        destroy() {
            editor?.destroy();
            editor = null;
        },

        run(command) {
            editor?.run(command);
        },

        link() {
            editor?.link();
        },

        // Visual and HTML: the HTML view is for pasting embed code or checking the markup.
        toggleMode() {
            if (!editor) return;
            if (this.mode === 'visual') {
                this.html = editor.html().replace(/></g, '>\n<');
                this.mode = 'html';
                this.$nextTick(() => this.$refs.source.focus());
            } else {
                editor.setHtml(this.html);
                this.$refs.body.value = editor.html();
                this.words = editor.words();
                this.mode = 'visual';
            }
            this.dirty = true;
        },

        // Saving from the HTML view keeps what's typed there.
        syncSource() {
            if (this.mode === 'html' && editor) {
                editor.setHtml(this.html);
                this.$refs.body.value = editor.html();
            }
        },

        youtube() {
            const text = window.prompt('Paste the YouTube link, or the video’s embed code (YouTube › Share › Embed).', '');
            if (text === null || text.trim() === '') return;
            if (!editor?.youtube(text)) window.alert('That doesn’t look like a YouTube video link.');
        },

        pickImages(event) {
            editor?.uploadImages(event.target.files);
            event.target.value = '';
        },

        insert(code) {
            this.picker = false;
            const lines = Array.isArray(code) ? code : [code];
            if (editor) {
                editor.insertLines(lines);
            } else {
                this.$refs.body.value += `\n${lines.map((line) => `<p>${line}</p>`).join('\n')}`;
            }
            this.dirty = true;
        },

        addFaq() {
            this.faq.push({ question: '', answer: '' });
            this.dirty = true;
            this.$nextTick(() => this.$root.querySelector(`[name="faq[${this.faq.length - 1}][question]"]`)?.focus());
        },

        addSource() {
            this.sources.push({ title: '', url: '' });
            this.dirty = true;
            this.$nextTick(() => this.$root.querySelector(`[name="sources[${this.sources.length - 1}][title]"]`)?.focus());
        },

        move(list, index, step) {
            const items = this[list];
            const to = index + step;
            if (to < 0 || to >= items.length) return;
            [items[index], items[to]] = [items[to], items[index]];
            this.dirty = true;
        },

        remove(list, index) {
            this[list].splice(index, 1);
            this.dirty = true;
        },

        pickImage(event) {
            const [file] = event.target.files;
            if (!file) return;

            URL.revokeObjectURL(this.image);
            this.image = URL.createObjectURL(file);
            this.removeImage = false;
        },

        clearImage() {
            this.image = null;
            this.removeImage = true;
            this.$refs.image.value = '';
            this.dirty = true;
        },

        // Hides tags that don't match what's typed in the filter box.
        tagMatches(path) {
            return !this.tagFilter || path.toLowerCase().includes(this.tagFilter.toLowerCase());
        },
    };
};

/** The library's tick boxes and bulk-action bar. */
export const articleLibrary = (ids) => ({
    selected: [],
    ids: ids.map(String),
    action: '',

    togglePage(checked) {
        this.selected = checked ? [...this.ids] : [];
    },
});

/** Categories: drag a row up or down to change the menu order, then save it. */
export const categoryOrder = () => ({
    dragging: null,
    changed: false,

    start(event) {
        this.dragging = event.currentTarget;
        event.dataTransfer.effectAllowed = 'move';
    },

    over(event) {
        const row = event.currentTarget;
        if (!this.dragging || row === this.dragging || row.dataset.depth !== this.dragging.dataset.depth) return;
        event.preventDefault();
        const after = event.clientY > row.getBoundingClientRect().top + row.offsetHeight / 2;
        row.parentNode.insertBefore(this.dragging, after ? row.nextSibling : row);
        this.changed = true;
    },

    end() {
        this.dragging = null;
    },

    // Keyboard and touch: the arrow buttons move a row past its neighbour at the same level.
    step(button, direction) {
        const row = button.closest('[data-id]');
        let other = direction < 0 ? row.previousElementSibling : row.nextElementSibling;
        while (other && other.dataset.depth !== row.dataset.depth) {
            other = direction < 0 ? other.previousElementSibling : other.nextElementSibling;
        }
        if (!other) return;
        other.parentNode.insertBefore(row, direction < 0 ? other : other.nextSibling);
        this.changed = true;
        button.focus();
    },

    ids() {
        return [...this.$root.querySelectorAll('[data-id]')].map((row) => row.dataset.id);
    },
});

/**
 * "Claude is writing": posts to the write URL and shows the draft arriving.
 * The server sends one JSON object per line: {type: status|text|error|done, text}.
 */
export const draftWriter = ({ url, token, auto }) => {
    let request = null;

    return {
        state: auto ? 'starting' : 'watching', // starting, writing, watching (another tab owns it), failed
        steps: [],
        text: '',
        error: '',
        seconds: 0,
        timer: null,

        init() {
            this.timer = setInterval(() => this.seconds++, 1000);
            auto ? this.start() : this.checkBackSoon();
        },

        destroy() {
            clearInterval(this.timer);
            clearTimeout(this.recheck);
            // Only stops listening. The server finishes the draft and saves it regardless.
            request?.abort();
        },

        get headline() {
            return this.text.match(/^TITLE:[ \t]*(.+)$/m)?.[1] ?? '';
        },

        // The article itself is everything after the "---" line.
        get article() {
            const start = this.text.search(/\n-{3,}[ \t]*\n/);
            return start === -1 ? '' : this.text.slice(start).replace(/^\n-+[ \t]*\n/, '');
        },

        get wordCount() {
            return this.article.trim() ? this.article.trim().split(/\s+/).length : 0;
        },

        get clock() {
            return `${Math.floor(this.seconds / 60)}:${String(this.seconds % 60).padStart(2, '0')}`;
        },

        async start() {
            request = new AbortController();

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': token, Accept: 'application/x-ndjson' },
                    signal: request.signal,
                });

                // Another tab got there first: just wait for it.
                if (response.status === 409) {
                    this.state = 'watching';
                    return this.checkBackSoon();
                }
                if (!response.ok) throw new Error(`HTTP ${response.status}`);

                const reader = response.body.getReader();
                const decoder = new TextDecoder();
                let buffer = '';

                for (;;) {
                    const { done, value } = await reader.read();
                    if (done) break;

                    buffer += decoder.decode(value, { stream: true });
                    const lines = buffer.split('\n');
                    buffer = lines.pop();
                    lines.filter(Boolean).forEach((line) => this.handle(JSON.parse(line)));
                }

                // The stream ended without "done" or "error": the server was cut off.
                if (this.state !== 'failed' && this.state !== 'done') {
                    this.fail('The connection closed before the draft was finished. Open the article again in a minute: it may have been saved.');
                }
            } catch (error) {
                if (error.name !== 'AbortError') {
                    this.fail('The connection dropped. Claude may still be finishing; open the article again in a minute.');
                }
            }
        },

        handle({ type, text }) {
            if (type === 'status') {
                this.steps.push(text);
            } else if (type === 'text') {
                this.state = 'writing';
                this.text += text;
                this.$nextTick(() => this.$refs.draft && (this.$refs.draft.scrollTop = this.$refs.draft.scrollHeight));
            } else if (type === 'error') {
                this.fail(text);
            } else if (type === 'done') {
                this.state = 'done';
                clearInterval(this.timer);
                visit(text);
            }
        },

        fail(message) {
            this.state = 'failed';
            this.error = message;
            clearInterval(this.timer);
        },

        checkBackSoon() {
            this.recheck = setTimeout(() => visit(window.location.href, { push: false }), 8000);
        },
    };
};

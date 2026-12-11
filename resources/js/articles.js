import { visit } from './router';

// The body is kept in <textarea x-ref="body">, which stays usable if the editor fails to load.
// The same rules as Article::parseYoutube and parseVimeo, for the preview while typing.
const youtubeId = (url) => {
    url = (url || '').trim();
    if (/^[\w-]{11}$/.test(url)) return url;
    return url.match(/^(?:https?:\/\/)?(?:www\.|m\.)?(?:youtu\.be\/|youtube(?:-nocookie)?\.com\/(?:watch\?(?:[^#]*&)?v=|embed\/|shorts\/|live\/|v\/))([\w-]{11})/i)?.[1] ?? null;
};
const vimeoId = (url) => (url || '').trim().match(/^(?:https?:\/\/)?(?:www\.|player\.)?vimeo\.com\/(?:video\/)?(\d{5,})/i)?.[1] ?? null;

export const articleEditor = ({ title, metaTitle, metaText, image, faq, sources, uploadUrl, token, credit, imageUrls, type = 'text', video = {} }) => {
    // Outside the component: Alpine's proxies break the editor.
    let editor = null;

    const upload = async (file) => {
        const body = new FormData();
        body.append('image', file);
        const response = await fetch(uploadUrl, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(data.message || data.errors?.image?.[0] || 'That image couldn’t be uploaded.');
        return data.url;
    };

    // The featured image buttons: JSON in, JSON out, with the server's message on failure.
    const askForImage = async (url, body = {}) => {
        const response = await fetch(url, {
            method: 'POST',
            body: JSON.stringify(body),
            headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json', 'Content-Type': 'application/json' },
        });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(data.message || (response.status === 429 ? 'That’s a lot of images in a short time. Wait a few minutes.' : 'That didn’t work. Try again.'));
        }
        return data;
    };

    return {
        dirty: false,
        ready: false,
        type, // 'text' or 'video'
        // source: youtube, url or upload. file: the video's address now, for the preview.
        video: { source: 'youtube', url: '', file: null, picked: '', error: '', maxBytes: 0, maxLabel: '', removed: false, ...video },

        // What the preview shows: a player for YouTube and Vimeo, our own <video> for files.
        get videoEmbed() {
            const v = this.video;
            if (v.source === 'youtube' && youtubeId(v.url)) return 'https://www.youtube-nocookie.com/embed/' + youtubeId(v.url) + '?rel=0';
            if (v.source === 'url' && vimeoId(v.url)) return 'https://player.vimeo.com/video/' + vimeoId(v.url);
            return null;
        },
        get videoSrc() {
            const v = this.video;
            if (v.source === 'upload') return v.removed ? null : v.file;
            if (v.source === 'url' && !vimeoId(v.url) && /^https:\/\/.+\.(mp4|m4v|webm|mov|ogv)([?#].*)?$/i.test(v.url.trim())) return v.url.trim();
            return null;
        },
        get videoHint() {
            const v = this.video;
            if (v.source === 'upload' || !v.url.trim() || this.videoEmbed || this.videoSrc) return '';
            return v.source === 'youtube'
                ? 'That doesn’t look like a YouTube link. Copy it from the video’s Share button.'
                : 'Use a secure (https) link straight to a video file, ending in .mp4, .webm or .mov, or a Vimeo link.';
        },

        // Stop a file the server would refuse before it spends minutes uploading.
        pickVideo(event) {
            const file = event.target.files[0];
            this.video.error = '';
            if (!file) return;
            if (this.video.maxBytes && file.size > this.video.maxBytes) {
                this.video.error = `That file is ${(file.size / 1048576).toFixed(0)} MB. This server takes up to ${this.video.maxLabel}. Put it on YouTube and paste the link instead.`;
                event.target.value = '';
                return;
            }
            if (this.video.file?.startsWith('blob:')) URL.revokeObjectURL(this.video.file);
            this.video.file = URL.createObjectURL(file);
            this.video.picked = file.name + ' · ' + (file.size / 1048576).toFixed(1) + ' MB';
            this.video.removed = false;
        },
        clearVideo() {
            if (this.$refs.videoFile) this.$refs.videoFile.value = '';
            if (this.video.file?.startsWith('blob:')) URL.revokeObjectURL(this.video.file);
            this.video.file = null;
            this.video.picked = '';
            this.video.removed = true;
        },
        mode: 'visual', // or 'html'
        html: '',
        title: title ?? '',
        metaTitle: metaTitle ?? '',
        metaText: metaText ?? '',
        image,
        removeImage: false,
        aiImage: '', // path of an image the AI made or found, kept when the article is saved
        credit: credit ?? '',
        imageBusy: '', // 'generate', 'search' or the id of the photo being saved
        imageError: '',
        photos: null,
        photoSearch: '',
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
                // Mounting tidies the HTML, which shouldn't count as an edit.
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
            this.aiImage = '';
            this.credit = '';
        },

        clearImage() {
            this.image = null;
            this.removeImage = true;
            this.aiImage = '';
            this.credit = '';
            this.$refs.image.value = '';
            this.dirty = true;
        },

        async imageTask(busy, work) {
            this.imageBusy = busy;
            this.imageError = '';
            try {
                await work();
            } catch (error) {
                this.imageError = error.message;
            } finally {
                this.imageBusy = '';
            }
        },

        generateImage() {
            return this.imageTask('generate', async () => this.useImage(await askForImage(imageUrls.generate)));
        },

        // With no words, the AI reads the article and picks them.
        findPhotos(words = '') {
            return this.imageTask('search', async () => {
                const data = await askForImage(imageUrls.search, { search: words });
                this.photos = data.results;
                this.photoSearch = data.search;
            });
        },

        pickPhoto(photo) {
            return this.imageTask(photo.id, async () => {
                this.useImage(await askForImage(imageUrls.pick, { id: photo.id }));
                this.photos = null;
            });
        },

        // Shows the new image with its alt text and credit; saving the article makes it the featured image.
        useImage({ path, url, alt, credit: imageCredit }) {
            URL.revokeObjectURL(this.image);
            this.image = url;
            this.aiImage = path;
            this.credit = imageCredit ?? '';
            this.removeImage = false;
            this.$refs.image.value = '';
            const altField = this.$root.querySelector('[name="featured_image_alt"]');
            if (altField && alt) altField.value = alt;
            this.dirty = true;
        },

        tagMatches(path) {
            return !this.tagFilter || path.toLowerCase().includes(this.tagFilter.toLowerCase());
        },
    };
};

export const articleLibrary = (ids) => ({
    selected: [],
    ids: ids.map(String),
    action: '',

    togglePage(checked) {
        this.selected = checked ? [...this.ids] : [];
    },
});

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

    // Arrow buttons for keyboard and touch, where drag and drop doesn't work.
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

// The server streams one JSON object per line: { type: status|text|error|done, text }.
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
            // Only stops listening; the server still finishes and saves the draft.
            request?.abort();
        },

        get headline() {
            return this.text.match(/^TITLE:[ \t]*(.+)$/m)?.[1] ?? '';
        },

        // Everything after the "---" line.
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

                // Another tab is already writing it.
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

                // Ended without "done" or "error", so the server was cut off.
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

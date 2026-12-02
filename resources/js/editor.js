// Imported on demand by articles.js so the rest of the admin doesn't load Tiptap.
import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import Placeholder from '@tiptap/extension-placeholder';
import { TableKit } from '@tiptap/extension-table';
import Image from '@tiptap/extension-image';
import Youtube from '@tiptap/extension-youtube';

const escapeHtml = (text) => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

// The 11-character id in any YouTube link or embed code.
export const youtubeId = (text) =>
    (text.match(/(?:youtube(?:-nocookie)?\.com\/(?:embed\/|watch\?(?:.*&)?v=|shorts\/|live\/)|youtu\.be\/)([\w-]{11})/i) || [])[1] ?? null;

// Word and Google Docs paste YouTube embed code as plain text in a paragraph. Turn it into
// the video so it shows before saving; the server does the same when it cleans the body.
export const videosFromText = (html) => {
    if (!html || !html.includes('&lt;iframe')) return html;

    const doc = new DOMParser().parseFromString(`<body>${html}</body>`, 'text/html');
    doc.querySelectorAll('p').forEach((paragraph) => {
        const text = paragraph.textContent.trim();
        const id = /^<iframe[\s\S]*<\/iframe>$/i.test(text) ? youtubeId(text) : null;
        if (!id) return;

        const video = doc.createElement('div');
        video.setAttribute('data-youtube-video', '');
        video.innerHTML = `<iframe src="https://www.youtube-nocookie.com/embed/${id}"></iframe>`;
        paragraph.replaceWith(video);
    });

    return doc.body.innerHTML;
};

// Also accept YouTube's bare iframe embed code, not just the block's own saved markup.
const Video = Youtube.extend({
    parseHTML() {
        return [
            { tag: 'div[data-youtube-video] iframe' },
            { tag: 'iframe[src*="youtube.com/embed/"]' },
            { tag: 'iframe[src*="youtube-nocookie.com/embed/"]' },
        ];
    },
}).configure({ nocookie: true, width: 640, height: 360, HTMLAttributes: { class: 'article-video' } });

/**
 * @param {HTMLElement} element
 * @param {string} html
 * @param {{ onChange: (html: string, words: number) => void, onMove: () => void, upload: (file: File) => Promise<string> }} hooks
 */
export function mountEditor(element, html, { onChange, onMove, upload }) {
    let editor;

    // Dropped or pasted images are uploaded before they're placed.
    const insertFiles = (files, position) => {
        const images = [...files].filter((file) => file.type.startsWith('image/'));
        images.forEach(async (file) => {
            try {
                const src = await upload(file);
                const alt = window.prompt('Describe this image for people who can’t see it (alt text).', '') ?? '';
                const chain = editor.chain().focus();
                (position == null ? chain : chain.setTextSelection(position)).setImage({ src, alt }).run();
            } catch (error) {
                window.alert(error.message || 'That image couldn’t be uploaded.');
            }
        });
        return images.length > 0;
    };

    editor = new Editor({
        element,
        content: videosFromText(html),
        extensions: [
            // h1 is the page title, so the body starts at h2.
            StarterKit.configure({
                heading: { levels: [2, 3, 4] },
                link: { openOnClick: false, autolink: true, defaultProtocol: 'https' },
            }),
            Placeholder.configure({ placeholder: 'Write the article here, or paste it from Word or Google Docs…' }),
            TableKit.configure({ table: { resizable: false } }),
            Image.configure({ inline: false, allowBase64: false }),
            Video,
        ],
        editorProps: {
            attributes: { class: 'article-body min-h-96 px-4 py-3 focus:outline-none', 'aria-label': 'Article body' },
            transformPastedHTML: videosFromText,
            handleDrop: (view, event, slice, moved) => {
                if (moved || !event.dataTransfer?.files?.length) return false;
                const position = view.posAtCoords({ left: event.clientX, top: event.clientY })?.pos;
                return insertFiles(event.dataTransfer.files, position) && (event.preventDefault(), true);
            },
            handlePaste: (view, event) => {
                if (event.clipboardData?.files?.length && insertFiles(event.clipboardData.files)) return true;

                // Embed code pasted as text becomes the video.
                const text = event.clipboardData?.getData('text/plain') ?? '';
                const id = /^\s*<iframe[\s\S]*<\/iframe>\s*$/i.test(text) ? youtubeId(text) : null;
                if (id) {
                    editor.chain().focus().setYoutubeVideo({ src: `https://www.youtube.com/watch?v=${id}` }).run();
                    return true;
                }
                return false;
            },
        },
        onUpdate: ({ editor }) => {
            const text = editor.getText().trim();
            onChange(editor.isEmpty ? '' : editor.getHTML(), text ? text.split(/\s+/).length : 0);
        },
        onSelectionUpdate: onMove,
        onTransaction: onMove,
    });

    return {
        destroy: () => editor.destroy(),
        html: () => (editor.isEmpty ? '' : editor.getHTML()),
        setHtml: (value) => editor.commands.setContent(videosFromText(value), { emitUpdate: true }),
        words: () => {
            const text = editor.getText().trim();
            return text ? text.split(/\s+/).length : 0;
        },

        // What the toolbar highlights.
        active: () => ({
            bold: editor.isActive('bold'),
            italic: editor.isActive('italic'),
            underline: editor.isActive('underline'),
            h2: editor.isActive('heading', { level: 2 }),
            h3: editor.isActive('heading', { level: 3 }),
            bullets: editor.isActive('bulletList'),
            numbers: editor.isActive('orderedList'),
            quote: editor.isActive('blockquote'),
            link: editor.isActive('link'),
            table: editor.isActive('table'),
        }),

        run(command) {
            const chain = editor.chain().focus();

            ({
                bold: () => chain.toggleBold(),
                italic: () => chain.toggleItalic(),
                underline: () => chain.toggleUnderline(),
                h2: () => chain.toggleHeading({ level: 2 }),
                h3: () => chain.toggleHeading({ level: 3 }),
                bullets: () => chain.toggleBulletList(),
                numbers: () => chain.toggleOrderedList(),
                quote: () => chain.toggleBlockquote(),
                rule: () => chain.setHorizontalRule(),
                undo: () => chain.undo(),
                redo: () => chain.redo(),
                table: () => chain.insertTable({ rows: 3, cols: 3, withHeaderRow: true }),
                rowAfter: () => chain.addRowAfter(),
                columnAfter: () => chain.addColumnAfter(),
                deleteRow: () => chain.deleteRow(),
                deleteColumn: () => chain.deleteColumn(),
                deleteTable: () => chain.deleteTable(),
                headerRow: () => chain.toggleHeaderRow(),
            })[command]().run();
        },

        link() {
            const current = editor.getAttributes('link').href ?? '';
            const href = window.prompt('Link address. Leave it empty to remove the link.', current);
            if (href === null) return;

            const chain = editor.chain().focus().extendMarkRange('link');
            (href.trim() ? chain.setLink({ href: href.trim() }) : chain.unsetLink()).run();
        },

        /** Returns false when the text holds no YouTube video. */
        youtube(text) {
            const id = youtubeId(text);
            if (!id) return false;
            editor.chain().focus().setYoutubeVideo({ src: `https://www.youtube.com/watch?v=${id}` }).run();
            return true;
        },

        uploadImages: (files) => insertFiles(files),

        // Shortcodes have to sit in their own paragraph.
        insertLines(lines) {
            editor.chain().focus().insertContent(lines.map((line) => `<p>${escapeHtml(line)}</p>`).join('')).run();
        },
    };
}

/**
 * The square picture of a venue, club or coach (resources/views/components/photo-picker.blade.php).
 * Pick a file, drag it and zoom until the square shows the right part, then it's saved straight
 * away: the crop is drawn on a canvas here and only that square is sent (ListingPhotoController).
 */
const OUTPUT = 800; // ListingPhotos::SIZE
const MAX_ZOOM = 4;

export default ({ url = null, upload, remove, token }) => {
    // The picture being cropped stays out of Alpine's reactive state: Alpine would wrap it in a
    // Proxy, and an <img>'s own getters (naturalWidth) and drawImage() refuse a Proxy.
    let picture = null;

    return {
        url, // what's saved now
        cropping: false,
        busy: false,
        error: '',
        message: '',

        // The crop: the picture's top-left corner in the frame, its scale, and the zoom on top of "just fills it".
        src: '', // the picked file, for the <img> in the frame
        width: 0, // its size in pixels
        height: 0,
        frame: 0,
        x: 0,
        y: 0,
        zoom: 1,
        drag: null,

        pick() {
            this.error = '';
            this.$refs.file.click();
        },

        load(event) {
            const [file] = event.target.files;
            event.target.value = ''; // so picking the same file again still opens the cropper
            if (!file) return;
            if (!/^image\/(jpeg|png|webp)$/.test(file.type)) {
                this.error = 'Use a JPG, PNG or WebP picture.';
                return;
            }

            const image = new Image();
            image.onload = () => {
                picture = image;
                [this.src, this.width, this.height] = [image.src, image.naturalWidth, image.naturalHeight];
                this.zoom = 1;
                this.cropping = true;
                // The frame only has a size once the dialog is on screen, which can be a frame or two
                // after it's shown. Measuring too early gives 0 and an empty, uncroppable frame.
                let tries = 0;
                const measure = () => {
                    this.frame = this.$refs.frame.clientWidth;
                    if (!this.frame && tries++ < 60) return requestAnimationFrame(measure);
                    this.center();
                    this.$refs.frame.focus();
                };
                this.$nextTick(measure);
            };
            image.onerror = () => (this.error = 'That picture couldn’t be opened. Try a JPG or PNG.');
            image.src = URL.createObjectURL(file);
        },

        /** Scale where the picture's short side just fills the frame, times the zoom. */
        scale() {
            return (this.frame / Math.min(this.width, this.height)) * this.zoom;
        },

        center() {
            const s = this.scale();
            this.x = (this.frame - this.width * s) / 2;
            this.y = (this.frame - this.height * s) / 2;
        },

        /** The picture always covers the whole frame: no gaps at the edges. */
        clamp() {
            const s = this.scale();
            this.x = Math.min(0, Math.max(this.frame - this.width * s, this.x));
            this.y = Math.min(0, Math.max(this.frame - this.height * s, this.y));
        },

        /** Zooms around the middle of the frame, so what's in the middle stays there. */
        setZoom(value) {
            const before = this.scale();
            const middle = {
                x: (this.frame / 2 - this.x) / before,
                y: (this.frame / 2 - this.y) / before,
            };
            this.zoom = Math.min(MAX_ZOOM, Math.max(1, Number(value)));
            const after = this.scale();
            this.x = this.frame / 2 - middle.x * after;
            this.y = this.frame / 2 - middle.y * after;
            this.clamp();
        },

        imageStyle() {
            if (!this.src) return '';
            const s = this.scale();
            return `width:${this.width * s}px;height:${this.height * s}px;transform:translate(${this.x}px,${this.y}px)`;
        },

        start(event) {
            this.drag = {
                id: event.pointerId,
                x: event.clientX - this.x,
                y: event.clientY - this.y,
            };
            event.currentTarget.setPointerCapture(event.pointerId);
        },

        move(event) {
            if (!this.drag || event.pointerId !== this.drag.id) return;
            this.x = event.clientX - this.drag.x;
            this.y = event.clientY - this.drag.y;
            this.clamp();
        },

        end() {
            this.drag = null;
        },

        /** Arrow keys move it, + and - zoom: the cropper works without a mouse. */
        key(event) {
            const step = event.shiftKey ? 40 : 10;
            const moves = {
                ArrowLeft: [step, 0],
                ArrowRight: [-step, 0],
                ArrowUp: [0, step],
                ArrowDown: [0, -step],
            };
            if (moves[event.key]) {
                this.x += moves[event.key][0];
                this.y += moves[event.key][1];
                this.clamp();
            } else if (event.key === '+' || event.key === '=') {
                this.setZoom(this.zoom + 0.2);
            } else if (event.key === '-') {
                this.setZoom(this.zoom - 0.2);
            } else {
                return;
            }
            event.preventDefault();
        },

        cancel() {
            if (this.src) URL.revokeObjectURL(this.src);
            this.cropping = false;
            picture = null;
            this.src = '';
        },

        /** Draws the square in the frame at full detail (up to 800px) and sends it. */
        /** The frame changes size with the window (a phone turned sideways): keep the same part in view. */
        resized() {
            const before = this.frame;
            this.frame = this.$refs.frame.clientWidth;
            if (!before || !this.frame) return this.center();
            this.x *= this.frame / before;
            this.y *= this.frame / before;
            this.clamp();
        },

        async save() {
            if (!this.frame) this.resized();
            const s = this.scale();
            const side = Math.min(OUTPUT, Math.round(this.frame / s));
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = side;
            canvas.getContext('2d').drawImage(picture, -this.x / s, -this.y / s, this.frame / s, this.frame / s, 0, 0, side, side);

            // PNG loses nothing, so the only compression is the one set in System Settings > Image storage,
            // done once on the server (ListingPhotos). An 800px square is at most a couple of MB.
            const blob = await new Promise((done) => canvas.toBlob(done, 'image/png'));
            if (!blob) {
                this.error = 'That picture couldn’t be cropped. Try another one.';
                return;
            }

            const body = new FormData();
            body.append('photo', blob, 'photo.png');
            if (await this.send(upload, 'POST', body)) this.cancel();
        },

        async forget() {
            if (!confirm('Remove this picture?')) return;
            await this.send(remove, 'DELETE');
        },

        async send(address, method, body = null) {
            this.busy = true;
            this.error = '';
            this.message = '';
            try {
                const response = await fetch(address, {
                    method,
                    body,
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': token,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const json = await response.json().catch(() => ({}));
                if (!response.ok) {
                    this.error = json.errors?.photo?.[0] ?? json.message ?? 'That didn’t save. Please try again.';
                    if (response.status === 419) this.error = 'This page has been open a while. Reload it and try again.';
                    return false;
                }
                this.url = json.url;
                this.message = json.message;
                this.$dispatch('photo-changed', {
                    url: json.url,
                    stored: json.stored ?? null,
                });
                return true;
            } catch {
                this.error = 'The site couldn’t be reached. Check your connection and try again.';
                return false;
            } finally {
                this.busy = false;
            }
        },
    };
};

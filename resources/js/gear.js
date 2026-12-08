// The Paddle Finder form on /gear, and the "Add to compare" list on paddle pages.

/**
 * Keeps the "38 paddles match" bar up to date as answers change. The server does the
 * matching (GET countUrl with the form's answers), so the count always agrees with the results.
 */
export function gearFinder(countUrl, count, heard) {
    return {
        count,
        heard,
        timer: null,
        armed: null,

        init() {
            this.limitMore();
        },

        refresh() {
            this.limitMore();
            clearTimeout(this.timer);
            this.timer = setTimeout(async () => {
                const query = new URLSearchParams(new FormData(this.$root));
                try {
                    const response = await fetch(`${countUrl}?${query}`, { headers: { Accept: 'application/json' } });
                    if (response.ok) {
                        ({ count: this.count, heard: this.heard } = await response.json());
                    }
                } catch {
                    // Offline or the server is busy: the old count stays until the next change.
                }
            }, 300);
        },

        // A step's choice can be clicked again to clear it. pointerdown sees the state before the click.
        arm(input) {
            this.armed = input?.checked ? input : null;
        },

        clear(input) {
            if (this.armed === input) {
                input.checked = false;
                this.armed = null;
                this.refresh();
            }
        },

        // "Pick up to two": once two are ticked, the rest wait.
        limitMore() {
            const boxes = [...this.$root.querySelectorAll('input[name="more[]"]')];
            const full = boxes.filter((box) => box.checked).length >= 2;
            boxes.forEach((box) => (box.disabled = full && !box.checked));
        },
    };
}

const KEY = 'dink-compare';

/** Paddles picked for side-by-side, kept in this browser until compared. Up to four. */
export function compareList(paddle = null) {
    return {
        list: [],
        paddle,

        init() {
            try {
                this.list = JSON.parse(localStorage.getItem(KEY) || '[]').slice(0, 4);
            } catch {
                this.list = [];
            }
        },

        get picked() {
            return this.paddle && this.list.some((item) => item.slug === this.paddle.slug);
        },

        get full() {
            return this.list.length >= 4 && !this.picked;
        },

        get url() {
            return '/gear/compare?' + this.list.map((item) => `p[]=${encodeURIComponent(item.slug)}`).join('&');
        },

        toggle() {
            this.list = this.picked
                ? this.list.filter((item) => item.slug !== this.paddle.slug)
                : [...this.list, this.paddle].slice(0, 4);
            this.save();
        },

        forget() {
            this.list = [];
            this.save();
        },

        save() {
            localStorage.setItem(KEY, JSON.stringify(this.list));
        },
    };
}

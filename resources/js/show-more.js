// "See more" for a list whose extra items ([data-more]) are hidden until it opens.
// Opening and closing animate the list's height together with the items, so the page
// below glides instead of jumping. With reduced motion it just shows and hides.
//
//   <section x-data="showMore">
//     <ul x-ref="list"> ... <li data-more x-show="open" x-cloak> ... </ul>
//     <button @click="toggle()" :aria-expanded="open">
//
const OPEN_MS = 380;
const CLOSE_MS = 300;
const STAGGER_MS = 40;
const EASE = 'cubic-bezier(0.22, 1, 0.36, 1)';

export default function showMore() {
    return {
        open: false,
        busy: false,

        async toggle() {
            if (this.busy) return;
            const list = this.$refs.list;
            const extra = [...list.querySelectorAll('[data-more]')];

            if (matchMedia('(prefers-reduced-motion: reduce)').matches || !list.animate) {
                this.open = !this.open;
                return;
            }

            this.busy = true;
            // Clip only the bottom edge while it moves, so the cards' shadows aren't cut at the sides.
            list.style.clipPath = 'inset(-24px -24px 0 -24px)';
            try {
                await (this.open ? this.close(list, extra) : this.expand(list, extra));
            } finally {
                list.style.clipPath = '';
                this.busy = false;
            }
        },

        async expand(list, extra) {
            const from = list.offsetHeight;
            // Alpine shows the items on a timer, so the browser may paint once before the
            // animation starts: hold the height and hide the items so that frame looks unchanged.
            list.style.height = `${from}px`;
            extra.forEach((item) => (item.style.opacity = '0'));
            this.open = true;
            await this.$nextTick();
            list.style.height = '';
            const to = list.offsetHeight;

            const moves = [list.animate({ height: [`${from}px`, `${to}px`] }, { duration: OPEN_MS, easing: EASE })];
            extra.forEach((item, i) => moves.push(item.animate(
                { opacity: [0, 1], transform: ['translateY(12px)', 'none'] },
                { duration: OPEN_MS - 60, delay: i * STAGGER_MS, easing: EASE, fill: 'backwards' },
            )));
            extra.forEach((item) => (item.style.opacity = ''));
            await Promise.all(moves.map((move) => move.finished));
        },

        async close(list, extra) {
            const from = list.offsetHeight;
            const kept = [...list.children].filter((item) => !item.hasAttribute('data-more'));
            const last = kept[kept.length - 1];
            const to = last ? last.getBoundingClientRect().bottom - list.getBoundingClientRect().top : 0;

            // If the top of the list is already scrolled past, keep the button where it is
            // by scrolling up as the list shrinks, rather than letting it slide off the top.
            if (list.getBoundingClientRect().top < 0) {
                window.scrollBy({ top: -(from - to), behavior: 'smooth' });
            }

            const moves = [list.animate({ height: [`${from}px`, `${to}px`] }, { duration: CLOSE_MS, easing: EASE, fill: 'forwards' })];
            extra.slice().reverse().forEach((item, i) => moves.push(item.animate(
                { opacity: [1, 0], transform: ['none', 'translateY(8px)'] },
                { duration: CLOSE_MS - 80, delay: Math.min(i * 15, 80), easing: 'ease-in', fill: 'forwards' },
            )));
            await Promise.all(moves.map((move) => move.finished));

            this.open = false;
            await this.$nextTick();
            // The list is its real (shorter) height now; let go of the animations' end states.
            moves.forEach((move) => move.cancel());
        },
    };
}

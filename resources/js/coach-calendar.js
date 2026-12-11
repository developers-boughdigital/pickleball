// The lesson calendar on a coach's profile. The page sends every day in the booking window that
// still has a free time ({ '2026-12-19': [{ time, label, until, venue }] }); the player picks a
// day, then a time, and the form posts them. The server checks the slot again when booking.

const pad = (n) => String(n).padStart(2, '0');
const iso = (y, m, d) => `${y}-${pad(m)}-${pad(d)}`;

export default function coachCalendar({ days, today, picked = null, time = null }) {
    const dates = Object.keys(days).sort();
    const start = picked || dates[0] || today;

    return {
        days,
        today,
        date: picked,
        time: picked && time && (days[picked] || []).some((slot) => slot.time === time) ? time : null,
        year: Number(start.slice(0, 4)),
        month: Number(start.slice(5, 7)),

        get title() {
            return new Date(Date.UTC(this.year, this.month - 1, 1)).toLocaleDateString('en-AU', { month: 'long', year: 'numeric', timeZone: 'UTC' });
        },

        // Monday-first weeks, with blanks before the 1st.
        get cells() {
            const first = new Date(Date.UTC(this.year, this.month - 1, 1)).getUTCDay();
            const length = new Date(Date.UTC(this.year, this.month, 0)).getUTCDate();
            const blanks = (first + 6) % 7;
            const cells = Array.from({ length: blanks }, (_, i) => ({ key: `blank-${i}`, blank: true }));
            for (let d = 1; d <= length; d++) {
                const date = iso(this.year, this.month, d);
                cells.push({ key: date, date, day: d, free: (this.days[date] || []).length, past: date < this.today });
            }

            return cells;
        },

        get canGoBack() {
            return iso(this.year, this.month, 1) > this.today.slice(0, 8) + '01';
        },

        get canGoOn() {
            const last = dates[dates.length - 1];

            return Boolean(last) && iso(this.year, this.month, 31) < last;
        },

        get slots() {
            return this.date ? this.days[this.date] || [] : [];
        },

        get slot() {
            return this.slots.find((slot) => slot.time === this.time) || null;
        },

        get dayLabel() {
            if (!this.date) return '';
            const [y, m, d] = this.date.split('-').map(Number);

            return new Date(Date.UTC(y, m - 1, d)).toLocaleDateString('en-AU', { weekday: 'long', day: 'numeric', month: 'long', timeZone: 'UTC' });
        },

        // "Sat 19 Dec", for the book button.
        get shortDay() {
            if (!this.date) return '';
            const [y, m, d] = this.date.split('-').map(Number);

            return new Date(Date.UTC(y, m - 1, d)).toLocaleDateString('en-AU', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });
        },

        move(by) {
            const next = new Date(Date.UTC(this.year, this.month - 1 + by, 1));
            this.year = next.getUTCFullYear();
            this.month = next.getUTCMonth() + 1;
        },

        pick(cell) {
            if (!cell.free) return;
            this.date = cell.date;
            this.time = null;
        },

        signInUrl(base) {
            const query = new URLSearchParams();
            if (this.date) query.set('date', this.date);
            if (this.time) query.set('time', this.time);

            return query.size ? `${base}?${query}` : base;
        },
    };
}

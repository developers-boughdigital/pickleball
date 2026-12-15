const STRENGTH = [
    { label: 'Too short', color: 'bg-red-500' },
    { label: 'Weak', color: 'bg-red-500' },
    { label: 'Okay', color: 'bg-amber-500' },
    { label: 'Good', color: 'bg-brand-500' },
    { label: 'Strong', color: 'bg-emerald-500' },
];

const slug = (value) =>
    value
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

const escapeHtml = (text) => String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

/** The typed words after the logo, a line each: the same rules as App\Support\Brand::lines(). */
export function logoLines(typed) {
    const words = typed.trim().split(/\s+/).filter(Boolean);
    const last = words.pop() ?? '';
    const middle = words.pop() ?? '';

    return { small: words.join(' '), middle, last };
}

// The site's own mark (resources/views/components/site/logo.blade.php), for the preview.
const mark = (line) => `<svg viewBox="0 0 64 40" style="width:52px;height:auto" aria-hidden="true"><path d="M8 34 Q 32 -2 56 34" fill="none" stroke="#5DC293" stroke-width="3" stroke-linecap="round" stroke-dasharray="0.5 6"/><circle cx="32" cy="12" r="6" fill="#FFC93C"/><line x1="4" y1="35" x2="60" y2="35" stroke="${line}" stroke-width="3.5" stroke-linecap="round"/><line x1="32" y1="24" x2="32" y2="35" stroke="${line}" stroke-width="3.5" stroke-linecap="round"/></svg>`;

export const settingsForm = ({ name, logo, logoText = '', favicon = '', customFavicon = false, defaultFavicon = '' }) => ({
    dirty: false,
    name: name ?? '',
    logo, // current logo URL, or null for the built-in mark
    removeLogo: false,
    logoText: logoText ?? '',
    favicon,
    customFavicon,
    removeFavicon: false,

    /** The logo and its words as the site's header (or, dark, its footer) shows them. */
    brandHtml(dark) {
        const only = !this.logoText.trim();
        const picture = this.logo
            ? `<img src="${escapeHtml(this.logo)}" alt="" class="${only ? 'h-11 w-auto max-w-[220px]' : 'size-10'} rounded-xl object-contain">`
            : mark(dark ? '#FFFFFF' : '#0F1B2D');
        if (only) return `<span class="flex items-center">${picture}</span>`;

        const { small, middle, last } = logoLines(this.logoText);
        const words = [
            small && `<span class="text-[13px] leading-[13px] ${dark ? 'text-[#9fb3d1]' : 'text-muted'}">${escapeHtml(small)}</span>`,
            middle && `<span class="${dark ? 'text-ball' : 'text-court'}">${escapeHtml(middle)}</span>`,
            `<span class="${dark ? 'text-white' : 'text-navy'}">${escapeHtml(last)}</span>`,
        ].filter(Boolean).join('');

        return `<span class="flex items-center gap-2.5">${picture}<span class="grid font-display text-[17px] leading-[15px] font-bold">${words}</span></span>`;
    },

    pickFavicon(event) {
        const [file] = event.target.files;
        if (!file) return;

        this.favicon = URL.createObjectURL(file);
        this.customFavicon = true;
        this.removeFavicon = false;
    },

    clearFavicon() {
        this.favicon = defaultFavicon;
        this.customFavicon = false;
        this.removeFavicon = true;
        this.$refs.favicon.value = '';
        this.dirty = true;
    },
    showSecret: false,
    copied: false,

    pickLogo(event) {
        const [file] = event.target.files;
        if (!file) return;

        URL.revokeObjectURL(this.logo);
        this.logo = URL.createObjectURL(file);
        this.removeLogo = false;
    },

    clearLogo() {
        this.logo = null;
        this.removeLogo = true;
        this.$refs.logo.value = '';
        this.dirty = true;
    },

    async copy(text) {
        await navigator.clipboard?.writeText(text);
        this.copied = true;
        setTimeout(() => (this.copied = false), 1500);
    },
});

export const userForm = ({ name, email }) => ({
    dirty: false,
    name: name ?? '',
    email: email ?? '',
    password: '',
    showPassword: false,

    get initials() {
        const parts = this.name.split(/\s+/).filter(Boolean).slice(0, 2);
        return parts.map((part) => part[0].toUpperCase()).join('') || '?';
    },

    // A rough guide only; the server enforces the real password rules.
    get strength() {
        const password = this.password;
        let score = 0;

        if (password.length >= 8) score++;
        if (password.length >= 12) score++;
        if (/[a-z]/.test(password) && /[A-Z]/.test(password)) score++;
        if (/\d/.test(password) && /[^A-Za-z0-9]/.test(password)) score++;

        return { score, ...STRENGTH[score] };
    },
});

export const permissionForm = ({ module, name, nameTouched }) => ({
    dirty: false,
    module: module ?? '',
    name: name ?? '',
    nameTouched: Boolean(nameTouched),

    // Prefill the module prefix until the name is typed by hand.
    suggestName() {
        if (!this.nameTouched) this.name = this.module ? `${slug(this.module)}.` : '';
    },

    pickModule(module) {
        this.module = module;
        this.dirty = true;
        this.suggestName();
        this.$nextTick(() => this.$refs.name.focus());
    },
});

export const permissionPicker = () => ({
    selected: 0,
    total: 0,

    init() {
        this.refresh();
    },

    boxes(scope = this.$root) {
        return [...scope.querySelectorAll('input[name="permissions[]"]')];
    },

    countChecked(scope) {
        return this.boxes(scope).filter((box) => box.checked).length;
    },

    refresh() {
        this.total = this.boxes().length;
        this.selected = this.countChecked();
    },

    setAll(checked, scope = this.$root) {
        this.boxes(scope)
            .filter((box) => !box.disabled)
            .forEach((box) => (box.checked = checked));

        // Setting .checked from code fires no change event, so announce it ourselves.
        this.refresh();
        window.dispatchEvent(new CustomEvent('permissions-changed'));
        this.$dispatch('input');
    },
});

export const aiSettings = ({ provider, providers, model, testUrl, token }) => ({
    provider,
    providers,
    model: model ?? '',
    models: [],
    testing: false,
    result: '',
    ok: false,

    get info() {
        return this.providers[this.provider] ?? {};
    },

    // Model names don't carry over between providers.
    switched() {
        this.model = this.info.model ?? '';
        this.models = [];
        this.result = '';
    },

    async test() {
        this.testing = true;
        this.result = '';
        try {
            const body = new FormData();
            body.append('provider', this.provider);
            body.append('key', this.$refs[`key_${this.provider}`]?.value ?? '');
            body.append('base_url', this.$refs.base?.value ?? '');
            const response = await fetch(testUrl, { method: 'POST', body, headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' } });
            const data = await response.json();
            this.ok = Boolean(data.ok);
            this.result = data.message ?? Object.values(data.errors ?? {})[0]?.[0] ?? 'The check didn’t work.';
            this.models = data.models ?? [];
            if (this.ok && this.models.length && !this.models.includes(this.model)) {
                this.result += ` “${this.model || 'No model'}” isn’t among them; pick one from the Model list.`;
            }
        } catch {
            this.ok = false;
            this.result = 'The check didn’t work. Make sure you’re online and try again.';
        } finally {
            this.testing = false;
        }
    },
});

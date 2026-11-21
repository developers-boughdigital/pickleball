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

export const settingsForm = ({ name, logo }) => ({
    dirty: false,
    name: name ?? '',
    logo, // current logo URL, or null for the built-in mark
    removeLogo: false,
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

    // Start the name with the module ("Customers" → "customers.") until it's typed by hand.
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

        // Changing .checked from code fires no change event, so tell the
        // module cards to recount and the form that something changed.
        this.refresh();
        window.dispatchEvent(new CustomEvent('permissions-changed'));
        this.$dispatch('input');
    },
});

// System Settings › AI for writing articles: switch provider, test a key, and pick from the models it lists.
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

    // A model name belongs to one provider; start the new one from its suggestion.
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
            this.result = data.message ?? Object.values(data.errors ?? {})[0]?.[0] ?? 'The test didn’t work.';
            this.models = data.models ?? [];
            // Nothing picked yet, or a name the key can't use: offer the first one listed.
            if (this.ok && this.models.length && !this.models.includes(this.model)) {
                this.result += ` “${this.model || 'No model'}” isn’t among them; pick one from the Model list.`;
            }
        } catch {
            this.ok = false;
            this.result = 'The test didn’t work. Check your connection and try again.';
        } finally {
            this.testing = false;
        }
    },
});

@php
    $canEdit = auth()->user()->can('settings.update');
    $logoUrl = $settings['logo'] ? asset($settings['logo']) : null;
    $googleOn = filled($settings['google_client_id']) && filled($settings['google_client_secret']);
    $aiProvider = old('ai_provider', \App\Support\Articles\Ai::provider());
    $aiSaved = collect(\App\Support\Articles\Ai::PROVIDERS)->keys()->mapWithKeys(fn ($provider) => [$provider => filled($settings[\App\Support\Articles\Ai::keySetting($provider)] ?? null)]);
    $aiOn = \App\Support\Articles\Ai::ready();
@endphp

<x-admin.layout title="System Settings" :breadcrumb="['System', 'Settings']">
    {{-- data-reload: a full page load so the new name and logo show in the sidebar too. --}}
    <form
        method="POST"
        action="{{ route('admin.settings.update') }}"
        enctype="multipart/form-data"
        data-reload
        x-data="settingsForm(@js(['name' => old('app_name', $settings['app_name']), 'logo' => $logoUrl]))"
        @input="dirty = true"
        @change="dirty = true"
        class="space-y-3"
    >
        @csrf
        @method('PUT')
        <input type="hidden" name="remove_logo" :value="removeLogo ? 1 : 0" value="0">

        <x-admin.form-heading icon="sliders">
            <h1 class="truncate text-xl font-bold tracking-tight">System Settings</h1>
            <p class="truncate text-sm text-slate-500">
                @if ($canEdit)
                    Changes apply as soon as you save.
                @else
                    You can view these settings, but not change them.
                @endif
            </p>
        </x-admin.form-heading>

        <fieldset @disabled(! $canEdit) class="space-y-3">
            {{-- General --}}
            <section class="card p-4 sm:p-5">
                <h2 class="mb-3 text-sm font-semibold">General</h2>

                <div class="mb-4 flex flex-wrap items-center gap-4">
                    <div class="grid size-16 shrink-0 place-items-center overflow-hidden rounded-xl bg-ink-950 p-2">
                        <img x-show="logo" :src="logo" alt="Logo" class="max-h-full max-w-full object-contain" @if (! $logoUrl) x-cloak @endif src="{{ $logoUrl }}">
                        <x-admin.brand-mark x-show="! logo" class="size-11" :custom="false" />
                    </div>

                    <div class="min-w-0">
                        <p class="text-sm font-medium">Logo</p>
                        <p class="text-xs text-slate-500">PNG, JPG or WebP, up to 1 MB. Square works best.</p>

                        <div class="mt-2 flex items-center gap-2">
                            <label class="btn-outline h-7 cursor-pointer px-2.5 text-xs has-disabled:cursor-not-allowed has-disabled:opacity-50">
                                <x-icon name="upload" class="size-3.5" />
                                Upload
                                <input type="file" name="logo" x-ref="logo" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="pickLogo">
                            </label>
                            <button type="button" x-show="logo" @click="clearLogo" class="h-7 px-2 text-xs font-medium text-red-600 hover:text-red-800 disabled:hidden" @if (! $logoUrl) x-cloak @endif>
                                Use default
                            </button>
                        </div>
                        @error('logo') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <x-admin.input name="app_name" label="App name" icon="tag" :value="old('app_name', $settings['app_name'])" x-model="name" required maxlength="60" />
                    <x-admin.input name="app_url" label="App URL" type="url" icon="globe" :value="old('app_url', $settings['app_url'])" required maxlength="255" placeholder="https://example.com" />

                    <div>
                        <label for="timezone" class="mb-1 block text-sm font-medium">Timezone</label>
                        <div class="relative">
                            <x-icon name="clock" class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-slate-400" />
                            <select id="timezone" name="timezone" class="field w-full cursor-pointer appearance-none pr-8 pl-8">
                                @foreach ($timezones as $timezone)
                                    <option value="{{ $timezone }}" @selected(old('timezone', $settings['timezone']) === $timezone)>{{ str_replace('_', ' ', $timezone) }}</option>
                                @endforeach
                            </select>
                            <x-icon name="chevron-down" class="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-slate-500" />
                        </div>
                        @error('timezone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            {{-- Google --}}
            <section class="card p-4 sm:p-5">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2 class="text-sm font-semibold">Google sign-in</h2>
                    <span class="{{ $googleOn ? 'badge-success' : 'badge-muted' }}">{{ $googleOn ? 'On' : 'Off' }}</span>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-admin.input name="google_client_id" label="Client ID" icon="key" :value="old('google_client_id', $settings['google_client_id'])" maxlength="255" autocomplete="off" placeholder="1234-abc.apps.googleusercontent.com" hint="Clear it to turn Google sign-in off." />

                    <x-admin.input
                        name="google_client_secret"
                        label="Client secret"
                        type="password"
                        icon="lock"
                        x-bind:type="showSecret ? 'text' : 'password'"
                        maxlength="255"
                        autocomplete="new-password"
                        :placeholder="filled($settings['google_client_secret']) ? 'Saved. Leave blank to keep it' : 'GOCSPX-…'"
                    >
                        <button
                            type="button"
                            @click="showSecret = ! showSecret"
                            class="absolute top-1/2 right-1.5 grid size-6 -translate-y-1/2 place-items-center rounded text-slate-400 hover:text-ink-950"
                            :aria-label="showSecret ? 'Hide secret' : 'Show secret'"
                        >
                            <x-icon name="eye" class="size-4" x-show="! showSecret" />
                            <x-icon name="eye-off" class="size-4" x-show="showSecret" x-cloak />
                        </button>
                    </x-admin.input>

                    <div class="flex items-start gap-2 sm:col-span-2">
                        <div class="min-w-0 flex-1">
                            <x-admin.input
                                name="google_redirect"
                                label="Authorised redirect URI"
                                type="url"
                                icon="globe"
                                :value="old('google_redirect', $settings['google_redirect'])"
                                x-ref="redirect"
                                maxlength="255"
                                :placeholder="$googleCallback"
                                class="font-mono text-xs"
                                hint="Must match the URI in your OAuth client in the Google Cloud console. Leave blank for the default."
                            />
                        </div>
                        <button type="button" @click="copy($refs.redirect.value || @js($googleCallback))" class="btn-outline mt-6">
                            <x-icon name="copy" class="size-4" />
                            <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                        </button>
                    </div>
                </div>
            </section>

            {{-- The AI that writes article drafts. Each provider keeps its own key, so switching back and forth loses nothing. --}}
            <section class="card p-4 sm:p-5" x-data="aiSettings(@js([
                'provider' => $aiProvider,
                'providers' => \App\Support\Articles\Ai::PROVIDERS,
                'model' => old('ai_model', $settings['ai_model'] ?? '') ?: \App\Support\Articles\Ai::model(),
                'testUrl' => route('admin.settings.ai-test'),
                'token' => csrf_token(),
            ]))">
                <div class="mb-1 flex items-center justify-between gap-3">
                    <h2 class="text-sm font-semibold">AI for writing articles</h2>
                    <span class="{{ $aiOn ? 'badge-success' : 'badge-muted' }}">{{ $aiOn ? 'Connected: '.\App\Support\Articles\Ai::name() : 'Not connected' }}</span>
                </div>
                <p class="mb-3 text-xs text-slate-500">Articles › New article asks this AI for a first draft. Pick a provider, paste its API key, press Test, then pick a model. Switch any time; each provider keeps its own key.</p>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="ai_provider" class="mb-1 block text-sm font-medium">Provider</label>
                        <select id="ai_provider" name="ai_provider" x-model="provider" @change="switched()" class="field w-full">
                            @foreach (\App\Support\Articles\Ai::PROVIDERS as $key => $info)
                                <option value="{{ $key }}" @selected($aiProvider === $key)>{{ $info['label'] }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-slate-600" x-text="info.cost"></p>
                        <a x-show="info.keys" :href="info.keys" target="_blank" rel="noopener" class="mt-1 inline-block text-xs font-medium text-brand-600 hover:underline">Get an API key <x-icon name="external-link" class="inline size-3" /></a>
                    </div>

                    {{-- One key field per provider; only the chosen provider's shows. --}}
                    <div>
                        @foreach (\App\Support\Articles\Ai::PROVIDERS as $key => $info)
                            @php($field = \App\Support\Articles\Ai::keySetting($key))
                            <div x-show="provider === @js($key)" @if ($aiProvider !== $key) x-cloak @endif>
                                <x-admin.input :name="$field" :id="$field" :label="$info['name'] === 'the AI' ? 'API key' : $info['name'].' API key'" type="password" icon="key" maxlength="300" autocomplete="new-password"
                                    :placeholder="$aiSaved[$key] ? 'Saved. Leave blank to keep it' : $info['key_hint']" x-ref="key_{{ $key }}" />
                                @if ($aiSaved[$key])
                                    <label class="mt-1 flex items-center gap-2 text-xs text-slate-600">
                                        <input type="checkbox" name="remove_keys[]" value="{{ $field }}" class="size-3.5 accent-brand-500"> Remove the saved key
                                    </label>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    <div x-show="provider === 'custom'" @if ($aiProvider !== 'custom') x-cloak @endif class="sm:col-span-2">
                        <x-admin.input name="ai_base_url" label="API address" type="url" icon="globe" :value="old('ai_base_url', $settings['ai_base_url'] ?? '')" maxlength="255" x-ref="base"
                            placeholder="https://example.com/v1" hint="The part before /chat/completions. For a model on your own computer with Ollama: http://localhost:11434/v1" />
                    </div>

                    <div>
                        <label for="ai_model" class="mb-1 block text-sm font-medium">Model</label>
                        <input id="ai_model" name="ai_model" x-model="model" list="ai-models" maxlength="150" class="field w-full font-mono text-xs" :placeholder="info.model || 'Press Test to list the models'">
                        <datalist id="ai-models"><template x-for="name in models" :key="name"><option :value="name"></option></template></datalist>
                        <p class="mt-1 text-xs text-slate-500" x-show="provider === 'openrouter'">Free models end in “:free”; they’re listed first after a test.</p>
                        @error('ai_model') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-wrap items-end gap-2">
                        <button type="button" class="btn-outline" @click="test()" :disabled="testing">
                            <x-icon name="check" class="size-4" /> <span x-text="testing ? 'Testing…' : 'Test connection'">Test connection</span>
                        </button>
                        <p class="w-full text-xs" x-show="result" x-cloak :class="ok ? 'text-emerald-700' : 'text-red-600'" x-text="result"></p>
                    </div>

                    <details class="sm:col-span-2" @if ($errors->has('ai_max_tokens')) open @endif>
                        <summary class="cursor-pointer text-xs font-medium text-slate-600">Advanced</summary>
                        <div class="mt-2 max-w-xs">
                            <x-admin.input name="ai_max_tokens" label="Longest reply (tokens)" type="number" :value="old('ai_max_tokens', $settings['ai_max_tokens'] ?? '')" min="1000" max="128000" placeholder="8192"
                                hint="For providers other than Claude. A 3,000-word article needs about 6,000. Some models allow less." />
                        </div>
                    </details>
                </div>
            </section>
        </fieldset>

        @if ($canEdit)
            <x-admin.form-actions>
                <a href="{{ route('admin.settings') }}" class="btn-outline">Discard</a>
                <button class="btn-gold">
                    <x-icon name="check" class="size-4" />
                    Save settings
                </button>
            </x-admin.form-actions>
        @endif
    </form>

    {{-- Where the article studio lives. Only the Platform admin sees and saves this (Admin\SettingController::updateStudio). --}}
    @if (auth()->user()->hasRole(\App\Models\Role::SUPER_ADMIN))
        {{-- One-line php here: a block below the one-liner further up would get paired with it by Blade. --}}
        @php($studioMode = old('studio_mode', $studio['separate'] ? 'separate' : 'inside'))
        @php($studioRoles = old('studio_roles', $studio['roles']))
        @php($articleWords = ['articles.view' => 'see', 'articles.create' => 'write', 'articles.update' => 'edit', 'articles.publish' => 'publish', 'articles.delete' => 'delete'])
        {{-- data-reload: the menu and the studio's addresses change, so the page loads in full. --}}
        <form id="studio" method="POST" action="{{ route('admin.settings.studio') }}" data-reload class="mt-4 scroll-mt-4"
            x-data="{ mode: @js($studioMode), path: @js(old('studio_path', $studio['path'])) }">
            @csrf
            @method('PUT')
            <section class="card p-4 sm:p-5">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold">Article studio dashboard</h2>
                    <span class="badge-muted">Platform admin only</span>
                </div>
                <p class="mb-3 text-sm text-slate-500">Where people write and publish articles. Everything in it moves together: articles, new article, calendar, categories, tags and studio settings.</p>

                <div class="grid gap-2 sm:grid-cols-2">
                    <label class="flex cursor-pointer gap-3 rounded-lg border p-3 text-sm" :class="mode === 'inside' ? 'border-brand-400 bg-brand-50/50' : 'border-slate-200'">
                        <input type="radio" name="studio_mode" value="inside" x-model="mode" class="mt-0.5">
                        <span>
                            <span class="block font-semibold">Part of the main dashboard</span>
                            <span class="text-slate-500">“Articles” in this menu, at {{ url('admin/articles') }}. Who sees what follows each role’s permissions.</span>
                        </span>
                    </label>
                    <label class="flex cursor-pointer gap-3 rounded-lg border p-3 text-sm" :class="mode === 'separate' ? 'border-brand-400 bg-brand-50/50' : 'border-slate-200'">
                        <input type="radio" name="studio_mode" value="separate" x-model="mode" class="mt-0.5">
                        <span>
                            <span class="block font-semibold">A separate dashboard</span>
                            <span class="text-slate-500">Its own address and its own menu with only the studio, for the roles you pick below.</span>
                        </span>
                    </label>
                </div>

                <div x-show="mode === 'separate'" x-cloak class="mt-4 space-y-4">
                    <div>
                        <label for="studio_path" class="text-sm font-medium">Address</label>
                        <div class="mt-1 flex max-w-md items-center overflow-hidden rounded-lg border border-slate-200 bg-white focus-within:border-brand-400 focus-within:ring-2 focus-within:ring-brand-100">
                            <span class="shrink-0 bg-slate-50 px-2.5 py-1.5 text-sm text-slate-500">{{ url('/') }}/</span>
                            <input id="studio_path" name="studio_path" x-model="path" maxlength="30" class="h-8 min-w-0 flex-1 border-0 px-2 text-sm focus:ring-0 focus:outline-none" placeholder="studio" autocomplete="off">
                        </div>
                        <p class="mt-1 text-xs text-slate-500">Lower-case letters, numbers and hyphens. Articles will be at <span class="font-mono" x-text="@js(url('/')) + '/' + (path || 'studio') + '/articles'"></span>. Old /admin/articles links forward there.</p>
                        @error('studio_path') <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <fieldset>
                        <legend class="text-sm font-medium">Who can open it</legend>
                        <p class="mt-0.5 text-xs text-slate-500">The Platform admin always can. What each person can do inside still comes from their role’s Articles permissions in <a href="{{ route('admin.roles.index') }}" class="underline">Roles & Permissions</a>.</p>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                            <label class="flex items-start gap-2.5 rounded-lg border border-slate-200 bg-slate-50 p-2.5 text-sm">
                                <input type="checkbox" checked disabled class="mt-0.5 rounded border-slate-300">
                                <span><span class="font-medium">{{ \App\Models\Role::SUPER_ADMIN }}</span><span class="block text-xs text-slate-500">Always, with everything</span></span>
                            </label>
                            @foreach ($studio['allRoles'] as $role)
                                @php($can = collect($articleWords)->filter(fn ($word, $permission) => $role->permissions->contains('name', $permission)))
                                <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-slate-200 p-2.5 text-sm hover:bg-slate-50">
                                    <input type="checkbox" name="studio_roles[]" value="{{ $role->name }}" @checked(in_array($role->name, $studioRoles)) class="mt-0.5 rounded border-slate-300">
                                    <span class="min-w-0">
                                        <span class="font-medium">{{ $role->name }}</span>
                                        @if ($can->isEmpty())
                                            <span class="block text-xs text-amber-700">No Articles permissions yet, so they’d see nothing. <a href="{{ route('admin.roles.edit', $role) }}" class="underline">Give it some</a></span>
                                        @else
                                            <span class="block text-xs text-slate-500">Can {{ $can->values()->join(', ', ' and ') }} articles · <a href="{{ route('admin.roles.edit', $role) }}" class="underline">Change</a></span>
                                        @endif
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <p class="rounded-lg bg-slate-50 p-3 text-xs text-slate-600">
                        People whose roles only cover articles (writers and editors) land straight in the studio when they sign in.
                        Others see an “Article studio” link in the main menu.
                    </p>
                </div>

                {{-- The public pages' address, whichever dashboard the studio is in. --}}
                <div class="mt-5 border-t border-slate-100 pt-4" x-data="{ section: @js(old('articles_section', $studio['section'])), folder: @js(old('articles_folder', $studio['folder'])) }">
                    <h3 class="text-sm font-semibold">Public article pages</h3>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Where visitors read the articles. The brief’s address is <span class="font-mono">/university/articles/{slug}</span>.
                        Change it and every old address forwards to the new one for good (301), so links and Google keep working.
                    </p>
                    <div class="mt-3 flex flex-wrap items-end gap-2">
                        <label class="grid gap-1 text-sm">
                            <span class="font-medium">Section</span>
                            <span class="flex items-center overflow-hidden rounded-lg border border-slate-200 bg-white focus-within:border-brand-400 focus-within:ring-2 focus-within:ring-brand-100">
                                <span class="shrink-0 bg-slate-50 px-2.5 py-1.5 text-sm text-slate-500">{{ url('/') }}/</span>
                                <input name="articles_section" x-model="section" maxlength="30" required class="h-8 w-36 border-0 px-2 text-sm focus:ring-0 focus:outline-none" placeholder="university" autocomplete="off">
                            </span>
                        </label>
                        <label class="grid gap-1 text-sm">
                            <span class="font-medium">Article folder</span>
                            <span class="flex items-center overflow-hidden rounded-lg border border-slate-200 bg-white focus-within:border-brand-400 focus-within:ring-2 focus-within:ring-brand-100">
                                <span class="shrink-0 bg-slate-50 px-2 py-1.5 text-sm text-slate-500">/</span>
                                <input name="articles_folder" x-model="folder" maxlength="30" required class="h-8 w-28 border-0 px-2 text-sm focus:ring-0 focus:outline-none" placeholder="articles" autocomplete="off">
                                <span class="shrink-0 bg-slate-50 px-2 py-1.5 text-sm text-slate-500">/{slug}</span>
                            </span>
                        </label>
                        <button type="button" class="btn-outline" @click="section = 'university'; folder = 'articles'" x-show="section !== 'university' || folder !== 'articles'" x-cloak>Use the brief’s</button>
                    </div>
                    @error('articles_section') <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
                    @error('articles_folder') <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
                    <dl class="mt-3 grid gap-x-6 gap-y-1 text-xs sm:grid-cols-[auto_1fr]">
                        <dt class="text-slate-500">Section home</dt><dd class="font-mono" x-text="@js(url('/')) + '/' + (section || 'university')"></dd>
                        <dt class="text-slate-500">A category</dt><dd class="font-mono" x-text="@js(url('/')) + '/' + (section || 'university') + '/rules-and-scoring'"></dd>
                        <dt class="text-slate-500">An article</dt><dd class="font-mono" x-text="@js(url('/')) + '/' + (section || 'university') + '/' + (folder || 'articles') + '/pickleball-court-dimensions'"></dd>
                        <dt class="text-slate-500">An author</dt><dd class="font-mono" x-text="@js(url('/')) + '/' + (section || 'university') + '/authors/…'"></dd>
                    </dl>
                    @if ($studio['history'])
                        <p class="mt-2 text-xs text-slate-500">
                            Still forwarding:
                            @foreach ($studio['history'] as $old)
                                <span class="font-mono">/{{ $old['section'] }}/{{ $old['folder'] }}/…</span>@if (! $loop->last), @endif
                            @endforeach
                        </p>
                    @endif
                </div>

                <div class="mt-4 flex justify-end">
                    <button class="btn-gold"><x-icon name="check" class="size-4" /> Save</button>
                </div>
            </section>
        </form>
    @endif
</x-admin.layout>

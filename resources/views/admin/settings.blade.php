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
</x-admin.layout>

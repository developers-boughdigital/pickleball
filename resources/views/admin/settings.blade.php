@php
    $canEdit = auth()->user()->can('settings.update');
    $logoUrl = $settings['logo'] ? asset($settings['logo']) : null;
    $googleOn = filled($settings['google_client_id']) && filled($settings['google_client_secret']);
    $aiProvider = old('ai_provider', \App\Support\Articles\Ai::provider());
    $aiSaved = collect(\App\Support\Articles\Ai::PROVIDERS)->keys()->mapWithKeys(fn ($provider) => [$provider => filled($settings[\App\Support\Articles\Ai::keySetting($provider)] ?? null)]);
    $aiOn = \App\Support\Articles\Ai::ready();
@endphp

<x-admin.layout title="System Settings" :breadcrumb="['System', 'Settings']">
    {{-- data-reload: full page load so the new name and logo reach the sidebar. --}}
    <form
        method="POST"
        action="{{ route('admin.settings.update') }}"
        enctype="multipart/form-data"
        data-reload
        x-data="settingsForm(@js([
            'name' => old('app_name', $settings['app_name']),
            'logo' => $logoUrl,
            'logoText' => old('logo_text', $settings['logo_text']),
            'favicon' => \App\Support\Brand::favicon(),
            'customFavicon' => (bool) $settings['favicon'],
            'defaultFavicon' => asset('images/favicon.png'),
        ]))"
        @input="dirty = true"
        @change="dirty = true"
        class="space-y-3"
    >
        @csrf
        @method('PUT')
        <input type="hidden" name="remove_logo" :value="removeLogo ? 1 : 0" value="0">

        <x-admin.form-heading icon="sliders">
            <h1 class="truncate font-display text-2xl leading-7 font-bold sm:text-[28px] sm:leading-8">System Settings</h1>
            <p class="truncate text-sm text-muted">
                @if ($canEdit)
                    Changes apply as soon as you save.
                @else
                    You can view these settings, but not change them.
                @endif
            </p>
        </x-admin.form-heading>

        <fieldset @disabled(! $canEdit) class="space-y-3">
            {{-- Logo, the words after it, and the browser-tab icon, shown as visitors see them. --}}
            <section class="card p-3 sm:p-4">
                <h2 class="font-display text-lg leading-6 font-bold">Logo, name and icon</h2>
                <p class="mb-4 text-sm text-muted">What sits at the top left of every page, in the footer, and on the browser tab.</p>

                <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                    <div class="space-y-4">
                        {{-- Logo --}}
                        <div class="flex flex-wrap items-center gap-3">
                            <div class="grid size-16 shrink-0 place-items-center overflow-hidden rounded-xl bg-surface p-2 ring-1 ring-line">
                                <img x-show="logo" :src="logo" alt="Logo" class="max-h-full max-w-full object-contain" @if (! $logoUrl) x-cloak @endif src="{{ $logoUrl }}">
                                <x-admin.brand-mark x-show="! logo" class="size-11" :custom="false" />
                            </div>
                            <div class="min-w-0">
                                <p class="text-sm font-medium">Logo</p>
                                <p class="text-xs text-muted">PNG, JPG or WebP, up to 1 MB. Square works best; a wide one works best with no text after it.</p>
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

                        {{-- Words after the logo --}}
                        <div>
                            <x-admin.input name="logo_text" label="Text after the logo" icon="pencil" :value="old('logo_text', $settings['logo_text'])" x-model="logoText" maxlength="60" placeholder="No text, just the logo" hint="Each word goes on its own line: the last one dark, the one before it in colour. Leave it empty to show the logo on its own." />
                        </div>

                        {{-- Favicon --}}
                        <div class="flex flex-wrap items-center gap-3 border-t border-line pt-4">
                            <input type="hidden" name="remove_favicon" :value="removeFavicon ? 1 : 0" value="0">
                            <div class="grid size-16 shrink-0 place-items-center rounded-xl bg-surface ring-1 ring-line">
                                <img :src="favicon" src="{{ \App\Support\Brand::favicon() }}" alt="Browser tab icon" class="size-8 object-contain">
                            </div>
                            <div class="min-w-0">
                                <p class="text-sm font-medium">Browser tab icon (favicon)</p>
                                <p class="text-xs text-muted">PNG, JPG, WebP or ICO, up to 1 MB. A simple square picture reads best at this size.</p>
                                <div class="mt-2 flex items-center gap-2">
                                    <label class="btn-outline h-7 cursor-pointer px-2.5 text-xs has-disabled:cursor-not-allowed has-disabled:opacity-50">
                                        <x-icon name="upload" class="size-3.5" />
                                        Upload
                                        <input type="file" name="favicon" x-ref="favicon" accept="image/png,image/jpeg,image/webp,image/x-icon,.ico" class="sr-only" @change="pickFavicon">
                                    </label>
                                    <button type="button" x-show="customFavicon" @click="clearFavicon" class="h-7 px-2 text-xs font-medium text-red-600 hover:text-red-800 disabled:hidden" @if (! $settings['favicon']) x-cloak @endif>
                                        Use default
                                    </button>
                                </div>
                                @error('favicon') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>
                        </div>
                    </div>

                    {{-- Preview: the site's header, its footer and a browser tab. --}}
                    <div class="min-w-0 space-y-2" aria-label="Preview">
                        <p class="text-xs font-bold tracking-wide text-muted uppercase">How it looks</p>
                        <div class="overflow-hidden rounded-xl ring-1 ring-line">
                            {{-- Browser tab --}}
                            <div class="flex items-end gap-1 bg-[#dfe5ee] px-2 pt-2">
                                <div class="flex max-w-60 min-w-0 items-center gap-2 rounded-t-lg bg-white px-3 py-1.5 text-xs">
                                    <img :src="favicon" src="{{ \App\Support\Brand::favicon() }}" alt="" class="size-4 shrink-0 object-contain">
                                    <span class="truncate" x-text="'Home · ' + (name || 'Your site')">Home · {{ $settings['app_name'] }}</span>
                                </div>
                            </div>
                            {{-- Header --}}
                            <div class="flex h-[72px] items-center border-b border-line bg-white px-4">
                                <div x-html="brandHtml(false)"></div>
                            </div>
                            {{-- Footer --}}
                            <div class="flex h-[84px] items-center bg-navy px-4">
                                <div x-html="brandHtml(true)"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- General --}}
            <section class="card p-3 sm:p-4">
                <h2 class="mb-3 font-display text-lg leading-6 font-bold">General</h2>

                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    <x-admin.input name="app_name" label="App name" icon="tag" :value="old('app_name', $settings['app_name'])" x-model="name" required maxlength="60" />
                    <x-admin.input name="app_url" label="App URL" type="url" icon="globe" :value="old('app_url', $settings['app_url'])" required maxlength="255" placeholder="The site’s full address, with https://" />

                    <div>
                        <label for="timezone" class="mb-1 block text-sm font-medium">Timezone</label>
                        <div class="relative">
                            <x-icon name="clock" class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-line-strong" />
                            <select id="timezone" name="timezone" class="field w-full cursor-pointer appearance-none pr-8 pl-8">
                                @foreach ($timezones as $timezone)
                                    <option value="{{ $timezone }}" @selected(old('timezone', $settings['timezone']) === $timezone)>{{ str_replace('_', ' ', $timezone) }}</option>
                                @endforeach
                            </select>
                            <x-icon name="chevron-down" class="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted" />
                        </div>
                        @error('timezone') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>
            </section>

            {{-- Google --}}
            <section class="card p-3 sm:p-4">
                <div class="mb-3 flex items-center justify-between gap-3">
                    <h2 class="font-display text-lg leading-6 font-bold">Google sign-in</h2>
                    <span class="{{ $googleOn ? 'badge-success' : 'badge-muted' }}">{{ $googleOn ? 'On' : 'Off' }}</span>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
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
                            class="absolute top-1/2 right-1.5 grid size-6 -translate-y-1/2 place-items-center rounded text-line-strong hover:text-ink-950"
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
                        <button type="button" @click="copy($refs.redirect.value || @js($googleCallback))" class="btn-outline mt-4">
                            <x-icon name="copy" class="size-4" />
                            <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                        </button>
                    </div>
                </div>
            </section>

            {{-- AI for drafts. Each provider keeps its own key, so switching loses nothing. --}}
            <section class="card p-3 sm:p-4" x-data="aiSettings(@js([
                'provider' => $aiProvider,
                'providers' => \App\Support\Articles\Ai::PROVIDERS,
                'model' => old('ai_model', $settings['ai_model'] ?? '') ?: \App\Support\Articles\Ai::model(),
                'testUrl' => route('admin.settings.ai-test'),
                'token' => csrf_token(),
            ]))">
                <div class="mb-1 flex items-center justify-between gap-3">
                    <h2 class="font-display text-lg leading-6 font-bold">AI for writing articles</h2>
                    <span class="{{ $aiOn ? 'badge-success' : 'badge-muted' }}">{{ $aiOn ? 'Connected: '.\App\Support\Articles\Ai::name() : 'Not connected' }}</span>
                </div>
                <p class="mb-3 text-xs text-muted">Articles › New article asks this AI for a first draft. Pick a provider, paste its API key, press Check connection, then pick a model. Switch any time; each provider keeps its own key.</p>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <label for="ai_provider" class="mb-1 block text-sm font-medium">Provider</label>
                        <select id="ai_provider" name="ai_provider" x-model="provider" @change="switched()" class="field w-full">
                            @foreach (\App\Support\Articles\Ai::PROVIDERS as $key => $info)
                                <option value="{{ $key }}" @selected($aiProvider === $key)>{{ $info['label'] }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-muted" x-text="info.cost"></p>
                        <a x-show="info.keys" :href="info.keys" target="_blank" rel="noopener" class="mt-1 inline-block text-xs font-medium text-brand-600 hover:underline">Get an API key <x-icon name="external-link" class="inline size-3" /></a>
                    </div>

                    <div>
                        @foreach (\App\Support\Articles\Ai::PROVIDERS as $key => $info)
                            @php($field = \App\Support\Articles\Ai::keySetting($key))
                            <div x-show="provider === @js($key)" @if ($aiProvider !== $key) x-cloak @endif>
                                <x-admin.input :name="$field" :id="$field" :label="$info['name'] === 'the AI' ? 'API key' : $info['name'].' API key'" type="password" icon="key" maxlength="300" autocomplete="new-password"
                                    :placeholder="$aiSaved[$key] ? 'Saved. Leave blank to keep it' : $info['key_hint']" x-ref="key_{{ $key }}" />
                                @if ($aiSaved[$key])
                                    <label class="mt-1 flex items-center gap-2 text-xs text-muted">
                                        <input type="checkbox" name="remove_keys[]" value="{{ $field }}" class="size-3.5 accent-brand-500"> Remove the saved key
                                    </label>
                                @endif
                            </div>
                        @endforeach
                    </div>

                    <div x-show="provider === 'custom'" @if ($aiProvider !== 'custom') x-cloak @endif class="sm:col-span-2">
                        <x-admin.input name="ai_base_url" label="API address" type="url" icon="globe" :value="old('ai_base_url', $settings['ai_base_url'] ?? '')" maxlength="255" x-ref="base"
                            placeholder="The provider’s API address" hint="The part before /chat/completions. For a model on your own computer with Ollama: http://localhost:11434/v1" />
                    </div>

                    <div>
                        <label for="ai_model" class="mb-1 block text-sm font-medium">Model</label>
                        <input id="ai_model" name="ai_model" x-model="model" list="ai-models" maxlength="150" class="field w-full font-mono text-xs" :placeholder="info.model || 'Press Check connection to list the models'">
                        <datalist id="ai-models"><template x-for="name in models" :key="name"><option :value="name"></option></template></datalist>
                        <p class="mt-1 text-xs text-muted" x-show="provider === 'openrouter'">Free models end in “:free”; they’re listed first after a check.</p>
                        @error('ai_model') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex flex-wrap items-end gap-2">
                        <button type="button" class="btn-outline" @click="test()" :disabled="testing">
                            <x-icon name="check" class="size-4" /> <span x-text="testing ? 'Checking…' : 'Check connection'">Check connection</span>
                        </button>
                        <p class="w-full text-xs" x-show="result" x-cloak :class="ok ? 'text-emerald-700' : 'text-red-600'" x-text="result"></p>
                    </div>

                    <details class="sm:col-span-2" @if ($errors->has('ai_max_tokens')) open @endif>
                        <summary class="cursor-pointer text-xs font-medium text-muted">Advanced</summary>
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

    {{-- Where venue, club and coach pictures are saved. Its own form: S3 is checked before it's saved. --}}
    @php($mediaDriver = old('media_driver', \App\Support\Media\MediaStorage::usesS3() ? 's3' : 'public'))
    @php($s3Saved = filled($settings['s3_secret'] ?? null))
    <form id="storage" method="POST" action="{{ route('admin.settings.storage') }}" class="mt-4 scroll-mt-4"
        x-data="{ driver: @js($mediaDriver), folder: @js(old('media_folder', \App\Support\Media\MediaStorage::folder())), showSecret: false }">
        @csrf
        @method('PUT')
        <section class="card p-3 sm:p-4">
            <div class="mb-1 flex items-center justify-between gap-3">
                <h2 class="font-display text-lg leading-6 font-bold">Image storage</h2>
                <span class="{{ \App\Support\Media\MediaStorage::usesS3() ? 'badge-success' : 'badge-muted' }}">
                    {{ \App\Support\Media\MediaStorage::usesS3() ? 'S3: '.config('media.s3.bucket') : 'This website: /'.\App\Support\Media\MediaStorage::folder() }}
                </span>
            </div>
            <p class="mb-3 text-xs text-muted">Pictures of venues, clubs and coaches, uploaded here or by owners and coaches from their own pages, are saved here. Changing this only affects new pictures; ones already saved keep showing from where they are.</p>

            <fieldset @disabled(! $canEdit) class="space-y-3">
                <div class="grid gap-2 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-3 transition hover:border-line-strong has-checked:border-brand-400 has-checked:bg-brand-50 has-checked:ring-1 has-checked:ring-brand-400">
                        <input type="radio" name="media_driver" value="public" x-model="driver" class="mt-1 accent-brand-500" @checked($mediaDriver === 'public')>
                        <span>
                            <span class="block text-sm font-bold text-navy">A folder on this website</span>
                            <span class="block text-xs text-muted">No setup. Pictures sit next to the site’s own files and are backed up with them.</span>
                        </span>
                    </label>
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-line p-3 transition hover:border-line-strong has-checked:border-brand-400 has-checked:bg-brand-50 has-checked:ring-1 has-checked:ring-brand-400">
                        <input type="radio" name="media_driver" value="s3" x-model="driver" class="mt-1 accent-brand-500" @checked($mediaDriver === 's3')>
                        <span>
                            <span class="block text-sm font-bold text-navy">Amazon S3 or an S3-compatible service</span>
                            <span class="block text-xs text-muted">Keeps pictures off the web server. Also Cloudflare R2, DigitalOcean Spaces, Wasabi or Backblaze B2.</span>
                        </span>
                    </label>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    <div>
                        <x-admin.input name="media_folder" label="Folder" icon="image" x-model="folder" maxlength="60" autocomplete="off" placeholder="uploads" />
                        <p class="mt-1 text-xs text-muted" x-show="driver === 'public'">
                            Inside the public folder. Pictures open from <span class="font-mono" x-text="@js(url('/')) + '/' + (folder || 'uploads') + '/venues/…'"></span>
                        </p>
                        <p class="mt-1 text-xs text-muted" x-show="driver === 's3'" x-cloak>The start of every picture’s name in the bucket, so one bucket can hold more than this site.</p>
                    </div>
                </div>

                <div x-show="driver === 's3'" @if ($mediaDriver !== 's3') x-cloak @endif class="space-y-3 border-t border-line pt-3">
                    @error('s3')
                        <p class="flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-[#b42318]" role="alert">
                            <x-icon name="triangle-alert" class="mt-0.5 size-4 shrink-0" /> {{ $message }}
                        </p>
                    @enderror
                    <div class="grid gap-3 sm:grid-cols-2">
                        <x-admin.input name="s3_key" label="Access key ID" icon="key" :value="old('s3_key', $settings['s3_key'] ?? '')" maxlength="128" autocomplete="off" class="font-mono text-xs" placeholder="AKIA…" />
                        <x-admin.input name="s3_secret" label="Secret access key" type="password" icon="lock" x-bind:type="showSecret ? 'text' : 'password'" maxlength="128" autocomplete="new-password"
                            :placeholder="$s3Saved ? 'Saved. Leave blank to keep it' : 'The secret shown once when the key was made'">
                            <button type="button" @click="showSecret = ! showSecret" class="absolute top-1/2 right-1.5 grid size-6 -translate-y-1/2 place-items-center rounded text-line-strong hover:text-ink-950" :aria-label="showSecret ? 'Hide secret' : 'Show secret'">
                                <x-icon name="eye" class="size-4" x-show="! showSecret" />
                                <x-icon name="eye-off" class="size-4" x-show="showSecret" x-cloak />
                            </button>
                        </x-admin.input>
                        <x-admin.input name="s3_bucket" label="Bucket" icon="database" :value="old('s3_bucket', $settings['s3_bucket'] ?? '')" maxlength="63" autocomplete="off" placeholder="dink-circle-pictures" />
                        <x-admin.input name="s3_region" label="Region" icon="globe" :value="old('s3_region', $settings['s3_region'] ?? 'ap-southeast-2')" maxlength="40" autocomplete="off" placeholder="ap-southeast-2"
                            hint="Sydney is ap-southeast-2. Cloudflare R2 uses auto." />
                        <x-admin.input name="s3_endpoint" label="Endpoint" type="url" icon="globe" :value="old('s3_endpoint', $settings['s3_endpoint'] ?? '')" maxlength="255" autocomplete="off" optional
                            placeholder="https://<account>.r2.cloudflarestorage.com" hint="Leave blank for Amazon S3. Other services give you this address." />
                        <x-admin.input name="s3_url" label="Public address" type="url" icon="link" :value="old('s3_url', $settings['s3_url'] ?? '')" maxlength="255" autocomplete="off" optional
                            placeholder="https://pictures.ourpostcode.com.au" hint="If pictures are served from a CDN or your own domain. Blank uses the bucket’s address." />
                    </div>
                    <p class="text-xs text-muted">The bucket must let visitors read files (a public bucket, or a public address in front of it). When you save, the site uploads a small file, opens it from the web and deletes it again. S3 is only switched on if all three work.</p>
                </div>

                @if ($s3Saved)
                    <label class="flex items-center gap-2 text-xs text-muted" x-show="driver === 'public'" @if ($mediaDriver !== 'public') x-cloak @endif>
                        <input type="checkbox" name="forget_s3" value="1" class="size-3.5 accent-brand-500"> Also forget the saved S3 keys
                    </label>
                @endif

                {{-- Compression: 0% keeps every detail (lossless); more gives smaller, faster pictures. --}}
                <div class="border-t border-line pt-3" x-data="{
                    level: @js((int) old('media_compression', \App\Support\Media\ListingPhotos::compression())),
                    get label() { return this.level === 0 ? 'Off' : this.level + '%' },
                    get note() {
                        if (this.level === 0) return 'Off: pictures keep every detail, exactly as cropped. The largest files.';
                        if (this.level <= 20) return 'Light: looks the same as the original, with files several times smaller.';
                        if (this.level <= 45) return 'Medium: fine detail softens a little up close. Small files that load quickly on phones.';
                        return 'Strong: blur and blocky patches show up close. The smallest files.';
                    },
                }">
                    <div class="flex items-baseline justify-between gap-3">
                        <label for="media_compression" class="text-sm font-bold text-navy">Compression</label>
                        <span class="rounded-md px-2 py-0.5 font-mono text-sm font-bold"
                            :class="level === 0 ? 'bg-emerald-50 text-emerald-700' : level <= 45 ? 'bg-brand-50 text-brand-700' : 'bg-amber-50 text-amber-700'"
                            x-text="label">{{ \App\Support\Media\ListingPhotos::compression() ?: 'Off' }}</span>
                    </div>
                    <input type="range" id="media_compression" name="media_compression" min="0" max="{{ \App\Support\Media\ListingPhotos::MAX_COMPRESSION }}" step="5"
                        x-model.number="level" class="mt-2 w-full cursor-pointer accent-brand-500" aria-describedby="media_compression_note">
                    {{-- Quick picks under the bar. --}}
                    <div class="mt-1 flex justify-between text-xs">
                        @foreach ([0 => 'Off', 20 => '20%', 40 => '40%', 60 => '60%', 80 => '80%'] as $step => $name)
                            <button type="button" @click="level = {{ $step }}" class="rounded px-1 font-medium hover:text-navy"
                                :class="level === {{ $step }} ? 'text-navy underline underline-offset-2' : 'text-muted'">{{ $name }}</button>
                        @endforeach
                    </div>
                    <p id="media_compression_note" class="mt-1 text-xs text-muted" x-text="note"></p>
                    <p class="mt-1 text-xs text-muted">Applies to pictures saved from now on; ones already saved are left as they are.</p>
                    @error('media_compression') <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $message }}</p> @enderror
                </div>

                @if ($canEdit)
                    <div class="flex justify-end">
                        <button class="btn-gold">
                            <x-icon name="check" class="size-4" />
                            <span x-text="driver === 's3' ? 'Check and save' : 'Save'">Save</span>
                        </button>
                    </div>
                @endif
            </fieldset>
        </section>
    </form>

    {{-- Article studio: only the Platform admin sees and saves this. --}}
    @if (auth()->user()->hasRole(\App\Models\Role::SUPER_ADMIN))
        {{-- One-line php only from here down: Blade pairs a one-liner above with the next block's end. --}}
        @php($studioMode = old('studio_mode', $studio['separate'] ? 'separate' : 'inside'))
        @php($studioRoles = old('studio_roles', $studio['roles']))
        @php($articleWords = ['articles.view' => 'see', 'articles.create' => 'write', 'articles.update' => 'edit', 'articles.publish' => 'publish', 'articles.delete' => 'delete'])
        {{-- data-reload: the menu and studio URLs change, so do a full page load. --}}
        <form id="studio" method="POST" action="{{ route('admin.settings.studio') }}" data-reload class="mt-4 scroll-mt-4"
            x-data="{ mode: @js($studioMode), path: @js(old('studio_path', $studio['path'])) }">
            @csrf
            @method('PUT')
            <section class="card p-3 sm:p-4">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-display text-lg leading-6 font-bold">Article studio dashboard</h2>
                    <span class="badge-muted">Platform admin only</span>
                </div>
                <p class="mb-3 text-sm text-muted">Where people write and publish articles. Everything in it moves together: articles, new article, calendar, categories, tags and studio settings.</p>

                <div class="grid gap-2 sm:grid-cols-2">
                    <label class="flex cursor-pointer gap-3 rounded-lg border p-3 text-sm" :class="mode === 'inside' ? 'border-brand-400 bg-brand-50/50' : 'border-line'">
                        <input type="radio" name="studio_mode" value="inside" x-model="mode" class="mt-0.5">
                        <span>
                            <span class="block font-semibold">Part of the main dashboard</span>
                            <span class="text-muted">“Articles” in this menu, at {{ url('admin/articles') }}. Who sees what follows each role’s permissions.</span>
                        </span>
                    </label>
                    <label class="flex cursor-pointer gap-3 rounded-lg border p-3 text-sm" :class="mode === 'separate' ? 'border-brand-400 bg-brand-50/50' : 'border-line'">
                        <input type="radio" name="studio_mode" value="separate" x-model="mode" class="mt-0.5">
                        <span>
                            <span class="block font-semibold">A separate dashboard</span>
                            <span class="text-muted">Its own address and its own menu with only the studio, for the roles you pick below.</span>
                        </span>
                    </label>
                </div>

                <div x-show="mode === 'separate'" x-cloak class="mt-4 space-y-3">
                    <div>
                        <label for="studio_path" class="text-sm font-medium">Address</label>
                        <div class="mt-1 flex max-w-md items-center overflow-hidden rounded-lg border border-line bg-white focus-within:border-brand-400 focus-within:ring-2 focus-within:ring-brand-100">
                            <span class="shrink-0 bg-surface px-2.5 py-1.5 text-sm text-muted">{{ url('/') }}/</span>
                            <input id="studio_path" name="studio_path" x-model="path" maxlength="30" class="h-8 min-w-0 flex-1 border-0 px-2 text-sm focus:ring-0 focus:outline-none" placeholder="studio" autocomplete="off">
                        </div>
                        <p class="mt-1 text-xs text-muted">Lower-case letters, numbers and hyphens. Articles will be at <span class="font-mono" x-text="@js(url('/')) + '/' + (path || 'studio') + '/articles'"></span>. Old /admin/articles links forward there.</p>
                        @error('studio_path') <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <fieldset>
                        <legend class="text-sm font-medium">Who can open it</legend>
                        <p class="mt-0.5 text-xs text-muted">The Platform admin always can. What each person can do inside still comes from their role’s Articles permissions in <a href="{{ route('admin.roles.index') }}" class="underline">Roles & Permissions</a>.</p>
                        <div class="mt-2 grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                            <label class="flex items-start gap-2.5 rounded-lg border border-line bg-surface p-2.5 text-sm">
                                <input type="checkbox" checked disabled class="mt-0.5 rounded border-line-strong">
                                <span><span class="font-medium">{{ \App\Models\Role::SUPER_ADMIN }}</span><span class="block text-xs text-muted">Always, with everything</span></span>
                            </label>
                            @foreach ($studio['allRoles'] as $role)
                                @php($can = collect($articleWords)->filter(fn ($word, $permission) => $role->permissions->contains('name', $permission)))
                                <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-line p-2.5 text-sm hover:bg-surface">
                                    <input type="checkbox" name="studio_roles[]" value="{{ $role->name }}" @checked(in_array($role->name, $studioRoles)) class="mt-0.5 rounded border-line-strong">
                                    <span class="min-w-0">
                                        <span class="font-medium">{{ $role->name }}</span>
                                        @if ($can->isEmpty())
                                            <span class="block text-xs text-amber-700">No Articles permissions yet, so they’d see nothing. <a href="{{ route('admin.roles.edit', $role) }}" class="underline">Give it some</a></span>
                                        @else
                                            <span class="block text-xs text-muted">Can {{ $can->values()->join(', ', ' and ') }} articles · <a href="{{ route('admin.roles.edit', $role) }}" class="underline">Change</a></span>
                                        @endif
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <p class="rounded-lg bg-surface p-3 text-xs text-muted">
                        People whose roles only cover articles (writers and editors) land straight in the studio when they sign in.
                        Others see an “Article studio” link in the main menu.
                    </p>
                </div>

                {{-- Applies whichever dashboard the studio is in. --}}
                <div class="mt-4 border-t border-line pt-4" x-data="{ section: @js(old('articles_section', $studio['section'])), folder: @js(old('articles_folder', $studio['folder'])) }">
                    <h3 class="font-display text-lg leading-6 font-bold">Public article pages</h3>
                    <p class="mt-0.5 text-xs text-muted">
                        The address of the whole Learn hub: the hub itself, the guides, videos and FAQs, and the “Learn” link in the menu.
                        The brief’s address is <span class="font-mono">/university/articles/{slug}</span>; <span class="font-mono">learn</span> works too.
                        Change it and every old address forwards to the new one for good (301), so links and Google keep working.
                    </p>
                    <div class="mt-3 flex flex-wrap items-end gap-2">
                        <label class="grid gap-1 text-sm">
                            <span class="font-medium">Section</span>
                            <span class="flex items-center overflow-hidden rounded-lg border border-line bg-white focus-within:border-brand-400 focus-within:ring-2 focus-within:ring-brand-100">
                                <span class="shrink-0 bg-surface px-2.5 py-1.5 text-sm text-muted">{{ url('/') }}/</span>
                                <input name="articles_section" x-model="section" maxlength="30" required class="h-8 w-36 border-0 px-2 text-sm focus:ring-0 focus:outline-none" placeholder="university" autocomplete="off">
                            </span>
                        </label>
                        <label class="grid gap-1 text-sm">
                            <span class="font-medium">Article folder</span>
                            <span class="flex items-center overflow-hidden rounded-lg border border-line bg-white focus-within:border-brand-400 focus-within:ring-2 focus-within:ring-brand-100">
                                <span class="shrink-0 bg-surface px-2 py-1.5 text-sm text-muted">/</span>
                                <input name="articles_folder" x-model="folder" maxlength="30" required class="h-8 w-28 border-0 px-2 text-sm focus:ring-0 focus:outline-none" placeholder="articles" autocomplete="off">
                                <span class="shrink-0 bg-surface px-2 py-1.5 text-sm text-muted">/{slug}</span>
                            </span>
                        </label>
                        <button type="button" class="btn-outline" @click="section = 'university'; folder = 'articles'" x-show="section !== 'university' || folder !== 'articles'" x-cloak>Use the brief’s</button>
                    </div>
                    @error('articles_section') <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
                    @error('articles_folder') <p class="mt-1 text-xs font-medium text-red-600">{{ $message }}</p> @enderror
                    <dl class="mt-3 grid gap-x-6 gap-y-1 text-xs sm:grid-cols-[auto_1fr]">
                        <dt class="text-muted">Learn hub</dt><dd class="font-mono" x-text="@js(url('/')) + '/' + (section || 'university')"></dd>
                        <dt class="text-muted">All guides</dt><dd class="font-mono" x-text="@js(url('/')) + '/' + (section || 'university') + '/' + (folder || 'articles')"></dd>
                        <dt class="text-muted">A category</dt><dd class="font-mono" x-text="@js(url('/')) + '/' + (section || 'university') + '/rules-and-scoring'"></dd>
                        <dt class="text-muted">An article</dt><dd class="font-mono" x-text="@js(url('/')) + '/' + (section || 'university') + '/' + (folder || 'articles') + '/pickleball-court-dimensions'"></dd>
                        <dt class="text-muted">An author</dt><dd class="font-mono" x-text="@js(url('/')) + '/' + (section || 'university') + '/authors/…'"></dd>
                        <dt class="text-muted">Videos</dt><dd class="font-mono" x-text="@js(url('/')) + '/' + (section || 'university') + '/videos'"></dd>
                        <dt class="text-muted">FAQs</dt><dd class="font-mono" x-text="@js(url('/')) + '/' + (section || 'university') + '/faqs'"></dd>
                    </dl>
                    @if ($studio['history'])
                        <p class="mt-2 text-xs text-muted">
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

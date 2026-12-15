{{--
    Contact > Email provider: how every email from the site goes out (form emails, sign-in links, bookings).
    Picking a provider fills in its server, port and security, and says where to get the login.
--}}
@php
    $canMail = auth()->user()->can('settings.update');
    $fromDashboard = fn (string $key) => in_array($key, $savedMail);
    // Alpine gets the presets without the long help text it doesn't need to fill boxes.
    $presets = collect($providers)->map(fn (array $p) => collect($p)->only(['host', 'port', 'scheme', 'username_value'])->all());
@endphp

<x-admin.layout title="Email provider" :breadcrumb="['Contact', 'Email provider']">
    <x-admin.page-header title="Email provider" subtitle="How the site sends every email: form messages, automatic replies, sign-in links and bookings." />

    <div class="mt-4 grid gap-3 xl:grid-cols-[minmax(0,1fr)_22rem]">
        <section id="mail" class="card min-w-0 p-4"
            x-data="{
                provider: @js(old('mail_provider', $provider)),
                presets: @js($presets),
                pick() {
                    const preset = this.presets[this.provider];
                    if (! preset) return;
                    this.$refs.host.value = preset.host;
                    this.$refs.port.value = preset.port;
                    this.$refs.scheme.value = preset.scheme;
                    if (preset.username_value) this.$refs.username.value = preset.username_value;
                },
                get smtp() { return this.provider !== '' && this.provider !== 'log' },
            }">
            @if (($mail['mail_mailer'] ?? 'log') !== 'smtp')
                <p class="rounded-md bg-ball-soft px-3 py-2 text-sm font-bold text-navy ring-1 ring-ball">Emails are only written to the log file right now, not sent. Pick your provider below.</p>
            @endif

            @if ($canMail)
                <form method="POST" action="{{ route('admin.contact.mail') }}" class="mt-3 space-y-4">
                    @csrf @method('PUT')
                    <div>
                        <label for="mail_provider" class="mb-1 block text-sm font-bold text-navy">Provider</label>
                        <select id="mail_provider" name="mail_provider" x-model="provider" @change="pick()" class="field w-full">
                            <option value="">Use the server’s .env settings</option>
                            @foreach ($providers as $key => $preset)
                                <option value="{{ $key }}">{{ $preset['label'] }}</option>
                            @endforeach
                            <option value="log">Don’t send yet (write emails to the log file)</option>
                        </select>
                        @error('mail_provider') <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $message }}</p> @enderror
                    </div>

                    @foreach ($providers as $key => $preset)
                        <div x-show="provider === @js($key)" x-cloak class="rounded-lg bg-court-soft p-3 text-sm text-navy">
                            <p>{{ $preset['help'] }}</p>
                            @isset($preset['link'])
                                <a href="{{ $preset['link'] }}" target="_blank" rel="noopener" class="mt-1 inline-flex items-center gap-1 font-bold underline">Open {{ $preset['label'] }} <x-icon name="external-link" class="size-3.5" /></a>
                            @endisset
                        </div>
                    @endforeach

                    <div x-show="smtp" class="space-y-3">
                        <div class="grid grid-cols-[minmax(0,1fr)_6rem] gap-2">
                            <div>
                                <label for="mail_host" class="mb-1 block text-sm font-bold text-navy">Server</label>
                                <input id="mail_host" name="mail_host" x-ref="host" value="{{ old('mail_host', $mail['mail_host']) }}" class="field w-full"
                                    :placeholder="provider === 'hosting' ? 'mail.yourdomain.com.au' : 'Your provider’s SMTP server'">
                                @error('mail_host') <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label for="mail_port" class="mb-1 block text-sm font-bold text-navy">Port</label>
                                <input id="mail_port" name="mail_port" type="number" x-ref="port" value="{{ old('mail_port', $mail['mail_port']) }}" placeholder="587" class="field w-full">
                                @error('mail_port') <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <div>
                            <label for="mail_scheme" class="mb-1 block text-sm font-bold text-navy">Security</label>
                            <select id="mail_scheme" name="mail_scheme" x-ref="scheme" class="field w-full">
                                <option value="">Automatic (SSL on 465, otherwise STARTTLS)</option>
                                <option value="smtp" @selected(old('mail_scheme', $mail['mail_scheme']) === 'smtp')>STARTTLS (usually port 587)</option>
                                <option value="smtps" @selected(old('mail_scheme', $mail['mail_scheme']) === 'smtps')>SSL/TLS (usually port 465)</option>
                            </select>
                        </div>
                        <div>
                            <label for="mail_username" class="mb-1 block text-sm font-bold text-navy">Username</label>
                            <input id="mail_username" name="mail_username" x-ref="username" value="{{ old('mail_username', $mail['mail_username']) }}" autocomplete="off" class="field w-full">
                            @foreach ($providers as $key => $preset)
                                <p x-show="provider === @js($key)" x-cloak class="mt-1 text-xs text-muted">{{ $preset['username'] }}</p>
                            @endforeach
                        </div>
                        <div>
                            <label for="mail_password" class="mb-1 block text-sm font-bold text-navy">Password</label>
                            <input id="mail_password" name="mail_password" type="password" autocomplete="new-password" placeholder="{{ $hasPassword ? 'Saved. Leave blank to keep it' : '' }}" class="field w-full">
                            @foreach ($providers as $key => $preset)
                                <p x-show="provider === @js($key)" x-cloak class="mt-1 text-xs text-muted">{{ $preset['password'] }}</p>
                            @endforeach
                            @if ($hasPassword && $fromDashboard('mail_password'))
                                <label class="mt-1 flex items-center gap-2 text-xs text-muted"><input type="checkbox" name="remove_password" value="1" class="accent-red-600"> Remove the saved password</label>
                            @endif
                        </div>
                    </div>

                    <div class="grid gap-3 border-t border-line pt-3 sm:grid-cols-2">
                        <x-admin.input name="mail_from_address" label="From address" type="email" :value="old('mail_from_address', $mail['mail_from_address'])" placeholder="hello@yourdomain.com.au" hint="Use an address at your own domain, or emails may land in spam." />
                        <x-admin.input name="mail_from_name" label="From name" :value="old('mail_from_name', $mail['mail_from_name'])" :placeholder="config('app.name')" />
                    </div>
                    <button class="btn-gold">Save email settings</button>
                </form>
            @else
                <p class="mt-3 text-sm text-muted">Sending: {{ ($mail['mail_mailer'] ?? '') === 'smtp' ? ($providers[$provider]['label'] ?? 'SMTP').' via '.$mail['mail_host'] : 'log file only' }}. Someone with System Settings rights can change this.</p>
            @endif
        </section>

        <div class="space-y-3">
            @if ($canMail)
                <form method="POST" action="{{ route('admin.contact.mail.test') }}" class="card p-4">
                    @csrf
                    <h2 class="font-display text-lg font-bold">Check it works</h2>
                    <p class="mt-1 text-sm text-muted">Save first, then send a short email to yourself (<span class="break-all">{{ auth()->user()->email }}</span>) with the settings in use.</p>
                    <button class="btn-outline mt-3 w-full justify-center"><x-icon name="mail" class="size-4" /> Send a check email</button>
                </form>
            @endif
            <section class="card p-4 text-sm text-muted">
                <h2 class="font-display text-lg font-bold text-navy">Which one to pick</h2>
                <p class="mt-1">If your team’s email is Gmail or Microsoft 365, pick that and use the same mailbox. For lots of emails, or if your mailbox won’t allow sending from a website, a sending service (Brevo, SendGrid, Mailgun, Amazon SES or Postmark) is more reliable. Each form decides who gets its messages on its Emails tab, in <a href="{{ route('admin.contact.forms') }}" class="underline">Forms</a>.</p>
            </section>
        </div>
    </div>
</x-admin.layout>

@php
    use App\Models\ContactField;

    $canEdit = auth()->user()->can('contact.update');
    $canDelete = auth()->user()->can('contact.delete');
    $canMail = auth()->user()->can('settings.update');
    $hasEmailField = $fields->where('active', true)->contains('type', 'email');
    $fromDashboard = fn (string $key) => in_array($key, $savedMail);
@endphp

<x-admin.layout title="Contact form and email" :breadcrumb="['Contact', 'Form and email']">
    <x-admin.page-header title="Form and email" subtitle="The fields on the contact page, who gets the messages, and how the site sends email.">
        <a href="{{ route('contact') }}" target="_blank" class="btn-outline"><x-icon name="external-link" class="size-4" /> See the form</a>
    </x-admin.page-header>

    @unless ($hasEmailField)
        <p class="mt-4 rounded-lg bg-ball-soft px-3 py-2 font-bold text-navy ring-1 ring-ball">The form has no email field, so you won’t be able to reply to messages. Add one below.</p>
    @endunless

    <div class="mt-4 grid gap-3 xl:grid-cols-[minmax(0,1fr)_26rem]">
        {{-- Fields --}}
        <section id="fields" class="card min-w-0 scroll-mt-20 overflow-hidden">
            <h2 class="px-4 pt-4 font-display text-lg font-bold">Fields <span class="text-sm font-normal text-muted">· in the order they show</span></h2>
            <p class="px-4 text-sm text-muted">Hidden fields stay here but don’t show on the page. Removing a field doesn’t change messages already sent.</p>

            <ul class="mt-3 divide-y divide-line border-t border-line">
                @forelse ($fields as $field)
                    @php($bag = $errors->getBag("field{$field->id}"))
                    <li id="field-{{ $field->id }}" x-data="{ editing: @js($bag->any()) }" class="scroll-mt-20 p-4">
                        <div x-show="! editing" class="flex items-start gap-3">
                            @if ($canEdit)
                                <div class="flex shrink-0 flex-col pt-0.5">
                                    @foreach (['up', 'down'] as $direction)
                                        <form method="POST" action="{{ route('admin.contact.fields.move', $field) }}">
                                            @csrf
                                            <input type="hidden" name="direction" value="{{ $direction }}">
                                            <button @disabled($direction === 'up' ? $loop->parent->first : $loop->parent->last) class="grid h-4 w-6 place-items-center rounded text-muted hover:bg-surface hover:text-navy disabled:opacity-25" title="Move {{ $direction }}">
                                                <span @class(['grid', 'rotate-180' => $direction === 'up'])><x-icon name="chevron-down" class="size-4" /></span><span class="sr-only">Move {{ $field->label }} {{ $direction }}</span>
                                            </button>
                                        </form>
                                    @endforeach
                                </div>
                            @endif
                            <div class="min-w-0 flex-1">
                                <p class="flex flex-wrap items-center gap-2">
                                    <span @class(['font-bold', 'text-muted line-through' => ! $field->active])>{{ $field->label }}</span>
                                    <span class="badge-muted">{{ ContactField::TYPES[$field->type] ?? $field->type }}</span>
                                    @if ($field->required) <span class="badge-gold">Required</span> @endif
                                    @if ($field->half) <span class="badge-muted">Half width</span> @endif
                                    @unless ($field->active) <span class="badge-pending">Hidden</span> @endunless
                                </p>
                                <p class="truncate text-sm text-muted">
                                    @if ($field->type === 'select') {{ implode(' · ', $field->options ?? []) }} @else {{ $field->help ?: $field->placeholder ?: ' ' }} @endif
                                </p>
                            </div>
                            <div class="flex shrink-0 gap-1.5">
                                @if ($canEdit)
                                    <button type="button" @click="editing = true" class="icon-btn-edit" title="Edit"><x-icon name="pencil" class="size-4" /><span class="sr-only">Edit {{ $field->label }}</span></button>
                                @endif
                                @if ($canDelete)
                                    <form method="POST" action="{{ route('admin.contact.fields.destroy', $field) }}" @submit="confirm(@js('Remove “'.$field->label.'” from the form?')) || $event.preventDefault()">
                                        @csrf @method('DELETE')
                                        <button class="icon-btn-delete" title="Remove"><x-icon name="trash" class="size-4" /><span class="sr-only">Remove {{ $field->label }}</span></button>
                                    </form>
                                @endif
                            </div>
                        </div>
                        @if ($canEdit)
                            <form x-show="editing" x-cloak method="POST" action="{{ route('admin.contact.fields.update', $field) }}" class="space-y-3">
                                @csrf @method('PUT')
                                @include('admin.contact.field-fields', ['field' => $field, 'bag' => $bag, 'key' => "f{$field->id}"])
                                <div class="flex gap-2">
                                    <button class="btn-gold">Save</button>
                                    <button type="button" @click="editing = false" class="btn-outline">Cancel</button>
                                </div>
                            </form>
                        @endif
                    </li>
                @empty
                    <li class="p-4 text-muted">No fields yet. The contact page can’t be used until you add some.</li>
                @endforelse
            </ul>

            @if ($canEdit)
                <form method="POST" action="{{ route('admin.contact.fields.store') }}" class="space-y-3 border-t border-line bg-surface p-4">
                    @csrf
                    <h3 class="font-bold">Add a field</h3>
                    @include('admin.contact.field-fields', ['field' => null, 'bag' => $errors->getBag('newField'), 'key' => 'new'])
                    <button class="btn-gold"><x-icon name="plus" class="size-4" /> Add field</button>
                </form>
            @endif
        </section>

        <div class="space-y-3">
            {{-- Who gets the emails --}}
            <section id="recipients" class="card scroll-mt-20 p-4">
                <h2 class="font-display text-lg font-bold">Who gets the messages</h2>
                <p class="text-sm text-muted">Each message is emailed here straight away. Separate addresses with commas.</p>
                <form method="POST" action="{{ route('admin.contact.recipients') }}" class="mt-3 space-y-2">
                    @csrf @method('PUT')
                    <input name="recipients" value="{{ old('recipients', $recipients) }}" @disabled(! $canEdit) placeholder="{{ $fallback ?: 'Email addresses, separated by commas' }}" class="field w-full" aria-label="Email addresses">
                    @error('recipients.*') <p class="text-xs font-bold text-[#b42318]">{{ $message }}</p> @enderror
                    <p class="text-xs text-muted">Left blank, messages go to the site’s “from” address{{ $fallback ? " ({$fallback})" : '' }}.</p>
                    @if ($canEdit) <button class="btn-gold">Save</button> @endif
                </form>
            </section>

            {{-- Mail server --}}
            <section id="mail" class="card scroll-mt-20 p-4" x-data="{ mailer: @js(old('mail_mailer', $mail['mail_mailer'])) }">
                <h2 class="font-display text-lg font-bold">How the site sends email</h2>
                <p class="text-sm text-muted">Used for every email the site sends. Get these details from your email or hosting provider. Leave a box blank to use the server’s .env setting.</p>

                @if (($mail['mail_mailer'] ?? 'log') !== 'smtp')
                    <p class="mt-3 rounded-md bg-ball-soft px-3 py-2 text-sm font-bold text-navy ring-1 ring-ball">Emails are only written to the log file right now, not sent.</p>
                @endif

                @if ($canMail)
                    <form method="POST" action="{{ route('admin.contact.mail') }}" class="mt-3 space-y-3">
                        @csrf @method('PUT')
                        <x-admin.field-select name="mail_mailer" label="Sending" :options="['smtp' => 'Send real email (SMTP)', 'log' => 'Write to the log file only (no email goes out)']" :selected="$mail['mail_mailer']" placeholder="Use .env setting" x-model="mailer" />
                        <div x-show="mailer === 'smtp'" class="space-y-3">
                            <div class="grid grid-cols-[minmax(0,1fr)_6rem] gap-2">
                                <x-admin.input name="mail_host" label="Server" :value="old('mail_host', $mail['mail_host'])" placeholder="Your mail provider’s SMTP server" />
                                <x-admin.input name="mail_port" label="Port" type="number" :value="old('mail_port', $mail['mail_port'])" placeholder="587" />
                            </div>
                            <x-admin.field-select name="mail_scheme" label="Security" :options="['smtp' => 'STARTTLS (usually port 587)', 'smtps' => 'SSL/TLS (usually port 465)']" :selected="$mail['mail_scheme']" placeholder="Automatic (SSL on 465, otherwise STARTTLS)" />
                            <x-admin.input name="mail_username" label="Username" :value="old('mail_username', $mail['mail_username'])" autocomplete="off" />
                            <div>
                                <x-admin.input name="mail_password" label="Password" type="password" autocomplete="new-password" :placeholder="$hasPassword ? 'Saved. Leave blank to keep it' : ''" />
                                @if ($hasPassword && $fromDashboard('mail_password'))
                                    <label class="mt-1 flex items-center gap-2 text-xs text-muted"><input type="checkbox" name="remove_password" value="1" class="accent-red-600"> Remove the saved password</label>
                                @endif
                            </div>
                        </div>
                        <x-admin.input name="mail_from_address" label="From address" type="email" :value="old('mail_from_address', $mail['mail_from_address'])" placeholder="hello@yourdomain.com.au" hint="Use an address at your own domain, or emails may land in spam." />
                        <x-admin.input name="mail_from_name" label="From name" :value="old('mail_from_name', $mail['mail_from_name'])" />
                        <button class="btn-gold">Save email settings</button>
                    </form>
                    <form method="POST" action="{{ route('admin.contact.mail.test') }}" class="mt-3 border-t border-line pt-3">
                        @csrf
                        <button class="btn-outline w-full justify-center"><x-icon name="mail" class="size-4" /> Send a check email to {{ auth()->user()->email }}</button>
                    </form>
                @else
                    <p class="mt-3 text-sm text-muted">Sending: {{ ($mail['mail_mailer'] ?? '') === 'smtp' ? 'SMTP via '.$mail['mail_host'] : 'log file only' }}. Someone with System Settings rights can change this.</p>
                @endif
            </section>
        </div>
    </div>
</x-admin.layout>

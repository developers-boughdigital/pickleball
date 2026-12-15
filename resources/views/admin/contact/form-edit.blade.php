{{--
    Contact > Forms > one form, in three tabs:
    Fields (what people fill in), Emails (who gets them, what they say, the automatic reply)
    and Settings (name, button and the thank-you message). The shortcode sits above them all.
--}}
@php
    use App\Models\ContactField;

    $canEdit = auth()->user()->can('contact.update');
    $canDelete = auth()->user()->can('contact.delete');
    $emails = $errors->getBag('emails');
    $settings = $errors->getBag('settings');
    // Open the tab whose form came back with a problem; otherwise the link's #tab decides.
    $startTab = $emails->any() ? 'emails' : ($settings->any() ? 'settings' : null);
    $old = fn (string $bag, string $name, $value) => $errors->getBag($bag)->any() ? old($name) : $value;
    $hasEmailField = $form->hasEmailField();
    $seeIt = $usedOn[0][1] ?? null;
@endphp

<x-admin.layout :title="$form->name" :breadcrumb="['Contact', 'Forms', $form->name]">
    <a href="{{ route('admin.contact.forms') }}" class="inline-flex items-center gap-1 text-sm text-muted hover:text-ink-950">
        <x-icon name="chevron-left" class="size-4" /> Forms
    </a>

    <x-admin.page-header :title="$form->name" subtitle="What people fill in, who gets it, and the emails it sends.">
        @if ($seeIt)
            <a href="{{ $seeIt }}#form-{{ $form->key }}" target="_blank" class="btn-outline"><x-icon name="external-link" class="size-4" /> See the form</a>
        @endif
        <a href="{{ route('admin.contact', ['form' => $form->key]) }}" class="btn-outline"><x-icon name="mail" class="size-4" /> Its messages</a>
    </x-admin.page-header>

    {{-- The shortcode, and where it already shows. --}}
    <section class="card mt-4 flex flex-col gap-2 p-4 lg:flex-row lg:items-center lg:gap-4">
        <div class="shrink-0">
            <p class="font-bold">Shortcode</p>
            <p class="text-sm text-muted">Paste it into an article or a page layout.</p>
        </div>
        <x-admin.copy-code :code="$form->shortcode()" class="lg:w-80" />
        <p class="min-w-0 text-sm text-muted lg:ml-auto lg:text-right">
            @if ($usedOn)
                Shows on:
                @foreach ($usedOn as [$title, $url])
                    @if ($url)<a href="{{ $url }}" target="_blank" class="underline">{{ $title }}</a>@else{{ $title }}@endif{{ $loop->last ? '' : ', ' }}
                @endforeach
            @else
                Not on any page yet.
            @endif
        </p>
    </section>

    @unless ($hasEmailField)
        <p class="mt-3 rounded-lg bg-ball-soft px-3 py-2 font-bold text-navy ring-1 ring-ball">This form has no email field, so you can’t reply to messages and the automatic reply can’t be sent. Add one on the Fields tab.</p>
    @endunless

    <div x-data="{
            tab: @js($startTab) || (['fields', 'emails', 'settings'].includes(location.hash.slice(1)) ? location.hash.slice(1) : 'fields'),
            open(tab) { this.tab = tab; history.replaceState(null, '', '#' + tab) },
        }" class="mt-4">
        <div class="flex gap-1 border-b border-line" role="tablist">
            @foreach (['fields' => 'Fields', 'emails' => 'Emails', 'settings' => 'Settings'] as $key => $label)
                <button type="button" role="tab" @click="open(@js($key))" :aria-selected="tab === @js($key)"
                    :class="tab === @js($key) ? 'border-court text-navy' : 'border-transparent text-muted hover:text-navy'"
                    class="-mb-px border-b-2 px-4 py-2 font-bold">{{ $label }}</button>
            @endforeach
        </div>

        {{-- Fields --}}
        <section id="fields" x-show="tab === 'fields'" class="card mt-3 min-w-0 scroll-mt-20 overflow-hidden">
            <p class="px-4 pt-4 text-sm text-muted">In the order they show. Hidden fields stay here but don’t show on the page. Removing a field doesn’t change messages already sent.</p>

            <ul class="mt-3 divide-y divide-line border-t border-line">
                @forelse ($form->fields as $field)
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
                                    <code class="text-xs text-muted" title="Use this tag in the emails">[{{ $field->key }}]</code>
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
                    <li class="p-4 text-muted">No fields yet. The form can’t be used until you add some.</li>
                @endforelse
            </ul>

            @if ($canEdit)
                <form method="POST" action="{{ route('admin.contact.fields.store', $form) }}" class="space-y-3 border-t border-line bg-surface p-4">
                    @csrf
                    <h3 class="font-bold">Add a field</h3>
                    @include('admin.contact.field-fields', ['field' => null, 'bag' => $errors->getBag('newField'), 'key' => 'new'])
                    <button class="btn-gold"><x-icon name="plus" class="size-4" /> Add field</button>
                </form>
            @endif
        </section>

        {{-- Emails --}}
        <section id="emails" x-show="tab === 'emails'" x-cloak class="mt-3 scroll-mt-20">
            <form method="POST" action="{{ route('admin.contact.forms.emails', $form) }}"
                x-data="{
                    autoreply: @js((bool) $old('emails', 'autoreply', $form->autoreply)),
                    target: null,
                    insert(tag) {
                        const box = this.target ?? this.$refs.notifyBody;
                        const at = box.selectionStart ?? box.value.length;
                        box.setRangeText(tag, at, box.selectionEnd ?? at, 'end');
                        box.focus();
                    },
                }"
                class="grid gap-3 xl:grid-cols-[minmax(0,1fr)_18rem]">
                @csrf @method('PUT')
                <fieldset @disabled(! $canEdit) class="min-w-0 space-y-3">
                    <div class="card space-y-3 p-4">
                        <div>
                            <h2 class="font-display text-lg font-bold">Email to your team</h2>
                            <p class="text-sm text-muted">Sent the moment someone fills in the form. Pressing Reply answers the person who wrote in.</p>
                        </div>
                        <div>
                            <label for="recipients" class="mb-1 block text-sm font-bold text-navy">To</label>
                            <input id="recipients" name="recipients" value="{{ $old('emails', 'recipients', $form->recipients) }}" placeholder="{{ config('mail.from.address') ?: 'Email addresses, separated by commas' }}" class="field w-full">
                            @if ($emails->has('recipients.*')) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $emails->first('recipients.*') }}</p> @endif
                            <p class="mt-1 text-xs text-muted">Separate addresses with commas. Left blank, it goes to the site’s From address{{ config('mail.from.address') ? ' ('.config('mail.from.address').')' : '' }}.</p>
                        </div>
                        <div>
                            <label for="notify_subject" class="mb-1 block text-sm font-bold text-navy">Subject</label>
                            <input id="notify_subject" name="notify_subject" value="{{ $old('emails', 'notify_subject', $form->notify_subject) }}" required maxlength="200" @focus="target = $el" class="field w-full">
                            @if ($emails->has('notify_subject')) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $emails->first('notify_subject') }}</p> @endif
                        </div>
                        @include('admin.contact.design-picker', ['name' => 'notify_template_id', 'current' => $old('emails', 'notify_template_id', $form->notify_template_id)])
                        <div>
                            <label for="notify_body" class="mb-1 block text-sm font-bold text-navy">Email text</label>
                            <textarea id="notify_body" name="notify_body" rows="8" required x-ref="notifyBody" @focus="target = $el" class="field w-full font-mono text-sm">{{ $old('emails', 'notify_body', $form->notify_body) }}</textarea>
                            @if ($emails->has('notify_body')) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $emails->first('notify_body') }}</p> @endif
                            <p class="mt-1 text-xs text-muted">The date, the page it came from and a link to Messages are added at the bottom.</p>
                        </div>
                    </div>

                    <div class="card space-y-3 p-4">
                        <label class="flex items-start gap-3">
                            <input type="hidden" name="autoreply" value="0">
                            <input type="checkbox" name="autoreply" value="1" x-model="autoreply" class="mt-1 size-4 accent-brand-500">
                            <span>
                                <span class="block font-display text-lg font-bold">Automatic reply to the sender</span>
                                <span class="block text-sm text-muted">Lets people know their message arrived. It goes to the address they typed in the form’s email field.</span>
                            </span>
                        </label>
                        <div x-show="autoreply" class="space-y-3">
                            <div>
                                <label for="autoreply_subject" class="mb-1 block text-sm font-bold text-navy">Subject</label>
                                <input id="autoreply_subject" name="autoreply_subject" value="{{ $old('emails', 'autoreply_subject', $form->autoreply_subject) }}" maxlength="200" @focus="target = $el" class="field w-full">
                                @if ($emails->has('autoreply_subject')) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $emails->first('autoreply_subject') }}</p> @endif
                            </div>
                            @include('admin.contact.design-picker', ['name' => 'autoreply_template_id', 'current' => $old('emails', 'autoreply_template_id', $form->autoreply_template_id)])
                            <div>
                                <label for="autoreply_body" class="mb-1 block text-sm font-bold text-navy">Email text</label>
                                <textarea id="autoreply_body" name="autoreply_body" rows="9" @focus="target = $el" class="field w-full font-mono text-sm">{{ $old('emails', 'autoreply_body', $form->autoreply_body) }}</textarea>
                                @if ($emails->has('autoreply_body')) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $emails->first('autoreply_body') }}</p> @endif
                                <p class="mt-1 text-xs text-muted">Replies to it go to the first address in To above.</p>
                            </div>
                        </div>
                    </div>

                    @if ($canEdit) <button class="btn-gold">Save emails</button> @endif
                </fieldset>

                <aside class="card h-fit p-4 xl:sticky xl:top-20">
                    <h3 class="font-bold">Tags</h3>
                    <p class="text-sm text-muted">Click one to add it where you’re typing. Each is swapped for the real answer when the email is sent.</p>
                    <ul class="mt-3 space-y-1.5">
                        @foreach ($form->tags() as $tag => $meaning)
                            <li class="flex items-baseline gap-2">
                                <button type="button" @mousedown.prevent @click="insert(@js($tag))" @disabled(! $canEdit)
                                    class="shrink-0 rounded-md bg-surface px-1.5 py-0.5 font-mono text-xs text-navy ring-1 ring-line hover:bg-court-soft">{{ $tag }}</button>
                                <span class="min-w-0 truncate text-xs text-muted" title="{{ $meaning }}">{{ $meaning }}</span>
                            </li>
                        @endforeach
                    </ul>
                </aside>
            </form>
        </section>

        {{-- Settings --}}
        <section id="settings" x-show="tab === 'settings'" x-cloak class="mt-3 grid scroll-mt-20 gap-3 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <form method="POST" action="{{ route('admin.contact.forms.update', $form) }}" class="card space-y-3 p-4">
                @csrf @method('PUT')
                <fieldset @disabled(! $canEdit) class="space-y-3">
                    <div>
                        <label for="form-name" class="mb-1 block text-sm font-bold text-navy">Form name</label>
                        <input id="form-name" name="name" value="{{ $old('settings', 'name', $form->name) }}" required maxlength="120" class="field w-full">
                        @if ($settings->has('name')) <p class="mt-1 text-xs font-bold text-[#b42318]">{{ $settings->first('name') }}</p> @endif
                        <p class="mt-1 text-xs text-muted">For your team, and the [form-name] tag. Changing it doesn’t change the shortcode.</p>
                    </div>
                    <div>
                        <label for="button_label" class="mb-1 block text-sm font-bold text-navy">Button</label>
                        <input id="button_label" name="button_label" value="{{ $old('settings', 'button_label', $form->button_label) }}" maxlength="60" placeholder="Send message" class="field w-full">
                    </div>
                    <div>
                        <label for="success_title" class="mb-1 block text-sm font-bold text-navy">After sending: heading</label>
                        <input id="success_title" name="success_title" value="{{ $old('settings', 'success_title', $form->success_title) }}" maxlength="160" placeholder="{{ page_text('contact.sent_title') }}" class="field w-full">
                    </div>
                    <div>
                        <label for="success_text" class="mb-1 block text-sm font-bold text-navy">After sending: message</label>
                        <textarea id="success_text" name="success_text" rows="3" maxlength="500" placeholder="{{ page_text('contact.sent_text') }}" class="field w-full">{{ $old('settings', 'success_text', $form->success_text) }}</textarea>
                        <p class="mt-1 text-xs text-muted">Left blank, these use the wording shown in grey, from Content › Pages › Contact.</p>
                    </div>
                    @if ($canEdit) <button class="btn-gold">Save</button> @endif
                </fieldset>
            </form>

            <div class="space-y-3">
                <section class="card p-4 text-sm">
                    <h3 class="font-bold">Shortcode id</h3>
                    <p class="mt-1 text-muted">This form’s id is <code class="font-mono text-navy">{{ $form->key }}</code>. It never changes, so pages using the shortcode keep working after a rename.</p>
                </section>
                @if ($canDelete && ! $form->isMain())
                    <form method="POST" action="{{ route('admin.contact.forms.destroy', $form) }}" class="card p-4 text-sm"
                        @submit="confirm(@js('Delete the form “'.$form->name.'”?'.($usedOn ? ' It still shows on '.collect($usedOn)->pluck(0)->implode(', ').', which will show nothing in its place.' : '').' Its messages stay in Messages.')) || $event.preventDefault()">
                        @csrf @method('DELETE')
                        <h3 class="font-bold">Delete this form</h3>
                        <p class="mt-1 text-muted">Its messages stay in Messages.</p>
                        <button class="btn-outline mt-3 text-red-600 hover:bg-red-50"><x-icon name="trash" class="size-4" /> Delete form</button>
                    </form>
                @elseif ($form->isMain())
                    <p class="card p-4 text-sm text-muted">This is the form on the contact page, so it can’t be deleted.</p>
                @endif
            </div>
        </section>
    </div>
</x-admin.layout>

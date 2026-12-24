{{--
    One form from Contact > Forms: on /contact, or wherever its shortcode [contact-form id="..."] is.
    Each form has its own error bag and only takes back its own old input, so two forms on one
    page don't fill in each other's boxes.
--}}
@php
    /** @var \App\Models\ContactForm $form */
    $fields = $form->fields->where('active', true)->values();
    $user = auth()->user();
    $mine = old('_form') === $form->key;
    $bag = $errors->getBag($form->key);
    $error = fn (string $key) => $bag->first("fields.{$key}");
    // Signed-in players don't have to type their name and email again.
    $prefill = ['name' => $user?->name, 'email' => $user?->email];
    $anchor = 'form-'.$form->key;
@endphp

<div id="{{ $anchor }}" class="not-prose scroll-mt-24">
    @if (session('form_sent') === $form->key)
        <div class="flex flex-col items-start gap-3" role="status">
            <span class="grid size-14 place-items-center rounded-full bg-gum-soft text-gum-text"><x-icon name="check" class="size-7" /></span>
            <h2 class="font-display text-[26px] leading-[29px] font-bold sm:text-[32px] sm:leading-9">{{ $form->success_title ?: page_text('contact.sent_title') }}</h2>
            <p class="text-base sm:text-lg">{{ $form->success_text ?: page_text('contact.sent_text') }}</p>
            <a href="{{ url()->current() }}#{{ $anchor }}" class="site-btn-outline mt-2 min-h-12 border-court">Send another message</a>
        </div>
    @else
        <h2 class="sr-only">{{ $form->isMain() ? page_text('contact.form_title') : $form->name }}</h2>

        @if ($fields->isEmpty())
            <p class="text-muted">This form isn’t set up yet. Please try again soon.</p>
        @else
            <form method="POST" action="{{ route('forms.send', $form->key) }}" class="grid gap-6 sm:grid-cols-2" novalidate>
                @csrf
                <input type="hidden" name="_form" value="{{ $form->key }}">
                {{-- Spam trap: hidden from people, filled in by bots. --}}
                <div class="hidden" aria-hidden="true">
                    <label>Website <input name="website" tabindex="-1" autocomplete="off"></label>
                </div>

                @foreach ($fields as $field)
                    @php
                        $id = $form->key.'-'.$field->key;
                        $name = "fields[{$field->key}]";
                        $value = $mine ? old("fields.{$field->key}") : ($prefill[$field->key] ?? null);
                        $describedBy = trim(($field->help ? "{$id}-help " : '').($error($field->key) ? "{$id}-error" : ''));
                        $state = $error($field->key) ? 'border-[#b42318] bg-red-50/40' : '';
                    @endphp
                    <div @class(['flex flex-col gap-2', 'sm:col-span-2' => ! $field->half || in_array($field->type, ['textarea', 'checkbox'])])>
                        @if ($field->type === 'checkbox')
                            <label class="flex items-start gap-3 text-base">
                                <input type="hidden" name="{{ $name }}" value="0">
                                <input id="{{ $id }}" type="checkbox" name="{{ $name }}" value="1" @checked($value) @required($field->required)
                                    @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif class="mt-1 size-5 shrink-0 accent-court">
                                <span>{{ $field->label }}@if ($field->required)<span class="text-[#b42318]" aria-hidden="true"> *</span>@endif</span>
                            </label>
                        @else
                            <label for="{{ $id }}" class="font-bold">
                                {{ $field->label }}
                                @if ($field->required)<span class="text-[#b42318]" aria-hidden="true"> *</span>@else<span class="font-normal text-muted"> (optional)</span>@endif
                            </label>
                            @if ($field->type === 'textarea')
                                <textarea id="{{ $id }}" name="{{ $name }}" rows="6" maxlength="5000" @required($field->required) placeholder="{{ $field->placeholder }}"
                                    @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif @if ($error($field->key)) aria-invalid="true" @endif
                                    class="site-field min-h-40 py-3.5 text-base {{ $state }} sm:text-lg">{{ $value }}</textarea>
                            @elseif ($field->type === 'select')
                                <select id="{{ $id }}" name="{{ $name }}" @required($field->required)
                                    @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif @if ($error($field->key)) aria-invalid="true" @endif
                                    class="site-field min-h-14 text-base {{ $state }} sm:text-lg">
                                    <option value="">{{ $field->placeholder ?: 'Choose one' }}</option>
                                    @foreach ($field->options ?? [] as $option)
                                        <option value="{{ $option }}" @selected($value === $option)>{{ $option }}</option>
                                    @endforeach
                                </select>
                            @else
                                <input id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" @required($field->required) placeholder="{{ $field->placeholder }}"
                                    type="{{ ['email' => 'email', 'phone' => 'tel'][$field->type] ?? 'text' }}"
                                    autocomplete="{{ ['email' => 'email', 'phone' => 'tel'][$field->type] ?? ($field->key === 'name' ? 'name' : 'off') }}"
                                    maxlength="{{ $field->type === 'email' ? 255 : 200 }}"
                                    @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif @if ($error($field->key)) aria-invalid="true" @endif
                                    class="site-field min-h-14 text-base {{ $state }} sm:text-lg">
                            @endif
                        @endif
                        @if ($field->help) <p id="{{ $id }}-help" class="text-muted">{{ $field->help }}</p> @endif
                        @if ($error($field->key)) <p id="{{ $id }}-error" class="font-bold text-[#b42318]">{{ $error($field->key) }}</p> @endif
                    </div>
                @endforeach

                <div class="flex flex-col items-start gap-3 sm:col-span-2">
                    <button class="site-btn-primary min-h-14 px-8 text-base sm:text-lg">{{ $form->button_label ?: 'Send message' }}</button>
                    <p class="text-muted">{{ page_text('contact.privacy') }} <a href="{{ route('soon', 'privacy') }}" class="site-link font-normal">Privacy</a></p>
                    <p class="-mt-2 text-sm text-muted"><span class="text-[#b42318]" aria-hidden="true">*</span> Needed to send</p>
                </div>
            </form>
        @endif
    @endif
</div>

{{-- /contact, laid out as "7. Contact" in design/Resources section page templates.html: the form on the left,
     quicker ways to get help on the right. The fields come from Contact > Form and email; the wording from Content > Pages. --}}
@php
    $crumbs = [['Home', route('home')], [page_text('contact.title'), route('contact')]];
    // Signed-in players don't have to type their name and email again.
    $prefill = ['name' => $user?->name, 'email' => $user?->email];
    $error = fn (string $key) => $errors->first("fields.{$key}");
    $quick = [
        [route('clubs.home'), page_text('contact.quick_claim_title'), page_text('contact.quick_claim_text')],
        [route('play').'#tell-us', page_text('contact.quick_mistake_title'), page_text('contact.quick_mistake_text')],
        [route('coaches.join'), page_text('contact.quick_coach_title'), page_text('contact.quick_coach_text')],
    ];
    $email = page_text('contact.org_email');
@endphp

<x-site :title="page_text('contact.title')" :description="page_text('contact.intro')" :canonical="route('contact')" :breadcrumbs="$crumbs" page-type="ContactPage" layout="contact">
    <div class="bg-surface">
        <div class="site-wrap grid gap-10 pt-8 pb-16 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)] lg:gap-12">
            <div class="flex min-w-0 flex-col gap-6">
                <x-block name="hero" label="Contact heading">
                <nav aria-label="Breadcrumb" class="flex flex-wrap gap-1.5 text-muted">
                    <a href="{{ route('home') }}" class="site-link font-normal">Home</a><span aria-hidden="true">›</span><span>{{ page_text('contact.title') }}</span>
                </nav>
                <header class="flex flex-col gap-3">
                    <h1 id="contact-h" class="font-display text-[36px] leading-[42px] font-bold sm:text-5xl sm:leading-[52px]">{{ page_text('contact.title') }}</h1>
                    <p class="text-lg leading-7 text-muted">{{ trim(page_text('contact.intro').' '.page_text('contact.reply')) }}</p>
                </header>
                </x-block>

                <x-block name="form" label="Contact form" live="the fields set in Contact > Form and email">
                <section id="form" class="site-card scroll-mt-24 p-5 sm:p-8" aria-labelledby="form-h">
                    @if (session('contact_sent'))
                        <div class="flex flex-col items-start gap-3" role="status">
                            <span class="grid size-14 place-items-center rounded-full bg-gum-soft text-gum-text"><x-icon name="check" class="size-7" /></span>
                            <h2 id="form-h" class="font-display text-[32px] leading-9 font-bold">{{ page_text('contact.sent_title') }}</h2>
                            <p class="text-lg">{{ page_text('contact.sent_text') }}</p>
                            <a href="{{ route('contact') }}" class="site-btn-outline mt-2 min-h-12 border-court">Send another message</a>
                        </div>
                    @else
                        {{-- The design has no visible heading in the card; screen readers still get one. --}}
                        <h2 id="form-h" class="sr-only">{{ page_text('contact.form_title') }}</h2>

                        @if ($fields->isEmpty())
                            <p class="text-muted">The form isn’t set up yet. Please try again soon.</p>
                        @else
                            <form method="POST" action="{{ route('contact.send') }}" class="grid gap-6 sm:grid-cols-2" novalidate>
                                @csrf
                                {{-- Spam trap: hidden from people, filled in by bots. --}}
                                <div class="hidden" aria-hidden="true">
                                    <label>Website <input name="website" tabindex="-1" autocomplete="off"></label>
                                </div>

                                @foreach ($fields as $field)
                                    @php
                                        $id = 'contact-'.$field->key;
                                        $name = "fields[{$field->key}]";
                                        $value = old("fields.{$field->key}", $prefill[$field->key] ?? null);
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
                                                    class="site-field min-h-40 py-3.5 text-lg {{ $state }}">{{ $value }}</textarea>
                                            @elseif ($field->type === 'select')
                                                <select id="{{ $id }}" name="{{ $name }}" @required($field->required)
                                                    @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif @if ($error($field->key)) aria-invalid="true" @endif
                                                    class="site-field min-h-14 text-lg {{ $state }}">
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
                                                    class="site-field min-h-14 text-lg {{ $state }}">
                                            @endif
                                        @endif
                                        @if ($field->help) <p id="{{ $id }}-help" class="text-muted">{{ $field->help }}</p> @endif
                                        @if ($error($field->key)) <p id="{{ $id }}-error" class="font-bold text-[#b42318]">{{ $error($field->key) }}</p> @endif
                                    </div>
                                @endforeach

                                <div class="flex flex-col items-start gap-3 sm:col-span-2">
                                    <button class="site-btn-primary min-h-14 px-8 text-lg">Send message</button>
                                    <p class="text-muted">{{ page_text('contact.privacy') }} <a href="{{ route('soon', 'privacy') }}" class="site-link font-normal">Privacy</a></p>
                                    <p class="-mt-2 text-sm text-muted"><span class="text-[#b42318]" aria-hidden="true">*</span> Needed to send</p>
                                </div>
                            </form>
                        @endif
                    @endif
                </section>
                </x-block>
            </div>

            <x-block name="aside" label="Quicker ways">
            <aside class="flex flex-col gap-6 lg:pt-12" aria-labelledby="quick-h">
                <h2 id="quick-h" class="font-display text-[28px] leading-[34px] font-bold">{{ page_text('contact.quick_title') }}</h2>
                @foreach ($quick as [$href, $title, $text])
                    <a href="{{ $href }}" class="site-card group flex flex-col gap-1 p-6 text-navy no-underline transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.15)]">
                        <span class="flex items-center justify-between gap-3 font-display text-[22px] leading-7 font-semibold group-hover:text-court">
                            {{ $title }} <x-icon name="chevron-right" class="size-5 shrink-0 text-court" />
                        </span>
                        <span class="text-muted">{{ $text }}</span>
                    </a>
                @endforeach
                <div class="flex flex-col gap-1 rounded-2xl bg-court-soft p-6">
                    <p class="font-bold">{{ page_text('contact.org_name') ?: config('app.name') }}</p>
                    @if (filled(page_text('contact.org_place'))) <p>{{ page_text('contact.org_place') }}</p> @endif
                    @if (filled($email)) <p><a href="mailto:{{ $email }}" class="site-link font-normal">{{ $email }}</a></p> @endif
                </div>
            </aside>
            </x-block>
        </div>
    </div>
</x-site>

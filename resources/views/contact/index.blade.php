@php
    $crumbs = [['Home', route('home')], [page_text('contact.title'), route('contact')]];
    // Signed-in players don't have to type their name and email again.
    $prefill = ['name' => $user?->name, 'email' => $user?->email];
    $error = fn (string $key) => $errors->first("fields.{$key}");
@endphp

<x-site :title="page_text('contact.title')" :description="page_text('contact.intro')" :canonical="route('contact')" :breadcrumbs="$crumbs" page-type="ContactPage" layout="contact">
    <x-block name="hero" label="Contact heading">
    <section class="bg-court text-white" aria-labelledby="contact-h">
        <div class="site-wrap py-10 sm:py-14">
            <nav aria-label="Breadcrumb" class="flex flex-wrap gap-1.5 font-bold">
                <a href="{{ route('home') }}" class="text-white underline underline-offset-2 hover:text-ball">Home</a><span aria-hidden="true">›</span><span>{{ page_text('contact.title') }}</span>
            </nav>
            <h1 id="contact-h" class="mt-4 font-display text-[44px] leading-[48px] font-bold sm:text-[56px] sm:leading-[60px]">{{ page_text('contact.title') }}</h1>
            <p class="mt-3 max-w-[40em] text-lg leading-7 text-court-soft">{{ page_text('contact.intro') }}</p>
        </div>
    </section>
    </x-block>

    <div class="bg-surface">
        <div class="site-wrap grid gap-6 py-10 sm:py-14 lg:grid-cols-[minmax(0,1fr)_340px]">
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
                    <h2 id="form-h" class="font-display text-[32px] leading-9 font-bold">{{ page_text('contact.form_title') }}</h2>
                    <p class="mt-1 text-muted">{{ page_text('contact.reply') }}</p>

                    @if ($fields->isEmpty())
                        <p class="mt-6 text-muted">The form isn’t set up yet. Please try again soon.</p>
                    @else
                        <form method="POST" action="{{ route('contact.send') }}" class="mt-6 grid gap-5 sm:grid-cols-2" novalidate>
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
                                <div @class(['flex flex-col gap-1.5', 'sm:col-span-2' => ! $field->half || in_array($field->type, ['textarea', 'checkbox'])])>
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
                                                class="site-field py-3 text-base {{ $state }}">{{ $value }}</textarea>
                                        @elseif ($field->type === 'select')
                                            <select id="{{ $id }}" name="{{ $name }}" @required($field->required)
                                                @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif @if ($error($field->key)) aria-invalid="true" @endif
                                                class="site-field min-h-12 text-base {{ $state }}">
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
                                                class="site-field min-h-12 text-base {{ $state }}">
                                        @endif
                                    @endif
                                    @if ($field->help) <p id="{{ $id }}-help" class="text-muted">{{ $field->help }}</p> @endif
                                    @if ($error($field->key)) <p id="{{ $id }}-error" class="font-bold text-[#b42318]">{{ $error($field->key) }}</p> @endif
                                </div>
                            @endforeach

                            <div class="flex flex-wrap items-center gap-4 sm:col-span-2">
                                <button class="site-btn-primary min-h-14 px-7 text-lg">Send message</button>
                                <span class="text-muted"><span class="text-[#b42318]" aria-hidden="true">*</span> Needed to send</span>
                            </div>
                        </form>
                    @endif
                @endif
            </section>
            </x-block>

            <x-block name="aside" label="Other ways we can help">
            <aside class="flex flex-col gap-4" aria-label="Other ways we can help">
                @foreach ([
                    [route('play').'#tell-us', 'Spotted a mistake?', 'Tell us about a court or a listing that needs fixing. It goes straight to the team that checks them.', 'Report a mistake'],
                    [route('explore.clubs'), 'Run a club or venue?', 'Find your listing and choose “Claim this listing” to update your details and session times.', 'Find your club'],
                    [route('gear'), 'Choosing a paddle?', 'Tell the Paddle Finder how you play and get your top 3, with Australian prices.', 'Use the Paddle Finder'],
                ] as [$href, $title, $text, $link])
                    <div class="site-card p-5">
                        <h2 class="font-display text-2xl font-bold">{{ $title }}</h2>
                        <p class="mt-1 text-muted">{{ $text }}</p>
                        <a href="{{ $href }}" class="site-link mt-2 inline-block">{{ $link }} ›</a>
                    </div>
                @endforeach
            </aside>
            </x-block>
        </div>
    </div>
</x-site>

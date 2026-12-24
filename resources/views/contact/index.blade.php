{{-- /contact, laid out as "7. Contact" in design/Resources section page templates.html: the form on the left,
     quicker ways to get help on the right. The form is "Contact us" in Contact > Forms; the wording is from Content > Pages. --}}
@php
    $crumbs = [['Home', route('home')], [page_text('contact.title'), route('contact')]];
    $quick = [
        [route('clubs.home'), page_text('contact.quick_claim_title'), page_text('contact.quick_claim_text')],
        [route('reports.create'), page_text('contact.quick_mistake_title'), page_text('contact.quick_mistake_text')],
        [route('coaches.join'), page_text('contact.quick_coach_title'), page_text('contact.quick_coach_text')],
    ];
    $email = page_text('contact.org_email');
@endphp

<x-site :title="page_text('contact.title')" :description="page_text('contact.intro')" :canonical="route('contact')" :breadcrumbs="$crumbs" page-type="ContactPage" layout="contact">
    <div class="bg-surface">
        <div class="site-wrap grid gap-8 pt-8 pb-10 sm:gap-10 sm:pb-16 lg:grid-cols-[minmax(0,1.3fr)_minmax(0,1fr)] lg:gap-12">
            <div class="flex min-w-0 flex-col gap-6">
                <x-block name="hero" label="Contact heading">
                <nav aria-label="Breadcrumb" class="flex flex-wrap gap-1.5 text-muted">
                    <a href="{{ route('home') }}" class="site-link font-normal">Home</a><span aria-hidden="true">›</span><span>{{ page_text('contact.title') }}</span>
                </nav>
                <header class="flex flex-col gap-3">
                    <h1 id="contact-h" class="font-display text-[28px] leading-[33px] font-bold sm:text-5xl sm:leading-[52px]">{{ page_text('contact.title') }}</h1>
                    <p class="text-base leading-[25px] text-muted sm:text-lg sm:leading-7">{{ trim(page_text('contact.intro').' '.page_text('contact.reply')) }}</p>
                </header>
                </x-block>

                <x-block name="form" label="Contact form" live="the “Contact us” form in Contact > Forms">
                <section id="form" class="site-card scroll-mt-24 p-5 sm:p-8" aria-label="{{ page_text('contact.form_title') }}">
                    @if ($form)
                        @include('contact.form', ['form' => $form])
                    @else
                        <p class="text-muted">The form isn’t set up yet. Please try again soon.</p>
                    @endif
                </section>
                </x-block>
            </div>

            <x-block name="aside" label="Quicker ways">
            <aside class="flex flex-col gap-6 lg:pt-12" aria-labelledby="quick-h">
                <h2 id="quick-h" class="font-display text-[24px] leading-[29px] font-bold sm:text-[28px] sm:leading-[34px]">{{ page_text('contact.quick_title') }}</h2>
                @foreach ($quick as [$href, $title, $text])
                    <a href="{{ $href }}" class="site-card group flex flex-col gap-1 p-6 text-navy no-underline transition hover:shadow-[0_12px_32px_rgb(15_27_45/0.15)]">
                        <span class="flex items-center justify-between gap-3 font-display text-[19px] leading-[24px] font-semibold group-hover:text-court sm:text-[22px] sm:leading-7">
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

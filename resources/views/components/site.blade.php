{{-- $schema is merged into the page's single JSON-LD graph. Title and description can be overridden in Admin SEO. --}}
@props([
    'title' => null,
    'description' => null,
    'canonical' => null,
    'noindex' => false,
    'image' => null,
    'pageType' => 'WebPage',
    'breadcrumbs' => [],
    'schema' => [],
    'head' => null,
    // The page lists the Content > FAQs questions in its own FAQ section (location pages).
    'faqsInPage' => false,
    // Values for the {place}, {venues}... auto-fills; only Find play pages have them.
    'faqFills' => [],
    // Which page-builder layout applies (Content > Pages > Build); the page itself shows until one is published.
    'layout' => null,
])

@php
    // FAQs from Content > FAQs join the page's own FAQ markup, if it has some (articles).
    $faqs = \App\Models\Faq::forPath(request()->path(), $faqFills);
    $ownFaq = \App\Models\Faq::schemaHasFaq($schema);
    if ($faqs) {
        $schema = \App\Models\Faq::addToSchema($schema, $faqs);
    }
    $seo = new \App\Support\Seo\Seo($title, $description, $canonical, $noindex, $image, $pageType, $breadcrumbs, $schema);
@endphp

<!DOCTYPE html>
<html lang="en-AU">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $seo->fullTitle }}</title>
    <x-favicon />
    <meta name="description" content="{{ $seo->description }}">
    <link rel="canonical" href="{{ $seo->canonical }}">
    {{-- The whole site stays out of search until SEARCH_INDEXING is turned on (config/app.php). --}}
    <meta name="robots" content="{{ $seo->noindex || ! config('app.search_indexing') ? 'noindex' : 'index' }}, follow, max-image-preview:large">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ config('app.name') }}">
    <meta property="og:locale" content="en_AU">
    <meta property="og:title" content="{{ $seo->title }}">
    <meta property="og:description" content="{{ $seo->description }}">
    <meta property="og:url" content="{{ $seo->canonical }}">
    <meta property="og:image" content="{{ $seo->image }}">
    <meta property="og:image:alt" content="{{ config('app.name') }}: pickleball clubs, courts and coaches across Australia">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $seo->title }}">
    <meta name="twitter:description" content="{{ $seo->description }}">
    <meta name="twitter:image" content="{{ $seo->image }}">

    <script type="application/ld+json">{!! $seo->jsonLd() !!}</script>
    {{ $head }}
    @if (config('app.logo'))
        <link rel="icon" href="{{ asset(config('app.logo')) }}">
    @endif
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=atkinson-hyperlegible:400,700|barlow-semi-condensed:600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body data-layout="site" class="flex min-h-screen flex-col bg-surface font-read text-[15px] text-navy sm:text-base antialiased">
    {{-- Page loading bar --}}
    <div x-data x-show="$store.nav.loading" x-cloak class="fixed inset-x-0 top-0 z-50 h-1 overflow-hidden bg-court-soft">
        <div class="h-full w-1/3 animate-progress bg-court"></div>
    </div>

    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-3 focus:py-2">Skip to content</a>

    <x-site.header />

    <main id="main" data-swap class="flex-1">
        @if ($layout)
            {!! \App\Support\PageBuilder\Layout::render($layout, (string) $slot) !!}
        @else
            {{ $slot }}
        @endif

        @if ($faqs && ! $faqsInPage)
            <x-site.faqs :faqs="$faqs" :title="$ownFaq ? 'More questions' : 'Common questions'" />
        @endif
    </main>

    <x-site.footer />
</body>
</html>

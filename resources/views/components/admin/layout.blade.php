@props(['title', 'breadcrumb' => ['Admin', null]])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ \App\Support\Articles\Studio::here() ? 'Article studio · ' : '' }}{{ config('app.name') }}</title>
    <x-favicon />
    @if (config('app.logo'))
        <link rel="icon" href="{{ asset(config('app.logo')) }}">
    @endif
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=atkinson-hyperlegible:400,700|barlow-semi-condensed:600,700&display=swap" rel="stylesheet">
    <script>
        // Before first paint, so the sidebar doesn't flash open.
        try {
            if (localStorage.getItem('sidebar-collapsed') === '1') {
                document.documentElement.classList.add('sidebar-collapsed');
            }
        } catch {}
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- router.js does a full load when data-layout changes (separate studio). --}}
<body
    data-layout="{{ \App\Support\Articles\Studio::here() ? 'studio' : 'admin' }}"
    x-data="adminLayout"
    @keydown.escape.window="sidebarOpen = false"
    @spa-navigated.window="sidebarOpen = false"
    class="min-h-screen bg-surface font-sans text-sm text-navy antialiased"
>
    <div x-show="$store.nav.loading" x-cloak class="fixed inset-x-0 top-0 z-50 h-1 overflow-hidden bg-court-soft">
        <div class="h-full w-1/3 animate-progress bg-ball"></div>
    </div>

    <x-admin.sidebar />

    <div class="min-w-0 transition-[padding] duration-300 ease-in-out md:pl-20 lg:pl-56 lg:collapsed:pl-16">
        <x-admin.topbar :breadcrumb="$breadcrumb" />

        <main id="content" data-swap class="min-w-0 px-3 pt-4 pb-8 sm:px-4 lg:px-6 lg:pt-5 lg:pb-10">
            @if (session('status'))
                <div class="mb-3 rounded-lg bg-gum-soft px-3 py-2 font-bold text-gum-text" role="status">
                    {{ session('status') }}
                </div>
            @endif
            @if (session('error'))
                <div class="mb-3 rounded-lg bg-red-50 px-3 py-2 font-bold text-[#b42318]" role="alert">
                    {{ session('error') }}
                </div>
            @endif

            {{ $slot }}
        </main>
    </div>
</body>
</html>

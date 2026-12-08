{{-- The home page, after the "Court map v2" design. Each section is its own file in views/home. --}}
<x-site title="Pickleball clubs, courts and coaches in Australia" description="Find a pickleball game at your level: courts, clubs, sessions and coaches across Australia, sorted from New to Open." :canonical="route('home')">
    @include('home.hero')
    @include('home.week')
    @include('home.levels')
    @include('home.pillars')
    @include('home.places')
    @include('home.clubs')
    @include('home.coaches')
    @include('home.gear')
    @if ($articles->isNotEmpty())
        @include('home.articles')
    @endif
    @include('home.promise')
</x-site>

{{--
    The home page, after the "Court map v2" design. Each section is its own file in views/home,
    and each is a block that can be moved, edited or left out in the page builder.
--}}
<x-site title="Pickleball clubs, courts and coaches in Australia" description="Find a pickleball game at your level: courts, clubs, sessions and coaches across Australia, sorted from New to Open." :canonical="route('home')" layout="home">
    <x-block name="hero" label="Hero and search" live="the next sessions on the court map and the “Use my location” button">@include('home.hero')</x-block>
    <x-block name="week" label="This week on court" live="this week’s sessions">@include('home.week')</x-block>
    <x-block name="levels" label="Levels and beginners">@include('home.levels')</x-block>
    <x-block name="pillars" label="Play, learn, gear, clubs" live="the venue and club counts">@include('home.pillars')</x-block>
    <x-block name="places" label="State by state map" live="the state map, which needs its own code, and its venue counts">@include('home.places')</x-block>
    <x-block name="clubs" label="For clubs: Club Night">@include('home.clubs')</x-block>
    <x-block name="coaches" label="Coaches" live="the coach list">@include('home.coaches')</x-block>
    <x-block name="gear" label="Paddle Finder" live="the Paddle Finder, which needs its own code">@include('home.gear')</x-block>
    <x-block name="articles" label="New articles" live="the newest articles">
        @if ($articles->isNotEmpty())
            @include('home.articles')
        @endif
    </x-block>
    <x-block name="promise" label="Our promise" live="the sign-up button, which changes for people who are signed in">@include('home.promise')</x-block>
</x-site>

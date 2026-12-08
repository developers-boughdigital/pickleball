{{--
    A part of a page that can be moved in the page builder. See App\Support\PageBuilder\Layout.
    "live" says what the part depends on (live data, a form, its own code); the builder warns
    that editing it turns it into a fixed copy. Leave it out for parts that are only content.
--}}
@props(['name', 'label', 'live' => null])
<!--block:{{ $name }}|{{ str_replace(['-->', '|'], '', $label) }}{{ $live ? '|'.str_replace(['-->', '|'], '', $live) : '' }}-->{{ $slot }}<!--/block:{{ $name }}-->

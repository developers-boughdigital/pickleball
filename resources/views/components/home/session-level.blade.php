{{-- One coloured badge for a single level; a plain one for "Beginner to Advanced" or "All levels". --}}
@props(['session'])

@php($keys = $session->levelKeys())

@if (count($keys) === 1)
    <x-site.level :level="$keys[0]" :attributes="$attributes->class('min-h-7 px-2.5 text-sm')" />
@else
    <span {{ $attributes->class('site-tag min-h-7 border-2 border-line-strong bg-white px-2.5 text-sm text-navy') }}>{{ $session->levelLabel() }}</span>
@endif

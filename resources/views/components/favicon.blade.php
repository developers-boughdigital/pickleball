{{-- The browser-tab icon from System Settings > Logo, name and icon, or the site's mark. --}}
@php($icon = \App\Support\Brand::favicon())
<link rel="icon" href="{{ $icon }}" type="{{ str_ends_with($icon, '.ico') ? 'image/x-icon' : 'image/png' }}">
<link rel="apple-touch-icon" href="{{ $icon }}">

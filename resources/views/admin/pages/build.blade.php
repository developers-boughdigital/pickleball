{{--
    The drag and drop page builder, full screen. The editor itself is GrapesJS, set up in
    resources/js/page-builder.js with the settings below.
--}}
@php
    use Illuminate\Support\Facades\Vite;

    $canEdit = auth()->user()->can('pages.update');
    $isNewPage = (bool) $layout?->isNewPage();
    $previewUrl = $address ? $address.(str_contains($address, '?') ? '&' : '?').'layout=draft' : null;
    $fonts = 'https://fonts.bunny.net/css?family=atkinson-hyperlegible:400,700|barlow-semi-condensed:600,700&display=swap';

    $config = [
        'saveUrl' => route('admin.pages.save', $key),
        'uploadUrl' => route('admin.pages.images'),
        'previewUrl' => route('admin.pages.preview'),
        'features' => $features,
        'blocksUrl' => $blocksUrl,
        'project' => $project,
        'canEdit' => $canEdit,
        'isNewPage' => $isNewPage,
        'shared' => \App\Models\PageLayout::builtIn()[$key]['shared'] ?? false,
        'sharedNote' => \App\Models\PageLayout::builtIn()[$key]['note'] ?? null,
        // The canvas is an iframe; it needs the site's own styles and fonts to look like the site.
        'canvasStyles' => [Vite::asset('resources/css/app.css'), $fonts],
    ];
@endphp
<!DOCTYPE html>
<html lang="en-AU" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Build: {{ $name }} · {{ config('app.name') }}</title>
    <x-favicon />
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="{{ $fonts }}" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/page-builder.js'])
    {{-- The "Edit this part" button in the editor's toolbar, next to its icon buttons. --}}
    <style>.pb-toolbar-text { padding: 0 6px; font: 600 12px/1 sans-serif; white-space: nowrap; }</style>
</head>
<body class="flex h-full flex-col bg-surface font-read text-navy">
    <header class="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-line bg-white px-3 py-2">
        <a href="{{ route('admin.pages') }}" class="btn-outline"><x-icon name="chevron-left" class="size-4" /> Pages</a>
        <div class="min-w-0">
            <h1 class="truncate font-display text-lg leading-6 font-bold">{{ $name }}</h1>
            <p class="truncate text-xs text-muted">
                @if ($layout?->published_at)
                    Custom layout published {{ $layout->published_at->diffForHumans() }}.
                @elseif ($isNewPage)
                    New page, not published yet.
                @else
                    Visitors see the built-in design until you publish.
                @endif
            </p>
        </div>

        <div class="mx-auto flex items-center gap-1" role="group" aria-label="Screen size">
            @foreach (['Desktop' => 'Desktop', 'Tablet' => 'Tablet', 'Phone' => 'Mobile portrait'] as $label => $device)
                <button type="button" class="btn-quiet" data-device="{{ $device }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($canEdit)
                <button type="button" class="btn-outline" data-add-section title="Choose a ready-made section to put after the part you’ve selected"><x-icon name="plus" class="size-4" /> Add a section</button>
            @endif
            <button type="button" class="btn-quiet" data-command="core:undo" title="Undo (Ctrl+Z)">Undo</button>
            <button type="button" class="btn-quiet" data-command="core:redo" title="Redo (Ctrl+Shift+Z)">Redo</button>
            @if ($previewUrl)
                <a href="{{ $previewUrl }}" target="_blank" class="btn-outline" data-preview title="Opens the saved draft on the real page"><x-icon name="eye" class="size-4" /> Preview draft</a>
            @endif
            @if ($canEdit)
                <button type="button" class="btn-outline" data-save>Save draft</button>
                <button type="button" class="btn-gold" data-publish>Publish</button>
                <details class="relative">
                    <summary class="btn-quiet cursor-pointer list-none" aria-label="More"><x-icon name="ellipsis" class="size-4" /></summary>
                    <div class="absolute right-0 z-50 mt-1 w-72 rounded-xl bg-white p-3 text-sm shadow-xl ring-1 ring-line">
                        @if ($isNewPage)
                            <form method="POST" action="{{ route('admin.pages.details', $key) }}" class="space-y-2">
                                @csrf
                                @method('PUT')
                                <label class="block font-bold" for="page-title">Title</label>
                                <input id="page-title" name="title" value="{{ $layout->title }}" maxlength="160" required class="field w-full">
                                <label class="block font-bold" for="page-description">Description for search</label>
                                <input id="page-description" name="description" value="{{ $layout->description }}" maxlength="300" class="field w-full">
                                <p class="text-muted">Address: /{{ $layout->path }}</p>
                                <button class="btn-outline w-full">Save details</button>
                            </form>
                            <form method="POST" action="{{ route('admin.pages.destroy', $key) }}" class="mt-3 border-t border-line pt-3" data-confirm="Delete this page? Its address will stop working.">
                                @csrf
                                @method('DELETE')
                                <button class="btn-outline w-full text-[#b42318]"><x-icon name="trash" class="size-4" /> Delete page</button>
                            </form>
                        @elseif ($layout)
                            <p class="text-muted">Throw away this page’s layout, published and draft, and go back to the design it shipped with.</p>
                            <form method="POST" action="{{ route('admin.pages.reset', $key) }}" class="mt-2" data-confirm="Go back to the built-in design? The custom layout and its draft are deleted.">
                                @csrf
                                @method('DELETE')
                                <button class="btn-outline w-full"><x-icon name="rotate-ccw" class="size-4" /> Back to built-in design</button>
                            </form>
                        @else
                            <p class="text-muted">This page uses its built-in design. Publish a layout to replace it; you can always come back.</p>
                        @endif
                    </div>
                </details>
            @endif
        </div>
    </header>

    <p data-status role="status" class="hidden bg-court px-4 py-2 text-sm font-bold text-white"></p>

    <div id="builder" class="min-h-0 flex-1">
        <p class="p-8 text-muted">Loading the builder…</p>
    </div>

    <script type="application/json" id="builder-config">@json($config)</script>
</body>
</html>

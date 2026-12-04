<x-admin.layout title="Pages" :breadcrumb="['Content', 'Pages']">
    <x-admin.page-header title="Pages" subtitle="The wording on the main site pages. Pick a page to change its headings and text; anything you leave alone keeps its built-in wording." />

    <div class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @foreach ($pages as $key => $page)
            @php($changed = $changes[$key] ?? null)
            <a href="{{ route('admin.pages.edit', $key) }}" class="card group flex flex-col gap-2 p-4 text-navy no-underline transition hover:ring-2 hover:ring-court">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="font-display text-lg leading-6 font-bold group-hover:text-court">{{ $page['name'] }}</h2>
                    @if ($changed)
                        <span class="badge-review shrink-0">{{ $changed->total }} changed</span>
                    @else
                        <span class="badge-muted shrink-0">Built-in text</span>
                    @endif
                </div>
                <p class="font-mono text-xs text-muted">{{ $page['path'] === null ? 'Several pages' : ($page['path'] === '/' ? '/' : '/'.$page['path']) }}</p>
                @isset($page['note']) <p class="text-muted">{{ $page['note'] }}</p> @endisset
                <p class="mt-auto pt-1 text-xs text-muted">
                    {{ count($page['fields']) }} {{ str('field')->plural(count($page['fields'])) }}
                    @if ($changed) · last changed {{ \Illuminate\Support\Carbon::parse($changed->last_changed)->diffForHumans() }} @endif
                </p>
            </a>
        @endforeach
    </div>

    <section class="card mt-3 p-4 text-sm">
        <h2 class="font-display text-lg leading-6 font-bold">Where the rest is edited</h2>
        <ul class="mt-2 list-disc space-y-1 pl-4 text-muted">
            <li>Links in the header and footer: <a href="{{ route('admin.menus') }}" class="font-bold text-court">Content › Menus</a>.</li>
            <li>Questions and answers at the foot of a page: <a href="{{ route('admin.faqs') }}" class="font-bold text-court">Content › FAQs</a>.</li>
            <li>Search titles and descriptions: <a href="{{ route('admin.seo') }}" class="font-bold text-court">SEO</a>.</li>
            <li>Location, venue, club and article pages write themselves from the directory and the article studio.</li>
        </ul>
    </section>
</x-admin.layout>

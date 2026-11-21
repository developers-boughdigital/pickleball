{{-- "New article with Claude": the brief on the left, settings and what Claude uses on the right. --}}
@php
    use App\Models\Article;
    use App\Models\ArticleTag;

    $brief = $plan ? ['topic' => $plan->topic, 'instructions' => $plan->notes] : [];
    $categoryId = old('article_category_id', $plan?->article_category_id);
    $chosenTags = collect(old('tags', []))->map(fn ($id) => (int) $id);
@endphp

<x-admin.layout :title="'New article with '.$ai" :breadcrumb="['Articles', 'New article']">
    <form method="POST" action="{{ route('admin.articles.claude.store') }}" x-data="{ tagFilter: '' }">
        @csrf
        @if ($plan) <input type="hidden" name="plan_id" value="{{ $plan->id }}"> @endif

        <a href="{{ route('admin.articles.index') }}" class="inline-flex items-center gap-1 text-sm text-slate-500 hover:text-ink-950"><x-icon name="chevron-left" class="size-4" /> Back to articles</a>
        <x-admin.page-header title="New article" :subtitle="'Tell '.$ai.' what to write. A full draft comes back in 2 to 3 minutes, ready to check, edit and publish.'" />

        @unless ($aiReady)
            <div class="mt-3 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                {{ $ai }} isn’t connected yet, so it can’t write drafts.
                @can('settings.update')
                    <a href="{{ route('admin.settings') }}" class="font-semibold underline">Add the API key in System Settings › AI for writing articles</a>.
                @else
                    Ask an administrator to add the Anthropic API key in System Settings.
                @endcan
                You can still <a href="{{ route('admin.articles.create', $plan ? ['plan' => $plan->id] : []) }}" class="font-semibold underline">write an article yourself</a>.
            </div>
        @endunless

        @if ($plan)
            <p class="mt-3 rounded-lg border border-brand-200 bg-brand-50 px-3 py-2 text-sm text-brand-700">
                From the calendar, planned for {{ $plan->planned_for->format('l j F') }}. The article is linked to that row once it’s created.
            </p>
        @endif

        <div class="mt-3 grid grid-cols-1 gap-3 xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div class="space-y-3">
                <section class="card p-4 sm:p-5">
                    @include('admin.articles.partials.brief-fields', ['brief' => $brief])
                </section>

                <section class="card space-y-4 p-4 sm:p-5">
                    <h2 class="text-sm font-semibold">3. Settings</h2>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div>
                            <label for="article_category_id" class="mb-1 block text-sm font-medium">Category</label>
                            <select id="article_category_id" name="article_category_id" class="field w-full">
                                <option value="">No category yet</option>
                                @foreach ($categories as $category)
                                    <option value="{{ $category->id }}" @selected((string) $categoryId === (string) $category->id)>{{ $category->depth ? '— ' : '' }}{{ $category->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="format" class="mb-1 block text-sm font-medium">Format</label>
                            <select id="format" name="format" class="field w-full">
                                <option value="">Any</option>
                                @foreach (Article::FORMATS as $format)
                                    <option @selected(old('format') === $format)>{{ $format }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="level" class="mb-1 block text-sm font-medium">Level</label>
                            <select id="level" name="level" class="field w-full">
                                <option value="">Not set</option>
                                @foreach (Article::LEVELS as $key => [$label])
                                    <option value="{{ $key }}" @selected(old('level') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    @if ($tags->isNotEmpty())
                        <details>
                            <summary class="cursor-pointer text-sm font-medium">Tags <span class="font-normal text-slate-500">({{ $ai }} suggests some if you leave these empty)</span></summary>
                            <input type="search" x-model="tagFilter" placeholder="Find a tag" aria-label="Find a tag" class="field mt-2 w-full">
                            <div class="mt-2 grid max-h-56 gap-x-4 overflow-y-auto sm:grid-cols-2">
                                @foreach ($tags as $tag)
                                    <label x-show="! tagFilter || @js(mb_strtolower($tag->path.' '.$tag->groupLabel())).includes(tagFilter.toLowerCase())" class="flex items-center gap-2 py-0.5 text-sm">
                                        <input type="checkbox" name="tags[]" value="{{ $tag->id }}" class="size-4 accent-brand-500" @checked($chosenTags->contains($tag->id))>
                                        <span><span class="text-slate-500">{{ $tag->groupLabel() }}:</span> {{ $tag->path }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </details>
                    @endif
                </section>

                {{-- Claude first in the markup, so Enter in a field starts the draft. --}}
                <div class="flex flex-col gap-2 sm:flex-row-reverse sm:items-center sm:justify-between">
                    <div class="flex flex-col items-stretch gap-1 sm:items-end">
                        <button class="btn-gold h-10 px-5 text-base" @disabled(! $aiReady)><x-icon name="bot" class="size-4" /> Write the draft</button>
                        <p class="text-xs text-slate-500">Takes 2 to 3 minutes. You can leave this page; the draft saves itself.</p>
                    </div>
                    <a href="{{ route('admin.articles.create', $plan ? ['plan' => $plan->id] : []) }}" class="btn-outline" title="Open the editor and write the article yourself">
                        <x-icon name="pencil" class="size-4" /> Write it myself
                    </a>
                </div>
            </div>

            <aside class="space-y-3">
                <section class="card p-4 text-sm">
                    <h2 class="font-semibold">What {{ $ai }} uses</h2>
                    <ul class="mt-2 list-disc space-y-1 pl-5 text-slate-700">
                        <li>Our style rules: hook first, question headings, plain Australian English, no em dashes</li>
                        <li>The banned words list (<a href="{{ route('admin.articles.settings') }}" class="text-brand-600 hover:underline">Studio settings</a>)</li>
                        <li>Our directory numbers: venues and clubs by state</li>
                        <li>Published and scheduled article URLs, for internal links</li>
                        <li>The shortcodes that are switched on</li>
                        <li>The calendar row, if you started from the calendar</li>
                    </ul>
                </section>
                <section class="card p-4 text-sm">
                    <h2 class="font-semibold">Nothing goes live on its own</h2>
                    <p class="mt-1 text-slate-700">Every draft waits for a person to check it and press Publish or Schedule.</p>
                </section>
            </aside>
        </div>
    </form>
</x-admin.layout>

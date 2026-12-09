<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ArticleCategory;
use App\Models\ArticleTag;
use App\Models\Club;
use App\Models\Venue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ArticleTaxonomyController extends Controller
{
    public function categories(Request $request): View
    {
        $categories = ArticleCategory::ordered();

        return view('admin.articles.categories', [
            'categories' => $categories,
            'selected' => $request->has('new') ? new ArticleCategory(['in_menu' => true]) : ($categories->firstWhere('id', $request->integer('category')) ?? $categories->first() ?? new ArticleCategory(['in_menu' => true])),
            'parents' => $categories->where('depth', 0),
        ]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $category = ArticleCategory::create($this->categoryData($request));
        ActivityLog::record('article_category.created', "Added the article category {$category->name}");

        return redirect()->route('admin.articles.categories', ['category' => $category->id])->with('status', 'Category added.');
    }

    public function updateCategory(Request $request, ArticleCategory $category): RedirectResponse
    {
        $category->update($this->categoryData($request, $category));

        return redirect()->route('admin.articles.categories', ['category' => $category->id])->with('status', 'Category saved.');
    }

    /** The on/off switch in the category list. */
    public function toggleCategory(ArticleCategory $category): RedirectResponse
    {
        $category->update(['active' => ! $category->active]);
        ActivityLog::record('article_category.'.($category->active ? 'enabled' : 'disabled'), ($category->active ? 'Enabled' : 'Disabled')." the article category {$category->name}");

        return back()->with('status', $category->active
            ? "{$category->name} is on again."
            : "{$category->name} is off. Its page and menu entry are hidden; its articles stay live.");
    }

    /** Takes the ids in their new top-to-bottom order. */
    public function orderCategories(Request $request): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];

        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $position => $id) {
                ArticleCategory::whereKey($id)->update(['position' => $position + 1]);
            }
        });

        return back()->with('status', 'Menu order saved.');
    }

    public function destroyCategory(ArticleCategory $category): RedirectResponse
    {
        // Articles have to be moved off first, binned ones included.
        $count = $category->articles()->withTrashed()->count();
        if ($count) {
            return back()->with('status', "{$category->name} still has {$count} ".Str::plural('article', $count).'. Move them to another category first.');
        }

        $category->delete();
        ActivityLog::record('article_category.deleted', "Deleted the article category {$category->name}");

        return redirect()->route('admin.articles.categories')->with('status', 'Category deleted.');
    }

    public function tags(Request $request): View
    {
        $group = array_key_exists((string) $request->query('group'), ArticleTag::GROUPS) ? $request->query('group') : 'topic';
        $tags = ArticleTag::tree($group);

        return view('admin.articles.tags', [
            'group' => $group,
            'groups' => collect(ArticleTag::GROUPS)->map(fn ($info, $key) => [...$info, 'count' => 0])
                ->merge(ArticleTag::selectRaw('"group", count(*) as total')->groupBy('group')->pluck('total', 'group')
                    ->mapWithKeys(fn ($total, $key) => [$key => [...(ArticleTag::GROUPS[$key] ?? ['?', '', []]), 'count' => $total]])),
            'tags' => $tags,
            'selected' => $request->has('new') ? new ArticleTag(['group' => $group, 'show_on_parents' => true, 'parent_id' => $request->integer('parent') ?: null])
                : ($tags->firstWhere('id', $request->integer('tag')) ?? $tags->first() ?? new ArticleTag(['group' => $group, 'show_on_parents' => true])),
            'listings' => in_array($group, ['venue', 'club'])
                ? ($group === 'venue' ? Venue::query() : Club::query())->orderBy('name')->get(['id', 'name', 'suburb', 'state'])
                : collect(),
        ]);
    }

    public function storeTag(Request $request): RedirectResponse
    {
        $tag = ArticleTag::create($this->tagData($request));
        ActivityLog::record('article_tag.created', "Added the article tag {$tag->label()}");

        return redirect()->route('admin.articles.tags', ['group' => $tag->group, 'tag' => $tag->id])->with('status', 'Tag added.');
    }

    public function updateTag(Request $request, ArticleTag $tag): RedirectResponse
    {
        $tag->update($this->tagData($request, $tag));

        return redirect()->route('admin.articles.tags', ['group' => $tag->group, 'tag' => $tag->id])->with('status', 'Tag saved.');
    }

    public function destroyTag(ArticleTag $tag): RedirectResponse
    {
        $hadChildren = $tag->children()->exists();
        $tag->delete();
        ActivityLog::record('article_tag.deleted', "Deleted the article tag {$tag->label()}");

        return redirect()->route('admin.articles.tags', ['group' => $tag->group])->with('status', 'Tag deleted.'.($hadChildren ? ' The tags under it moved up a level.' : ''));
    }

    /** Moves every article from the ticked tags onto the kept one, then deletes the rest. */
    public function mergeTags(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'merge' => ['required', 'array', 'min:1'],
            'merge.*' => ['integer', Rule::exists('article_tags', 'id')],
            'into' => ['required', 'integer', Rule::exists('article_tags', 'id')],
        ], ['merge.required' => 'Tick the tags to merge.'], ['into' => 'tag to keep']);

        $into = ArticleTag::findOrFail($data['into']);
        $merged = ArticleTag::whereIn('id', $data['merge'])->whereKeyNot($into->id)->get();

        DB::transaction(function () use ($merged, $into) {
            foreach ($merged as $tag) {
                $into->articles()->syncWithoutDetaching($tag->articles()->pluck('articles.id'));
                // Its sub-tags now sit under the tag kept, unless that would loop.
                ArticleTag::where('parent_id', $tag->id)->whereNotIn('id', $into->lineage()->pluck('id'))->update(['parent_id' => $into->id]);
                $tag->articles()->detach();
                $tag->delete();
            }
        });
        ActivityLog::record('article_tag.merged', 'Merged '.$merged->pluck('name')->implode(', ')." into {$into->label()}");

        return redirect()->route('admin.articles.tags', ['group' => $into->group, 'tag' => $into->id])
            ->with('status', 'Merged '.$merged->count().' '.Str::plural('tag', $merged->count())." into {$into->name}.");
    }

    private function categoryData(Request $request, ?ArticleCategory $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('article_categories', 'name')->ignore($category)],
            'slug' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::notIn([\App\Support\Articles\Studio::folder(), \App\Support\Articles\Studio::AUTHORS, ...array_column(\App\Support\Articles\Studio::history(), 'folder')])],
            // One level of nesting only.
            'parent_id' => ['nullable', Rule::exists('article_categories', 'id')->whereNull('parent_id'), Rule::notIn([$category?->id])],
            'description' => ['nullable', 'string', 'max:255'],
            'intro' => ['nullable', 'string', 'max:2000'],
            'meta_title' => ['nullable', 'string', 'max:60'],
            'meta_description' => ['nullable', 'string', 'max:155'],
            'in_menu' => ['boolean'],
            'active' => ['boolean'],
        ], [
            'slug.regex' => 'The address can only have lowercase letters, numbers and hyphens.',
            'slug.not_in' => 'That address is used by the University itself.',
            'parent_id.exists' => 'A category can only sit under a top-level category.',
            'parent_id.not_in' => 'A category can’t sit under itself.',
        ], ['parent_id' => 'parent']);

        if ($category && ($data['parent_id'] ?? null) && $category->children()->exists()) {
            throw ValidationException::withMessages(['parent_id' => 'This category has its own sub-categories, so it has to stay at the top level.']);
        }

        // A request without the switch (an older form, a script) leaves it as it was.
        return [...$data, 'in_menu' => $request->boolean('in_menu'), 'active' => $request->boolean('active', $category?->active ?? true)];
    }

    private function tagData(Request $request, ?ArticleTag $tag = null): array
    {
        $group = $request->input('group', $tag?->group);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'],
            'group' => ['required', Rule::in(array_keys(ArticleTag::GROUPS))],
            'type' => ['nullable', Rule::in(array_keys(ArticleTag::GROUPS[$group][2] ?? []))],
            // A tag can't go under itself or under one of its own children.
            'parent_id' => ['nullable', Rule::exists('article_tags', 'id'), Rule::notIn($tag?->branchIds() ?? [])],
            'listing' => ['nullable', 'string', 'max:200'],
            'show_on_parents' => ['boolean'],
        ], [
            'slug.regex' => 'The address can only have lowercase letters, numbers and hyphens.',
            'parent_id.not_in' => 'A tag can’t sit inside itself or one of its own sub-tags.',
        ], ['parent_id' => 'parent tag']);

        // Venue and club tags point at a listing, picked by name from the list.
        $listing = null;
        if (in_array($group, ['venue', 'club']) && filled($data['listing'] ?? null)) {
            $model = $group === 'venue' ? Venue::class : Club::class;
            $listing = $model::where('name', $data['listing'])->first();
            $listing || throw ValidationException::withMessages(['listing' => 'Pick a '.$group.' from the list, as it’s spelled in the directory.']);
        }

        return [
            ...collect($data)->except('listing')->all(),
            'show_on_parents' => $request->boolean('show_on_parents'),
            'listing_type' => $listing ? $listing->getMorphClass() : null,
            'listing_id' => $listing?->getKey(),
        ];
    }
}

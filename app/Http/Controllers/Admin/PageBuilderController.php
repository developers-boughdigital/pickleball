<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\PageLayout;
use App\Support\Articles\Images;
use App\Support\Articles\Shortcodes;
use App\Support\PageBuilder\Features;
use App\Support\PageBuilder\Sanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The drag and drop page builder (GrapesJS, resources/js/page-builder.js). Saving keeps a
 * draft; visitors only see a layout once it's published. Rendering is in Support\PageBuilder.
 */
class PageBuilderController extends Controller
{
    public function edit(string $page): View
    {
        $layout = PageLayout::firstWhere('key', $page);
        $builtIn = PageLayout::builtIn()[$page] ?? null;
        abort_unless($builtIn || $layout?->isNewPage(), 404);

        $address = $layout?->isNewPage() ? url($layout->path) : ($builtIn['sample'])();

        return view('admin.pages.build', [
            'key' => $page,
            'layout' => $layout,
            'name' => $layout?->name() ?? $builtIn['name'],
            'address' => $address,
            // The builder reads the real page to show each live block with real content.
            'blocksUrl' => $builtIn && $address ? $address.(str_contains($address, '?') ? '&' : '?').'builder=blocks' : null,
            'project' => $layout?->draft_project ? json_decode($layout->draft_project, true) : null,
            'features' => Features::forBuilder(),
        ]);
    }

    /** How a site feature block really looks, for the builder's canvas: [contact-form id="contact"] becomes the form. */
    public function preview(Request $request): string
    {
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:300', 'regex:/^\[[a-z-]+[^\]]*\]$/']])['code'];

        return Shortcodes::render($code);
    }

    /** Saves the draft, and publishes it when asked. Called by the builder, so it answers in JSON. */
    public function save(Request $request, string $page): JsonResponse
    {
        $data = $request->validate([
            'project' => ['required', 'array'],
            'html' => ['nullable', 'string', 'max:1000000'],
            'css' => ['nullable', 'string', 'max:500000'],
            'publish' => ['boolean'],
        ]);

        $layout = $this->layout($page);
        $layout->fill([
            'draft_project' => json_encode($data['project']),
            'draft_html' => Sanitizer::html($data['html'] ?? ''),
            'draft_css' => Sanitizer::css($data['css'] ?? ''),
            'updated_by' => $request->user()->id,
        ]);

        if ($request->boolean('publish')) {
            $layout->fill(['html' => $layout->draft_html, 'css' => $layout->draft_css, 'published_at' => now()]);
        }
        $layout->save();

        if ($request->boolean('publish')) {
            ActivityLog::record('pages.published', "Published the layout of {$layout->name()}", $layout, $layout->name());
        }

        return response()->json([
            'message' => $request->boolean('publish') ? 'Published. Visitors see the new layout now.' : 'Draft saved. Visitors still see the published page.',
        ]);
    }

    /** A built-in page goes back to the design it shipped with. */
    public function reset(string $page): RedirectResponse
    {
        $layout = PageLayout::firstWhere('key', $page);
        abort_unless(isset(PageLayout::builtIn()[$page]) && $layout, 404);

        $layout->delete();
        ActivityLog::record('pages.reset', "Put {$layout->name()} back to its built-in design");

        return redirect()->route('admin.pages')->with('status', "{$layout->name()} is back to its built-in design.");
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['path' => trim(strtolower((string) $request->input('path')), '/ ')]);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'path' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('page_layouts', 'path'),
                fn ($attribute, $value, $fail) => $this->addressTaken($value) && $fail('That address is already used by another page.')],
            'description' => ['nullable', 'string', 'max:300'],
        ], ['path.regex' => 'Use lowercase letters, numbers and dashes, like about-us.'], ['path' => 'address']);

        $layout = PageLayout::create([...$data, 'key' => PageLayout::keyForPath($data['path']), 'updated_by' => $request->user()->id]);
        ActivityLog::record('pages.created', "Made a new page, {$layout->title} (/{$layout->path})", $layout, $layout->title);

        return redirect()->route('admin.pages.build', $layout->key);
    }

    public function update(Request $request, string $page): RedirectResponse
    {
        $layout = PageLayout::where('key', $page)->whereNotNull('path')->firstOrFail();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:300'],
        ]);

        $layout->update($data);

        return back()->with('status', 'Page details saved.');
    }

    /** New pages only; built-in pages are reset instead. */
    public function destroy(string $page): RedirectResponse
    {
        $layout = PageLayout::where('key', $page)->whereNotNull('path')->firstOrFail();
        $layout->delete();
        ActivityLog::record('pages.deleted', "Deleted the page {$layout->title} (/{$layout->path})");

        return redirect()->route('admin.pages')->with('status', "Deleted {$layout->title}.");
    }

    /** Pictures dropped into the builder. GrapesJS expects { data: [url] }. */
    public function uploadImage(Request $request): JsonResponse
    {
        $request->validate(['image' => ['required', 'image', 'mimes:png,jpg,jpeg,webp,gif', 'max:8192']]);

        try {
            $path = Images::store($request->file('image'), 'page');
        } catch (RuntimeException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }

        return response()->json(['data' => ['/'.$path]]);
    }

    private function layout(string $page): PageLayout
    {
        $layout = PageLayout::firstWhere('key', $page);
        abort_unless($layout || isset(PageLayout::builtIn()[$page]), 404);

        return $layout ?? new PageLayout(['key' => $page]);
    }

    /** Somewhere else on the site already answers at /{path}, or under it: a route, or a folder in public_html. */
    private function addressTaken(string $path): bool
    {
        $firstParts = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => explode('/', $route->uri())[0]);
        if (file_exists(public_path($path)) || $firstParts->contains($path)) {
            return true;
        }

        try {
            return Route::getRoutes()->match(Request::create('/'.$path))->getName() !== 'page';
        } catch (HttpException) {
            return false; // nothing answers there
        }
    }
}

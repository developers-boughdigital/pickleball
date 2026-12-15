<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Faq;
use App\Models\PageLayout;
use App\Models\PageMeta;
use App\Models\PageText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The wording on site pages. Pages and fields are listed in PageText::pages(). */
class PageController extends Controller
{
    public function index(): View
    {
        $changes = PageText::selectRaw('page, count(*) as total, max(updated_at) as last_changed')->groupBy('page')->get()->keyBy('page');

        // The site's own pages first, then the ones made in the builder.
        $layouts = PageLayout::with('editor:id,name')->get()->keyBy('key');
        $buildable = collect(PageLayout::builtIn())
            ->map(fn (array $page, string $key) => ['key' => $key, 'name' => $page['name'], 'note' => $page['note'], 'layout' => $layouts[$key] ?? null])
            ->values()
            ->concat($layouts->filter->isNewPage()->sortBy('title')->map(fn (PageLayout $layout) => ['key' => $layout->key, 'name' => $layout->title, 'note' => '/'.$layout->path, 'layout' => $layout])->values());

        return view('admin.pages.index', ['pages' => PageText::pages(), 'changes' => $changes, 'buildable' => $buildable]);
    }

    public function edit(string $page): View|RedirectResponse
    {
        $details = PageText::pages()[$page] ?? abort(404);
        $path = $details['path'];
        // Its address moves with the Learn hub, so it's known by its key.
        $faqPage = $page === 'faqs';

        // The FAQs page is all questions, so its text is edited beside them.
        if ($faqPage && auth()->user()->can('faqs.view')) {
            return redirect()->route('admin.faqs');
        }

        return view('admin.pages.edit', [
            'key' => $page,
            'page' => $details,
            'saved' => PageText::where('page', $page)->with('editor:id,name')->get()->keyBy('key'),
            'faqs' => $faqPage ? Faq::forFaqPage()->flatten() : ($path ? Faq::orderBy('position')->orderBy('id')->get()->filter(fn (Faq $faq) => Faq::matches($faq->pages, $path)) : collect()),
            'seo' => $path ? PageMeta::where('path', PageMeta::normalise($path))->first() : null,
        ]);
    }

    public function update(Request $request, string $page): RedirectResponse
    {
        $details = PageText::pages()[$page] ?? abort(404);
        $fields = $details['fields'];

        $data = $request->validate(collect($fields)->mapWithKeys(fn (array $field, string $key) => [
            "texts.{$key}" => ['nullable', 'string', 'max:'.(($field[2] ?? 'text') === 'textarea' ? 1000 : 160)],
        ])->all(), [], collect($fields)->mapWithKeys(fn (array $field, string $key) => ["texts.{$key}" => $field[0]])->all());

        $saved = PageText::where('page', $page)->get()->keyBy('key');
        $changed = [];

        foreach ($fields as $key => [$label, $builtIn]) {
            // A form can send just some of the boxes (Content > FAQs renames one section at a time).
            if (! array_key_exists($key, (array) $request->input('texts'))) {
                continue;
            }
            $value = trim((string) ($data['texts'][$key] ?? ''));
            $row = $saved[$key] ?? null;

            // Blank or back to the built-in wording: drop the row, so the page uses the built-in text again.
            if ($value === '' || $value === $builtIn) {
                if ($row) {
                    $row->delete();
                    $changed[] = $label;
                }

                continue;
            }

            if ($row?->value !== $value) {
                PageText::updateOrCreate(['page' => $page, 'key' => $key], ['value' => $value, 'updated_by' => $request->user()->id]);
                $changed[] = $label;
            }
        }

        if (! $changed) {
            return back()->with('status', 'Nothing changed.');
        }

        ActivityLog::record('pages.updated', "Changed the text on {$details['name']}: ".implode(', ', $changed));

        return back()->with('status', 'Saved. The page shows the new text now.');
    }
}

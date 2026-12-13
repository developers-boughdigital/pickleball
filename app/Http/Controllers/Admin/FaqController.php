<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\LocationController;
use App\Models\ActivityLog;
use App\Models\Faq;
use App\Models\PageMeta;
use App\Models\PageText;
use App\Support\Articles\Studio;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FaqController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $on = trim((string) $request->query('on'));

        $faqs = Faq::with('author:id,name')->orderBy('position')->orderBy('id')->get()
            ->when($search !== '', fn ($faqs) => $faqs->filter(fn (Faq $faq) => Str::contains($faq->question.' '.$faq->answer, $search, ignoreCase: true)))
            // A question with a topic is on the FAQs page too, wherever else it's placed.
            ->when($on !== '', fn ($faqs) => $faqs->filter(fn (Faq $faq) => Faq::matches($faq->pages, $on) || ($faq->topic && Faq::matches([Faq::FAQ_PAGE], $on))));
        $examples = rescue(fn () => app(LocationController::class)->exampleFaqFills(), [], report: false);

        return view('admin.faqs.index', [
            'faqs' => $faqs->values(),
            'total' => Faq::count(),
            'search' => $search,
            'on' => $on,
            'suggestions' => $this->suggestions(),
            // The FAQs page (/learn/faqs) is all FAQs, so its own text is changed here as well as in Content > Pages.
            'faqPage' => [
                'fields' => PageText::pages()['faqs']['fields'],
                'saved' => PageText::where('page', 'faqs')->with('editor:id,name')->get()->keyBy('key'),
                'topics' => Faq::forFaqPage()->map->count(),
            ],
            // How each auto-fill reads on /play, for the form's help.
            'fills' => collect(Faq::FILLS)->map(fn (array $fill, string $name) => [
                $fill[0],
                $examples[$name] ?? $fill[1],
            ])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $faq = Faq::create([
            ...$this->validated($request),
            'position' => (int) Faq::max('position') + 1,
            'created_by' => $request->user()->id,
        ]);

        ActivityLog::record('faqs.created', "Added the FAQ \"{$faq->question}\"", $faq, $faq->question);

        return back()->with('status', $faq->published ? 'Added. It shows on its pages now.' : 'Added as hidden.');
    }

    public function update(Request $request, Faq $faq): RedirectResponse
    {
        $faq->update($this->validated($request, "faq{$faq->id}"));

        ActivityLog::record('faqs.updated', "Changed the FAQ \"{$faq->question}\"", $faq, $faq->question);

        return back()->with('status', 'Saved.');
    }

    public function move(Request $request, Faq $faq): RedirectResponse
    {
        $all = Faq::orderBy('position')->orderBy('id')->get()->values();
        $from = $all->search(fn (Faq $other) => $other->is($faq));
        $to = $request->input('direction') === 'up' ? $from - 1 : $from + 1;

        if ($to >= 0 && $to < $all->count()) {
            $order = $all->all();
            [$order[$from], $order[$to]] = [$order[$to], $order[$from]];
            foreach ($order as $position => $other) {
                $other->position !== $position && $other->update(['position' => $position]);
            }
        }

        return back();
    }

    public function destroy(Faq $faq): RedirectResponse
    {
        $faq->delete();

        ActivityLog::record('faqs.deleted', "Deleted the FAQ \"{$faq->question}\"", null, $faq->question);

        return back()->with('status', 'Deleted.');
    }

    /** Edits use their own error bag, so a mistake shows on that FAQ only. */
    private function validated(Request $request, string $bag = 'default'): array
    {
        $data = $request->validateWithBag($bag, [
            'question' => ['required', 'string', 'max:255'],
            'answer' => ['required', 'string', 'max:3000'],
            'pages' => ['required', 'string', 'max:2000'],
            'published' => ['nullable', 'boolean'],
            'topic' => ['nullable', Rule::in(array_keys(Faq::TOPICS))],
            // A page on this site (/learn/…) or a full web address.
            'link_url' => ['nullable', 'string', 'max:500', 'regex:~^(/|https?://)~i'],
            'link_label' => ['nullable', 'string', 'max:120'],
        ], [
            'link_url.regex' => 'Start the link with / for a page on this site, or with https://.',
            'pages.required' => 'Add at least one page, like / for the home page or play/* for every location page.',
        ]);

        $pages = collect(preg_split('/[\r\n,]+/', $data['pages']))
            ->map(fn (string $line) => $this->normalise($line))
            ->filter()->unique()->values();

        if ($pages->contains(fn (string $path) => preg_match('#^(admin|dashboard|login|register|install)(/|$)#', $path))) {
            throw ValidationException::withMessages(['pages' => 'FAQs only show on public pages.'])->errorBag($bag);
        }

        // {place} and friends: only names we know, and only on pages that can fill them in.
        $text = $data['question'].' '.$data['answer'];
        preg_match_all('/\{([a-z_]+)\}/i', $text, $used);
        $unknown = array_diff(array_unique($used[1]), array_keys(Faq::FILLS));
        if ($unknown) {
            $field = preg_match('/\{('.implode('|', array_map('preg_quote', $unknown)).')\}/', $data['question']) ? 'question' : 'answer';
            throw ValidationException::withMessages([$field => 'There’s no auto-fill called {'.reset($unknown).'}. You can use '.collect(array_keys(Faq::FILLS))->map(fn ($name) => '{'.$name.'}')->join(', ', ' and ').'.'])->errorBag($bag);
        }
        if (Faq::fillsIn($text) && $pages->contains(fn (string $path) => $path !== 'play' && ! str_starts_with($path, 'play/'))) {
            throw ValidationException::withMessages(['pages' => 'Auto-filled answers only work on Find play pages, so use play and play/* (or one area, like play/vic/*).'])->errorBag($bag);
        }

        return [...$data, 'pages' => $pages->all(), 'published' => $request->boolean('published')];
    }

    /** "https://site/play/vic/", "/play/vic" and "play/vic" are the same page; "*" and "x/*" stay patterns. */
    private function normalise(string $line): ?string
    {
        $line = trim($line);
        if ($line === '') {
            return null;
        }
        if ($line === '*' || $line === '/*') {
            return '*';
        }
        if (str_ends_with($line, '/*')) {
            $base = PageMeta::normalise(substr($line, 0, -2));

            return $base === '/' ? '*' : $base.'/*';
        }

        return PageMeta::normalise($line);
    }

    /** Address => what it is, offered as one-click choices on the form. */
    private function suggestions(): array
    {
        $section = Studio::section();

        return [
            '/' => 'Home',
            'play' => 'Find play (all of Australia)',
            'play/*' => 'Every state, city, council and suburb page',
            'explore/clubs' => 'Clubs list',
            'explore/clubs/*' => 'Every club page',
            'explore/venues' => 'Courts and venues list',
            'explore/venues/*' => 'Every venue page',
            'explore/coaches' => 'Coaches',
            'for-clubs' => 'For clubs',
            'for-coaches' => 'For coaches',
            'learn/faqs' => 'FAQs page only',
            'learn/videos' => 'Video hub',
            'learn/videos/*' => 'Every video',
            $section => PageText::pages()['university']['name'],
            $section.'/'.Studio::folder().'/*' => 'Every article',
            '*' => 'Every page',
        ];
    }
}

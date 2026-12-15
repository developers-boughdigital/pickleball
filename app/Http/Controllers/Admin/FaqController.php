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
    /**
     * Two tabs, the way people think about FAQs: the FAQs page (/{section}/faqs) laid out in its
     * sections, and the questions at the bottom of other pages, grouped by page. A search lists
     * every match in one place.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q'));
        $all = Faq::with('author:id,name')->orderBy('position')->orderBy('id')->get();
        $examples = rescue(fn () => app(LocationController::class)->exampleFaqFills(), [], report: false);
        $suggestions = $this->suggestions();

        // The FAQs page: every section, even empty ones, so there's always somewhere to add a question.
        $sections = collect(array_keys(Faq::TOPICS))
            ->mapWithKeys(fn (string $topic) => [$topic => $all->where('topic', $topic)->values()]);
        $more = $all->filter(fn (Faq $faq) => $this->section($faq) === 'more')->values();
        if ($more->isNotEmpty()) {
            $sections->put('more', $more);
        }

        // Other pages: one group per set of pages, so each question is listed once.
        $order = array_flip(array_keys($suggestions));
        $groups = $all->filter(fn (Faq $faq) => $this->otherPages($faq) !== [])
            ->groupBy(fn (Faq $faq) => implode("\n", $this->otherPages($faq)))
            ->sortBy(fn ($faqs, string $pages) => collect(explode("\n", $pages))->map(fn ($page) => $order[$page] ?? 999)->min());

        return view('admin.faqs.index', [
            'search' => $search,
            'results' => $search === '' ? null : $all->filter(fn (Faq $faq) => Str::contains($faq->question.' '.$faq->answer, $search, ignoreCase: true))->values(),
            'sections' => $sections,
            'groups' => $groups,
            'onFaqPage' => $sections->flatten()->count(),
            'onOtherPages' => $groups->flatten()->count(),
            'suggestions' => $suggestions,
            'pageText' => [
                // Section names are changed on each section; the rest of the page's text here.
                'fields' => collect(PageText::pages()['faqs']['fields'])->reject(fn ($field, string $key) => str_starts_with($key, 'topic_') || $key === 'more_title')->all(),
                'saved' => PageText::where('page', 'faqs')->with('editor:id,name')->get()->keyBy('key'),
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

        return $this->backTo($request, "faq-{$faq->id}")->with('status', $faq->published ? 'Added. It shows on the site now.' : 'Added. It stays hidden until you tick “Show on the site”.');
    }

    public function update(Request $request, Faq $faq): RedirectResponse
    {
        $faq->update($this->validated($request, "faq{$faq->id}", $faq));

        ActivityLog::record('faqs.updated', "Changed the FAQ \"{$faq->question}\"", $faq, $faq->question);

        return $this->backTo($request, "faq-{$faq->id}")->with('status', 'Saved.');
    }

    /**
     * Up or down one place among the questions it's shown with: its section on the FAQs page
     * ("section:rules"), its group of pages ("pages:for-clubs"), or all of them.
     */
    public function move(Request $request, Faq $faq): RedirectResponse
    {
        $all = Faq::orderBy('position')->orderBy('id')->get()->values();
        // Number them 0, 1, 2… first, so two questions never share a place.
        $all->each(fn (Faq $other, int $position) => $other->position !== $position && $other->update(['position' => $position]));

        $scope = (string) $request->input('scope');
        $list = match (true) {
            str_starts_with($scope, 'section:') => $all->filter(fn (Faq $other) => $this->section($other) === substr($scope, 8)),
            str_starts_with($scope, 'pages:') => $all->filter(fn (Faq $other) => implode("\n", $this->otherPages($other)) === substr($scope, 6)),
            default => $all,
        };
        $list = $list->values();

        $from = $list->search(fn (Faq $other) => $other->is($faq));
        $to = $request->input('direction') === 'up' ? $from - 1 : $from + 1;
        if ($from !== false && $to >= 0 && $to < $list->count()) {
            [$mine, $theirs] = [$list[$from], $list[$to]];
            [$a, $b] = [$mine->position, $theirs->position];
            $mine->update(['position' => $b]);
            $theirs->update(['position' => $a]);
        }

        return $this->backTo($request, "faq-{$faq->id}");
    }

    public function destroy(Faq $faq): RedirectResponse
    {
        $faq->delete();

        ActivityLog::record('faqs.deleted', "Deleted the FAQ \"{$faq->question}\"", null, $faq->question);

        return back()->withFragment((string) request()->input('anchor'))->with('status', 'Deleted.');
    }

    /** Back to the form's place on the page (its section or group), or to the question itself. */
    private function backTo(Request $request, string $fallback): RedirectResponse
    {
        $anchor = (string) $request->input('anchor');

        return back()->withFragment(preg_match('/^[a-z0-9-]{1,80}$/', $anchor) ? $anchor : $fallback);
    }

    /** Its section on the FAQs page: a topic, "more" (placed on the page without one), or null. */
    private function section(Faq $faq): ?string
    {
        if (isset(Faq::TOPICS[$faq->topic])) {
            return $faq->topic;
        }

        return in_array(Faq::FAQ_PAGE, $faq->pages ?? [], true) && ! $faq->isAutoFilled() ? 'more' : null;
    }

    /** The pages it shows at the bottom of, the FAQs page aside. */
    private function otherPages(Faq $faq): array
    {
        return array_values(array_diff($faq->pages ?? [], [Faq::FAQ_PAGE]));
    }

    /**
     * Edits use their own error bag, so a mistake shows on that FAQ only.
     *
     * A question needs somewhere to show: a section of the FAQs page, or at least one page.
     * "More questions" (no section) is kept as being placed on the FAQs page itself.
     */
    private function validated(Request $request, string $bag = 'default', ?Faq $faq = null): array
    {
        $data = $request->validateWithBag($bag, [
            'question' => ['required', 'string', 'max:255'],
            'answer' => ['required', 'string', 'max:3000'],
            'pages' => ['nullable', 'string', 'max:2000'],
            'published' => ['nullable', 'boolean'],
            'topic' => ['nullable', Rule::in([...array_keys(Faq::TOPICS), 'more'])],
            // A page on this site (/play/…) or a full web address.
            'link_url' => ['nullable', 'string', 'max:500', 'regex:~^(/|https?://)~i'],
            'link_label' => ['nullable', 'string', 'max:120'],
        ], [
            'link_url.regex' => 'Start the link with / for a page on this site, or with https://.',
        ], ['topic' => 'section']);

        $pages = collect(preg_split('/[\r\n,]+/', (string) ($data['pages'] ?? '')))
            ->map(fn (string $line) => $this->normalise($line))
            ->filter()->unique()->reject(fn (string $path) => $path === Faq::FAQ_PAGE)->values();
        $more = ($data['topic'] ?? null) === 'more';
        $topic = $more ? null : ($data['topic'] ?? null);

        if ($pages->isEmpty() && ! $topic && ! $more) {
            throw ValidationException::withMessages(['pages' => 'Pick a section of the FAQs page, or at least one page to show it on.'])->errorBag($bag);
        }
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
        if (Faq::fillsIn($text) && ($topic || $more)) {
            throw ValidationException::withMessages(['topic' => 'Auto-filled questions only work on Find play pages, so they can’t go on the FAQs page.'])->errorBag($bag);
        }
        if (Faq::fillsIn($text) && $pages->contains(fn (string $path) => $path !== 'play' && ! str_starts_with($path, 'play/'))) {
            throw ValidationException::withMessages(['pages' => 'Auto-filled answers only work on Find play pages, so use play and play/* (or one area, like play/vic/*).'])->errorBag($bag);
        }

        return [
            ...$data,
            'topic' => $topic,
            'pages' => $more ? [...$pages, Faq::FAQ_PAGE] : $pages->all(),
            'published' => $request->boolean('published'),
        ];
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
            'gear' => 'Paddle Finder',
            'for-clubs' => 'For clubs',
            'for-coaches' => 'For coaches',
            $section => 'Learn hub',
            $section.'/videos' => 'Video hub',
            $section.'/videos/*' => 'Every video',
            $section.'/'.Studio::folder() => PageText::pages()['university']['name'],
            $section.'/'.Studio::folder().'/*' => 'Every article',
            '*' => 'Every page',
        ];
    }
}

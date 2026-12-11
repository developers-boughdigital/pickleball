<?php

namespace App\Support\Articles;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\EditorialPlan;
use App\Models\User;
use App\Support\DirectorySpreadsheet;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Imports the editorial calendar workbook ("The Dink Circle Editorial Calendar.xlsx"),
 * or a .csv saved from one of its sheets:
 *
 *  - categories(): the Categories sheet. Category, What it covers.
 *  - articles():   the Calendar sheet. One draft article per row, with its brief filled
 *                  in from the planning columns and a calendar entry on its draft due date.
 *
 * Nothing that's already in the studio is changed: a duplicate row is skipped and listed,
 * so an import can be run again safely after rows are added to the sheet.
 */
class CalendarImport
{
    /** Column headers, as in the workbook. Used for the blank templates too. */
    public const CATEGORY_COLUMNS = ['Category', 'What it covers'];

    public const CALENDAR_COLUMNS = [
        'ID', 'Title', 'Category', 'Week', 'Draft due', 'Primary keyword (AU)', 'AU volume', 'Cluster volume (AU)', 'KD',
        'Format', 'Level', 'Status', 'Writer', 'Data status', 'Own-data hook', 'Visuals required', 'Expert or reviewer',
        'Words', 'Secondary keywords (AU)', 'US keywords to cover', 'Proposed URL', 'Notes',
    ];

    /** The sheet's level column mixes skill levels with audiences; audiences go into the brief. */
    private const LEVELS = ['new' => 'new', 'beginner' => 'beginner', 'intermediate' => 'intermediate', 'advanced' => 'advanced', 'open' => 'open', 'all' => 'all', 'all levels' => 'all'];

    /**
     * @return array{created: int, duplicates: list<string>, errors: list<string>}
     */
    public function categories(string $path, string $extension): array
    {
        $result = ['created' => 0, 'duplicates' => [], 'errors' => []];
        $rows = DirectorySpreadsheet::rows($path, $extension, 'Categories');
        $headers = $this->headers($rows, ['category']);

        // Names and addresses already in the studio, as slugs: "Rules & Scoring" matches "rules and scoring".
        $taken = ArticleCategory::get(['name', 'slug'])
            ->flatMap(fn (ArticleCategory $category) => [$this->key($category->name) => $category->name, $category->slug => $category->name])->all();
        $position = (int) ArticleCategory::max('position');

        DB::transaction(function () use ($rows, $headers, &$taken, &$position, &$result) {
            foreach ($this->each($rows, $headers) as $line => $row) {
                $name = Str::squish((string) $row['category']);
                // The workbook ends with a "Total" line under the formulas.
                if ($name === '' || in_array(Str::lower($name), ['total', 'totals'])) {
                    continue;
                }

                if (isset($taken[$this->key($name)])) {
                    $same = $taken[$this->key($name)];
                    $result['duplicates'][] = "Row {$line}: “{$name}” is already a category".($same !== $name ? " (“{$same}”)" : '').'.';

                    continue;
                }
                $covers = Str::squish((string) ($row['what it covers'] ?? $row['description'] ?? ''));
                if (mb_strlen($name) > 80 || mb_strlen($covers) > 255) {
                    $result['errors'][] = "Row {$line} ({$name}): ".(mb_strlen($name) > 80 ? 'the name is longer than 80 characters.' : '“What it covers” is longer than 255 characters.');

                    continue;
                }

                ArticleCategory::create(['name' => $name, 'description' => $covers ?: null, 'position' => ++$position, 'in_menu' => true]);
                $taken[$this->key($name)] = $name;
                $result['created']++;
            }
        });

        return $result;
    }

    /**
     * @return array{created: int, planned: int, duplicates: list<string>, errors: list<string>}
     */
    public function articles(string $path, string $extension, User $author): array
    {
        $result = ['created' => 0, 'planned' => 0, 'duplicates' => [], 'errors' => []];
        $rows = DirectorySpreadsheet::rows($path, $extension, 'Calendar');
        $headers = $this->headers($rows, ['title']);

        // Binned articles count too: their calendar IDs and addresses are still taken.
        $existing = Article::withTrashed()->get(['id', 'title', 'slug', 'calendar_id', 'deleted_at']);
        $byId = $existing->filter(fn (Article $article) => $article->calendar_id)->keyBy(fn (Article $article) => Str::upper($article->calendar_id));
        // Titles as slugs, so case and punctuation don't hide a duplicate: "Rules: a guide" is "Rules – A Guide".
        $byTitle = $existing->keyBy(fn (Article $article) => $this->key($article->title));
        $bySlug = $existing->keyBy('slug');
        $categories = ArticleCategory::all()->keyBy(fn (ArticleCategory $category) => Str::lower($category->name));

        DB::transaction(function () use ($rows, $headers, $author, $byId, $byTitle, $bySlug, $categories, &$result) {
            foreach ($this->each($rows, $headers) as $line => $row) {
                $title = Str::squish((string) $row['title']);
                if ($title === '') {
                    continue;
                }
                $id = Str::upper(Str::squish((string) ($row['id'] ?? '')));
                $label = $id !== '' ? "{$id} ({$title})" : "“{$title}”";

                // Duplicates: the same calendar ID, title or proposed address, in the studio or earlier in this file.
                $slug = $this->slug((string) ($row['proposed url'] ?? ''));
                $twin = ($id !== '' ? $byId->get($id) : null) ?? $byTitle->get($this->key($title)) ?? ($slug ? $bySlug->get($slug) : null);
                if ($twin) {
                    $where = match (true) {
                        $twin->id === null => 'appears earlier in this file',
                        $twin->trashed() => 'is already in the studio (in the bin)',
                        default => 'is already in the studio',
                    };
                    $result['duplicates'][] = "Row {$line}: {$label} {$where}".($twin->title !== $title ? " as “{$twin->title}”" : '').'.';

                    continue;
                }

                $problems = [];
                $id !== '' && ! preg_match('/^ED-\d{3,4}$/', $id) && $problems[] = 'the ID should look like ED-001.';
                mb_strlen($title) > 255 && $problems[] = 'the title is longer than 255 characters.';
                $categoryName = Str::squish((string) ($row['category'] ?? ''));
                $category = $categoryName !== '' ? $categories->get(Str::lower($categoryName)) : null;
                $categoryName !== '' && ! $category && $problems[] = "there’s no category called “{$categoryName}”. Import the Categories sheet first, or add it under Categories.";
                $keyword = Str::squish((string) ($row['primary keyword'] ?? ''));
                mb_strlen($keyword) > 150 && $problems[] = 'the primary keyword is longer than 150 characters.';
                $format = Str::squish((string) ($row['format'] ?? ''));
                mb_strlen($format) > 40 && $problems[] = 'the format is longer than 40 characters.';
                $due = $this->date($row['draft due'] ?? null);
                filled($row['draft due'] ?? null) && ! $due && $problems[] = 'the draft due date isn’t a date we can read (use 23/11/2026 or 2026-11-23).';

                if ($problems) {
                    $result['errors'][] = "Row {$line}: {$label}: ".implode(' ', array_map('ucfirst', $problems));

                    continue;
                }

                $level = Str::lower(Str::squish((string) ($row['level'] ?? '')));
                $article = Article::create([
                    'title' => $title,
                    'slug' => $slug,
                    'status' => 'draft',
                    'author_id' => $author->id,
                    'article_category_id' => $category?->id,
                    'calendar_id' => $id ?: null,
                    'primary_keyword' => $keyword ?: null,
                    'secondary_keywords' => Str::squish((string) ($row['secondary keywords'] ?? '')) ?: null,
                    'level' => self::LEVELS[$level] ?? null,
                    'format' => $format ?: null,
                    'brief' => $this->brief($row, $title, $keyword, $level),
                ]);
                $result['created']++;

                // On the calendar at its draft due date, already linked to the article.
                if ($due) {
                    EditorialPlan::create([
                        'planned_for' => $due, 'topic' => Str::limit($title, 200, ''), 'article_category_id' => $category?->id,
                        'notes' => Str::limit(Str::squish((string) ($row['notes'] ?? '')), 3000, '') ?: null,
                        'article_id' => $article->id, 'created_by' => $author->id,
                    ]);
                    $result['planned']++;
                }

                // Later rows with the same ID, title or address are duplicates of this one.
                $seen = new Article(['title' => $title]);
                $id !== '' && $byId->put($id, $seen);
                $byTitle->put($this->key($title), $seen);
                $bySlug->put($article->slug, $seen);
            }
        });

        return $result;
    }

    /**
     * Header names, lower-cased and without the bracketed note: "Primary keyword (AU)" is
     * "primary keyword", so a sheet with slightly different headers still lines up.
     *
     * @param  list<string>  $required
     * @return list<string>
     */
    private function headers(\Generator $rows, array $required): array
    {
        $headers = array_map(fn ($header) => Str::lower(Str::squish(preg_replace('/\(.*?\)/', '', (string) $header))), $rows->current() ?? []);

        if ($missing = array_diff($required, $headers)) {
            throw new RuntimeException('The first row needs the column headers, including “'.implode('”, “', array_map('ucfirst', $missing)).'”. Check you picked the right sheet or file.');
        }
        $rows->next();

        return $headers;
    }

    /** @return \Generator<int, array<string, mixed>> spreadsheet line number => header => cell */
    private function each(\Generator $rows, array $headers): \Generator
    {
        for ($line = 2; $rows->valid(); $rows->next(), $line++) {
            yield $line => DirectorySpreadsheet::combine($headers, $rows->current());
        }
    }

    /** An Excel date cell, an Excel day number, or text such as 23/11/2026 (day first, as in Australia). */
    private function date(mixed $value): ?Carbon
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->startOfDay();
        }
        if (is_numeric($value) && $value > 20000 && $value < 80000) {
            return Carbon::create(1899, 12, 30)->addDays((int) $value);
        }

        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }
        foreach (['!Y-m-d', '!d/m/Y', '!j/n/Y', '!d/m/y', '!j/n/y', '!d-m-Y', '!j M Y', '!d M Y', '!j F Y'] as $format) {
            $date = rescue(fn () => Carbon::createFromFormat($format, $text), null, report: false);
            if ($date && $date->format(ltrim($format, '!')) === $text) {
                return $date;
            }
        }

        return null;
    }

    /** For comparing names: case, spacing and punctuation ignored. Text with no letters or digits compares as it is. */
    private function key(string $text): string
    {
        return Str::slug(str_replace('&', ' and ', $text)) ?: Str::lower(Str::squish($text));
    }

    /** The last part of the proposed URL: /learn/rules-scoring/pickleball-rules/ is "pickleball-rules". */
    private function slug(string $url): ?string
    {
        $last = Str::afterLast(trim(parse_url(trim($url), PHP_URL_PATH) ?? '', '/'), '/');

        return Str::slug($last) ?: null;
    }

    /** What the planning columns tell the writer, ready for "Write with AI". */
    private function brief(array $row, string $title, string $keyword, string $level): array
    {
        $cell = fn (string $header) => Str::squish((string) ($row[$header] ?? ''));
        $notes = array_filter([
            ! isset(self::LEVELS[$level]) && $level !== '' ? 'Written for: '.$cell('level').'.' : null,
            $cell('format') !== '' ? 'Format: '.$cell('format').'.' : null,
            $cell('own-data hook') !== '' ? 'Our own data to use: '.$cell('own-data hook') : null,
            $cell('visuals required') !== '' ? 'Visuals needed: '.$cell('visuals required') : null,
            $cell('words') !== '' ? 'Length: '.$cell('words').' words.' : null,
            $cell('expert or reviewer') !== '' ? 'Checked by: '.$cell('expert or reviewer').'.' : null,
            $cell('us keywords to cover') !== '' ? 'Also cover these US searches: '.$cell('us keywords to cover') : null,
            $cell('notes') !== '' ? 'Notes: '.$cell('notes') : null,
        ]);

        // "2500–3500" is long, "800–1200" short, anything else standard.
        preg_match_all('/\d+/', str_replace(',', '', $cell('words')), $numbers);
        $most = $numbers[0] ? max(array_map('intval', $numbers[0])) : null;

        return [
            'mode' => 'keyword',
            'topic' => Str::limit($title, 200, ''),
            'primary_keyword' => $keyword ?: null,
            'secondary_keywords' => Str::limit($cell('secondary keywords'), 2000, '') ?: null,
            'sources' => [],
            'pasted' => null,
            'instructions' => Str::limit(implode("\n", $notes), 3000, '') ?: null,
            'length' => match (true) {
                $most === null => 'standard',
                $most >= 2500 => 'long',
                $most <= 800 => 'news',
                default => 'standard',
            },
            'include' => array_keys(DraftWriter::INCLUDES),
        ];
    }

    /** A blank sheet with the right headers, for people starting from scratch. */
    public static function template(string $type, string $format): void
    {
        DirectorySpreadsheet::write($format, $type === 'categories' ? self::CATEGORY_COLUMNS : self::CALENDAR_COLUMNS, fn () => null, $type === 'categories' ? 'Categories' : 'Calendar');
    }
}

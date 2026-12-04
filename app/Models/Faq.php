<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Once;

/** A question and answer shown at the foot of the pages it's assigned to. */
class Faq extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['pages' => 'array', 'published' => 'boolean'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function booted(): void
    {
        $forget = function () {
            Cache::forget('faqs');
            Once::flush();
        };
        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * The published questions for one page, in order.
     *
     * @return list<array{question: string, answer: string}>
     */
    public static function forPath(string $path): array
    {
        $all = once(fn () => rescue(fn () => Cache::rememberForever('faqs', fn () => static::where('published', true)
            ->orderBy('position')->orderBy('id')
            ->get(['question', 'answer', 'pages'])
            ->map(fn (self $faq) => $faq->only(['question', 'answer', 'pages']))
            ->all()), [], report: false));

        return array_values(array_map(
            fn (array $faq) => ['question' => $faq['question'], 'answer' => $faq['answer']],
            array_filter($all, fn (array $faq) => static::matches($faq['pages'] ?? [], $path)),
        ));
    }

    /**
     * "play" is that page only, "play/*" every page under it, "*" every page.
     *
     * @param  list<string>  $patterns
     */
    public static function matches(array $patterns, string $path): bool
    {
        $path = PageMeta::normalise($path);

        foreach ($patterns as $pattern) {
            $pattern = trim($pattern);

            if ($pattern === '*' || $pattern === '/*') {
                return true;
            }
            if (str_ends_with($pattern, '/*')) {
                if (str_starts_with($path, PageMeta::normalise(substr($pattern, 0, -2)).'/')) {
                    return true;
                }
            } elseif ($pattern !== '' && PageMeta::normalise($pattern) === $path) {
                return true;
            }
        }

        return false;
    }

    /**
     * Adds the questions to the page's FAQPage node, or adds one. Google wants a single
     * FAQPage per page, and some pages (locations, articles) already write their own.
     *
     * @param  list<array>  $schema
     * @param  list<array{question: string, answer: string}>  $faqs
     */
    public static function addToSchema(array $schema, array $faqs): array
    {
        $questions = array_map(fn (array $faq) => [
            '@type' => 'Question',
            'name' => $faq['question'],
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['answer']],
        ], $faqs);

        foreach ($schema as $i => $node) {
            if (($node['@type'] ?? null) === 'FAQPage') {
                $schema[$i]['mainEntity'] = [...($node['mainEntity'] ?? []), ...$questions];

                return $schema;
            }
        }

        return [...$schema, ['@type' => 'FAQPage', 'mainEntity' => $questions]];
    }

    /** @param  list<array>  $schema */
    public static function schemaHasFaq(array $schema): bool
    {
        return collect($schema)->contains(fn ($node) => ($node['@type'] ?? null) === 'FAQPage');
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The Find play pages wrote four more questions in code, from the directory data. They're
 * now ordinary FAQs too, so every question can be edited; {place}, {venues}... are filled
 * in by each page (see Faq::FILLS), and [bracketed] parts drop out when there's no data.
 */
return new class extends Migration
{
    private const FAQS = [
        [
            'Where can I play pickleball in {place}?',
            '{place} has {venues}[, including {highlights}].',
        ],
        [
            'Where can I play pickleball indoors in {place}?',
            '{place} has indoor courts at {indoor}.[ The largest venues include {largest}.]',
        ],
        [
            'How much does a session cost?',
            'Casual club sessions listed here cost {price}. Many clubs also offer a yearly membership.',
        ],
        [
            'Are there outdoor courts?',
            'Yes, at {outdoor}.[ Courts at {free} are free to use.]',
        ],
    ];

    public function up(): void
    {
        $new = array_filter(self::FAQS, fn (array $faq) => ! DB::table('faqs')->where('question', $faq[0])->exists());

        // They go first, ahead of the ones that are the same everywhere.
        DB::table('faqs')->increment('position', count($new));

        foreach (array_values($new) as $position => [$question, $answer]) {
            DB::table('faqs')->insert([
                'question' => $question,
                'answer' => $answer,
                'pages' => json_encode(['play', 'play/*']),
                'published' => true,
                'position' => $position,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        rescue(fn () => Cache::forget('faqs'), report: false);
    }

    public function down(): void
    {
        DB::table('faqs')->whereIn('question', array_column(self::FAQS, 0))->delete();

        rescue(fn () => Cache::forget('faqs'), report: false);
    }
};

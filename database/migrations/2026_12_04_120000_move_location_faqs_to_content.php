<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The "Find play" pages used to have two questions written into the code, with the
 * same answer on every page. They now live in Content > FAQs so they can be edited.
 * The questions answered from the directory (venue counts, prices) stay in the code.
 */
return new class extends Migration
{
    private const FAQS = [
        [
            'Do I need my own paddle?',
            'No. Most come and try and beginner sessions lend paddles and balls.',
        ],
        [
            'How do I know which level to play?',
            'Clubs list their sessions by level, from New to Open. If you are unsure, start with a beginner or come and try session and ask the club where you fit.',
        ],
    ];

    public function up(): void
    {
        $position = (int) DB::table('faqs')->max('position');

        foreach (self::FAQS as [$question, $answer]) {
            // Someone may have added it by hand already.
            if (DB::table('faqs')->where('question', $question)->exists()) {
                continue;
            }

            DB::table('faqs')->insert([
                'question' => $question,
                'answer' => $answer,
                'pages' => json_encode(['play', 'play/*']),
                'published' => true,
                'position' => ++$position,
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

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The questions under the Paddle Finder (design/gear). They're ordinary Content > FAQs,
 * shown on /gear only, so the team can reword them without a code change.
 */
return new class extends Migration
{
    private const FAQS = [
        [
            'Is the Paddle Finder free?',
            'Yes, and you don’t need an account. We earn a small commission from some shops when you buy through our links. That never changes the order of your results.',
        ],
        [
            'How do you score paddles?',
            "Every paddle starts at 5 out of 10 for power, control, spin, hand speed and forgiveness. Its weight, core, face, shape and swing weight then move each score up or down, the same way for every paddle, and our team checks the result.\n\nThe full method is on our How we score paddles page.",
        ],
        [
            'Do you test every paddle?',
            'No. Scores come from the brand’s specs using the same formula, so any two paddles can be compared fairly. When our team has played a paddle, its review says so.',
        ],
        [
            'I don’t know my DUPR rating. What level am I?',
            "New: you’ve played a few times or not at all.\nBeginner: you can keep a rally going and know the scoring.\nIntermediate: you dink, drop and reset on purpose, and play most weeks.\nAdvanced: you play competitions and win points at the kitchen line.\n\nNot sure? Pick the lower one. A forgiving paddle helps more than it holds you back.",
        ],
        [
            'Why don’t I see the cheapest price for a paddle?',
            'We only show Australian shops and brand stores that ship here and have the paddle in stock, with GST included. Overseas sites can look cheaper before shipping and import costs. When two prices tie, the brand’s own store comes first.',
        ],
        [
            'Can I buy straight from the brand?',
            'Often, yes. When a brand sells the exact paddle in its own Australian store, the link is labelled “Brand’s own store”.',
        ],
        [
            'My paddle isn’t listed. Can you add it?',
            'Yes. Tell us the brand and model on our contact page and we’ll add it once we’ve checked the specs and where it’s sold.',
        ],
    ];

    public function up(): void
    {
        $position = (int) DB::table('faqs')->max('position') + 1;

        foreach (self::FAQS as [$question, $answer]) {
            if (DB::table('faqs')->where('question', $question)->exists()) {
                continue;
            }

            DB::table('faqs')->insert([
                'question' => $question,
                'answer' => $answer,
                'pages' => json_encode(['gear']),
                'published' => true,
                'position' => $position++,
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

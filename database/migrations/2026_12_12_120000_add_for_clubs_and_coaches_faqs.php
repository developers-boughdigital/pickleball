<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The For clubs and For coaches pages started with their questions written in the view.
 * They're ordinary FAQs now, so staff edit them in Content > FAQs like every other page's.
 * Each is only added if that page doesn't already have the same question.
 */
return new class extends Migration
{
    private const FAQS = [
        'for-clubs' => [
            ['Does it cost anything?', 'No. Claiming your page and keeping it up to date is free.'],
            ['Do I need an account?', 'Yes, so we know who’s making changes. If you don’t have one, you can create it when you claim your page.'],
            ['Our club isn’t on the site.', 'Send us its details through our Contact page and our team will add it.'],
            ['Someone already manages our page.', 'Ask them first. If you can’t reach them, get in touch through our Contact page and we’ll help sort it out.'],
            ['How do I change our name or address?', 'Those go through our team. Tell us what’s changed through our Contact page and we’ll update your page.'],
        ],
        'for-coaches' => [
            ['Does it cost anything?', 'No. Listing yourself as a coach is free.'],
            ['I think you already list me. What do I do?', 'Register anyway, with the same name. We may have your public details from your website or club, and we’ll join your registration to that profile so there’s only one of you.'],
            ['Do I need to be accredited?', 'No. Tell us what you have, from Pickleball Australia levels to a tennis coaching background, and players see it on your profile.'],
            ['Who sees my phone and email?', 'Players do, once your profile is live, so they can get in touch. Your Working With Children Check number is only ever seen by our team.'],
            ['I coach juniors. What do you need?', 'Your Working With Children Check number and its expiry. Juniors show on your profile once we’ve sighted it.'],
        ],
    ];

    public function up(): void
    {
        $existing = DB::table('faqs')->get(['question', 'pages']);
        $position = (int) DB::table('faqs')->max('position');

        foreach (self::FAQS as $page => $faqs) {
            foreach ($faqs as [$question, $answer]) {
                $there = $existing->contains(fn ($faq) => $faq->question === $question && in_array($page, json_decode($faq->pages ?? '[]', true) ?: []));
                if ($there) {
                    continue;
                }

                DB::table('faqs')->insert([
                    'question' => $question,
                    'answer' => $answer,
                    'pages' => json_encode([$page]),
                    'published' => true,
                    'position' => ++$position,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        rescue(fn () => Cache::forget('faqs'), report: false);
    }

    public function down(): void
    {
        foreach (self::FAQS as $page => $faqs) {
            DB::table('faqs')->whereIn('question', array_column($faqs, 0))->where('pages', json_encode([$page]))->delete();
        }

        rescue(fn () => Cache::forget('faqs'), report: false);
    }
};

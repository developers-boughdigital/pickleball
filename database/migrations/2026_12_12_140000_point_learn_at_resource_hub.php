<?php

use App\Models\MenuItem;
use App\Support\Articles\Studio;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * /learn is now the Resource hub, the way in to the guides and the new Video hub.
 * - The header's "Learn" goes to the hub, and stays highlighted on the guides.
 * - The footer's "Learn and gear" gets the hub and the Video hub either side of "Guides".
 * - The hub starts with a few questions, edited in Content > FAQs like every other page's.
 * Menus are edited in the admin, so only links still as they shipped are touched.
 */
return new class extends Migration
{
    private const FAQS = [
        ['What is the kitchen?', "The kitchen is the non-volley zone: the area 2.13 metres (7 feet) deep on each side of the net.\n\nYou can’t volley (hit the ball before it bounces) while standing in it or touching its line. You can step in to play a ball that has bounced."],
        ['How does scoring work?', "In standard doubles only the serving side scores. Games go to 11, and you have to win by 2.\n\nThe score is called as three numbers: the serving side’s score, the receiving side’s score, then 1 or 2 for which partner is serving."],
        ['What do the level bands mean?', "They tell you who a session suits. New is for people who’ve never played, Beginner for players who know the rules and can keep a rally going, then Intermediate, Advanced and Open as your game grows.\n\nClubs and sessions show the bands they cater for, so you can find games at your level."],
        ['How do I list my club?', 'Search for it first, as many clubs are already listed. Open its page and choose “Claim this listing”. If it isn’t there, send us its details through our Contact page and our team will add it.'],
    ];

    public function up(): void
    {
        $guides = '/'.Studio::section();

        if (Schema::hasTable('menu_items')) {
            // Header: Learn → the hub.
            MenuItem::where('menu', 'main')->where('label', 'Learn')->where('url', $guides)->get()
                ->each(fn (MenuItem $item) => $item->update(['url' => '/learn', 'active_on' => trim($item->active_on.','.ltrim($guides, '/'), ',')]));

            // Footer: Learn, Guides, Videos.
            $guidesLink = MenuItem::where('menu', 'footer')->where('url', $guides)->whereNotNull('parent_id')->first();
            if ($guidesLink) {
                $siblings = MenuItem::where('parent_id', $guidesLink->parent_id)->orderBy('position')->get();
                $new = fn (string $label, string $url) => $guidesLink->replicate()->fill(['label' => $label, 'url' => $url, 'active_on' => null]);

                $order = collect();
                foreach ($siblings as $item) {
                    if ($item->is($guidesLink) && ! $siblings->contains('url', '/learn')) {
                        $order->push($new('Learn', '/learn'));
                    }
                    $order->push($item);
                    if ($item->is($guidesLink) && ! $siblings->contains('url', '/learn/videos')) {
                        $order->push($new('Videos', '/learn/videos'));
                    }
                }
                $order->each(fn (MenuItem $item, int $i) => $item->fill(['position' => $i])->save());
            }

            Cache::forget('menus');
        }

        if (Schema::hasTable('faqs')) {
            $existing = DB::table('faqs')->get(['question', 'pages']);
            $position = (int) DB::table('faqs')->max('position');

            foreach (self::FAQS as [$question, $answer]) {
                if ($existing->contains(fn ($faq) => $faq->question === $question && in_array('learn', json_decode($faq->pages ?? '[]', true) ?: []))) {
                    continue;
                }
                DB::table('faqs')->insert([
                    'question' => $question,
                    'answer' => $answer,
                    'pages' => json_encode(['learn']),
                    'published' => true,
                    'position' => ++$position,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            rescue(fn () => Cache::forget('faqs'), report: false);
        }
    }

    public function down(): void
    {
        $guides = '/'.Studio::section();

        if (Schema::hasTable('menu_items')) {
            MenuItem::where('menu', 'main')->where('label', 'Learn')->where('url', '/learn')->update(['url' => $guides]);
            MenuItem::where('menu', 'footer')->whereNotNull('parent_id')->whereIn('url', ['/learn', '/learn/videos'])->get()->each->delete();
            Cache::forget('menus');
        }

        if (Schema::hasTable('faqs')) {
            // Compared in PHP: Postgres can't compare a json column with text.
            $ids = DB::table('faqs')->whereIn('question', array_column(self::FAQS, 0))->get(['id', 'pages'])
                ->filter(fn ($faq) => json_decode($faq->pages ?? '[]', true) === ['learn'])->pluck('id');
            DB::table('faqs')->whereIn('id', $ids)->delete();
            rescue(fn () => Cache::forget('faqs'), report: false);
        }
    }
};

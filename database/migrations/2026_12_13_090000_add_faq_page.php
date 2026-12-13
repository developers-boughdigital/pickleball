<?php

use App\Models\Article;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The FAQs page (/learn/faqs): every question with a topic, grouped by topic, each with an
// optional link to the full guide. The questions at the foot of /learn move there.
return new class extends Migration
{
    /** Question => topic, for the questions the site already has. */
    private const TOPICS = [
        'What is the kitchen?' => 'rules',
        'How does scoring work?' => 'rules',
        'What do the level bands mean?' => 'levels',
        'How do I list my club?' => 'clubs',
        'Do I need my own paddle?' => 'playing',
        'How do I know which level to play?' => 'levels',
        'Is the Paddle Finder free?' => 'gear',
        'How do you score paddles?' => 'gear',
        'Do you test every paddle?' => 'gear',
        'I don’t know my DUPR rating. What level am I?' => 'levels',
        'Why don’t I see the cheapest price for a paddle?' => 'gear',
        'Can I buy straight from the brand?' => 'gear',
        'My paddle isn’t listed. Can you add it?' => 'gear',
        'Do I need an account?' => 'clubs',
        'Our club isn’t on the site.' => 'clubs',
        'Someone already manages our page.' => 'clubs',
        'How do I change our name or address?' => 'clubs',
    ];

    public function up(): void
    {
        Schema::table('faqs', function (Blueprint $table) {
            $table->string('topic', 20)->nullable()->after('answer'); // Faq::TOPICS: lists it on the FAQs page
            $table->string('link_url', 500)->nullable()->after('topic'); // the full guide
            $table->string('link_label', 120)->nullable()->after('link_url');
        });

        foreach (self::TOPICS as $question => $topic) {
            DB::table('faqs')->where('question', $question)->whereNull('topic')->update(['topic' => $topic]);
        }

        // The /learn questions now live on the FAQs page, with a link to the guide where there is one.
        foreach (DB::table('faqs')->get(['id', 'question', 'pages']) as $faq) {
            $pages = json_decode($faq->pages, true) ?: [];
            if (! in_array('learn', $pages, true)) {
                continue;
            }
            DB::table('faqs')->where('id', $faq->id)->update([
                'pages' => json_encode(array_values(array_unique(array_map(fn ($page) => $page === 'learn' ? 'learn/faqs' : $page, $pages)))),
            ]);
        }

        $links = [
            'What is the kitchen?' => ['kitchen', 'Read the kitchen rule guide'],
            'How does scoring work?' => ['scor', 'Read the scoring guide'],
        ];
        foreach ($links as $question => [$word, $label]) {
            $url = rescue(fn () => Article::live()->text()->whereRaw('lower(title) like ?', ["%{$word}%"])->latest('published_at')->first()?->url(), null, report: false);
            if ($url) {
                DB::table('faqs')->where('question', $question)->whereNull('link_url')
                    ->update(['link_url' => parse_url($url, PHP_URL_PATH) ?: $url, 'link_label' => $label]);
            }
        }
        DB::table('faqs')->where('question', 'How do I list my club?')->whereNull('link_url')
            ->update(['link_url' => '/for-clubs', 'link_label' => 'See how listing your club works']);

        Cache::forget('faqs');
    }

    public function down(): void
    {
        foreach (DB::table('faqs')->get(['id', 'pages']) as $faq) {
            $pages = json_decode($faq->pages, true) ?: [];
            if (in_array('learn/faqs', $pages, true)) {
                DB::table('faqs')->where('id', $faq->id)->update(['pages' => json_encode(array_map(fn ($page) => $page === 'learn/faqs' ? 'learn' : $page, $pages))]);
            }
        }

        Schema::table('faqs', function (Blueprint $table) {
            $table->dropColumn(['topic', 'link_url', 'link_label']);
        });
        Cache::forget('faqs');
    }
};

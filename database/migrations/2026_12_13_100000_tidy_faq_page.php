<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// "Our club isn’t on the site." is the /for-clubs version of "How do I list my club?", and the
// FAQs page listed both under Clubs and listings. It stays on /for-clubs; the page keeps the fuller one.
return new class extends Migration
{
    private const DUPLICATE = 'Our club isn’t on the site.';

    private const KEPT = 'How do I list my club?';

    public function up(): void
    {
        $kept = DB::table('faqs')->where('question', self::KEPT)->where('published', true)->whereNotNull('topic')->exists();
        if (! $kept) {
            return;
        }

        DB::table('faqs')->where('question', self::DUPLICATE)->where('topic', 'clubs')->update(['topic' => null, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('faqs')->where('question', self::DUPLICATE)->whereNull('topic')->update(['topic' => 'clubs']);
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The site is live: no "for example", "e.g." or test notes on pages players see. This cleans
// the wording already saved in the database. The code's own wording changed with it.
return new class extends Migration
{
    /** Text players can see, by table. Links, IDs and staff-only fields are left alone. */
    private const TEXT = [
        'clubs' => ['short_description', 'description', 'session_times_text', 'membership_notes', 'coach_names_text', 'leagues_text', 'meta_description'],
        'venues' => ['price_notes', 'opening_hours_text', 'meta_description'],
        'club_sessions' => ['name', 'notes'],
        'faqs' => ['question', 'answer'],
        'article_categories' => ['description', 'intro', 'meta_description'],
    ];

    public function up(): void
    {
        // "(e.g. 9–11am, 11am–1pm)" reads as "(9–11am, 11am–1pm)"; mid-sentence "e.g." becomes "like".
        foreach (self::TEXT as $table => $columns) {
            foreach ($columns as $column) {
                DB::table($table)->where($column, 'like', '%e.g.%')->update([
                    $column => DB::raw("replace(replace(replace({$column}, '(e.g. ', '('), ' e.g. ', ' like '), 'e.g. ', '')"),
                ]);
            }
        }

        // The Learn topic card, as ArticleCategoriesSeeder now writes it.
        DB::table('article_categories')->where('description', 'like', '%moving between levels (3.5 to 4.0)%')->update([
            'description' => DB::raw("replace(description, 'moving between levels (3.5 to 4.0)', 'moving up a level (3.5 to 4.0)')"),
        ]);

        // The contact form's email box.
        DB::table('contact_fields')->where('placeholder', 'you@example.com')->update(['placeholder' => 'Your email address']);

        // The preview sessions at Kariong (ExampleSessionsSeeder): their note showed on the
        // session page. Staff still see what they are, on the admin session page.
        DB::table('club_sessions')->where('notes', 'like', 'EXAMPLE added%')->update([
            'notes' => null,
            'checked_by' => 'Preview timetable, not Coasties’ real one: replace or delete',
        ]);
    }

    public function down(): void
    {
        // Wording only: nothing to put back.
    }
};

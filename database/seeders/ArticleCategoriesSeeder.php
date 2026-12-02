<?php

namespace Database\Seeders;

use App\Models\ArticleCategory;
use Illuminate\Database\Seeder;

// Safe to rerun: categories that already exist (by name) keep any changes made in the admin.
class ArticleCategoriesSeeder extends Seeder
{
    // Claude reads the description when writing for that category.
    public const CATEGORIES = [
        'Getting Started' => 'How to start, first sessions, etiquette, comparisons with other sports, history, plus short glossary entries for terms without their own article',
        'Rules and Scoring' => 'Rules, scoring, serving, the kitchen, faults, line calls, refereeing',
        'Courts and Setup' => 'Court dimensions in metres, nets, tennis-court conversions, building and lighting courts',
        'Gear and Equipment' => 'Buying guides, how to choose, brand guides and model reviews',
        'Technique' => 'One shot per article: dink, drop, serve, volley, drives, resets, Erne, ATP, footwork',
        'Tactics and Strategy' => 'Doubles, singles, mixed, stacking, positioning, beating bangers and lobbers',
        'Drills and Practice' => 'Drills by level and skill, solo and wall practice, warm-ups, practice plans',
        'Expert Tips and Levelling Up' => 'Bands mapped to DUPR, moving between levels (e.g. 3.5 to 4.0), coach panels, mental game',
        'Fitness and Injury' => 'Health benefits, calories, seniors, common injuries, warm-ups (physio reviewed)',
        'Coaching' => 'Finding and paying for lessons, becoming an accredited coach, WWCC, coaching business',
        'Events and Tournaments' => 'Tournament calendar, first tournament, Pickleball Brackets, formats, watching live',
        'Clubs and Organisers' => 'Starting and running a club, councils, grants, insurance, volunteers, club nights',
        'Who Plays' => 'Juniors, women, adaptive, retirees, uni clubs, regional, top players',
        'Travel' => 'Pickleball holidays and destination guides',
        'Culture and Opinion' => 'Memes, movies, podcasts, noise debates, trend pieces',
        'Data and Insights' => 'Original stories from our venue, club, coach and search data',
        'Interviews and Profiles' => 'Coaches, players, club founders, venue owners, volunteers, officials',
    ];

    public function run(): void
    {
        $position = (int) ArticleCategory::max('position');

        foreach (self::CATEGORIES as $name => $covers) {
            ArticleCategory::firstOrCreate(['name' => $name], ['description' => $covers, 'position' => ++$position, 'in_menu' => true]);
        }
    }
}

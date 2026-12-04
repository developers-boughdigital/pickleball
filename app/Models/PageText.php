<?php

namespace App\Models;

use App\Http\Controllers\ComingSoonController;
use App\Support\Articles\Studio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Once;

/**
 * Wording on site pages that can be changed in Content > Pages. Each field has its
 * built-in text; a saved row replaces it. In views: {{ page_text('home.title') }}.
 */
class PageText extends Model
{
    protected $guarded = ['id'];

    /**
     * Page key => name, address, and fields as key => [label, built-in text, 'text' or 'textarea'].
     *
     * @return array<string, array{name: string, path: ?string, note?: string, fields: array<string, array{0: string, 1: string, 2?: string}>}>
     */
    public static function pages(): array
    {
        return once(function () {
            $soon = [];
            foreach (ComingSoonController::PAGES as $slug => [$title, $summary]) {
                $soon["{$slug}_title"] = ["{$title}: heading", $title];
                $soon["{$slug}_summary"] = ["{$title}: what it will do", $summary, 'textarea'];
            }

            return [
                'home' => ['name' => 'Home', 'path' => '/', 'fields' => [
                    'eyebrow' => ['Line above the heading', 'Pickleball across Australia'],
                    'title' => ['Heading', 'Your home for pickleball.'],
                    'intro' => ['Intro', 'Find a club to play with, a court near you, or a coach to lift your game.', 'textarea'],
                    'search_title' => ['Search box heading', 'Find a game near you'],
                    'play_title' => ['Card 1 heading', 'Play near you'],
                    'play_text' => ['Card 1 text', 'Courts, clubs and sessions by state and suburb.'],
                    'clubs_title' => ['Card 2 heading', 'Clubs'],
                    'clubs_text' => ['Card 2 text', 'Social play, coaching and competition for every level.'],
                    'venues_title' => ['Card 3 heading', 'Courts and venues'],
                    'venues_text' => ['Card 3 text', 'Indoor halls and outdoor courts, and how to book.'],
                    'coaches_title' => ['Card 4 heading', 'Coaches'],
                    'coaches_text' => ['Card 4 text', 'Private lessons, small groups and clinics.'],
                    'popular_title' => ['Locations heading', 'Popular locations'],
                    'owners_title' => ['Club and venue box: heading', 'Run a club or a venue?'],
                    'owners_text' => ['Club and venue box: text', 'Your club or courts may already be listed. Claim the listing for free to keep your sessions, fees, prices and contacts up to date. Our team checks every claim by hand.', 'textarea'],
                    'owners_club_button' => ['Club and venue box: first button', 'Find your club'],
                    'owners_venue_button' => ['Club and venue box: second button', 'Find your venue'],
                ]],
                'clubs' => ['name' => 'Clubs list', 'path' => 'explore/clubs', 'fields' => [
                    'title' => ['Heading', 'Pickleball clubs'],
                    'intro' => ['Intro', 'Social sessions, coaching and competition, from first-timers to DUPR leagues.', 'textarea'],
                ]],
                'venues' => ['name' => 'Courts and venues list', 'path' => 'explore/venues', 'fields' => [
                    'title' => ['Heading', 'Courts and venues'],
                    'intro' => ['Intro', 'Indoor halls, outdoor courts and leisure centres, with what’s there and how to book.', 'textarea'],
                ]],
                'coaches' => ['name' => 'Coaches', 'path' => 'explore/coaches', 'fields' => [
                    'title' => ['Heading', 'Find a coach who fits your game.'],
                    'intro' => ['Intro', 'Private lessons, small groups and clinics near you, filtered by your level.', 'textarea'],
                ]],
                'university' => ['name' => 'Articles home', 'path' => Studio::section(), 'fields' => [
                    'title' => ['Heading', 'The Dink Circle University'],
                    'intro' => ['Intro', 'Guides to the rules, courts, technique and gear, written for players in Australia.', 'textarea'],
                ]],
                'soon' => ['name' => 'Coming soon pages', 'path' => null, 'note' => 'Placeholders for pages that aren’t built yet, such as /calendar and /gear.', 'fields' => $soon],
                'footer' => ['name' => 'Footer', 'path' => null, 'note' => 'Shown at the foot of every page. The links are in Content > Menus.', 'fields' => [
                    'tagline' => ['Tagline', 'Your home for pickleball.'],
                    'subline' => ['Line under the tagline', 'Built in Melbourne by people who play.'],
                    'note' => ['Small print', 'Venue data from Pickleball Australia’s places to play list and club websites, checked by our team.', 'textarea'],
                ]],
            ];
        });
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    protected static function booted(): void
    {
        // once() keeps the texts for the rest of the request; a save has to clear that too.
        $forget = function () {
            Cache::forget('page_texts');
            Once::flush();
        };
        static::saved($forget);
        static::deleted($forget);
    }

    /** "home.title": the saved wording, or the built-in one. */
    public static function get(string $key): string
    {
        $saved = once(fn () => rescue(fn () => Cache::rememberForever('page_texts', fn () => static::all(['page', 'key', 'value'])
            ->mapWithKeys(fn (self $row) => ["{$row->page}.{$row->key}" => $row->value])
            ->all()), [], report: false));

        [$page, $field] = array_pad(explode('.', $key, 2), 2, '');

        return $saved[$key] ?? static::pages()[$page]['fields'][$field][1] ?? '';
    }
}

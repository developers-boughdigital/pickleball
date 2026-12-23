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
                    // Top of the page
                    'eyebrow' => ['Top: line above the heading', 'Courts, clubs, coaches, gear and holidays'],
                    'title' => ['Top: heading', 'Your home for pickleball.'],
                    'tagline' => ['Top: line under the heading', 'Play · Learn · Gear · Travel · Clubs'],
                    'search_button' => ['Top: search button', 'Find a game near you'],
                    // This week
                    'week_title' => ['This week: heading', 'This week on court'],
                    'week_empty' => ['This week: when there are no sessions', 'No sessions are listed for the next seven days yet. Clubs add theirs when they claim their page.', 'textarea'],
                    // Levels
                    'levels_eyebrow' => ['Levels: line above the heading', 'Like trail grades, for pickleball'],
                    'levels_title' => ['Levels: heading', 'Every game is sorted by level'],
                    'levels_intro' => ['Levels: intro', 'Five level bands, from New to Open. Pick yours and you’ll only see games where you’ll have a good time. Not rated yet? That’s fine. Most people start at New.', 'textarea'],
                    'start_title' => ['Levels: beginner box heading', 'Never played? Start here.'],
                    'start_text' => ['Levels: beginner box text', 'Find a come and try session, learn the basics in 10 minutes, and turn up knowing what to expect.', 'textarea'],
                    // Pillars
                    'pillars_eyebrow' => ['Pillars: line above the heading', 'One place for all of it'],
                    'pillars_title' => ['Pillars: heading', 'Play, learn, gear up and join a club'],
                    'pillars_intro' => ['Pillars: intro', 'Everything you need for pickleball in Australia, matched to your level.'],
                    'play_text' => ['Pillars: Play line', 'Find a game at your level.'],
                    'learn_text' => ['Pillars: Learn line', 'Find a coach who fits your game.'],
                    'gear_text' => ['Pillars: Gear line', 'The right paddle for how you play.'],
                    'clubs_text' => ['Pillars: Clubs line', 'Your club night, sorted.'],
                    // Locations
                    'places_title' => ['Locations: heading', 'Pickleball near you, state by state'],
                    'places_intro' => ['Locations: intro', 'Pick a state to see where people play.'],
                    // Clubs
                    'owners_eyebrow' => ['Clubs: line above the heading', 'For club volunteers'],
                    'owners_title' => ['Clubs: heading', 'Your club night, sorted.'],
                    'owners_text' => ['Clubs: text', 'No more whiteboards, paddle stacks and cash tins. Run the whole night from one iPad, even on patchy hall wifi.', 'textarea'],
                    'owners_club_button' => ['Clubs: first button', 'Claim your club page'],
                    'owners_venue_button' => ['Clubs: second button', 'Claim your venue page'],
                    // Coaches
                    'coaches_title' => ['Coaches: heading', 'Find a coach who fits your game'],
                    'coach_box_title' => ['Coaches: blue box heading', 'Coach?'],
                    'coach_box_text' => ['Coaches: blue box text', 'Get found by the right players. Your profile, your levels, enquiries straight to you.', 'textarea'],
                    // Gear
                    'gear_title' => ['Paddle Finder: heading', 'The right paddle for how you play'],
                    'gear_intro' => ['Paddle Finder: intro', 'Three questions, and we’ll tell you what to look for in a paddle.', 'textarea'],
                    // Articles
                    'articles_title' => ['Articles: heading', 'New this week'],
                    // Our promise
                    'promise_eyebrow' => ['Promise: line above the heading', 'Our promise'],
                    'promise_title' => ['Promise: heading', 'You can turn up knowing nobody and leave with a game next week.'],
                    'promise_text' => ['Promise: text', 'We put courts, clubs, coaches, gear and holidays in one place, sorted by level, so everyone gets a good game. See you on court.', 'textarea'],
                ]],
                'clubs' => ['name' => 'Clubs list', 'path' => 'explore/clubs', 'fields' => [
                    'title' => ['Heading', 'Pickleball clubs'],
                    'intro' => ['Intro', 'Social sessions, coaching and competition, from first-timers to DUPR leagues.', 'textarea'],
                ]],
                'venues' => ['name' => 'Courts and venues list', 'path' => 'explore/venues', 'fields' => [
                    'title' => ['Heading', 'Courts and venues'],
                    'intro' => ['Intro', 'Indoor halls, outdoor courts and leisure centres, with what’s there and how to book.', 'textarea'],
                ]],
                'coaches' => ['name' => 'Coaches', 'path' => 'explore/coaches', 'note' => 'The heading counts the coaches itself (“35 coaches in Victoria”). :place becomes the state or Australia.', 'fields' => [
                    'intro' => ['Search description (for Google)', 'Private lessons, clinics and junior coaching near you, filtered by your level.', 'textarea'],
                    'empty_title' => ['No coaches yet: heading', 'We’re adding coaches in :place now'],
                    'empty_text' => ['No coaches yet: text', 'Coaches are invited one by one and only listed once they agree. Until then, here’s how a result will look.', 'textarea'],
                    'empty_label' => ['No coaches yet: label above the rows', 'How results will look'],
                    'list_button' => ['Button for coaches', 'Coach? List yourself free'],
                    'help_title' => ['Bottom band: heading', 'Know a coach we’ve missed?'],
                    'help_text' => ['Bottom band: text', 'Tell us and we’ll ask them to join. It takes about a minute.', 'textarea'],
                    'help_button' => ['Bottom band: button', 'Tell us about a coach'],
                ]],
                'gear' => ['name' => 'Gear: Paddle Finder', 'path' => 'gear', 'fields' => [
                    'title' => ['Top: heading', 'Which paddle should I buy?'],
                    'subtitle' => ['Top: line under the heading', 'Your top 3 paddles in 30 seconds, with Australian prices'],
                    'describe_title' => ['Describe box: heading', 'Describe your game in your own words'],
                    'describe_placeholder' => ['Describe box: hint text', 'I’m a beginner in Victoria. I can dink but I rely on power from the back. I mainly play doubles and my budget is $250.', 'textarea'],
                    'describe_hint' => ['Describe box: hint', 'Mention your level, how you win points, singles or doubles, any sore elbow, and your budget.'],
                    'trust_title' => ['Why trust us: heading', 'Why trust the Paddle Finder'],
                    'trust_text' => ['Why trust us: text', 'We’re Australian players, not a shop. We don’t sell paddles, and no brand can pay to rank higher.', 'textarea'],
                    'sell_title' => ['Bottom banner: heading', 'Sell paddles in Australia?'],
                    'sell_text' => ['Bottom banner: text', 'Get your paddles and prices listed free. It takes about five minutes.'],
                    'disclosure' => ['Commission note', 'Some links earn us a small commission at no cost to you. It never changes our scores or rankings.', 'textarea'],
                ]],
                'calendar' => ['name' => 'Calendar', 'path' => 'calendar', 'fields' => [
                    'title' => ['Heading', 'Pickleball calendar'],
                    'intro' => ['Intro', 'Every club session, day by day. Pick your area and level, and share the link with whoever you play with.', 'textarea'],
                    'empty' => ['When nothing matches', 'No sessions match these filters yet. Try another level or a wider area, or see every club near you.', 'textarea'],
                    'clubs_title' => ['Bottom box: heading', 'Run a club? Put your sessions on the calendar.'],
                    'clubs_text' => ['Bottom box: text', 'Find your club, choose “Claim this listing” and add your session times. They show here, on your club page and on the home page.', 'textarea'],
                ]],
                'contact' => ['name' => 'Contact us', 'path' => 'contact', 'note' => 'The form’s fields and emails are in Contact > Forms, under “Contact us”.', 'fields' => [
                    'title' => ['Heading', 'Contact us'],
                    'intro' => ['Intro', 'Questions, ideas or something we got wrong? Send us a message and a real person will read it.', 'textarea'],
                    'form_title' => ['Form heading (read out by screen readers)', 'Send us a message'],
                    'reply' => ['After the intro: when we reply', 'We usually reply within two working days.'],
                    'privacy' => ['Under the send button (a Privacy link follows it)', 'We use your details only to reply.'],
                    'sent_title' => ['After sending: heading', 'Thanks, your message is on its way'],
                    'sent_text' => ['After sending: text', 'We’ve got it and will reply to the email you gave us, usually within two working days.', 'textarea'],
                    // The side column: quicker ways to get help, then who we are.
                    'quick_title' => ['Side: heading', 'Quicker ways'],
                    'quick_claim_title' => ['Side: club card heading', 'Claim your club page'],
                    'quick_claim_text' => ['Side: club card text', 'Update session times, fees and contact details yourself.'],
                    'quick_mistake_title' => ['Side: mistake card heading', 'Report a mistake'],
                    'quick_mistake_text' => ['Side: mistake card text', 'Wrong time, closed venue or old price.'],
                    'quick_coach_title' => ['Side: coach card heading', 'List yourself as a coach'],
                    'quick_coach_text' => ['Side: coach card text', 'Get found by the right players.'],
                    'org_name' => ['Side box: name', 'The Dink Circle'],
                    'org_place' => ['Side box: where we are', 'Melbourne, Victoria'],
                    'org_email' => ['Side box: email address (leave empty to hide it)', ''],
                ]],
                'report' => ['name' => 'Report a mistake', 'path' => 'report', 'note' => 'What people send lands in Reports.', 'fields' => [
                    'title' => ['Heading', 'Report a mistake or a missing court'],
                    'intro' => ['Intro', 'Spotted a wrong time, a closed venue or an old price? Know a place to play that isn’t on the site? Tell us and we’ll fix it. It takes about a minute, and you don’t need an account.', 'textarea'],
                    'choose' => ['Question above the two choices', 'What would you like to tell us?'],
                    'wrong_title' => ['Choice 1: heading', 'Something on a venue’s page is wrong'],
                    'wrong_text' => ['Choice 1: text', 'Times, prices, courts or contact details, or the venue has closed.'],
                    'missing_title' => ['Choice 2: heading', 'A court is missing'],
                    'missing_text' => ['Choice 2: text', 'A place to play that isn’t on the site yet.'],
                    'coach_title' => ['Choice 3: heading', 'A coach we’ve missed'],
                    'coach_text' => ['Choice 3: text', 'A coach players should be able to find here. We’ll ask them to join.'],
                    'next_title' => ['Side: heading', 'What happens next'],
                    'next_1' => ['Side: step 1', 'A real person on our team reads every message.'],
                    'next_2' => ['Side: step 2', 'We check it with the venue or club, usually within a few days.'],
                    'next_3' => ['Side: step 3', 'We fix the page, or add the court to Find play.'],
                    'club_title' => ['Side card: heading', 'Run the club or venue?'],
                    'club_text' => ['Side card: text', 'Claim its page and update times, fees and contact details yourself.'],
                    'sent_title' => ['After sending: heading', 'Thanks, we’ve got it.'],
                    'sent_text' => ['After sending: text', 'We check every message and fix the page once we’ve confirmed it.', 'textarea'],
                ]],
                'learn' => ['name' => 'Learn: Resource hub', 'path' => Studio::section(), 'note' => 'Topics come from Articles > Categories (with their descriptions). The questions card opens the FAQs page.', 'fields' => [
                    'title' => ['Heading', 'Learn pickleball, the Australian way'],
                    'intro' => ['Intro', 'Guides, videos and rules for every level band, from your first come and try session to Open.', 'textarea'],
                    'search' => ['Search box hint', 'Search guides and videos'],
                    'start_title' => ['Beginner panel heading', 'Never played? Start here.'],
                    'start_text' => ['Beginner panel text', 'Short guides that take you from the rules to your first club session.', 'textarea'],
                    'start_button' => ['Beginner panel button', 'Start the beginner guides'],
                    'start_link' => ['Beginner panel link', '/'.Studio::section().'/'.Studio::folder().'?level=new'],
                    'topics_title' => ['Topics heading', 'Browse by topic'],
                    'topics_more' => ['Topics: button to show the rest ({count} is how many more)', 'See {count} more topics'],
                    'topics_less' => ['Topics: button to show fewer', 'Show fewer topics'],
                    'guides_title' => ['Guides heading', 'Latest guides'],
                    'videos_title' => ['Videos heading', 'Watch and learn'],
                    'map_title' => ['Map card heading', 'Where Australia plays'],
                    'map_text' => ['Map card text', '{venues} venues and {clubs} clubs mapped across every state and territory.', 'textarea'],
                    'map_link' => ['Map card link text', 'Find somewhere to play'],
                    'faq_title' => ['Questions card heading', 'Quick answers'],
                    'faq_text' => ['Questions card text', 'The kitchen, scoring, level bands and how to list your club.', 'textarea'],
                    'faq_link' => ['Questions card link text', 'See all the questions'],
                ]],
                'faqs' => ['name' => 'Learn: FAQs', 'path' => Studio::section().'/faqs', 'note' => 'Edited in Content > FAQs, beside the questions.', 'fields' => [
                    'title' => ['Heading', 'Frequently asked questions'],
                    'intro' => ['Intro', 'Short answers first. Each one links to the full guide.', 'textarea'],
                    'search' => ['Search box hint', 'Search the FAQs'],
                    'more_title' => ['Heading for questions without a topic', 'More questions'],
                    'empty' => ['Shown when a search finds nothing', 'No questions match that. Try fewer words, or ask us below.', 'textarea'],
                    'help_title' => ['Help panel heading', 'Still stuck?'],
                    'help_text' => ['Help panel text', 'Send us your question and we’ll get back to you.', 'textarea'],
                    'help_button' => ['Help panel button', 'Contact us'],
                    // The topics' keys are fixed (they're in each FAQ and the page's #links); their names aren't.
                    ...collect(Faq::TOPICS)->mapWithKeys(fn (string $name, string $topic) => ["topic_{$topic}" => ["Topic name: {$name}", $name]])->all(),
                ]],
                'videos' => ['name' => 'Learn: Video hub', 'path' => Studio::section().'/videos', 'note' => 'The videos themselves are in Videos.', 'fields' => [
                    'title' => ['Heading', 'Videos'],
                    'intro' => ['Intro', 'Short videos on the rules, technique and drills, and replays from Australian tournaments.', 'textarea'],
                    'empty' => ['Shown before any video is published', 'Our first videos are on their way. Check back soon.', 'textarea'],
                    'coach_title' => ['Coach box heading (on each video)', 'Want feedback on your game?'],
                    'coach_text' => ['Coach box text', 'Find a coach near you who teaches your level.', 'textarea'],
                    'coach_button' => ['Coach box button', 'Find a coach'],
                ]],
                'university' => ['name' => 'Articles home', 'path' => Studio::section().'/'.Studio::folder(), 'fields' => [
                    'title' => ['Heading', 'The Dink Circle University'],
                    'intro' => ['Intro', 'Guides to the rules, courts, technique and gear, written for players in Australia.', 'textarea'],
                ]],
                'soon' => ['name' => 'Coming soon pages', 'path' => null, 'note' => 'Placeholders for pages that aren’t built yet, such as /rules and /privacy.', 'fields' => $soon],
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

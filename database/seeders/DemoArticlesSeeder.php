<?php

namespace Database\Seeders;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\EditorialPlan;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Demo articles for trying the University pages, the studio list and the calendar.
 * Run with `php artisan articles:demo`, take out with `php artisan articles:demo --remove`.
 * Its rows are the ones with calendar IDs ED-900 and up, and the plans in PLANS (no article yet).
 */
class DemoArticlesSeeder extends Seeder
{
    private const IMAGES = 'uploads/articles/starter';

    /** [title, category slug, level, format] */
    private const ARTICLES = [
        ['How to serve in pickleball: the rules and three serves to learn first', 'rules-and-scoring', 'new', 'Guide'],
        ['Pickleball scoring explained, point by point', 'rules-and-scoring', 'new', 'Explainer'],
        ['The kitchen rule: what you can and can\'t do near the net', 'rules-and-scoring', 'beginner', 'Explainer'],
        ['Faults new players make without knowing it', 'rules-and-scoring', 'beginner', 'Guide'],
        ['Your first pickleball session: what to expect and what to bring', 'getting-started', 'new', 'Pillar guide'],
        ['Pickleball vs tennis: what carries over and what doesn\'t', 'getting-started', 'new', 'Comparison'],
        ['Words you\'ll hear on court in your first month', 'getting-started', 'new', 'Explainer'],
        ['How long does it take to get good at pickleball?', 'getting-started', 'beginner', 'Explainer'],
        ['Court sizes and line markings in Australia', 'courts-and-setup', 'all', 'Guide'],
        ['Converting a tennis court for pickleball: a council\'s checklist', 'courts-and-setup', 'all', 'How-to'],
        ['Portable nets compared: what holds up after a season', 'courts-and-setup', 'all', 'Comparison'],
        ['Choosing your first paddle without overspending', 'gear-and-equipment', 'beginner', 'Buying guide'],
        ['Indoor or outdoor balls: which one and why', 'gear-and-equipment', 'beginner', 'Explainer'],
        ['Shoes for pickleball: what matters on hard courts', 'gear-and-equipment', 'all', 'Buying guide'],
        ['Paddle weights explained: light, mid and heavy', 'gear-and-equipment', 'intermediate', 'Explainer'],
        ['Carbon fibre paddles: worth the money?', 'gear-and-equipment', 'intermediate', 'Product review'],
        ['The dink: a beginner\'s guide to the soft game', 'technique', 'beginner', 'How-to'],
        ['Fixing a backhand that pops up', 'technique', 'intermediate', 'How-to'],
        ['Volleys at the net: hands, feet and the ready position', 'technique', 'intermediate', 'Guide'],
        ['The third shot drop, step by step', 'technique', 'intermediate', 'How-to'],
        ['Topspin serves that stay in', 'technique', 'advanced', 'How-to'],
        ['Doubles positioning: where to stand on every shot', 'tactics-and-strategy', 'beginner', 'Guide'],
        ['Stacking in doubles, explained simply', 'tactics-and-strategy', 'intermediate', 'Explainer'],
        ['When to speed the ball up, and when not to', 'tactics-and-strategy', 'advanced', 'Guide'],
        ['Playing against bangers without losing your cool', 'tactics-and-strategy', 'intermediate', 'Guide'],
        ['Drills you can do alone against a wall', 'drills-and-practice', 'beginner', 'How-to'],
        ['Ten-minute warm-up drills for club nights', 'drills-and-practice', 'all', 'How-to'],
        ['Partner drills for a stronger reset', 'drills-and-practice', 'advanced', 'How-to'],
        ['What DUPR ratings mean and how to get one', 'expert-tips-and-levelling-up', 'intermediate', 'Explainer'],
        ['Going from 3.0 to 3.5: the habits that matter', 'expert-tips-and-levelling-up', 'intermediate', 'Guide'],
        ['Warm-ups that stop the common pickleball injuries', 'fitness-and-injury', 'all', 'Guide'],
        ['Pickleball elbow: causes, rest and getting back on court', 'fitness-and-injury', 'all', 'Explainer'],
        ['Staying cool on outdoor courts in an Australian summer', 'fitness-and-injury', 'all', 'Guide'],
        ['Becoming a pickleball coach in Australia', 'coaching', 'all', 'Pillar guide'],
        ['Running a beginners\' clinic that brings people back', 'coaching', 'all', 'How-to'],
        ['Your first tournament: entering, formats and etiquette', 'events-and-tournaments', 'beginner', 'Guide'],
        ['Round robins, ladders and king of the court explained', 'events-and-tournaments', 'all', 'Explainer'],
        ['Starting a pickleball club: the first six months', 'clubs-and-organisers', 'all', 'Pillar guide'],
        ['Booking courts with your council: what to ask for', 'clubs-and-organisers', 'all', 'How-to'],
        ['How clubs set casual fees, and what players pay', 'clubs-and-organisers', 'all', 'Data report'],
        ['Why retirees and teenagers are playing the same sport', 'who-plays', 'all', 'News report'],
        ['Pickleball for players with limited mobility', 'who-plays', 'all', 'Guide'],
        ['Playing pickleball on holiday on the Gold Coast', 'travel', 'all', 'Guide'],
        ['Taking your paddle overseas: courts to try in Asia', 'travel', 'all', 'Guide'],
        ['The noise question: pickleball and the neighbours', 'culture-and-opinion', 'all', 'Explainer'],
        ['Is pickleball still growing in Australia? The numbers', 'data-and-insights', 'all', 'Data report'],
        ['Where Australians play: indoor and outdoor courts by state', 'data-and-insights', 'all', 'Data report'],
        ['From tennis coach to pickleball club founder: a profile', 'interviews-and-profiles', 'all', 'Interview'],
        ['Inside a club that grew from 8 to 300 members', 'interviews-and-profiles', 'all', 'Interview'],
        ['Mixed doubles: playing to each partner\'s strengths', 'tactics-and-strategy', 'intermediate', 'Guide'],
        ['Lobs: the shot everyone forgets', 'technique', 'intermediate', 'How-to'],
        ['Grip pressure and why softer hands win points', 'technique', 'beginner', 'Explainer'],
        ['Night pickleball: lighting a court properly', 'courts-and-setup', 'all', 'Guide'],
        ['Choosing a pickleball bag for club nights', 'gear-and-equipment', 'all', 'Buying guide'],
        ['How to keep score in a social round robin', 'rules-and-scoring', 'beginner', 'How-to'],
        ['Pickleball for kids: getting juniors started', 'who-plays', 'new', 'Guide'],
    ];

    /** Upcoming topics with no article yet. */
    private const PLANS = [
        ['Footwork patterns at the kitchen line', 'technique', 3],
        ['Club grants: where the money is in 2027', 'clubs-and-organisers', 9],
        ['Pickleball at the beach: sand and wind tips', 'travel', 16],
        ['Strength work for older players', 'fitness-and-injury', 24],
        ['State championships preview', 'events-and-tournaments', 33],
        ['What a 4.0 player does differently', 'expert-tips-and-levelling-up', 41],
    ];

    private const HEADINGS = [
        'Why it matters', 'The basics', 'Step by step', 'Common mistakes', 'What the rules say',
        'How to practise it', 'What to look for', 'For new players', 'For club players', 'Where to go next',
        'What it costs', 'What we found', 'Questions players ask', 'A simple routine',
    ];

    private const SENTENCES = [
        'Most players pick this up in a few sessions once they know what to watch for.',
        'Clubs across Australia teach it a little differently, but the idea is the same.',
        'Start slowly and keep the ball low; speed comes later.',
        'Ask an experienced player at your club to watch you for a game or two.',
        'It feels awkward at first, which is normal.',
        'The rulebook is short on this, so here is how it plays out on court.',
        'Indoor and outdoor courts change how the ball bounces, so adjust as you go.',
        'A good habit here saves a lot of points in close games.',
        'Players coming from tennis often do the opposite, and it costs them.',
        'Keep your paddle up and in front of you between shots.',
        'Nobody gets this right every time, even at the top level.',
        'If you only change one thing this week, make it this.',
    ];

    public function run(): void
    {
        static::remove();
        mt_srand(2026);

        $author = User::first();
        $categories = ArticleCategory::pluck('id', 'slug');
        File::ensureDirectoryExists(public_path(self::IMAGES));

        $count = count(self::ARTICLES);
        foreach (self::ARTICLES as $i => [$title, $category, $level, $format]) {
            // Most are published over the past nine months; the last few are scheduled,
            // in review or still drafts, so every status and the calendar have something.
            [$status, $publishedAt] = match (true) {
                $i < $count - 12 => ['published', now()->subDays((int) round(($count - 12 - $i) * 270 / ($count - 12)))->setTime(mt_rand(7, 18), [0, 30][mt_rand(0, 1)])],
                $i < $count - 6 => ['scheduled', now()->addDays(($i - ($count - 12)) * 5 + 2)->setTime(9, 0)],
                $i < $count - 3 => ['in_review', null],
                default => ['draft', null],
            };
            $createdAt = ($publishedAt ?? now())->copy()->subDays(mt_rand(3, 25))->subHours(mt_rand(0, 9));

            $article = Article::create([
                'title' => $title,
                'excerpt' => $this->excerpt($title),
                'key_answer' => $this->excerpt($title),
                'body' => $this->body(),
                'featured_image' => $this->image($i),
                'featured_image_alt' => $title,
                'status' => $status,
                'published_at' => $publishedAt,
                'author_id' => $author?->id,
                'article_category_id' => $categories[$category] ?? null,
                'level' => $level,
                'format' => $format,
                'calendar_id' => 'ED-'.(900 + $i),
                'primary_keyword' => Str::lower(Str::words($title, 3, '')),
            ]);

            // Real-looking history: written before it went out, edited now and then since.
            $updatedAt = $publishedAt && mt_rand(0, 2) === 0 ? $publishedAt->copy()->addDays(mt_rand(5, 40))->min(now()) : ($publishedAt ?? $createdAt);
            DB::table('articles')->where('id', $article->id)->update([
                'created_at' => $createdAt,
                'updated_at' => $updatedAt,
                'content_updated_at' => $updatedAt,
            ]);

            if ($status === 'scheduled' || ($publishedAt && $publishedAt->isCurrentMonth())) {
                EditorialPlan::create([
                    'planned_for' => $publishedAt->toDateString(),
                    'topic' => $title,
                    'article_category_id' => $categories[$category] ?? null,
                    'article_id' => $article->id,
                    'notes' => null,
                    'created_by' => $author?->id,
                ]);
            }
        }

        foreach (self::PLANS as [$topic, $category, $days]) {
            EditorialPlan::create([
                'planned_for' => now()->addDays($days)->toDateString(),
                'topic' => $topic,
                'article_category_id' => $categories[$category] ?? null,
                'notes' => null,
                'created_by' => $author?->id,
            ]);
        }
    }

    public static function remove(): int
    {
        $ids = Article::withTrashed()->where('calendar_id', 'like', 'ED-9%')->pluck('id');

        EditorialPlan::whereIn('article_id', $ids)
            ->orWhere(fn ($plans) => $plans->whereNull('article_id')->whereIn('topic', array_column(self::PLANS, 0)))
            ->delete();
        DB::table('article_revisions')->whereIn('article_id', $ids)->delete();
        DB::table('article_tag')->whereIn('article_id', $ids)->delete();
        if (DB::getSchemaBuilder()->hasTable('activity_logs')) {
            DB::table('activity_logs')->where('subject_type', 'like', '%Article')->whereIn('subject_id', $ids)->delete();
        }
        Article::withTrashed()->whereIn('id', $ids)->forceDelete();
        File::deleteDirectory(public_path(self::IMAGES));

        return $ids->count();
    }

    private function excerpt(string $title): string
    {
        return 'What you need to know about '.Str::lcfirst(Str::before($title, ':')).', in plain words, with the mistakes to avoid and what to try next time you play.';
    }

    private function body(): string
    {
        $paragraph = fn () => '<p>'.collect(self::SENTENCES)->shuffle()->take(mt_rand(3, 6))->implode(' ').'</p>';
        $html = $paragraph();

        foreach (collect(self::HEADINGS)->shuffle()->take(mt_rand(3, 6)) as $heading) {
            $html .= "<h2>{$heading}</h2>";
            foreach (range(1, mt_rand(2, 6)) as $ignored) {
                $html .= $paragraph();
            }
        }

        return $html;
    }

    /** A free stock photo (picsum.photos), or a plain coloured court if offline. */
    private function image(int $i): string
    {
        $path = self::IMAGES."/court-{$i}.webp";

        $photo = rescue(fn () => Http::timeout(20)->get("https://picsum.photos/seed/dink-{$i}/1600/1000")->throw()->body(), null, report: false);
        $image = $photo ? @imagecreatefromstring($photo) : false;

        if (! $image) {
            $image = imagecreatetruecolor(1600, 1000);
            [$r, $g, $b] = [[31, 79, 163], [93, 194, 147], [14, 124, 134], [106, 63, 181]][$i % 4];
            imagefill($image, 0, 0, imagecolorallocate($image, $r, $g, $b));
            $line = imagecolorallocatealpha($image, 255, 255, 255, 60);
            imagesetthickness($image, 10);
            imagerectangle($image, 250, 180, 1350, 820, $line);
            imageline($image, 800, 180, 800, 820, $line);
        }

        imagewebp($image, public_path($path), 80);
        imagedestroy($image);

        return $path;
    }
}

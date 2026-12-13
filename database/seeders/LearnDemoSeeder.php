<?php

namespace Database\Seeders;

use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * TEST DATA for the Resource hub (/learn) and the Video hub (/learn/videos): real YouTube videos
 * sorted into topics and levels, three tournament replays, and four short guides the videos link
 * to as "Read the full guide".
 *
 * - Every video id was checked on 12 Dec 2026 against YouTube's public oEmbed. The videos belong
 *   to the channels named as presenter. Our titles are shortened versions of theirs and the
 *   summaries are ours, written from the titles: watch each one before using it for real.
 * - Videos are articles with type "video", so each one opens in the article editor.
 * - No chapters or transcripts: we'd be making up timestamps. Add them in the editor.
 * - The guides are short versions of the basic rules, written for this test data.
 *
 * Local and staging only: it refuses to run in production.
 *   php artisan db:seed --class=LearnDemoSeeder
 * Running it again updates the same records rather than adding more.
 */
class LearnDemoSeeder extends Seeder
{
    /** [title, slug, category, level, format, excerpt, key answer, body] */
    private const GUIDES = [
        'dink' => [
            'How to dink: a beginner’s guide', 'how-to-dink-a-beginners-guide', 'Technique', 'beginner', 'How-to',
            'The soft shot that wins most points at club level, and how to hit it without popping the ball up.',
            'A dink is a soft shot from near the kitchen line that lands in your opponents’ kitchen, so they have to hit up to you.',
            <<<'HTML'
            <p>A dink is a soft shot hit from near the kitchen line that drops into your opponents’ kitchen. Because it lands low and close to the net, they can’t attack it: they have to lift the ball, and a lifted ball is one you can put away.</p>
            <h2>Get ready at the line</h2>
            <p>Stand just behind the kitchen line with your knees bent and your paddle out in front, around waist height. You want to be low before the ball arrives, not bending as you hit it.</p>
            <h2>Lift, don’t hit</h2>
            <p>Move the paddle from your shoulder, not your wrist, in a short, smooth lift. Let the ball come to you and push it gently over the net with a little arc. Big swings send it long or high.</p>
            <h2>Aim for the kitchen</h2>
            <p>Aim to land the ball in the kitchen, ideally away from the player in front of you. Cross-court dinks go over the lowest part of the net and give you the most room.</p>
            <h2>Be patient</h2>
            <p>Dink rallies can run for many shots. The point is usually won by the player who waits for a ball they can attack, not the one who speeds up first.</p>
            HTML,
        ],
        'scoring' => [
            'Pickleball scoring, explained', 'pickleball-scoring-explained', 'Rules and Scoring', 'new', 'Explainer',
            'Why there are three numbers, who can score, and how to call the score before you serve.',
            'In standard doubles only the serving side scores. Games go to 11, win by 2, and the score is called as three numbers.',
            <<<'HTML'
            <p>Pickleball scoring looks confusing at first because of the three numbers. Once you know what each one means, it takes a game or two to get used to.</p>
            <h2>Only the serving side scores</h2>
            <p>In standard doubles you only win a point when your side is serving. If the receiving side wins the rally, they don’t score: the serve moves on instead.</p>
            <h2>To 11, win by 2</h2>
            <p>Games are usually played to 11, and you have to win by 2 points. Some events play to 15 or 21.</p>
            <h2>The three numbers</h2>
            <p>Before each serve, the server calls the score: the serving side’s score, the receiving side’s score, then 1 or 2 for whether they are the first or second server on their side. “4, 2, 1” means the serving side has 4, the other side has 2, and this is the first server.</p>
            <h2>Rally scoring</h2>
            <p>Some events use rally scoring, where every rally wins a point whoever served. Check which one you’re playing before the first serve.</p>
            HTML,
        ],
        'serve' => [
            'Your first serve: the rules and how to hit it', 'your-first-serve-the-rules-and-how-to-hit-it', 'Rules and Scoring', 'new', 'How-to',
            'What makes a serve legal, and a simple way to get yours in every time.',
            'Serve underarm, from behind the baseline, diagonally into the opposite service court, clearing the kitchen.',
            <<<'HTML'
            <p>The serve starts every rally, and the rules for it are simple. Get it in every time before you worry about speed or spin.</p>
            <h2>What makes a serve legal</h2>
            <ul>
                <li>Hit it underarm: your paddle moves upward and meets the ball below your waist.</li>
                <li>Keep at least one foot behind the baseline, and don’t step on it until you’ve hit the ball.</li>
                <li>Serve diagonally, into the service court opposite.</li>
                <li>The ball has to clear the kitchen, including its line.</li>
            </ul>
            <h2>The drop serve</h2>
            <p>You can also drop the ball and hit it after it bounces. Many new players find this easier, as the ball is in the same place every time.</p>
            <h2>The two-bounce rule</h2>
            <p>The return of serve has to bounce, and so does the serving side’s next shot. After that, players can volley.</p>
            HTML,
        ],
        'drop' => [
            'The third shot drop, and how to practise it', 'the-third-shot-drop-and-how-to-practise-it', 'Technique', 'intermediate', 'How-to',
            'Why the serving side’s third shot is usually soft, and drills to make yours land in the kitchen.',
            'The third shot drop is a soft shot into the kitchen that gives the serving side time to move up to the net.',
            <<<'HTML'
            <p>Because of the two-bounce rule, the serving side has to let the return bounce. By then the receiving side is usually already at the kitchen line, with the serving side stuck at the back.</p>
            <h2>What the drop does</h2>
            <p>The third shot drop is a soft, arcing shot that lands in your opponents’ kitchen. They can’t attack a ball that low, which gives you and your partner time to move forward to the line.</p>
            <h2>How to hit it</h2>
            <p>Use a smooth, low-to-high swing from your shoulder. Aim for the top of the arc to be on your side of the net, so the ball is already falling as it crosses.</p>
            <h2>Practise it</h2>
            <p>Start close to the net and move back a step at a time once you can land several in a row. A bucket or a towel in the kitchen makes a good target.</p>
            HTML,
        ],
    ];

    /** [youtube id, title, presenter, topic, level, guide, summary, featured] */
    private const VIDEOS = [
        ['5-ty-cyg6sI', 'How to dink, the right way', 'PlayPickleball.com', 'Technique', 'beginner', 'dink', 'A beginner’s guide to dinking: the ready position, the grip, the common mistakes and a drill to practise it.', true],
        ['4cCgrxX7wSk', 'How do I dink?', 'Selkirk Sport', 'Technique', 'beginner', 'dink', 'Why you dink, and how to choose and place your dinks, from Selkirk’s coaching team.', false],
        ['tBb21Lh7-88', 'The serve for beginners', 'Pickleball Journey', 'Technique', 'new', 'serve', 'Serving tips for new players who want a serve that goes in every time.', false],
        ['hc7bwGwNsik', 'The most consistent serve', 'Universal Rackets', 'Technique', 'beginner', 'serve', 'A full serve tutorial with drills to practise, aimed at getting your serve in again and again.', false],
        ['l-F6Guq9Lhw', 'Five types of serve', 'PlayPickleball.com', 'Technique', 'intermediate', 'serve', 'Five different serves, including the drop serve and a topspin serve, and which grip to use for each.', false],
        ['pU_wzWOzGoY', 'How to play pickleball for beginners', 'Briones Pickleball Academy', 'Getting Started', 'new', 'scoring', 'A first look at how pickleball is played, with the rules and scoring explained. A good one to watch before your first come and try session.', false],
        ['W1ruimc369Y', 'How to keep score', 'PlayPickleball.com', 'Rules and Scoring', 'new', 'scoring', 'How to keep and call the score in pickleball, so there’s no more confusion about the three numbers.', false],
        ['gnQ3h3hjHX4', 'Rally scoring explained', 'CarpeDink’em Pickleball', 'Rules and Scoring', 'beginner', 'scoring', 'How rally scoring works, where every rally wins a point whoever served.', false],
        ['EnxI1XTKC9k', 'The basics of the serve', 'DICK’S Sporting Goods', 'Rules and Scoring', 'new', 'serve', 'The basics of a pickleball serve, and what makes one legal.', false],
        ['USVMB5zEzIc', 'Dinking master class, with drills', 'PlayPickleball.com', 'Drills and Practice', 'beginner', 'dink', 'A dinking master class with drills you can take to your next club session.', false],
        ['EI-YzOEwY-o', 'Third shot drop: a step-by-step drill', 'Selkirk TV', 'Drills and Practice', 'intermediate', 'drop', 'A step-by-step drill to practise your third shot drop, from Selkirk’s soft game course.', false],
        ['v9zXtdtxwbQ', 'Third shot drop drill', 'Third Shot Sports', 'Drills and Practice', 'intermediate', 'drop', 'A drill for practising the third shot drop.', false],
        ['a2ol-8X-sgo', 'Third shot drop: the bucket drill', 'The Pickleball Pirates', 'Drills and Practice', 'intermediate', 'drop', 'A simple drill that uses a bucket as a target for your third shot drops.', false],
        ['btaGL-rXXbA', 'Drops down the line and cross court', 'Selkirk TV', 'Drills and Practice', 'advanced', 'drop', 'A drill for aiming your third shot drops, both down the line and cross court.', false],
    ];

    /** [youtube id, title, presenter, summary] */
    private const REPLAYS = [
        ['srHkeOYYOf0', '2026 Australian Pickleball Cup: finals', 'PPA Tour', 'Championship court finals from the 2026 Australian Pickleball Cup in Brisbane.'],
        ['zqId3fh3_9U', 'Australian Championships 2024: Open women’s doubles final', 'Pickleball Australia', 'The Open women’s doubles gold medal final from the 2024 Australian Pickleball Championships.'],
        ['M3rGr-ihTgk', 'Australian Championships 2023: Open women’s doubles final', 'Pickleball Australia', 'The Open women’s doubles gold medal match from the 2023 Australian Pickleball Championships.'],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('The starter Learn content is for building the site and doesn’t run on the live site.');

            return;
        }

        // The first Platform admin writes the guides; on a site without roles yet, the first user.
        $author = User::whereHas('roles', fn ($query) => $query->where('name', Role::SUPER_ADMIN))->orderBy('id')->first() ?? User::orderBy('id')->first();
        $topics = collect(['Getting Started', 'Rules and Scoring', 'Technique', 'Drills and Practice', 'Events and Tournaments'])
            ->mapWithKeys(fn (string $name) => [$name => $this->topic($name)]);

        $guides = [];
        foreach (array_values(self::GUIDES) as $i => [$title, $slug, $topic, $level, $format, $excerpt, $answer, $body]) {
            $guides[array_keys(self::GUIDES)[$i]] = Article::updateOrCreate(['slug' => $slug], [
                'title' => $title,
                'excerpt' => $excerpt,
                'key_answer' => $answer,
                'meta_description' => $excerpt,
                'body' => trim($body),
                'article_category_id' => $topics[$topic]->id,
                'level' => $level,
                'format' => $format,
                'status' => 'published',
                'published_at' => now()->subDays(20 + $i * 3)->setTime(9, 0),
                'author_id' => $author?->id,
            ]);
        }

        // Newest first in the list, so the hub reads in this order.
        foreach (self::VIDEOS as $i => [$id, $title, $presenter, $topic, $level, $guide, $summary, $featured]) {
            $this->video($id, $title, $presenter, $summary, [
                'article_category_id' => $topics[$topic]->id,
                'level' => $level,
                'guide_id' => $guides[$guide]->id,
                'video_featured' => $featured,
                'published_at' => now()->subDays($i + 1)->setTime(10, 0),
                'author_id' => $author?->id,
            ]);
        }

        foreach (self::REPLAYS as $i => [$id, $title, $presenter, $summary]) {
            $this->video($id, $title, $presenter, $summary, [
                'article_category_id' => $topics['Events and Tournaments']->id,
                'video_replay' => true,
                'published_at' => now()->subDays(2 + $i * 4)->setTime(18, 0),
                'author_id' => $author?->id,
            ]);
        }

        $this->command?->info(count(self::GUIDES).' guides and '.(count(self::VIDEOS) + count(self::REPLAYS)).' videos are ready at /learn and /learn/videos.');
    }

    /** A YouTube video article. Found again by its link, so videos moved from the old videos table aren't doubled. */
    private function video(string $id, string $title, string $presenter, string $summary, array $extra): void
    {
        $url = 'https://www.youtube.com/watch?v='.$id;
        $video = Article::where('type', 'video')->where('video_url', $url)->first() ?? new Article(['slug' => $this->freeSlug(Str::slug($title))]);

        $video->fill([
            'type' => 'video',
            'title' => $title,
            'excerpt' => $summary,
            'meta_description' => $summary,
            'body' => '<p>'.e($summary).'</p>',
            'status' => 'published',
            'video_source' => 'youtube',
            'video_url' => $url,
            'video_presenter' => $presenter,
            'video_replay' => false,
            'video_featured' => false,
            ...$extra,
        ])->save();
    }

    private function freeSlug(string $slug): string
    {
        $free = $slug;
        for ($i = 2; Article::withTrashed()->where('slug', $free)->exists(); $i++) {
            $free = $slug.'-'.$i;
        }

        return $free;
    }

    /** The topic, switched on if it was hidden, so its videos and guides show. */
    private function topic(string $name): ArticleCategory
    {
        $topic = ArticleCategory::whereNull('parent_id')->where('name', $name)->first()
            ?? ArticleCategory::create(['name' => $name, 'position' => (int) ArticleCategory::max('position') + 1, 'in_menu' => true, 'active' => true]);
        $topic->active || $topic->update(['active' => true]);

        return $topic;
    }
}

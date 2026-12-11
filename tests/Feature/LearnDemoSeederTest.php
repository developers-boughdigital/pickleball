<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Video;
use Database\Seeders\LearnDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LearnDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_test_data_fills_the_resource_and_video_hubs_and_can_run_twice(): void
    {
        $this->seed(LearnDemoSeeder::class);
        $this->seed(LearnDemoSeeder::class);

        $this->assertSame(17, Video::live()->count());
        $this->assertSame(3, Video::where('kind', 'replay')->count());
        $this->assertSame(4, Article::live()->count());
        $this->assertSame(1, Video::where('featured', true)->count());

        $this->get('/learn')->assertOk()->assertSee('Browse by topic')->assertSee('Pickleball scoring, explained')->assertSee('Watch and learn');

        $this->get('/learn/videos')->assertOk()
            ->assertSee('How to dink, the right way')->assertSee('Drills and Practice')->assertSee('Tournament replays');

        $this->get('/learn/videos/how-to-dink-the-right-way')->assertOk()
            ->assertSee('PlayPickleball.com')->assertSee('Read the full guide')->assertSee('How to dink: a beginner’s guide')->assertSee('Up next');

        $this->get('/university/articles/your-first-serve-the-rules-and-how-to-hit-it')->assertOk()->assertSee('What makes a serve legal');
    }

    public function test_it_never_runs_in_production(): void
    {
        $this->app['env'] = 'production';

        // Called directly: db:seed itself stops to ask "are you sure?" in production.
        $this->app->make(LearnDemoSeeder::class)->run();

        $this->assertSame(0, Video::count());
        $this->assertSame(0, Article::count());
    }
}

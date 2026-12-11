<?php

namespace Tests\Feature;

use App\Models\Paddle;
use App\Models\PaddleGuide;
use Database\Seeders\GearDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GearDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_test_data_fills_every_gear_page_and_can_run_twice(): void
    {
        $this->seed(GearDemoSeeder::class);
        $this->seed(GearDemoSeeder::class);

        $this->assertSame(14, Paddle::published()->count());
        $this->assertSame(8, PaddleGuide::where('status', 'published')->sole()->items()->count());

        // Different answers, different picks.
        $this->get('/gear/paddle-finder/results?level=beginner&style=power&more[]=hand_speed&budget=up-to-250&state=VIC')->assertOk()
            ->assertSee('Our pick for you')->assertSee('Our pick against the next two');
        $this->get('/gear/paddle-finder/results?level=advanced&style=power&budget=350-plus')->assertOk()->assertSee('Bluegum Ghost Gum');

        $this->get('/gear/paddles/six-zero-quartz')->assertOk()
            ->assertSee('Six Zero Quartz review')->assertSee('Does it come with a cover?')->assertSee('Moved up from a wooden starter paddle');

        $this->get('/gear/best/beginners-on-a-budget')->assertOk()
            ->assertSee('Top 8 paddles for a beginner pickleball player on a budget')
            ->assertSee('8. Ironbark Sprout: room to grow');
    }

    public function test_it_never_runs_in_production(): void
    {
        $this->app['env'] = 'production';

        // Called directly: db:seed itself stops to ask "are you sure?" in production.
        $this->app->make(GearDemoSeeder::class)->run();

        $this->assertSame(0, Paddle::count());
    }
}

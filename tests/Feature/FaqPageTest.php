<?php

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The FAQs page (/university/faqs): questions from Content > FAQs, grouped by topic, with a search. */
class FaqPageTest extends TestCase
{
    use RefreshDatabase;

    private function faq(array $values): Faq
    {
        return Faq::create([...['answer' => 'Short answer.', 'pages' => ['explore/clubs'], 'published' => true, 'position' => 1], ...$values]);
    }

    public function test_questions_are_listed_under_their_topics(): void
    {
        $this->faq(['question' => 'How long is a game to 11?', 'topic' => 'rules', 'answer' => "About fifteen minutes.\n\nLonger at higher levels.",
            'link_url' => '/learn/scoring', 'link_label' => 'Read the scoring guide']);
        $this->faq(['question' => 'Which paddle suits a beginner?', 'topic' => 'gear']);
        $this->faq(['question' => 'Only on this page?', 'pages' => ['learn/faqs']]);
        $this->faq(['question' => 'Hidden question?', 'topic' => 'rules', 'published' => false]);
        $this->faq(['question' => 'Not on the FAQs page?']);

        $groups = Faq::forFaqPage();
        $this->assertSame('more', $groups->keys()->last());
        $this->assertTrue($groups['rules']->pluck('question')->contains('How long is a game to 11?'));

        $this->get('/university/faqs')->assertOk()
            ->assertSee('Frequently asked questions')
            ->assertSee('id="topic-rules"', false)->assertSee('id="topic-gear"', false)->assertSee('id="topic-more"', false)
            ->assertSee('How long is a game to 11?')->assertSee('<p>Longer at higher levels.</p>', false)
            ->assertSee('href="/learn/scoring"', false)->assertSee('Read the scoring guide')
            ->assertSee('Which paddle suits a beginner?')->assertSee('Only on this page?')
            ->assertDontSee('Hidden question?')->assertDontSee('Not on the FAQs page?')
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee('Still stuck?');
    }

    public function test_the_search_needs_every_word(): void
    {
        $this->faq(['question' => 'Can I volley in the kitchen?', 'topic' => 'rules', 'answer' => 'No, never.']);
        $this->faq(['question' => 'What do I wear?', 'topic' => 'playing', 'answer' => 'Court shoes.']);

        $this->get('/university/faqs?q=kitchen+volley')->assertOk()
            ->assertSee('Can I volley in the kitchen?')->assertDontSee('What do I wear?')
            ->assertSee('Show all questions')
            ->assertSee('<meta name="robots" content="noindex', false);

        $this->get('/university/faqs?q=zzzz+nothing')->assertOk()->assertSee('0 answers for');
    }

    public function test_the_learn_hub_links_to_the_faqs_page_instead_of_listing_them(): void
    {
        $this->faq(['question' => 'Can I volley in the kitchen?', 'topic' => 'rules']);

        $this->get('/university')->assertOk()
            ->assertSee('Quick answers')->assertSee('href="'.route('learn.faqs').'"', false)
            ->assertDontSee('Can I volley in the kitchen?');
    }

    public function test_admins_set_the_topic_and_link(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create()->assignRole(Role::SUPER_ADMIN);
        $base = ['question' => 'Is there a ladder?', 'answer' => 'Some clubs run one.', 'pages' => 'learn/faqs', 'published' => '1'];

        $this->actingAs($admin)->post('/admin/faqs', [...$base, 'topic' => 'nonsense'])->assertSessionHasErrors('topic');
        $this->post('/admin/faqs', [...$base, 'topic' => 'clubs', 'link_url' => 'javascript:alert(1)'])->assertSessionHasErrors('link_url');

        $this->post('/admin/faqs', [...$base, 'topic' => 'clubs', 'link_url' => '/for-clubs', 'link_label' => 'See how listing works'])
            ->assertSessionHasNoErrors();
        $faq = Faq::firstWhere('question', 'Is there a ladder?');
        $this->assertSame(['clubs', '/for-clubs'], [$faq->topic, $faq->link_url]);

        $this->get('/university/faqs')->assertSee('Is there a ladder?')->assertSee('See how listing works');
    }

    private function admin(): User
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        return User::factory()->create()->assignRole(Role::SUPER_ADMIN);
    }

    public function test_the_admin_lays_out_the_faqs_page_by_section(): void
    {
        $admin = $this->admin();
        $this->faq(['question' => 'Can I volley in the kitchen?', 'topic' => 'rules', 'pages' => []]);
        $this->faq(['question' => 'Do I need an account?', 'topic' => 'clubs', 'pages' => ['for-clubs']]);
        $this->faq(['question' => 'Where is the toilet block?', 'pages' => ['explore/clubs']]);

        $this->actingAs($admin)->get('/admin/faqs')->assertOk()
            // Every section, in the page's order, even empty ones, each with its own add button.
            ->assertSeeInOrder(['Playing', 'Rules', 'Can I volley in the kitchen?', 'Levels', 'Gear', 'Clubs and listings', 'Do I need an account?', 'About this site'])
            ->assertSee('Add a question to Rules')->assertSee('Page text')->assertSee('Still stuck?')
            // The Other pages tab groups by page, and says which questions are on the FAQs page too.
            ->assertSee('Other pages')->assertSee('Clubs list')->assertSee('FAQs page: Clubs and listings')
            ->assertSee('Also at the bottom of: For clubs');

        // Content > Pages sends people to the same screen.
        $this->get('/admin/pages/faqs')->assertRedirect('/admin/faqs');

        // Staff get a way in from the page itself; visitors don't.
        $this->get('/university/faqs')->assertSee('Edit this page');
        auth()->logout();
        $this->get('/university/faqs')->assertDontSee('Edit this page');
    }

    public function test_a_question_added_to_a_section_needs_no_other_page(): void
    {
        $this->actingAs($this->admin())->from('/admin/faqs')->post('/admin/faqs', ['question' => 'Is there a ladder?', 'answer' => 'Some clubs run one.', 'topic' => 'clubs', 'pages' => '', 'published' => '1', 'anchor' => 'section-clubs'])
            ->assertSessionHasNoErrors()->assertRedirect('/admin/faqs#section-clubs');

        $faq = Faq::firstWhere('question', 'Is there a ladder?');
        $this->assertSame(['clubs', []], [$faq->topic, $faq->pages]);
        $this->get('/university/faqs')->assertSee('Is there a ladder?');
        $this->get('/explore/clubs')->assertDontSee('Is there a ladder?');

        // Somewhere to show is still needed, and auto-fills stay on Find play pages.
        $this->post('/admin/faqs', ['question' => 'Q', 'answer' => 'A', 'topic' => '', 'pages' => ''])->assertSessionHasErrors('pages');
        $this->post('/admin/faqs', ['question' => 'Courts in {place}?', 'answer' => 'Yes.', 'topic' => 'playing', 'pages' => 'play/*'])->assertSessionHasErrors('topic');
    }

    public function test_questions_move_within_their_section(): void
    {
        $admin = $this->admin();
        // The migrations' own questions come first; these three go after them.
        $first = $this->faq(['question' => 'First rule?', 'topic' => 'rules', 'position' => 100]);
        $this->faq(['question' => 'A gear question?', 'topic' => 'gear', 'position' => 101]);
        $this->faq(['question' => 'Second rule?', 'topic' => 'rules', 'position' => 102]);

        // Down one place in Rules jumps over the gear question in between.
        $this->actingAs($admin)->post("/admin/faqs/{$first->id}/move", ['direction' => 'down', 'scope' => 'section:rules']);
        $this->assertSame(['Second rule?', 'First rule?'], Faq::forFaqPage()['rules']->pluck('question')->take(-2)->values()->all());
    }

    public function test_renaming_a_section_keeps_the_rest_of_the_page_text(): void
    {
        $this->actingAs($this->admin());
        $this->put('/admin/pages/faqs', ['texts' => ['title' => 'Your questions, answered']]);
        $this->from('/admin/faqs')->put('/admin/pages/faqs', ['texts' => ['topic_rules' => 'Rules of the game']])->assertRedirect('/admin/faqs');
        $this->faq(['question' => 'Can I volley in the kitchen?', 'topic' => 'rules']);

        $this->get('/university/faqs')->assertSee('Your questions, answered')->assertSee('Rules of the game');
        $this->get('/admin/faqs')->assertSee('Add a question to Rules of the game');
    }
}

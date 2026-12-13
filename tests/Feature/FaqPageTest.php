<?php

namespace Tests\Feature;

use App\Models\Faq;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The FAQs page (/learn/faqs): questions from Content > FAQs, grouped by topic, with a search. */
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

        $this->get('/learn/faqs')->assertOk()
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

        $this->get('/learn/faqs?q=kitchen+volley')->assertOk()
            ->assertSee('Can I volley in the kitchen?')->assertDontSee('What do I wear?')
            ->assertSee('Show all questions')
            ->assertSee('<meta name="robots" content="noindex', false);

        $this->get('/learn/faqs?q=zzzz+nothing')->assertOk()->assertSee('0 answers for');
    }

    public function test_the_learn_hub_links_to_the_faqs_page_instead_of_listing_them(): void
    {
        $this->faq(['question' => 'Can I volley in the kitchen?', 'topic' => 'rules']);

        $this->get('/learn')->assertOk()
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

        $this->get('/learn/faqs')->assertSee('Is there a ladder?')->assertSee('See how listing works');
    }

    public function test_the_faq_admin_edits_the_page_text_and_topic_names(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $admin = User::factory()->create()->assignRole(Role::SUPER_ADMIN);
        $this->faq(['question' => 'Can I volley in the kitchen?', 'topic' => 'rules']);
        $this->faq(['question' => 'Where is the toilet block?']);

        $this->actingAs($admin)->get('/admin/faqs')->assertOk()
            ->assertSee('The FAQs page')->assertSee('Page text and topic names')
            ->assertSee('Topic name: Rules')->assertDontSee('Learn: Resource hub');

        // Only the FAQs page's questions, including those listed there by topic.
        $this->get('/admin/faqs?on=learn/faqs')->assertSee('Can I volley in the kitchen?')->assertDontSee('Where is the toilet block?');

        $this->from('/admin/faqs')->put('/admin/pages/faqs', ['texts' => ['title' => 'Your questions, answered', 'topic_rules' => 'Rules of the game']])
            ->assertRedirect('/admin/faqs');

        $this->get('/learn/faqs')->assertSee('Your questions, answered')->assertSee('Rules of the game');
        $this->get('/admin/faqs')->assertSee('FAQs page: Rules of the game');
    }
}

<?php

namespace Tests\Feature;

use App\Mail\ContactAutoReplyMail;
use App\Mail\ContactMessageMail;
use App\Models\Article;
use App\Models\ContactForm;
use App\Models\ContactMessage;
use App\Models\PageLayout;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\Articles\Shortcodes;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Contact > Forms: several forms, each with its own emails, shown anywhere with a shortcode. */
class ContactFormsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Shortcodes::flush();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Jordan Lee'])->assignRole(Role::SUPER_ADMIN);
    }

    private function newForm(string $name = 'Club enquiries'): ContactForm
    {
        $this->actingAs($this->admin)->post('/admin/contact/forms', ['name' => $name])->assertRedirect();

        return ContactForm::where('name', $name)->sole();
    }

    public function test_a_new_form_starts_with_name_email_and_message_and_its_own_shortcode(): void
    {
        $form = $this->newForm();

        $this->assertSame('club-enquiries', $form->key);
        $this->assertSame(['name', 'email', 'message'], $form->fields->pluck('key')->all());
        $this->assertSame('[contact-form id="club-enquiries"]', $form->shortcode());

        $this->get('/admin/contact/forms')->assertOk()
            ->assertSeeInOrder(['Contact us', 'On the contact page', 'Club enquiries'])
            ->assertSee('[contact-form id=&quot;club-enquiries&quot;]', false)
            ->assertSee('Not on any page yet.');

        // A second form with the same name gets its own id; the shortcode id never changes on rename.
        $this->assertSame('club-enquiries-2', ContactForm::create(['name' => 'Club enquiries'])->key);
        $this->put("/admin/contact/forms/{$form->id}", ['name' => 'Club questions'])->assertRedirect();
        $this->assertSame(['Club questions', 'club-enquiries'], [$form->fresh()->name, $form->fresh()->key]);
    }

    public function test_the_shortcode_shows_the_form_in_an_article_and_sends_back_to_it(): void
    {
        Mail::fake();
        $form = $this->newForm();
        $this->put("/admin/contact/forms/{$form->id}/emails", [
            'recipients' => 'clubs@thedinkcircle.com.au',
            'notify_subject' => 'Club question from [name]',
            'notify_body' => "[name] asked:\n[message]\n\nFrom [page-url]",
            'autoreply' => '1',
            'autoreply_subject' => 'Thanks, [name]',
            'autoreply_body' => "Hi [name],\n\nWe’ll be in touch about your club. [not-a-tag]",
        ])->assertRedirect()->assertSessionHas('status', 'Saved. New messages go to clubs@thedinkcircle.com.au. The sender gets the automatic reply.');

        $article = Article::create([
            'title' => 'Starting a club', 'slug' => 'starting-a-club', 'status' => 'published', 'published_at' => now()->subDay(), 'author_id' => $this->admin->id,
            'body' => '<p>Tell us about your club.</p><p>[contact-form id="club-enquiries"]</p><p>[contact-form id="no-such-form"]</p>',
        ]);
        auth()->logout();

        $url = url($article->path());
        $this->get($url)->assertOk()
            ->assertSee('action="'.route('forms.send', 'club-enquiries').'"', false)
            ->assertSee('id="form-club-enquiries"', false)
            ->assertDontSee('[contact-form');
        $this->assertSame([['Starting a club', $url]], $form->fresh()->usedOn());

        // Errors go back to the article, in this form's own bag.
        $this->from($url)->post('/forms/club-enquiries', ['_form' => 'club-enquiries', 'fields' => ['name' => '']])
            ->assertRedirect($url.'#form-club-enquiries')
            ->assertSessionHasErrors(['fields.name', 'fields.email', 'fields.message'], errorBag: 'club-enquiries');

        $this->from($url)->post('/forms/club-enquiries', ['_form' => 'club-enquiries', 'fields' => ['name' => 'Priya Shah', 'email' => 'priya@gmail.com', 'message' => 'We have 40 members in Geelong.']])
            ->assertRedirect($url.'#form-club-enquiries')
            ->assertSessionHas('form_sent', 'club-enquiries');
        $this->get($url)->assertSee('Thanks, your message is on its way');

        $message = ContactMessage::sole();
        $this->assertSame([$form->id, $url], [$message->contact_form_id, $message->page]);

        Mail::assertSent(ContactMessageMail::class, function (ContactMessageMail $mail) use ($url) {
            $mail->assertSeeInText("Priya Shah asked:\nWe have 40 members in Geelong.")->assertSeeInText("From {$url}")->assertSeeInText('Reply to this email to answer Priya Shah.');

            return $mail->hasTo('clubs@thedinkcircle.com.au') && $mail->envelope()->subject === 'Club question from Priya Shah';
        });
        Mail::assertSent(ContactAutoReplyMail::class, function (ContactAutoReplyMail $mail) {
            // A mistyped tag stays as typed, so it's easy to spot.
            $mail->assertSeeInText('Hi Priya Shah,')->assertSeeInText('[not-a-tag]');

            return $mail->hasTo('priya@gmail.com') && $mail->hasReplyTo('clubs@thedinkcircle.com.au') && $mail->envelope()->subject === 'Thanks, Priya Shah';
        });
    }

    public function test_the_shortcode_works_in_a_page_builder_layout(): void
    {
        $this->actingAs($this->admin)->putJson('/admin/pages/home/build', [
            'project' => ['pages' => [['component' => 'saved']]],
            'html' => '<section><h2>Ask us anything</h2><p>[contact-form id="contact"]</p></section>',
            'css' => '',
            'publish' => true,
        ])->assertOk();
        auth()->logout();

        $this->get('/')->assertOk()->assertSee('Ask us anything')->assertSee('id="form-contact"', false)->assertSee('What’s it about?')->assertDontSee('[contact-form');
        $this->assertContains(['Home page', null], ContactForm::main()->usedOn());
        $this->assertSame(1, PageLayout::count());
    }

    public function test_emails_need_a_subject_and_a_valid_address(): void
    {
        $form = ContactForm::main();

        $this->actingAs($this->admin)->put("/admin/contact/forms/{$form->id}/emails", [
            'recipients' => 'team@thedinkcircle.com.au, not an address', 'notify_subject' => '', 'notify_body' => '[all-fields]', 'autoreply' => '1',
        ])->assertSessionHasErrors(['recipients.2', 'notify_subject', 'autoreply_subject', 'autoreply_body'], errorBag: 'emails');
        $this->assertFalse($form->fresh()->autoreply);
    }

    public function test_the_contact_page_form_stays_and_others_can_be_deleted_keeping_their_messages(): void
    {
        Mail::fake();
        $main = ContactForm::main();
        $this->actingAs($this->admin)->delete("/admin/contact/forms/{$main->id}")->assertStatus(422);

        $form = $this->newForm();
        auth()->logout();
        $this->post('/forms/club-enquiries', ['fields' => ['name' => 'Priya Shah', 'email' => 'priya@gmail.com', 'message' => 'Hello']])->assertRedirect();

        $this->actingAs($this->admin)->delete("/admin/contact/forms/{$form->id}")->assertRedirect('/admin/contact/forms');
        $this->assertNull(ContactForm::find($form->id));
        $this->assertNull(ContactMessage::sole()->contact_form_id);
        $this->get('/admin/contact')->assertOk()->assertSee('Priya Shah');
        $this->get('/admin/contact/messages/'.ContactMessage::sole()->id)->assertOk()->assertSee('Form deleted');

        // Staff without contact rights can't touch forms.
        $this->actingAs(User::factory()->create()->assignRole('Editor'))->get('/admin/contact/forms')->assertForbidden();
    }

    public function test_picking_an_email_provider_fills_in_how_mail_is_sent(): void
    {
        $this->actingAs($this->admin)->get('/admin/contact/email')->assertOk()
            ->assertSee('Gmail or Google Workspace')->assertSee('Microsoft 365 or Outlook')->assertSee('Amazon SES (Sydney region)');

        $this->put('/admin/contact/mail', [
            'mail_provider' => 'gmail', 'mail_host' => 'smtp.gmail.com', 'mail_port' => '587', 'mail_scheme' => 'smtp',
            'mail_username' => 'hello@thedinkcircle.com.au', 'mail_password' => 'abcd efgh ijkl mnop', 'mail_from_address' => 'hello@thedinkcircle.com.au',
        ])->assertRedirect('/admin/contact/email');

        $this->assertSame(['gmail', 'smtp', 'smtp.gmail.com'], [Setting::find('mail_provider')->value, Setting::find('mail_mailer')->value, Setting::find('mail_host')->value]);
        Setting::applyToConfig();
        $this->get('/admin/contact/email')->assertOk()->assertSee('Saved. Leave blank to keep it')->assertDontSee('abcd efgh');

        // "Don't send yet" only writes to the log file.
        $this->put('/admin/contact/mail', ['mail_provider' => 'log'])->assertRedirect();
        $this->assertSame(['log', 'log'], [Setting::find('mail_provider')->value, Setting::find('mail_mailer')->value]);

        // A server is needed to send by SMTP.
        $this->put('/admin/contact/mail', ['mail_provider' => 'hosting', 'mail_host' => ''])->assertSessionHasErrors('mail_host');
    }
}

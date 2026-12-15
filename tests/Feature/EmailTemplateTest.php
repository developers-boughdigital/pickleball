<?php

namespace Tests\Feature;

use App\Mail\ContactAutoReplyMail;
use App\Mail\ContactMessageMail;
use App\Mail\DesignedMail;
use App\Models\ContactForm;
use App\Models\ContactMessage;
use App\Models\EmailTemplate;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Contact > Email templates: designs made in the email builder, used by a form's emails. */
class EmailTemplateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Jordan Lee', 'email' => 'jordan@thedinkcircle.com.au'])->assignRole(Role::SUPER_ADMIN);
    }

    private function template(string $name): EmailTemplate
    {
        return EmailTemplate::where('name', $name)->sole();
    }

    private function sendContact(array $fields = [])
    {
        return $this->post('/contact', ['fields' => [
            'name' => 'Megan <b>Clarke</b>',
            'email' => 'megan@clarke.net.au',
            'topic' => 'General question',
            'message' => "Do you list clubs in Tasmania?\nThanks!",
            ...$fields,
        ]]);
    }

    public function test_the_ready_made_templates_are_listed_with_what_uses_them(): void
    {
        $form = ContactForm::main();
        $form->update(['autoreply' => true, 'autoreply_template_id' => $this->template('Thanks for your message')->id]);

        $this->actingAs($this->admin)->get('/admin/contact/templates')->assertOk()
            ->assertSeeInOrder(['New message for the team', 'Standard', 'Thanks for your message'])
            ->assertSee('Contact us</a>’s automatic reply', false)
            ->assertSee('The words come from each form’s own email text.');
    }

    public function test_a_designed_automatic_reply_fills_in_the_tags_safely_and_inlines_its_styles(): void
    {
        Mail::fake();
        $form = ContactForm::main();
        $form->update(['autoreply' => true, 'autoreply_template_id' => $this->template('Thanks for your message')->id]);

        $this->sendContact()->assertRedirect();

        Mail::assertSent(ContactAutoReplyMail::class, function (ContactAutoReplyMail $mail) {
            $html = $mail->render();

            // The answer is escaped, not run as HTML; the answers become a table.
            $this->assertStringContainsString('Thanks, Megan &lt;b&gt;Clarke&lt;/b&gt;', $html);
            $this->assertStringNotContainsString('<b>Clarke</b>', $html);
            $this->assertStringContainsString('class="em-answers-table"', $html);
            $this->assertStringContainsString('Do you list clubs in Tasmania?<br>', $html);
            // Styles are on the elements for email apps that drop <style>; phones get the @media rules.
            $this->assertMatchesRegularExpression('~<h1 class="em-title"[^>]*style="[^"]*font-size: ?32px~', $html);
            $this->assertStringContainsString('@media (max-width: 480px)', $html);
            $this->assertStringContainsString('display: block !important', $html);
            // Links to this site are written out in full, and Outlook gets its fixed-width table.
            $this->assertStringContainsString('href="'.url('/').'/"', $html);
            $this->assertStringContainsString('<!--[if mso]><table role="presentation" width="600"', $html);
            // The grey preview line in the inbox.
            $this->assertStringContainsString('We’ve got your message and will reply soon.', $html);
            $this->assertStringNotContainsString('[name]', $html);

            return true;
        });
    }

    public function test_the_standard_template_shows_the_forms_own_words_and_the_team_footer(): void
    {
        Mail::fake();
        ContactForm::main()->update([
            'notify_template_id' => $this->template('Standard')->id,
            'notify_body' => "Someone wrote in.\n\n[all-fields]",
        ]);

        $this->sendContact()->assertRedirect();

        Mail::assertSent(ContactMessageMail::class, function (ContactMessageMail $mail) {
            $html = $mail->render();
            $this->assertStringContainsString('<p class="em-text"', $html);
            $this->assertStringContainsString('Someone wrote in.', $html);
            $this->assertStringContainsString('Reply to this email to answer Megan', $html);
            $this->assertStringContainsString('class="em-footnote"', $html);
            // Pressing Reply still answers the person who wrote in.
            $this->assertTrue($mail->hasReplyTo('megan@clarke.net.au'));

            return true;
        });
    }

    public function test_without_a_template_the_emails_stay_plain(): void
    {
        Mail::fake();
        $this->sendContact()->assertRedirect();

        Mail::assertSent(ContactMessageMail::class, fn (ContactMessageMail $mail) => ! str_contains($mail->render(), 'em-sheet'));
    }

    public function test_the_builder_saves_cleaned_html_and_the_preview_shows_the_email(): void
    {
        $template = $this->template('Standard');
        $this->actingAs($this->admin)->get("/admin/contact/templates/{$template->id}/build")->assertOk()
            ->assertSee('id="builder-config"', false)
            ->assertSee('Send me a copy');

        $html = EmailTemplate::page(EmailTemplate::section('<h1 class="em-title" id="i9x" onclick="alert(1)">Hello [name]</h1><script>alert(1)</script>'));
        $this->putJson("/admin/contact/templates/{$template->id}/build", [
            'name' => 'Club news',
            'preheader' => 'Fresh from [site-name]',
            'project' => ['pages' => []],
            'html' => $html,
            'css' => '#i9x{color:#1f4fa3;}@media (max-width: 480px){#i9x{font-size:20px;}}',
        ])->assertOk()->assertJsonPath('message', 'Saved. Choose it on a form’s Emails tab to start sending it.');

        $template->refresh();
        $this->assertSame('Club news', $template->name);
        $this->assertStringNotContainsString('onclick', $template->html);
        $this->assertStringNotContainsString('<script', $template->html);

        $preview = $this->get("/admin/contact/templates/{$template->id}/preview")->assertOk()->getContent();
        // An id style is inlined; on phones it becomes a class rule, which Gmail understands.
        $this->assertMatchesRegularExpression('~<h1 class="em-title x-i9x"[^>]*style="[^"]*color: #1f4fa3~', $preview);
        $this->assertStringContainsString('.x-i9x.x-i9x{font-size:20px !important}', $preview);
        $this->assertStringContainsString('Fresh from '.config('app.name'), $preview);
    }

    public function test_send_me_a_copy_goes_to_whoever_is_signed_in(): void
    {
        Mail::fake();
        $template = $this->template('Thanks for your message');

        $this->actingAs($this->admin)->postJson("/admin/contact/templates/{$template->id}/send", ['form' => 'contact', 'which' => 'autoreply'])
            ->assertOk()->assertJsonPath('message', 'Sent to jordan@thedinkcircle.com.au. Open it on your phone too, to see how it fits.');

        Mail::assertSent(DesignedMail::class, fn (DesignedMail $mail) => $mail->hasTo('jordan@thedinkcircle.com.au')
            && str_contains($mail->designHtml, 'Thanks, Sam Taylor'));
    }

    public function test_a_form_chooses_its_designs_and_deleting_one_makes_the_email_plain_again(): void
    {
        $form = ContactForm::main();
        $template = $this->template('New message for the team');

        $this->actingAs($this->admin)->put("/admin/contact/forms/{$form->id}/emails", [
            'notify_subject' => $form->notify_subject,
            'notify_body' => $form->notify_body,
            'notify_template_id' => $template->id,
            'autoreply' => '0',
        ])->assertRedirect();
        $this->assertSame($template->id, $form->fresh()->notify_template_id);

        $this->get("/admin/contact/forms/{$form->id}")->assertOk()->assertSee('Edit design');

        $this->delete("/admin/contact/templates/{$template->id}")->assertRedirect('/admin/contact/templates')
            ->assertSessionHas('status', 'Deleted “New message for the team”. The emails that used it are sent plain again, with their own text.');
        $this->assertNull($form->fresh()->notify_template_id);
    }

    public function test_copies_and_new_templates(): void
    {
        $this->actingAs($this->admin)->post('/admin/contact/templates/'.$this->template('Standard')->id.'/copy')->assertRedirect();
        $this->assertSame($this->template('Standard')->html, $this->template('Copy of Standard')->html);

        $this->post('/admin/contact/templates', ['name' => 'Booking confirmation'])->assertRedirect();
        $this->assertStringContainsString('em-sheet', $this->template('Booking confirmation')->html);
    }

    public function test_people_without_contact_rights_cannot_open_or_change_templates(): void
    {
        $member = User::factory()->create();
        $template = $this->template('Standard');

        $this->actingAs($member)->get('/admin/contact/templates')->assertForbidden();
        $this->get("/admin/contact/templates/{$template->id}/preview")->assertForbidden();
        $this->putJson("/admin/contact/templates/{$template->id}/build", ['name' => 'X', 'project' => [], 'html' => '<p>x</p>'])->assertForbidden();
    }

    public function test_a_message_typed_with_tags_in_it_is_not_filled_in(): void
    {
        Mail::fake();
        ContactForm::main()->update(['autoreply' => true, 'autoreply_template_id' => $this->template('Thanks for your message')->id]);

        $this->sendContact(['message' => 'What is [site-name] and [all-fields]?'])->assertRedirect();

        Mail::assertSent(ContactAutoReplyMail::class, fn (ContactAutoReplyMail $mail) => str_contains($mail->render(), 'What is [site-name] and [all-fields]?'));
        $this->assertSame(1, ContactMessage::count());
    }

    public function test_the_logo_is_the_sites_mark_until_one_is_uploaded_in_settings(): void
    {
        $template = $this->template('Thanks for your message');
        $this->actingAs($this->admin);

        $this->assertStringContainsString('src="'.url('/images/email-logo.png').'"', $this->get("/admin/contact/templates/{$template->id}/preview")->getContent());

        config(['app.logo' => 'uploads/logo-abc123.png']);
        $preview = $this->get("/admin/contact/templates/{$template->id}/preview")->getContent();
        $this->assertStringContainsString('src="'.url('/uploads/logo-abc123.png').'"', $preview);
        $this->assertStringNotContainsString('email-logo.png', $preview);
    }
}

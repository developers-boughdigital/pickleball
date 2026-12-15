<?php

namespace Tests\Feature;

use App\Mail\ContactMessageMail;
use App\Models\ContactField;
use App\Models\ContactForm;
use App\Models\ContactMessage;
use App\Models\PageText;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Once;
use RuntimeException;
use Tests\TestCase;

/** /contact: a form built from dashboard fields, saved and emailed to the team. */
class ContactTest extends TestCase
{
    use RefreshDatabase;

    private function send(array $fields, array $extra = [])
    {
        return $this->post('/contact', ['fields' => $fields, ...$extra]);
    }

    private function valid(): array
    {
        return ['name' => 'Megan Clarke', 'email' => 'megan@example.com', 'topic' => 'General question', 'message' => 'Do you list clubs in Tasmania?'];
    }

    public function test_the_page_shows_the_default_fields(): void
    {
        $this->get('/contact')->assertOk()
            ->assertSee('<h1 id="contact-h"', false)
            ->assertSeeInOrder(['Your name', 'Email', 'What’s it about?', 'Message', 'Send message'])
            ->assertSee('Add or claim a club, venue or coach')
            ->assertDontSee('Coming soon');
    }

    public function test_the_side_column_has_quicker_ways_and_its_wording_is_editable(): void
    {
        $this->get('/contact')->assertOk()
            ->assertSeeInOrder(['Quicker ways', 'Claim your club page', 'Report a mistake', 'List yourself as a coach', 'The Dink Circle', 'Melbourne, Victoria'])
            ->assertSee('href="'.route('clubs.home').'"', false)
            ->assertSee('href="'.route('coaches.join').'"', false)
            ->assertSee('We use your details only to reply.')
            ->assertDontSee('mailto:', false);

        // Changed in Content > Pages: the email shows once there is one.
        PageText::create(['page' => 'contact', 'key' => 'org_email', 'value' => 'hello@example.com']);
        Cache::forget('page_texts');
        Once::flush();
        $this->get('/contact')->assertSee('mailto:hello@example.com', false);
    }

    public function test_a_message_is_saved_and_emailed_with_a_reply_to(): void
    {
        Mail::fake();
        ContactForm::main()->update(['recipients' => 'team@example.com, owner@example.com']);

        $this->send($this->valid())->assertRedirect(route('contact').'#form-contact')->assertSessionHas('form_sent', 'contact');
        $this->get('/contact')->assertSee('Thanks, your message is on its way');

        $message = ContactMessage::sole();
        $this->assertSame('Megan Clarke', $message->name);
        $this->assertSame('megan@example.com', $message->email);
        $this->assertNotNull($message->mailed_at);
        $this->assertSame('Do you list clubs in Tasmania?', collect($message->fields)->firstWhere('key', 'message')['value']);

        Mail::assertSent(ContactMessageMail::class, function (ContactMessageMail $mail) {
            $mail->assertSeeInText('What’s it about?')->assertSeeInText('Do you list clubs in Tasmania?')->assertSeeInText('Reply to this email to answer Megan Clarke.')
                ->assertSeeInHtml('Do you list clubs in Tasmania?');

            return $mail->hasTo('team@example.com') && $mail->hasTo('owner@example.com')
                && $mail->hasReplyTo('megan@example.com')
                && $mail->envelope()->subject === 'Contact us: message from Megan Clarke';
        });
    }

    public function test_the_message_is_kept_when_the_email_fails(): void
    {
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Connection refused'));

        $this->send($this->valid())->assertSessionHas('form_sent', 'contact');

        $this->assertSame('Connection refused', ContactMessage::sole()->mail_error);
    }

    public function test_required_fields_and_spam(): void
    {
        Mail::fake();

        $this->send(['name' => '', 'email' => 'not-an-email', 'topic' => 'Made up', 'message' => ''])
            ->assertSessionHasErrors(['fields.name', 'fields.email', 'fields.topic', 'fields.message'], errorBag: 'contact');

        // The hidden trap field: looks sent, but nothing is saved or emailed.
        $this->send($this->valid(), ['website' => 'http://spam.example'])->assertSessionHas('form_sent', 'contact');
        $this->assertSame(0, ContactMessage::count());
        Mail::assertNothingSent();
    }

    public function test_fields_added_and_hidden_in_the_dashboard_change_the_form(): void
    {
        Mail::fake();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole(Role::SUPER_ADMIN));

        $form = ContactForm::main();
        $this->get('/admin/contact/form')->assertRedirect('/admin/contact/forms');
        $this->get("/admin/contact/forms/{$form->id}")->assertOk()->assertSee('[contact-form id=&quot;contact&quot;]', false)->assertSee('Automatic reply to the sender');
        $this->post("/admin/contact/forms/{$form->id}/fields", ['label' => 'Phone number', 'type' => 'phone', 'required' => '1', 'active' => '1'])->assertRedirect();
        $this->post("/admin/contact/forms/{$form->id}/fields", ['label' => 'Your state', 'type' => 'select', 'options_text' => "VIC\nNSW", 'active' => '1'])->assertRedirect();
        $topic = ContactField::where('key', 'topic')->first();
        $this->put("/admin/contact/fields/{$topic->id}", ['label' => 'Topic', 'type' => 'select', 'options_text' => 'General question', 'active' => '0'])->assertRedirect();
        auth()->logout();

        $this->get('/contact')->assertSee('Phone number')->assertSee('Your state')->assertDontSee('What’s it about?');

        $this->send(['name' => 'Sam', 'email' => 'sam@example.com', 'message' => 'Hello there', 'your_state' => 'VIC'])
            ->assertSessionHasErrors('fields.phone_number', errorBag: 'contact');
        $this->send(['name' => 'Sam', 'email' => 'sam@example.com', 'message' => 'Hello there', 'phone_number' => '0400 000 000', 'your_state' => 'VIC'])
            ->assertSessionHas('form_sent', 'contact');

        // Removing a field later doesn't change messages already sent.
        ContactField::where('key', 'phone_number')->delete();
        $this->assertSame('0400 000 000', collect(ContactMessage::sole()->fields)->firstWhere('label', 'Phone number')['value']);
    }

    public function test_the_inbox_needs_permission_and_marks_messages_read(): void
    {
        Mail::fake();
        $this->send($this->valid());
        $message = ContactMessage::sole();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole('Editor'))->get('/admin/contact')->assertForbidden();

        $this->actingAs(User::factory()->create()->assignRole(Role::SUPER_ADMIN));
        $this->get('/admin/contact')->assertOk()->assertSee('Megan Clarke');
        $this->get("/admin/contact/messages/{$message->id}")->assertOk()->assertSee('Do you list clubs in Tasmania?')->assertSee('mailto:megan@example.com', false);
        $this->assertNotNull($message->fresh()->read_at);
    }

    public function test_mail_settings_save_without_showing_the_password(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->create()->assignRole(Role::SUPER_ADMIN));

        $this->put('/admin/contact/mail', [
            'mail_mailer' => 'smtp', 'mail_host' => 'smtp.example.com', 'mail_port' => '587', 'mail_username' => 'site', 'mail_password' => 'super-secret-pass',
            'mail_from_address' => 'hello@example.com',
        ])->assertRedirect();

        $this->assertSame('smtp.example.com', Setting::find('mail_host')->value);
        $this->assertNotSame('super-secret-pass', Setting::find('mail_password')->value); // encrypted
        Setting::applyToConfig();
        $this->assertSame('super-secret-pass', config('mail.mailers.smtp.password'));
        $this->get('/admin/contact/email')->assertOk()->assertDontSee('super-secret-pass')->assertSee('Saved. Leave blank to keep it');

        // Blank goes back to the .env value; a blank password keeps the saved one.
        $this->put('/admin/contact/mail', ['mail_mailer' => 'smtp', 'mail_host' => 'smtp.example.com', 'mail_port' => '587'])->assertRedirect();
        $this->assertNull(Setting::find('mail_from_address'));
        $this->assertNotNull(Setting::find('mail_password'));
    }
}

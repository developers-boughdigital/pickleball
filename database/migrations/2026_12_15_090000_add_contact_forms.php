<?php

use App\Models\ContactForm;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * More than one form, like WordPress: each has its own fields, who gets its emails, the
 * wording of those emails and an optional automatic reply. Any form can be put on a page
 * with its shortcode, [contact-form id="..."]. The form that was there becomes "Contact us"
 * (id "contact") and keeps its fields, its messages and the addresses it already sent to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_forms', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique(); // the shortcode's id; set once from the name
            $table->string('name', 120);
            $table->text('recipients')->nullable(); // comma separated; blank means the site's From address
            $table->string('notify_subject', 200);
            $table->text('notify_body');
            $table->boolean('autoreply')->default(false);
            $table->string('autoreply_subject', 200)->nullable();
            $table->text('autoreply_body')->nullable();
            $table->string('button_label', 60)->nullable();
            $table->string('success_title', 160)->nullable();
            $table->string('success_text', 500)->nullable();
            $table->timestamps();
        });

        $now = now();
        $mainId = DB::table('contact_forms')->insertGetId([
            'key' => ContactForm::MAIN,
            'name' => 'Contact us',
            'recipients' => DB::table('settings')->where('key', 'contact_recipients')->value('value'),
            ...ContactForm::defaultEmails(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        Schema::table('contact_fields', function (Blueprint $table) {
            $table->foreignId('contact_form_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });
        DB::table('contact_fields')->update(['contact_form_id' => $mainId]);
        Schema::table('contact_fields', function (Blueprint $table) {
            // Field names only need to differ within a form.
            $table->dropUnique(['key']);
            $table->unique(['contact_form_id', 'key']);
        });

        Schema::table('contact_messages', function (Blueprint $table) {
            // A message outlives its form: deleting the form leaves its messages in the inbox.
            $table->foreignId('contact_form_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('page', 500)->nullable()->after('email'); // the address it was sent from
        });
        DB::table('contact_messages')->update(['contact_form_id' => $mainId]);

        DB::table('settings')->where('key', 'contact_recipients')->delete();
    }

    public function down(): void
    {
        $main = DB::table('contact_forms')->where('key', ContactForm::MAIN)->first();
        if ($main?->recipients) {
            DB::table('settings')->updateOrInsert(['key' => 'contact_recipients'], ['value' => $main->recipients]);
        }

        // Only the main form's fields fit the old one-form table.
        DB::table('contact_fields')->where('contact_form_id', '!=', $main?->id ?? 0)->delete();

        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contact_form_id');
            $table->dropColumn('page');
        });
        Schema::table('contact_fields', function (Blueprint $table) {
            $table->dropUnique(['contact_form_id', 'key']);
            $table->dropConstrainedForeignId('contact_form_id');
            $table->unique('key');
        });
        Schema::dropIfExists('contact_forms');
    }
};

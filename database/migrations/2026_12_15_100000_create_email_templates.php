<?php

use App\Models\EmailTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Email templates made in the email builder (Contact > Email templates). A form's email to the
 * team and its automatic reply can each use one; without one they stay plain, as before.
 * Three ready-made templates are added to start from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('preheader', 200)->nullable(); // the grey line inboxes show after the subject
            $table->longText('html');
            $table->longText('css')->nullable();
            $table->longText('project')->nullable(); // GrapesJS project data, to reopen the builder
            $table->timestamps();
        });

        Schema::table('contact_forms', function (Blueprint $table) {
            // Deleting a template sends its forms' emails plain again.
            $table->foreignId('notify_template_id')->nullable()->after('notify_body')->constrained('email_templates')->nullOnDelete();
            $table->foreignId('autoreply_template_id')->nullable()->after('autoreply_body')->constrained('email_templates')->nullOnDelete();
        });

        $now = now();
        foreach (EmailTemplate::starters() as $starter) {
            DB::table('email_templates')->insert([...$starter, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::table('contact_forms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('notify_template_id');
            $table->dropConstrainedForeignId('autoreply_template_id');
        });
        Schema::dropIfExists('email_templates');
    }
};

<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The contact page: the form's fields (edited in the dashboard) and every message sent
 * through it. Messages are kept even when the email goes out, so nothing is lost if the
 * mail server is down; the dashboard shows which ones failed and can send them again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_fields', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique(); // the input name; set once from the label
            $table->string('label', 120);
            $table->string('type', 20)->default('text'); // ContactField::TYPES
            $table->json('options')->nullable(); // choices for a dropdown
            $table->string('placeholder', 200)->nullable();
            $table->string('help', 300)->nullable();
            $table->boolean('required')->default(false);
            $table->boolean('half')->default(false); // half width on big screens
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            // What was sent, with each field's label at the time, so editing the form later
            // doesn't change old messages: [{key, label, type, value}].
            $table->json('fields');
            $table->string('name')->nullable();
            $table->string('email')->nullable(); // reply-to
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('mailed_at')->nullable();
            $table->text('mail_error')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        $now = now();
        $topics = ['General question', 'Report a mistake on a listing', 'Add or claim a club, venue or coach', 'Gear and paddles', 'Partnerships and advertising', 'Something else'];
        $fields = [
            ['key' => 'name', 'label' => 'Your name', 'type' => 'text', 'options' => null, 'placeholder' => null, 'help' => null, 'required' => true, 'half' => true, 'position' => 1],
            ['key' => 'email', 'label' => 'Email', 'type' => 'email', 'options' => null, 'placeholder' => 'you@example.com', 'help' => 'We reply to this address.', 'required' => true, 'half' => true, 'position' => 2],
            ['key' => 'topic', 'label' => 'What’s it about?', 'type' => 'select', 'options' => json_encode($topics), 'placeholder' => null, 'help' => null, 'required' => true, 'half' => false, 'position' => 3],
            ['key' => 'message', 'label' => 'Message', 'type' => 'textarea', 'options' => null, 'placeholder' => null, 'help' => null, 'required' => true, 'half' => false, 'position' => 4],
        ];
        DB::table('contact_fields')->insert(array_map(fn (array $row) => [...$row, 'active' => true, 'created_at' => $now, 'updated_at' => $now], $fields));

        // A site that's already set up gets the Contact permissions now (Platform admin straight away).
        if (Schema::hasTable('roles') && DB::table('roles')->exists()) {
            (new RolesAndPermissionsSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('contact_fields');
    }
};

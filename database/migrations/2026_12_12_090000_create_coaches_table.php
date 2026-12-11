<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Coaches, from the client's coaches sheet or signed up on the site. A coach who signs up
// gets an account (user_id) and runs their own profile from the coach dashboard.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coaches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('ref', 20)->unique(); // the sheet's Coach ID, K0001
            $table->string('slug')->unique();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete(); // one profile per account

            $table->string('first_name', 100);
            $table->string('last_name', 100)->nullable(); // two rows in the sheet have none
            $table->string('suburb', 100)->nullable(); // home suburb
            $table->string('state', 3)->nullable();
            $table->string('council', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->text('areas')->nullable(); // suburbs or areas covered, as written

            $table->string('accreditation', 20)->nullable(); // pa1, pa2, international, tennis, unaccredited
            $table->date('accreditation_expiry')->nullable();
            $table->json('levels')->nullable(); // the Teaches: columns, as Club::LEVELS codes
            $table->text('specialties')->nullable();
            $table->text('lesson_types')->nullable();
            $table->unsignedInteger('rate_cents')->nullable(); // per hour
            $table->unsignedInteger('group_rate_cents')->nullable(); // per player
            $table->text('bio')->nullable();
            $table->string('photo')->nullable(); // a path under public/, or the sheet's link

            // Children's safety: juniors only show once a Working With Children Check is sighted.
            // The number and expiry are for platform admins only.
            $table->boolean('coaches_juniors')->nullable();
            $table->string('wwcc_number', 40)->nullable();
            $table->date('wwcc_expiry')->nullable();
            $table->boolean('wwcc_sighted')->nullable(); // null is unknown

            $table->string('email')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('website')->nullable();

            // Nobody is published without saying yes. Signing up on the site is a yes.
            $table->string('consent', 12)->default('not_asked'); // not_asked, yes or no
            $table->date('consent_at')->nullable();

            $table->string('source_type', 100)->nullable();
            $table->text('source_url')->nullable();
            $table->date('checked_at')->nullable();
            $table->string('checked_by', 100)->nullable();
            $table->string('record_status', 20)->default('to_check');
            $table->text('notes')->nullable(); // staff only
            $table->string('status', 12)->default('draft'); // draft, pending (signed up, waiting for review), published or hidden

            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'state']);
        });

        Schema::create('coach_venue', function (Blueprint $table) {
            $table->foreignUuid('coach_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('venue_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['coach_id', 'venue_id']);
        });

        // A site that's already set up gets the Coaches permissions now (Platform admin straight away).
        if (Schema::hasTable('roles') && DB::table('roles')->exists()) {
            (new RolesAndPermissionsSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_venue');
        Schema::dropIfExists('coaches');
    }
};

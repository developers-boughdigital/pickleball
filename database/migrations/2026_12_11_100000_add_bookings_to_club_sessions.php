<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Sessions get the columns of the client's sessions sheet, and players book them here
// instead of on the club's own website.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('club_sessions', function (Blueprint $table) {
            $table->string('ref', 20)->nullable()->unique()->after('id'); // the sheet's Session ID, S0019
            $table->string('frequency', 12)->default('weekly')->after('ends_at'); // weekly, fortnightly or monthly
            $table->unsignedTinyInteger('week_of_month')->nullable()->after('frequency'); // monthly only: 1 to 4, 5 is the last
            $table->date('valid_from')->nullable()->after('week_of_month'); // a season's first day, and where fortnights count from
            $table->date('valid_to')->nullable()->after('valid_from');
            $table->boolean('members_only')->default(false)->after('capacity');
            $table->string('source_url')->nullable()->after('notes'); // where the details were checked
            $table->date('checked_on')->nullable()->after('source_url');
            $table->string('checked_by', 120)->nullable()->after('checked_on');
        });

        Schema::create('session_bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('club_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('date'); // which week's session
            $table->string('status', 12); // booked, waitlist or cancelled
            $table->timestamp('queued_at')->nullable(); // waitlist order
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            // One row per player per session date: booking again reuses it, so nobody is in twice.
            $table->unique(['club_session_id', 'date', 'user_id']);
            $table->index(['club_session_id', 'date', 'status']);
        });

        // A site that's already set up gets the Sessions permissions now (Platform admin straight away).
        if (Schema::hasTable('roles') && DB::table('roles')->exists()) {
            (new RolesAndPermissionsSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('session_bookings');

        Schema::table('club_sessions', function (Blueprint $table) {
            $table->dropUnique(['ref']);
            $table->dropColumn(['ref', 'frequency', 'week_of_month', 'valid_from', 'valid_to', 'members_only', 'source_url', 'checked_on', 'checked_by']);
        });
    }
};

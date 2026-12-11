<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Players book lessons with a coach on the coach's profile. The coach (or our team) sets the
// weekly times they teach, the calendar offers the free lesson slots in those times, and a
// booking takes the slot so nobody else can book it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coaches', function (Blueprint $table) {
            $table->unsignedSmallInteger('lesson_minutes')->default(60)->after('group_rate_cents'); // how long one booked lesson is
        });

        Schema::create('coach_availabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('coach_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday'); // 0 Sunday to 6 Saturday, as Carbon counts
            $table->time('starts_at');
            $table->time('ends_at');
            $table->foreignUuid('venue_id')->nullable()->constrained()->nullOnDelete(); // where, if it's always the same place
            $table->timestamps();

            $table->index(['coach_id', 'weekday']);
        });

        Schema::create('coach_bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('coach_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete(); // the player
            $table->date('date');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->foreignUuid('venue_id')->nullable()->constrained()->nullOnDelete();
            $table->string('lesson', 12)->default('private'); // private or group
            $table->unsignedTinyInteger('players')->default(1);
            $table->text('message')->nullable(); // the player's level, goals, anything the coach should know
            $table->string('status', 12)->default('booked'); // booked or cancelled
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancelled_by', 12)->nullable(); // player, coach or staff
            $table->timestamps();

            $table->index(['coach_id', 'date', 'status']);
            $table->index(['user_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coach_bookings');
        Schema::dropIfExists('coach_availabilities');

        Schema::table('coaches', function (Blueprint $table) {
            $table->dropColumn('lesson_minutes');
        });
    }
};

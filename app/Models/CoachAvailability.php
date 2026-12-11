<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A time a coach teaches every week, like Saturdays 8am to 12pm. Lessons are booked inside it. */
class CoachAvailability extends Model
{
    /** Carbon's numbering, Monday first as Australians read a week. */
    public const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday'];

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    public function coach(): BelongsTo
    {
        return $this->belongsTo(Coach::class);
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function startMinute(): int
    {
        return CoachBooking::minutes($this->starts_at);
    }

    public function endMinute(): int
    {
        return CoachBooking::minutes($this->ends_at);
    }

    /** "Saturday 8am to 12pm" */
    public function label(): string
    {
        return self::WEEKDAYS[$this->weekday].' '.ClubSession::clock($this->startMinute()).' to '.ClubSession::clock($this->endMinute());
    }
}

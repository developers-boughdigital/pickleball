<?php

namespace App\Support\Coaches;

use App\Models\Coach;
use App\Models\CoachAvailability;
use App\Models\CoachBooking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The weekly times a coach teaches, from the form on the coach dashboard or the admin's coach
 * page. Saving replaces them all; lessons already booked stay booked.
 */
class Availability
{
    public const MAX_TIMES = 28;

    /** @return array{lesson_minutes: int, times: list<array{weekday: int, starts_at: string, ends_at: string, venue_id: ?string}>} */
    public static function validate(Request $request, Coach $coach): array
    {
        // Every row is checked as sent, so an error's index matches the row the form shows again.
        $times = array_values(array_filter((array) $request->input('times', []), 'is_array'));

        $validator = Validator::make(['lesson_minutes' => $request->input('lesson_minutes'), 'times' => $times], [
            'lesson_minutes' => ['required', 'integer', Rule::in(array_keys(Coach::LESSON_LENGTHS))],
            'times' => ['array', 'max:'.self::MAX_TIMES],
            'times.*.weekday' => ['required', 'integer', Rule::in(array_keys(CoachAvailability::WEEKDAYS))],
            'times.*.starts_at' => ['required', 'date_format:H:i'],
            'times.*.ends_at' => ['required', 'date_format:H:i'],
            'times.*.venue_id' => ['nullable', Rule::in($coach->venues()->pluck('venues.id')->all())],
        ], [
            'times.*.starts_at.required' => 'Add a start time.',
            'times.*.ends_at.required' => 'Add an end time.',
            'times.*.venue_id.in' => 'Pick one of the venues you coach at.',
        ], [
            'lesson_minutes' => 'Lesson length',
            'times.*.starts_at' => 'Start',
            'times.*.ends_at' => 'End',
        ]);

        // Then each row whose day and times are filled in properly: long enough for a lesson,
        // and not overlapping an earlier row on the same day.
        $validator->after(function ($validator) use ($times) {
            $errors = $validator->errors();
            $length = (int) ($errors->has('lesson_minutes') ? 0 : $validator->getData()['lesson_minutes']);
            $checked = [];
            foreach ($times as $i => $row) {
                if ($errors->hasAny(["times.$i.weekday", "times.$i.starts_at", "times.$i.ends_at"])) {
                    continue;
                }
                $start = CoachBooking::minutes($row['starts_at']);
                $end = CoachBooking::minutes($row['ends_at']);
                if ($end <= $start || $end - $start < $length) {
                    $errors->add("times.$i.ends_at", $end <= $start
                        ? 'The end has to be after the start.'
                        : 'This is shorter than one lesson ('.Coach::LESSON_LENGTHS[$length].').');

                    continue;
                }
                foreach ($checked as [$weekday, $otherStart, $otherEnd]) {
                    if ($weekday === (int) $row['weekday'] && $start < $otherEnd && $end > $otherStart) {
                        $errors->add("times.$i.starts_at", 'This overlaps another time on the same day.');

                        continue 2;
                    }
                }
                $checked[] = [(int) $row['weekday'], $start, $end];
            }
        });

        try {
            $validator->validate();
        } catch (ValidationException $error) {
            // Back to the lesson times, not the top of the page.
            throw $error->redirectTo(url()->previous().'#lesson-times');
        }

        return [
            'lesson_minutes' => (int) $request->input('lesson_minutes'),
            'times' => array_map(fn (array $row) => [
                'weekday' => (int) $row['weekday'],
                'starts_at' => $row['starts_at'],
                'ends_at' => $row['ends_at'],
                'venue_id' => ($row['venue_id'] ?? null) ?: null,
            ], $times),
        ];
    }

    /** @param  array{lesson_minutes: int, times: list<array>}  $data */
    public static function save(Coach $coach, array $data): void
    {
        DB::transaction(function () use ($coach, $data) {
            $coach->forceFill(['lesson_minutes' => $data['lesson_minutes']])->save();
            $coach->availabilities()->delete();
            $coach->availabilities()->createMany($data['times']);
        });
        $coach->unsetRelation('availabilities');
    }

    /** "Saturday 8am to 12pm at Kariong, Sunday 9am to 11am" for the activity log. */
    public static function summary(Coach $coach): string
    {
        return $coach->availabilities()->with('venue:id,name')->get()
            ->map(fn (CoachAvailability $time) => $time->label().($time->venue ? " at {$time->venue->name}" : ''))
            ->implode(', ') ?: 'none';
    }
}

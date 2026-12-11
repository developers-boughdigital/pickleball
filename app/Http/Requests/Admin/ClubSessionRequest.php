<?php

namespace App\Http\Requests\Admin;

use App\Models\Club;
use App\Models\ClubSession;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A session's fields, from the club page (the club is in the address) or from the Sessions
 * page (the club is picked in the form).
 */
class ClubSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // routes check the permission
    }

    public function club(): ?Club
    {
        return $this->route('club') ?? Club::find($this->input('club_id'));
    }

    public function rules(): array
    {
        $club = $this->club();
        $session = $this->route('session');

        return [
            'club_id' => [$this->route('club') ? 'prohibited' : 'required', Rule::exists('clubs', 'id')],
            // Only the club's own venues.
            'venue_id' => ['required', Rule::in($club ? $club->venues()->pluck('venues.id') : [])],
            'ref' => ['nullable', 'string', 'max:20', 'alpha_dash', Rule::unique('club_sessions', 'ref')->ignore($session)],
            'weekday' => ['required', 'integer', Rule::in(array_keys(ClubSession::WEEKDAYS))],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'frequency' => ['nullable', Rule::in(array_keys(ClubSession::FREQUENCIES))], // blank is weekly
            'week_of_month' => ['nullable', 'required_if:frequency,monthly', Rule::in(array_keys(ClubSession::WEEKS_OF_MONTH))],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
            'name' => ['nullable', 'string', 'max:80'],
            'setting' => ['nullable', Rule::in(array_keys(ClubSession::SETTINGS))],
            'levels' => ['nullable', 'array'],
            'levels.*' => [Rule::in(array_keys(Club::LEVELS))],
            'dupr_min' => ['nullable', 'numeric', 'between:1,8'],
            'dupr_max' => ['nullable', 'numeric', 'between:1,8', 'gte:dupr_min'],
            'casual' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'member' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'members_only' => ['boolean'],
            'booking_url' => ['nullable', 'url:http,https', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'source_url' => ['nullable', 'url:http,https', 'max:255'],
            'checked_on' => ['nullable', 'date'],
            'checked_by' => ['nullable', 'string', 'max:120'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'venue_id.in' => 'Pick one of the club’s venues. Link the venue to the club first if it isn’t listed.',
            'ends_at.after' => 'The session has to end after it starts.',
            'week_of_month.required_if' => 'Pick which week of the month a monthly session is on.',
            'ref.unique' => 'Another session already has that session ID.',
        ];
    }

    public function attributes(): array
    {
        return [
            'club_id' => 'club', 'venue_id' => 'venue', 'ref' => 'session ID', 'starts_at' => 'start time', 'ends_at' => 'end time',
            'casual' => 'casual price', 'member' => 'member price', 'capacity' => 'places', 'valid_from' => 'first date', 'valid_to' => 'last date',
            'source_url' => 'source link', 'checked_on' => 'date checked',
        ];
    }

    /** The columns to save. */
    public function attributesToSave(): array
    {
        $data = $this->validated();
        // Typed in dollars, stored in cents.
        $cents = fn ($dollars) => $dollars === null || $dollars === '' ? null : (int) round($dollars * 100);

        return [
            ...collect($data)->except(['casual', 'member', 'levels', 'club_id', 'ref', 'frequency', 'week_of_month'])->all(),
            ...($this->route('club') ? [] : ['club_id' => $data['club_id']]),
            // The club page's form has no session ID: leave the imported one alone.
            ...($this->has('ref') ? ['ref' => filled($data['ref'] ?? null) ? strtoupper($data['ref']) : null] : []),
            ...(filled($data['frequency'] ?? null) ? [
                'frequency' => $data['frequency'],
                'week_of_month' => $data['frequency'] === 'monthly' ? (int) $data['week_of_month'] : null,
            ] : []),
            // Every level ticked is stored as null, same as none.
            'levels' => count($data['levels'] ?? []) === count(Club::LEVELS) ? null : (array_values($data['levels'] ?? []) ?: null),
            'casual_cents' => $cents($data['casual'] ?? null),
            'member_cents' => $cents($data['member'] ?? null),
            'members_only' => $this->boolean('members_only'),
            'is_active' => $this->boolean('is_active', true),
        ];
    }
}

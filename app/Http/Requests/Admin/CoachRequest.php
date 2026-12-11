<?php

namespace App\Http\Requests\Admin;

use App\Models\Club;
use App\Models\Coach;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * One set of rules for a coach: the admin form uses all of them, the sign-up form and the
 * coach's own dashboard use profileFields(), and the import runs rows through fields().
 */
class CoachRequest extends FormRequest
{
    /** Typed in dollars => kept in cents. */
    public const MONEY = ['rate' => 'rate_cents', 'group_rate' => 'group_rate_cents'];

    /** What a coach can change about themselves. Checks, consent and publishing stay with us. */
    public static function profileFields(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'suburb' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', Rule::in(Coach::STATES)],
            'areas' => ['nullable', 'string', 'max:1000'],
            'accreditation' => ['nullable', Rule::in(array_keys(Coach::ACCREDITATIONS))],
            'accreditation_expiry' => ['nullable', 'date'],
            'levels' => ['nullable', 'array'],
            'levels.*' => ['distinct', Rule::in(array_keys(Club::LEVELS))],
            'specialties' => ['nullable', 'string', 'max:1000'],
            'lesson_types' => ['nullable', 'string', 'max:1000'],
            'rate_cents' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'group_rate_cents' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'coaches_juniors' => ['nullable', 'boolean'],
            'wwcc_number' => ['nullable', 'string', 'max:40'],
            'wwcc_expiry' => ['nullable', 'date'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
        ];
    }

    public static function fields(?Coach $coach = null): array
    {
        return [
            ...static::profileFields(),
            'ref' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/', Rule::unique('coaches')->ignore($coach)],
            'council' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            // A link from the sheet; uploads come through the photo field instead.
            'photo' => ['nullable', 'string', 'max:500'],
            'wwcc_sighted' => ['nullable', 'boolean'],
            'consent' => ['required', Rule::in(array_keys(Coach::CONSENTS))],
            'consent_at' => ['nullable', 'date'],
            'source_type' => ['nullable', 'string', 'max:100'],
            'source_url' => ['nullable', 'string', 'max:2000'],
            'checked_at' => ['nullable', 'date'],
            'checked_by' => ['nullable', 'string', 'max:100'],
            'record_status' => ['required', Rule::in(array_keys(Coach::RECORD_STATUSES))],
            'notes' => ['nullable', 'string', 'max:10000'],
            'status' => ['required', Rule::in(array_keys(Coach::STATUSES))],
        ];
    }

    public static function labels(): array
    {
        return [
            'ref' => 'Coach ID', 'first_name' => 'First name', 'last_name' => 'Last name', 'suburb' => 'Home suburb', 'state' => 'State',
            'council' => 'Council (LGA)', 'city' => 'City or region', 'areas' => 'Suburbs or areas covered',
            'accreditation' => 'Accreditation', 'accreditation_expiry' => 'Accreditation expiry', 'levels' => 'Levels', 'levels.*' => 'Level',
            'specialties' => 'Specialties', 'lesson_types' => 'Lesson types', 'rate_cents' => 'Rate from (per hour)', 'group_rate_cents' => 'Group rate (per player)',
            'rate' => 'Rate from (per hour)', 'group_rate' => 'Group rate (per player)',
            'bio' => 'Bio', 'photo' => 'Photo link', 'coaches_juniors' => 'Coaches juniors', 'wwcc_number' => 'Working With Children Check number',
            'wwcc_expiry' => 'Working With Children Check expiry', 'wwcc_sighted' => 'WWCC sighted', 'email' => 'Contact email', 'phone' => 'Phone',
            'website' => 'Website', 'consent' => 'Consent to be listed', 'consent_at' => 'Consent date', 'source_type' => 'Source type',
            'source_url' => 'Source URL', 'checked_at' => 'Date checked', 'checked_by' => 'Checked by', 'record_status' => 'Record status',
            'notes' => 'Notes', 'status' => 'Status',
        ];
    }

    /** Form input to columns: dollars to cents, an unticked level list to none. */
    public static function prepare(array $input): array
    {
        foreach (self::MONEY as $field => $column) {
            if (array_key_exists($field, $input)) {
                $dollars = $input[$field];
                $input[$column] = is_numeric($dollars) ? (int) round($dollars * 100) : ($dollars ?: null);
                unset($input[$field]);
            }
        }
        if (array_key_exists('levels', $input) || array_key_exists('levels_sent', $input)) {
            $input['levels'] = array_values(array_filter((array) ($input['levels'] ?? []))) ?: null;
        }
        if (isset($input['ref'])) {
            $input['ref'] = Str::upper(trim($input['ref'])) ?: null;
        }

        return Arr::except($input, ['levels_sent']);
    }

    public function rules(): array
    {
        return [
            ...static::fields($this->route('coach')),
            // Venue IDs, typed as "V0411, V0502".
            'venue_refs' => ['nullable', 'array'],
            'venue_refs.*' => ['string', 'distinct', Rule::exists('venues', 'ref')->withoutTrashed()],
        ];
    }

    public function attributes(): array
    {
        return [...static::labels(), 'venue_refs.*' => 'Venue ID'];
    }

    public function messages(): array
    {
        return ['venue_refs.*.exists' => 'There is no venue :input.'];
    }

    protected function prepareForValidation(): void
    {
        $this->replace([
            ...static::prepare($this->all()),
            'venue_refs' => Str::of((string) $this->input('venue_refs_text'))->explode(',')->map(fn ($ref) => Str::upper(trim($ref)))->filter()->values()->all(),
        ]);
    }

    /** The coach's columns, without the venue links. */
    public function coachData(): array
    {
        return Arr::except($this->validated(), ['venue_refs']);
    }
}

<?php

namespace App\Support\Coaches;

use App\Http\Requests\Admin\CoachRequest;
use App\Models\Club;
use App\Models\Coach;
use App\Models\Venue;
use App\Support\Concerns\ReadsSheetCells;
use App\Support\DirectorySpreadsheet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Coaches to and from the client's coaches sheet (.xlsx or .csv), column for column, so the
 * sheet they keep imports as it is and an export can be edited and imported again.
 */
class CoachSheet
{
    use ReadsSheetCells;

    public const COLUMNS = [
        'Coach ID', 'First name', 'Last name', 'Home suburb', 'State', 'Suburbs or areas covered', 'Venue IDs', 'Accreditation',
        'Accreditation expiry', 'Teaches: New', 'Teaches: Beginner', 'Teaches: Intermediate', 'Teaches: Advanced', 'Teaches: Open',
        'Specialties', 'Lesson types', 'Rate from (AUD per hour)', 'Coaches juniors', 'WWCC sighted', 'WWCC expiry', 'Contact email',
        'Phone', 'Website', 'Consent to be listed', 'Consent date', 'Source type', 'Source URL', 'Date checked', 'Checked by',
        'Record status', 'Notes', 'Council (LGA)', 'City or region', 'Bio (our words, 40–80 words)', 'Photo link (with permission)',
        'Group rate (AUD per player)', 'Ready to publish', 'Why not ready',
    ];

    /** Lower-cased header without its bracketed note => column. */
    private const CELLS = [
        'home suburb' => 'suburb', 'suburbs or areas covered' => 'areas', 'specialties' => 'specialties', 'lesson types' => 'lesson_types',
        'contact email' => 'email', 'phone' => 'phone', 'source type' => 'source_type', 'source url' => 'source_url',
        'checked by' => 'checked_by', 'notes' => 'notes', 'council' => 'council', 'city or region' => 'city', 'bio' => 'bio',
        'photo link' => 'photo', 'first name' => 'first_name', 'last name' => 'last_name',
    ];

    private const DATES = ['accreditation expiry' => 'accreditation_expiry', 'wwcc expiry' => 'wwcc_expiry', 'consent date' => 'consent_at', 'date checked' => 'checked_at'];

    /** Our checks and notes. A coach who runs their own profile keeps their words; an import only changes these. */
    private const OURS = ['ref', 'council', 'city', 'wwcc_sighted', 'consent', 'consent_at', 'source_type', 'source_url', 'checked_at', 'checked_by', 'record_status', 'notes', 'status'];

    /**
     * Rows whose Coach ID is already here update that coach; new IDs (or none) add one. A coach
     * listed twice, in the file or already here under another ID, is a duplicate and is skipped.
     * Nobody goes live without their consent, whatever "Ready to publish" says.
     *
     * @return array{created: int, updated: int, duplicates: list<string>, errors: list<string>, notes: list<string>}
     */
    public function import(string $path, string $extension): array
    {
        $rows = DirectorySpreadsheet::rows($path, $extension, 'Coaches');
        $headers = $this->headers($rows);
        $result = ['created' => 0, 'updated' => 0, 'duplicates' => [], 'errors' => [], 'notes' => []];

        $venues = Venue::query()->whereNotNull('ref')->get(['id', 'ref'])->keyBy(fn (Venue $venue) => Str::upper($venue->ref));
        // Everyone here, deleted ones too, by name and state: a second copy must not slip in under a new ID.
        $known = Coach::withTrashed()->get()->filter(fn (Coach $coach) => $coach->identity())->keyBy(fn (Coach $coach) => $coach->identity());
        $refsSeen = [];
        $namesSeen = [];

        DB::transaction(function () use ($rows, $headers, $venues, $known, &$refsSeen, &$namesSeen, &$result) {
            for ($line = 2; $rows->valid(); $rows->next(), $line++) {
                $row = DirectorySpreadsheet::combine($headers, $rows->current());
                $cell = fn (string $header) => Str::squish($this->text($row[$header] ?? ''));
                if (implode('', array_map(fn ($value) => trim($this->text($value)), $row)) === '') {
                    continue;
                }

                $ref = Str::upper($cell('coach id')) ?: null;
                $label = 'Row '.$line.' ('.($ref ?? trim($cell('first name').' '.$cell('last name'))).')';

                try {
                    $fields = $this->fields($row, $cell);
                    $venueIds = $this->venueIds($row, $cell, $venues, $label, $result);
                } catch (RuntimeException $problem) {
                    $result['errors'][] = "{$label}: {$problem->getMessage()}";

                    continue;
                }

                $coach = $ref ? Coach::withTrashed()->whereRaw('upper(ref) = ?', [$ref])->first() : null;
                $identity = (new Coach(['first_name' => $fields['first_name'] ?? $coach?->first_name, 'last_name' => array_key_exists('last_name', $fields) ? $fields['last_name'] : $coach?->last_name, 'state' => array_key_exists('state', $fields) ? $fields['state'] : $coach?->state]))->identity();
                $twin = $known[$identity] ?? null;

                $duplicate = match (true) {
                    $ref && isset($refsSeen[$ref]) => "the Coach ID {$ref} is already on row {$refsSeen[$ref]}",
                    $identity && isset($namesSeen[$identity]) => '“'.trim(($fields['first_name'] ?? '').' '.($fields['last_name'] ?? '')).'” in the same state is already on row '.$namesSeen[$identity],
                    $twin && $twin->id !== $coach?->id => '“'.$twin->name().'” is already listed as '.$twin->ref.($twin->trashed() ? ', in the deleted coaches' : '').'. To update them, use that ID',
                    default => null,
                };
                if ($duplicate) {
                    $result['duplicates'][] = "{$label}: {$duplicate}.";

                    continue;
                }
                $ref && $refsSeen[$ref] = $line;
                $identity && $namesSeen[$identity] = $line;

                $coach ??= new Coach;
                $fields = $this->merge($coach, $fields, $ref, $label, $result);

                $data = [...Arr::only($coach->attributesToArray(), array_keys(CoachRequest::fields())), ...$fields];
                $rules = CoachRequest::fields($coach->exists ? $coach : null);
                $validator = Validator::make($data, Arr::only($rules, [...array_keys($fields), 'first_name', 'consent', 'record_status', 'status', 'levels.*']), [], CoachRequest::labels());
                if ($validator->fails()) {
                    $result['errors'][] = "{$label}: ".implode(' ', $validator->errors()->all());

                    continue;
                }

                $isNew = ! $coach->exists;
                $coach->fill($fields);
                if ($coach->trashed()) {
                    $coach->restore();
                }
                $changed = $isNew || $coach->isDirty();
                $coach->save();
                if ($venueIds !== null && array_filter($coach->venues()->sync($venueIds))) {
                    $changed = true;
                }

                if (($fields['status'] ?? null) === 'published' && $coach->status !== 'published') {
                    $result['notes'][] = "{$label}: marked ready to publish, but kept off the site: ".Str::lcfirst(implode(' ', $coach->publishBlockers()));
                }

                $isNew ? $result['created']++ : ($changed && $result['updated']++);
                $identity && $known[$identity] = $coach;
            }
        });

        return $result;
    }

    /** Every coach, or those matching the admin filters, in the same columns. */
    public function export(Builder $coaches, string $format): void
    {
        $coaches->with('venues:id,ref');

        DirectorySpreadsheet::write($format, self::COLUMNS, function (callable $add) use ($coaches) {
            foreach ($coaches->lazyById(200) as $coach) {
                $add($this->exportRow($coach));
            }
        }, 'Coaches');
    }

    public static function template(string $format): void
    {
        DirectorySpreadsheet::write($format, self::COLUMNS, fn () => null, 'Coaches');
    }

    /**
     * The row's values, for the columns the file has. A coach who runs their own profile keeps
     * their words, and a sheet that still says "Not asked" never takes back a yes.
     */
    private function merge(Coach $coach, array $fields, ?string $ref, string $label, array &$result): array
    {
        $fields['ref'] = $ref ?? $coach->ref;
        if ($coach->user_id) {
            $kept = array_diff(array_keys($fields), self::OURS);
            $fields = Arr::only($fields, self::OURS);
            $kept && $result['notes'][] = "{$label}: {$coach->name()} runs their own profile, so only our checks and notes were updated.";
        }
        if (($fields['consent'] ?? null) === 'not_asked' && $coach->exists && $coach->consent !== 'not_asked') {
            unset($fields['consent'], $fields['consent_at']);
        }
        // Not ready leaves a coach where they are; a new one starts as a draft.
        if (array_key_exists('status', $fields) && $fields['status'] === null) {
            $fields['status'] = $coach->exists ? $coach->status : 'draft';
        }

        return array_filter($fields, fn ($value, $key) => ! ($key === 'ref' && $value === null), ARRAY_FILTER_USE_BOTH);
    }

    /** Header names lower-cased without the bracketed note: "Rate from (AUD per hour)" is "rate from". */
    private function headers(\Generator $rows): array
    {
        $headers = array_map(fn ($header) => Str::lower(Str::squish(preg_replace('/\(.*?\)/', '', (string) $header))), $rows->current() ?? []);

        if (! in_array('first name', $headers, true)) {
            throw new RuntimeException('The first row needs the column headers, including “First name”. Check you picked the coaches sheet. The blank template has every column.');
        }
        $rows->next();

        return $headers;
    }

    /** @return array<string, mixed> only the columns this file has */
    private function fields(array $row, callable $cell): array
    {
        $has = fn (string $header) => array_key_exists($header, $row);
        $fields = [];

        foreach (self::CELLS as $header => $column) {
            if ($has($header)) {
                $fields[$column] = $cell($header) === '' ? null : $cell($header);
            }
        }
        foreach (self::DATES as $header => $column) {
            if ($has($header)) {
                $fields[$column] = $this->date($row[$header], $header, $cell)?->toDateString();
            }
        }
        if (isset($fields['source_url'])) {
            // The sheet separates several links with " | ".
            $fields['source_url'] = Str::limit($fields['source_url'], 2000, '');
        }
        // Our own photo comes back from an export as a full address; keep it as the path.
        if (isset($fields['photo']) && Str::startsWith($fields['photo'], url('/').'/')) {
            $fields['photo'] = Str::after($fields['photo'], url('/').'/');
        }
        if ($has('state')) {
            $fields['state'] = Str::upper($cell('state')) ?: null;
        }
        if ($has('accreditation')) {
            $fields['accreditation'] = $this->accreditation($cell('accreditation'));
        }

        // One "Teaches:" column per level, Yes or blank.
        $levels = array_filter(array_keys(Club::LEVELS), fn (string $level) => $has('teaches: '.$level));
        if ($levels) {
            $fields['levels'] = array_values(array_filter($levels, fn (string $level) => $this->yes($cell('teaches: '.$level)))) ?: null;
        }

        foreach (['rate from' => 'rate_cents', 'group rate' => 'group_rate_cents'] as $header => $column) {
            if ($has($header)) {
                $fields[$column] = $this->cents($cell($header), $header);
            }
        }
        if ($has('website')) {
            $website = $cell('website');
            $fields['website'] = $website === '' ? null : (preg_match('#^https?://#i', $website) ? $website : 'https://'.$website);
        }
        foreach (['coaches juniors' => 'coaches_juniors', 'wwcc sighted' => 'wwcc_sighted'] as $header => $column) {
            if ($has($header)) {
                $fields[$column] = match (Str::lower($cell($header))) {
                    'yes', 'y', 'true', '1' => true,
                    'no', 'n', 'false', '0' => false,
                    default => null, // blank or "Unknown"
                };
            }
        }
        if ($has('consent to be listed')) {
            $fields['consent'] = match (Str::lower($cell('consent to be listed'))) {
                'yes', 'y', 'given' => 'yes',
                'no', 'n', 'declined', 'withdrawn' => 'no',
                default => 'not_asked',
            };
        }
        if ($has('record status')) {
            $status = Str::lower($cell('record status'));
            $fields['record_status'] = $status === '' ? 'to_check'
                : (collect(Coach::RECORD_STATUSES)->search(fn (string $name, string $code) => in_array($status, [Str::lower($name), $code], true))
                    ?: throw new RuntimeException('the record status “'.$cell('record status').'” isn’t one of '.implode(', ', Coach::RECORD_STATUSES).'.'));
        }
        if ($has('ready to publish')) {
            $fields['status'] = $this->yes($cell('ready to publish')) ? 'published' : null;
        }

        return $fields;
    }

    /** "PA Level 2", "International" or our own wording. */
    private function accreditation(string $value): ?string
    {
        if ($value === '') {
            return null;
        }
        $wanted = Str::lower($value);
        foreach (Coach::ACCREDITATIONS as $code => $name) {
            if (in_array($wanted, [$code, Str::lower($name), Str::lower(Coach::ACCREDITATION_CELLS[$code])], true)) {
                return $code;
            }
        }

        throw new RuntimeException("the accreditation “{$value}” isn’t one of ".implode(', ', Coach::ACCREDITATION_CELLS).'.');
    }

    /** Venue IDs "V0420, V0404" to venue ids; unknown IDs are left out with a note. Null when the file has no such column. */
    private function venueIds(array $row, callable $cell, $venues, string $label, array &$result): ?array
    {
        if (! array_key_exists('venue ids', $row)) {
            return null;
        }
        $refs = Str::of($cell('venue ids'))->explode(',')->map(fn ($ref) => Str::upper(trim($ref)))->filter()->unique();
        if ($missing = $refs->reject(fn ($ref) => isset($venues[$ref]))->all()) {
            $result['notes'][] = count($missing) === 1
                ? "{$label}: no venue has the ID ".reset($missing).', so it was left off. Import the venue, then this file again.'
                : "{$label}: no venues have the IDs ".implode(', ', $missing).', so they were left off. Import the venues, then this file again.';
        }

        return $refs->filter(fn ($ref) => isset($venues[$ref]))->map(fn ($ref) => $venues[$ref]->id)->values()->all();
    }

    /** @return list<mixed> */
    private function exportRow(Coach $coach): array
    {
        $levels = $coach->levels ?? [];
        $dollars = fn (?int $cents) => $cents === null ? '' : rtrim(rtrim(number_format($cents / 100, 2, '.', ''), '0'), '.');
        $yesNo = fn (?bool $value, string $unknown = '') => $value === null ? $unknown : ($value ? 'Yes' : 'No');
        $blockers = $coach->publishBlockers();

        return [
            $coach->ref,
            $coach->first_name,
            $coach->last_name ?? '',
            $coach->suburb ?? '',
            $coach->state ?? '',
            $coach->areas ?? '',
            $coach->venues->pluck('ref')->sort()->implode(', '),
            $coach->accreditation ? Coach::ACCREDITATION_CELLS[$coach->accreditation] ?? $coach->accreditation : '',
            $coach->accreditation_expiry?->format('d/m/Y') ?? '',
            ...array_map(fn (string $level) => in_array($level, $levels, true) ? 'Yes' : '', array_keys(Club::LEVELS)),
            $coach->specialties ?? '',
            $coach->lesson_types ?? '',
            $dollars($coach->rate_cents),
            $yesNo($coach->coaches_juniors),
            $yesNo($coach->wwcc_sighted, 'Unknown'),
            $coach->wwcc_expiry?->format('d/m/Y') ?? '',
            $coach->email ?? '',
            $coach->phone ?? '',
            $coach->website ?? '',
            Coach::CONSENTS[$coach->consent] ?? 'Not asked',
            $coach->consent_at?->format('d/m/Y') ?? '',
            $coach->source_type ?? '',
            $coach->source_url ?? '',
            $coach->checked_at?->format('d/m/Y') ?? '',
            $coach->checked_by ?? '',
            Coach::RECORD_STATUSES[$coach->record_status] ?? '',
            $coach->notes ?? '',
            $coach->council ?? '',
            $coach->city ?? '',
            $coach->bio ?? '',
            Str::startsWith((string) $coach->photo, ['http://', 'https://']) ? $coach->photo : ($coach->photo ? asset($coach->photo) : ''),
            $dollars($coach->group_rate_cents),
            $blockers ? 'No' : 'Yes',
            implode(' ', $blockers),
        ];
    }
}

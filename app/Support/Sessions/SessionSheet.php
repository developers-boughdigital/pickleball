<?php

namespace App\Support\Sessions;

use App\Models\Club;
use App\Models\ClubSession;
use App\Models\Venue;
use App\Support\DirectorySpreadsheet;
use Carbon\CarbonImmutable;
use DateInterval;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sessions to and from the client's "Sessions" sheet (.xlsx or .csv), column for column, so the
 * sheet they keep can be imported as it is and an export can be edited and imported again.
 */
class SessionSheet
{
    public const COLUMNS = [
        'Session ID', 'Club ID', 'Club name (fills in)', 'Venue ID', 'Venue name (fills in)', 'Day', 'Start time', 'End time',
        'Level from', 'Level to', 'Court type', 'Session type', 'Members only', 'Price non-members (AUD)', 'Price members (AUD)',
        'Booking link', 'Notes', 'Source URL', 'Date checked', 'Checked by', 'Record status', 'Frequency', 'Week of month',
        'Valid from', 'Valid to', 'Ready to publish', 'Why not ready',
        // Ours, not in the client's sheet: optional on import.
        'Places', 'Running',
    ];

    private const REQUIRED = ['club id', 'venue id', 'day', 'start time', 'end time'];

    private const DAYS = ['mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 7];

    private const FREQUENCIES = [
        'weekly' => 'weekly', 'every week' => 'weekly', 'week' => 'weekly',
        'fortnightly' => 'fortnightly', 'every second week' => 'fortnightly', 'every 2 weeks' => 'fortnightly', 'biweekly' => 'fortnightly',
        'monthly' => 'monthly', 'once a month' => 'monthly', 'month' => 'monthly',
    ];

    private const WEEKS = ['1' => 1, '1st' => 1, 'first' => 1, '2' => 2, '2nd' => 2, 'second' => 2, '3' => 3, '3rd' => 3, 'third' => 3,
        '4' => 4, '4th' => 4, 'fourth' => 4, '5' => 5, 'last' => 5, '5th' => 5, 'fifth' => 5];

    public function __construct(private Bookings $bookings) {}

    /**
     * Rows whose Session ID is already here update that session; new IDs add one. A row that
     * repeats a session (same club, venue, day and start) is a duplicate and is skipped, as are
     * rows not marked ready to publish.
     *
     * @return array{created: int, updated: int, duplicates: list<string>, skipped: list<string>, errors: list<string>, notes: list<string>}
     */
    public function import(string $path, string $extension): array
    {
        $rows = DirectorySpreadsheet::rows($path, $extension, 'Sessions');
        $headers = $this->headers($rows);
        $result = ['created' => 0, 'updated' => 0, 'duplicates' => [], 'skipped' => [], 'errors' => [], 'notes' => []];

        $clubs = Club::query()->whereNotNull('ref')->get(['id', 'ref', 'name', 'status'])->keyBy(fn (Club $club) => Str::upper($club->ref));
        $venues = Venue::query()->whereNotNull('ref')->get(['id', 'ref', 'name', 'status'])->keyBy(fn (Venue $venue) => Str::upper($venue->ref));
        $seen = [];
        $drafts = [];

        DB::transaction(function () use ($rows, $headers, $clubs, $venues, &$seen, &$drafts, &$result) {
            for ($line = 2; $rows->valid(); $rows->next(), $line++) {
                $row = DirectorySpreadsheet::combine($headers, $rows->current());
                $cell = fn (string $header) => Str::squish((string) $this->text($row[$header] ?? ''));
                if (implode('', array_map(fn ($value) => trim((string) $this->text($value)), $row)) === '') {
                    continue;
                }

                $ref = Str::upper($cell('session id'));
                $label = 'Row '.$line.($ref !== '' ? " ({$ref})" : '');

                if (array_key_exists('ready to publish', $row) && ! $this->yes($cell('ready to publish'))) {
                    $result['skipped'][] = "{$label}: not ready to publish".($cell('why not ready') !== '' ? ' ('.$cell('why not ready').')' : '').'.';

                    continue;
                }

                try {
                    $club = $clubs[Str::upper($cell('club id'))] ?? throw new RuntimeException('no club has the ID “'.$cell('club id').'”. Import the club first.');
                    $venue = $venues[Str::upper($cell('venue id'))] ?? throw new RuntimeException('no venue has the ID “'.$cell('venue id').'”. Import the venue first.');
                    $fields = $this->fields($row, $cell);
                } catch (RuntimeException $problem) {
                    $result['errors'][] = "{$label}: {$problem->getMessage()}";

                    continue;
                }

                $key = "{$club->id}|{$venue->id}|{$fields['weekday']}|{$fields['starts_at']}";
                if (($ref !== '' && isset($seen['ref:'.$ref])) || isset($seen[$key])) {
                    $result['duplicates'][] = "{$label}: already earlier in this file.";

                    continue;
                }
                $seen[$key] = true;
                $ref !== '' && $seen['ref:'.$ref] = true;

                $session = $ref !== '' ? ClubSession::query()->where('ref', $ref)->first() : null;
                $same = ClubSession::query()->where(['club_id' => $club->id, 'venue_id' => $venue->id, 'weekday' => $fields['weekday']])
                    ->whereTime('starts_at', '=', $fields['starts_at'].':00')
                    ->when($session, fn (Builder $query) => $query->whereKeyNot($session->id))
                    ->first();
                if ($same) {
                    $result['duplicates'][] = "{$label}: {$club->name} already has a session at {$venue->name} on ".ClubSession::WEEKDAYS[$fields['weekday']].' at '.$fields['starts_at'].($same->ref ? " ({$same->ref})" : '').'.';

                    continue;
                }

                // The sheet says the club plays at this venue, so link them if they aren't yet.
                if (! $club->venues()->whereKey($venue->id)->exists()) {
                    $club->venues()->attach($venue->id);
                    $result['notes'][] = "{$label}: linked {$club->name} to {$venue->name}.";
                }

                $attributes = ['club_id' => $club->id, 'venue_id' => $venue->id, 'ref' => $ref ?: null, ...$fields];
                if ($session) {
                    $morePlaces = $attributes['capacity'] === null || ($session->capacity !== null && $attributes['capacity'] > $session->capacity);
                    $session->update($attributes);
                    $morePlaces && $this->bookings->fillUpcoming($session);
                    $result['updated']++;
                } else {
                    ClubSession::create($attributes);
                    $result['created']++;
                }

                foreach (['club' => $club, 'venue' => $venue] as $kind => $listing) {
                    if ($listing->status !== 'published' && ! isset($drafts[$listing->id])) {
                        $drafts[$listing->id] = true;
                        $result['notes'][] = "The {$kind} {$listing->name} isn’t published yet, so its sessions stay off the site until it is.";
                    }
                }
            }
        });

        return $result;
    }

    /** Every session, or those matching the admin filters, in the same columns. */
    public function export(Builder $sessions, string $format): void
    {
        $sessions->with(['club:id,ref,name', 'venue:id,ref,name']);

        DirectorySpreadsheet::write($format, self::COLUMNS, function (callable $add) use ($sessions) {
            foreach ($sessions->lazyById(200) as $session) {
                $add($this->exportRow($session));
            }
        }, 'Sessions');
    }

    public static function template(string $format): void
    {
        DirectorySpreadsheet::write($format, self::COLUMNS, fn () => null, 'Sessions');
    }

    /** Header names lower-cased without the bracketed note: "Price members (AUD)" is "price members". */
    private function headers(\Generator $rows): array
    {
        $headers = array_map(fn ($header) => Str::lower(Str::squish(preg_replace('/\(.*?\)/', '', (string) $header))), $rows->current() ?? []);

        if ($missing = array_diff(self::REQUIRED, $headers)) {
            throw new RuntimeException('The first row needs the column headers, including “'.implode('”, “', array_map('ucfirst', $missing)).'”. Check you picked the sessions sheet. The blank template has every column.');
        }
        $rows->next();

        return $headers;
    }

    /** @return array<string, mixed> */
    private function fields(array $row, callable $cell): array
    {
        $weekday = self::DAYS[Str::lower(substr($cell('day'), 0, 3))] ?? (int) $cell('day');
        if ($weekday < 1 || $weekday > 7) {
            throw new RuntimeException('the day “'.$cell('day').'” isn’t a day of the week.');
        }

        $starts = $this->time($row['start time'] ?? null) ?? throw new RuntimeException('the start time “'.$cell('start time').'” isn’t a time. Use 17:30 or 5:30pm.');
        $ends = $this->time($row['end time'] ?? null) ?? throw new RuntimeException('the end time “'.$cell('end time').'” isn’t a time. Use 19:30 or 7:30pm.');
        if ($ends <= $starts) {
            throw new RuntimeException('the session has to end after it starts.');
        }

        $frequency = $cell('frequency') === '' ? 'weekly' : (self::FREQUENCIES[Str::lower($cell('frequency'))] ?? throw new RuntimeException('the frequency “'.$cell('frequency').'” isn’t Weekly, Fortnightly or Monthly.'));
        $week = $cell('week of month') === '' ? null : (self::WEEKS[Str::lower($cell('week of month'))] ?? throw new RuntimeException('the week of month “'.$cell('week of month').'” isn’t 1st, 2nd, 3rd, 4th or Last.'));
        if ($frequency === 'monthly' && $week === null) {
            throw new RuntimeException('a monthly session needs the week of the month (1st, 2nd, 3rd, 4th or Last).');
        }

        $from = $this->date($row['valid from'] ?? null, 'valid from', $cell);
        $to = $this->date($row['valid to'] ?? null, 'valid to', $cell);
        if ($from && $to && $to->lt($from)) {
            throw new RuntimeException('“Valid to” is before “Valid from”.');
        }

        $places = $cell('places');
        if ($places !== '' && (! ctype_digit($places) || (int) $places < 1 || (int) $places > 500)) {
            throw new RuntimeException('places has to be a whole number from 1 to 500.');
        }

        return [
            'weekday' => $weekday,
            'starts_at' => $starts,
            'ends_at' => $ends,
            'name' => Str::limit($cell('session type'), 80, '') ?: null,
            'setting' => match (Str::lower($cell('court type'))) {
                'indoor' => 'indoor',
                'outdoor' => 'outdoor',
                default => null,
            },
            'levels' => $this->levels($cell('level from'), $cell('level to')),
            'members_only' => $this->yes($cell('members only')),
            'casual_cents' => $this->cents($cell('price non-members'), 'price for non-members'),
            'member_cents' => $this->cents($cell('price members'), 'price for members'),
            'capacity' => $places === '' ? null : (int) $places,
            'booking_url' => $this->url($cell('booking link')),
            'notes' => Str::limit($cell('notes'), 500, '') ?: null,
            'source_url' => $this->url($cell('source url')),
            'checked_on' => $this->date($row['date checked'] ?? null, 'date checked', $cell)?->toDateString(),
            'checked_by' => Str::limit($cell('checked by'), 120, '') ?: null,
            'frequency' => $frequency,
            'week_of_month' => $frequency === 'monthly' ? $week : null,
            'valid_from' => $from?->toDateString(),
            'valid_to' => $to?->toDateString(),
            'is_active' => $cell('running') === '' || $this->yes($cell('running')),
        ];
    }

    /** "Beginner" to "Advanced" is beginner, intermediate and advanced. "Not listed" is every level. */
    private function levels(string $from, string $to): ?array
    {
        $keys = array_keys(Club::LEVELS);
        $find = function (string $name) use ($keys) {
            $name = Str::lower(trim(Str::before($name, ' player')));
            if (in_array($name, ['', 'not listed', 'any', 'all', 'all levels'], true)) {
                return null;
            }
            $index = array_search($name, array_map(Str::lower(...), Club::LEVELS), true);

            return $index === false ? throw new RuntimeException("the level “{$name}” isn’t one of ".implode(', ', Club::LEVELS).'.') : array_search($index, $keys, true);
        };

        $start = $find($from);
        $end = $find($to);
        if ($start === null && $end === null) {
            return null;
        }
        [$start, $end] = [$start ?? $end, $end ?? $start];
        $picked = array_slice($keys, min($start, $end), abs($end - $start) + 1);

        return count($picked) === count($keys) ? null : $picked;
    }

    /** 17:30, 5:30pm, 5.30 pm, 0930, or an Excel time cell. */
    private function time(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('H:i');
        }
        if ($value instanceof DateInterval) {
            return sprintf('%02d:%02d', $value->h + $value->d * 24, $value->i);
        }
        // Excel keeps a time as part of a day: 0.75 is 6pm.
        if (is_numeric($value) && (float) $value > 0 && (float) $value < 1) {
            $minutes = (int) round((float) $value * 1440);

            return sprintf('%02d:%02d', intdiv($minutes, 60) % 24, $minutes % 60);
        }

        $text = Str::lower(str_replace([' ', '.'], ['', ':'], trim((string) $value)));
        // 17:30, 5:30pm, 5pm, or four digits such as 0930.
        if (! preg_match('/^(\d{1,2})(?::(\d{2}))?(am|pm)?$/', $text, $part) && ! preg_match('/^(\d{2})(\d{2})()$/', $text, $part)) {
            return null;
        }

        $hour = (int) $part[1];
        $minute = (int) ($part[2] ?? 0);
        $meridiem = $part[3] ?? '';
        if ($meridiem !== '' && ($hour < 1 || $hour > 12)) {
            return null;
        }
        $meridiem === 'pm' && $hour < 12 && $hour += 12;
        $meridiem === 'am' && $hour === 12 && $hour = 0;

        return $hour <= 23 && $minute <= 59 ? sprintf('%02d:%02d', $hour, $minute) : null;
    }

    /** An Excel date cell, an Excel day number, or text such as 15/09/2026 (day first, as in Australia). */
    private function date(mixed $value, string $column, callable $cell): ?CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->startOfDay();
        }
        if (is_numeric($value) && $value > 20000 && $value < 80000) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $value);
        }

        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }
        foreach (['!d/m/Y', '!j/n/Y', '!Y-m-d', '!d/m/y', '!j/n/y', '!d-m-Y', '!j M Y', '!d M Y', '!j F Y'] as $format) {
            $date = rescue(fn () => CarbonImmutable::createFromFormat($format, $text), null, report: false);
            if ($date && $date->format(ltrim($format, '!')) === $text) {
                return $date;
            }
        }

        throw new RuntimeException("the {$column} “{$cell($column)}” isn’t a date. Use 15/09/2026.");
    }

    private function cents(string $value, string $column): ?int
    {
        $value = str_replace(['$', ',', ' ', 'AUD'], '', $value);
        if ($value === '') {
            return null;
        }
        if (Str::lower($value) === 'free') {
            return 0;
        }
        if (! is_numeric($value) || (float) $value < 0 || (float) $value > 1000) {
            throw new RuntimeException("the {$column} “{$value}” isn’t an amount in dollars.");
        }

        return (int) round((float) $value * 100);
    }

    private function url(string $value): ?string
    {
        return filter_var($value, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $value) && strlen($value) <= 255 ? $value : null;
    }

    private function yes(string $value): bool
    {
        return in_array(Str::lower($value), ['yes', 'y', 'true', '1', 'ready'], true);
    }

    /** Cells as text, keeping dates and times readable for messages. */
    private function text(mixed $value): string
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i'),
            $value instanceof DateInterval => $value->format('%H:%I'),
            default => (string) $value,
        };
    }

    /** @return list<mixed> */
    private function exportRow(ClubSession $session): array
    {
        $levels = $session->levels ? array_values(array_intersect(array_keys(Club::LEVELS), $session->levels)) : [];
        $dollars = fn (?int $cents) => $cents === null ? '' : rtrim(rtrim(number_format($cents / 100, 2, '.', ''), '0'), '.');

        return [
            $session->ref ?? '',
            $session->club?->ref ?? '',
            $session->club?->name ?? '',
            $session->venue?->ref ?? '',
            $session->venue?->name ?? '',
            substr(ClubSession::WEEKDAYS[$session->weekday] ?? '', 0, 3),
            substr((string) $session->starts_at, 0, 5),
            substr((string) $session->ends_at, 0, 5),
            $levels ? Club::LEVELS[$levels[0]] : 'Not listed',
            $levels ? Club::LEVELS[end($levels)] : 'Not listed',
            match ($session->setting) {
                'indoor' => 'Indoor', 'outdoor' => 'Outdoor', default => ''
            },
            $session->name ?? '',
            $session->members_only ? 'Yes' : 'No',
            $dollars($session->casual_cents),
            $dollars($session->member_cents),
            $session->booking_url ?? '',
            $session->notes ?? '',
            $session->source_url ?? '',
            $session->checked_on?->format('d/m/Y') ?? '',
            $session->checked_by ?? '',
            $session->checked_on ? 'Checked' : '',
            Str::ucfirst($session->frequency ?? 'weekly'),
            $session->frequency === 'monthly' ? (ClubSession::WEEKS_OF_MONTH[$session->week_of_month ?? 1] ?? '') : '',
            $session->valid_from?->format('d/m/Y') ?? '',
            $session->valid_to?->format('d/m/Y') ?? '',
            'Yes',
            '',
            $session->capacity ?? '',
            $session->is_active ? 'Yes' : 'No',
        ];
    }
}

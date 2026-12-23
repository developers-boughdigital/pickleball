<?php

namespace App\Models;

use App\Support\Media\MediaStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** A coach from the client's coaches sheet, or one who signed up on the site and runs their own profile. */
class Coach extends Model
{
    use HasUuids, SoftDeletes;

    public const REF_PREFIX = 'K';

    /** Code => how it reads on the site. */
    public const ACCREDITATIONS = [
        'pa1' => 'Pickleball Australia Level 1',
        'pa2' => 'Pickleball Australia Level 2',
        'international' => 'International accreditation',
        'tennis' => 'Tennis coach',
        'unaccredited' => 'Not accredited',
    ];

    /** Code => how the coaches sheet writes it. */
    public const ACCREDITATION_CELLS = [
        'pa1' => 'PA Level 1',
        'pa2' => 'PA Level 2',
        'international' => 'International',
        'tennis' => 'Tennis coach',
        'unaccredited' => 'Unaccredited',
    ];

    public const CONSENTS = ['not_asked' => 'Not asked', 'yes' => 'Yes', 'no' => 'No'];

    /**
     * The coaches page's "Lesson type" filter. Coaches write their lessons in their own words
     * ("Private (1:1), Small group, DrillSquad"), so each kind is the words that mean it, as
     * regular expressions: "semi-private" mustn't count as private.
     */
    public const LESSON_KINDS = [
        'private' => ['Private', ['(?<!semi)(?<!semi[- ])private', '1:1', '\\b1 ?on ?1\\b', 'one[- ]on[- ]one', 'home lesson']],
        'semi' => ['Semi-private', ['semi[- ]?private', '2:1', '\\b2 ?on ?1\\b', '\\bpairs?\\b', 'small group', 'buddy']],
        'clinic' => ['Clinic', ['clinic', 'squad', 'drill', 'workshop', 'intro', 'learn to play', 'come and try', 'first lesson', 'group (?:class|session|lesson)']],
        'junior' => ['Junior', ['junior', '\\bkids?\\b', 'children', 'youth', 'teens?\\b']],
        'school' => ['School or club program', ['school', 'club program', 'club coaching']],
    ];

    /** The coaches page's price filter, on a coach's lowest price: label, from and to in cents. */
    public const PRICES = [
        'under_60' => ['Under $60', 0, 5999],
        '60_90' => ['$60 to $90', 6000, 9000],
        'over_90' => ['Over $90', 9001, PHP_INT_MAX],
    ];

    /** Pending: signed up on the site and waiting for us to look. Hidden ones were live once. */
    public const STATUSES = ['draft' => 'Draft', 'pending' => 'Waiting for review', 'published' => 'Published', 'hidden' => 'Hidden'];

    public const RECORD_STATUSES = Venue::RECORD_STATUSES;

    public const STATES = Venue::STATES;

    /** How far ahead players can book a lesson, as for club sessions. */
    public const BOOKING_DAYS = 60;

    /** A lesson can't be booked closer to its start than this, so the coach sees it in time. */
    public const NOTICE_MINUTES = 120;

    /** How long one lesson can be. */
    public const LESSON_LENGTHS = [30 => '30 minutes', 45 => '45 minutes', 60 => '1 hour', 90 => '1½ hours', 120 => '2 hours'];

    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected $attributes = ['consent' => 'not_asked', 'record_status' => 'to_check', 'status' => 'draft'];

    protected function casts(): array
    {
        return [
            'levels' => 'array',
            'rate_cents' => 'integer',
            'group_rate_cents' => 'integer',
            'lesson_minutes' => 'integer',
            'coaches_juniors' => 'boolean',
            'wwcc_sighted' => 'boolean',
            'accreditation_expiry' => 'date',
            'wwcc_expiry' => 'date',
            'consent_at' => 'date',
            'checked_at' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $coach) {
            $coach->ref ??= static::nextRef();
            $coach->slug = $coach->uniqueSlug($coach->slug ?: $coach->name());
        });

        static::saving(function (self $coach) {
            // A slug is set once, so links keep working after a name change.
            if ($coach->exists && $coach->isDirty('slug')) {
                $coach->slug = $coach->getOriginal('slug');
            }
            // Nobody goes or stays live without their consent and a checked record.
            if ($coach->status === 'published' && ! $coach->canBePublished()) {
                $coach->status = $coach->user_id ? 'pending' : 'draft';
            }
        });
    }

    /** Listed on the site: only ever with the coach's yes and checked details (see booted). */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', 'published');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function venues(): BelongsToMany
    {
        return $this->belongsToMany(Venue::class)->withTimestamps();
    }

    /** The weekly times they teach, Monday first. */
    public function availabilities(): HasMany
    {
        return $this->hasMany(CoachAvailability::class)
            ->orderByRaw('case when weekday = 0 then 7 else weekday end')->orderBy('starts_at');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(CoachBooking::class);
    }

    /** Lesson times are the coach's local time: their home state's. */
    public function timezone(): string
    {
        return Venue::timezoneFor($this->state);
    }

    public function name(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function initials(): string
    {
        return Str::upper(mb_substr((string) $this->first_name, 0, 1).mb_substr((string) $this->last_name, 0, 1));
    }

    public function canBePublished(): bool
    {
        return $this->consent === 'yes' && $this->record_status === 'checked';
    }

    /** What still stands between this profile and going live, in plain words. */
    public function publishBlockers(): array
    {
        return array_values(array_filter([
            $this->consent !== 'yes' ? ($this->consent === 'no' ? 'The coach said no to being listed.' : 'The coach hasn’t said yes to being listed.') : null,
            $this->record_status !== 'checked' ? 'The details haven’t been checked.' : null,
        ]));
    }

    /** Juniors only show on the profile once a Working With Children Check is sighted and current. */
    public function showsJuniors(): bool
    {
        return (bool) $this->coaches_juniors && $this->wwcc_sighted && (! $this->wwcc_expiry || $this->wwcc_expiry->isFuture());
    }

    /**
     * What a coach should still add, for the dashboard checklist.
     *
     * @return array<string, string> field => what to add
     */
    public function missing(): array
    {
        return array_filter([
            'bio' => blank($this->bio) ? 'A short bio in your own words' : null,
            'photo' => blank($this->photo) ? 'A photo of you' : null,
            'accreditation' => blank($this->accreditation) ? 'Your accreditation' : null,
            'levels' => blank($this->levels) ? 'The levels you teach' : null,
            'rate' => $this->rate_cents === null && $this->group_rate_cents === null ? 'Your prices' : null,
            'areas' => blank($this->areas) ? 'The suburbs or areas you cover' : null,
            'wwcc' => $this->coaches_juniors && blank($this->wwcc_number) ? 'Your Working With Children Check, so juniors can show on your profile' : null,
        ]);
    }

    /** Their photo: one saved here (ListingPhotos, wherever Image storage kept it) or a link from the import sheet. */
    public function photoUrl(): ?string
    {
        return MediaStorage::url($this->photo);
    }

    public function levelNames(): string
    {
        return collect($this->levels ?? [])->map(fn (string $level) => Club::LEVELS[$level] ?? $level)->implode(', ');
    }

    /**
     * The lowest price to show on a card: private by the hour, or groups by the person.
     * A price of 0 in the sheet means it wasn't given, not that lessons are free.
     *
     * @return array{cents: int, unit: string}|null
     */
    public function fromPrice(): ?array
    {
        return collect([['cents' => $this->rate_cents, 'unit' => 'hr'], ['cents' => $this->group_rate_cents, 'unit' => 'person']])
            ->filter(fn (array $price) => $price['cents'] > 0)
            ->sortBy('cents')->first();
    }

    /** @return list<string> keys of LESSON_KINDS this coach offers, from what they wrote. */
    public function lessonKinds(): array
    {
        $text = Str::lower("{$this->lesson_types} {$this->specialties}");

        return array_keys(array_filter(self::LESSON_KINDS, fn (array $kind) => preg_match('~'.implode('|', $kind[1]).'~u', $text) === 1));
    }

    /** @return list<string> the home suburb, then the suburbs or areas they cover. */
    public function places(): array
    {
        return collect([$this->suburb, ...preg_split('~\s*[,;/]\s*|\s+and\s+~i', (string) $this->areas)])
            ->map(fn (?string $place) => trim((string) $place))->filter()->unique(fn (string $place) => Str::lower($place))->values()->all();
    }

    public function accreditationLabel(): ?string
    {
        return $this->accreditation ? (self::ACCREDITATIONS[$this->accreditation] ?? $this->accreditation) : null;
    }

    public function location(): string
    {
        return collect([$this->suburb, $this->state])->filter()->implode(', ');
    }

    public static function dollars(?int $cents): ?string
    {
        return $cents === null ? null : '$'.rtrim(rtrim(number_format($cents / 100, 2, '.', ''), '0'), '.');
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            'published' => 'badge-success',
            'pending' => 'badge-review',
            'hidden' => 'badge-pending',
            default => 'badge-muted',
        };
    }

    /**
     * Same first and last name in the same state: how the import spots a coach listed twice.
     * A first name alone ("James") is too common to go on, and coaches at one business often
     * share its email, so neither counts.
     */
    public function identity(): ?string
    {
        if (blank($this->last_name)) {
            return null;
        }

        return Str::slug(str_replace('&', ' and ', $this->name())).'|'.Str::lower((string) $this->state);
    }

    /** Profiles with no account yet that look like this coach (same name, or same email): where a sign-up may belong. */
    public function possibleMatches(): Collection
    {
        $email = Str::lower(trim((string) $this->email));
        $name = Str::slug($this->name());

        return static::query()->whereNull('user_id')->whereKeyNot($this->getKey())->get()
            ->filter(fn (self $other) => ($this->identity() && $other->identity() === $this->identity())
                || ($name && Str::slug($other->name()) === $name && (! $this->state || ! $other->state))
                || ($email !== '' && Str::lower(trim((string) $other->email)) === $email))
            ->values();
    }

    public function scopeSearch(Builder $query, ?string $term): void
    {
        // Every word has to match somewhere, so "david lurie" finds David Lurie.
        foreach (preg_split('/\s+/', trim((string) $term), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $word).'%';
            $query->where(fn (Builder $query) => $query
                ->whereLike('first_name', $like)
                ->orWhereLike('last_name', $like)
                ->orWhereLike('ref', $like)
                ->orWhereLike('suburb', $like)
                ->orWhereLike('areas', $like)
                ->orWhereLike('email', $like));
        }
    }

    /** Continues after the highest ref, deleted ones included. */
    public static function nextRef(): string
    {
        $highest = static::withTrashed()->where('ref', 'like', self::REF_PREFIX.'%')->pluck('ref')
            ->map(fn (string $ref) => (int) substr($ref, strlen(self::REF_PREFIX)))
            ->max() ?? 0;

        return sprintf('%s%04d', self::REF_PREFIX, $highest + 1);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    private function uniqueSlug(string $text): string
    {
        $base = Str::slug($text) ?: 'coach';
        $taken = static::withTrashed()->where('slug', 'like', "{$base}%")->pluck('slug')->flip();

        $slug = $base;
        for ($i = 2; $taken->has($slug); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}

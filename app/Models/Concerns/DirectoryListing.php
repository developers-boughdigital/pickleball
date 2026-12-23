<?php

namespace App\Models\Concerns;

use App\Models\ListingClaim;
use App\Models\ListingRole;
use App\Models\Locality;
use App\Models\User;
use App\Support\Area;
use App\Support\Media\MediaStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** The using model defines REF_PREFIX and LISTS (column => [code => label]). */
trait DirectoryListing
{
    public const RECORD_STATUSES = [
        'to_check' => 'To check',
        'checked' => 'Checked',
        'needs_follow_up' => 'Needs follow-up',
        'duplicate' => 'Duplicate',
        'closed' => 'Closed',
    ];

    public const CLAIM_STATUSES = [
        'not_contacted' => 'Not contacted',
        'invited' => 'Invited',
        'claimed' => 'Claimed',
        'profile_completed' => 'Profile completed',
        'removal_requested' => 'Removal requested',
        'removed' => 'Removed',
    ];

    /** Suspended switches off claims and owner edits. */
    public const LISTING_STATUSES = [
        'unclaimed' => 'Unclaimed',
        'pending_claim' => 'Claim pending',
        'claimed' => 'Claimed',
        'suspended' => 'Suspended',
    ];

    /** Only checked listings can be published. Hidden ones were live once; drafts never were. */
    public const STATUSES = ['draft' => 'Draft', 'published' => 'Published', 'hidden' => 'Hidden'];

    /** Sort value for listings without coordinates, so they come last on every database. */
    public const UNKNOWN_DISTANCE = 999999;

    private const VERSION_KEY = 'directory:version';

    public const STATES = ['ACT', 'NSW', 'NT', 'QLD', 'SA', 'TAS', 'VIC', 'WA'];

    /** The order state tabs are shown in: the states first, by size, then the territories. */
    public const STATE_TABS = ['NSW', 'QLD', 'VIC', 'SA', 'TAS', 'WA', 'ACT', 'NT'];

    public const STATE_NAMES = [
        'ACT' => 'Australian Capital Territory',
        'NSW' => 'New South Wales',
        'NT' => 'Northern Territory',
        'QLD' => 'Queensland',
        'SA' => 'South Australia',
        'TAS' => 'Tasmania',
        'VIC' => 'Victoria',
        'WA' => 'Western Australia',
    ];

    public function initializeDirectoryListing(): void
    {
        $this->attributes += [
            'record_status' => 'to_check',
            'claim_status' => 'not_contacted',
            'listing_status' => 'unclaimed',
            'profile_tier' => 1,
            'status' => 'draft',
        ];
    }

    protected static function bootDirectoryListing(): void
    {
        static::creating(function (self $listing) {
            $listing->ref ??= static::nextRef();
            $listing->slug = $listing->uniqueSlug($listing->slug ?: $listing->name);
        });

        static::saving(function (self $listing) {
            // A slug is set once; links to the listing must keep working after a rename.
            if ($listing->exists && $listing->isDirty('slug')) {
                $listing->slug = $listing->getOriginal('slug');
            }

            if ($listing->status === 'published' && $listing->record_status !== 'checked') {
                $listing->status = 'draft';
            }

            // Imports and the admin form may send it blank.
            $listing->listing_status = $listing->listing_status ?: 'unclaimed';

            // Location pages need city and council.
            if ($listing->isDirty(['postcode', 'suburb', 'city', 'council']) || ! $listing->exists) {
                Locality::fillListing($listing);
            }
        });

        // Anything built from the directory (the sitemap) is cached under this version.
        $changed = fn () => Cache::forever(self::VERSION_KEY, (string) hrtime(true));
        static::saved($changed);
        static::deleted($changed);
        if (method_exists(static::class, 'restored')) {
            static::restored($changed);
        }
    }

    public function locationArea(): ?Area
    {
        return $this->state ? Area::make($this->state, $this->city, $this->council, $this->suburb) : null;
    }

    public function claims(): MorphMany
    {
        return $this->morphMany(ListingClaim::class, 'claimable');
    }

    /** Club admins, hosts, coaches and treasurers, or the venue's managers. */
    public function listingRoles(): MorphMany
    {
        return $this->morphMany(ListingRole::class, 'listing');
    }

    public function canBeClaimed(): bool
    {
        return $this->status === 'published' && in_array($this->listing_status, ['unclaimed', 'pending_claim']);
    }

    public function isEditableBy(?User $user): bool
    {
        return $user !== null && $this->listing_status !== 'suspended'
            && $this->listingRoles()->where('user_id', $user->id)->whereIn('role', ListingRole::EDITORS)->exists();
    }

    /** Claimed and suspended listings are left alone. */
    public function refreshListingStatus(): void
    {
        if (in_array($this->listing_status, ['unclaimed', 'pending_claim'])) {
            $this->forceFill(['listing_status' => $this->claims()->pending()->exists() ? 'pending_claim' : 'unclaimed'])->save();
        }
    }

    public function listingStatusBadge(): string
    {
        return match ($this->listing_status) {
            'claimed' => 'badge-success',
            'pending_claim' => 'badge-pending',
            'suspended' => 'badge-danger',
            default => 'badge-muted',
        };
    }

    /** Changes whenever any venue or club is saved or deleted. */
    public static function directoryVersion(): string
    {
        return (string) Cache::get(self::VERSION_KEY, '0');
    }

    /** Continues after the highest ref, trashed ones included. */
    public static function nextRef(): string
    {
        $highest = static::withTrashed()->where('ref', 'like', static::REF_PREFIX.'%')->pluck('ref')
            ->map(fn (string $ref) => (int) substr($ref, strlen(static::REF_PREFIX)))
            ->max() ?? 0;

        return sprintf('%s%04d', static::REF_PREFIX, $highest + 1);
    }

    /** The square photo or logo (ListingPhotos), wherever Image storage kept it. */
    public function photoUrl(): ?string
    {
        return MediaStorage::url($this->photo);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    private function uniqueSlug(string $text): string
    {
        $base = Str::slug($text) ?: Str::lower(class_basename($this));
        $taken = static::withTrashed()->where('slug', 'like', "{$base}%")->pluck('slug')->flip();

        $slug = $base;
        for ($i = 2; $taken->has($slug); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }

    public function label(string $field): ?string
    {
        $value = $this->getAttribute($field);

        return $value === null ? null : (static::LISTS[$field][$value] ?? $value);
    }

    public function statusBadge(): string
    {
        return match ($this->status) {
            'published' => 'badge-success',
            'hidden' => 'badge-pending',
            default => 'badge-muted',
        };
    }

    public function recordStatusBadge(): string
    {
        return match ($this->record_status) {
            'checked' => 'badge-success',
            'to_check', 'needs_follow_up' => 'badge-pending',
            default => 'badge-muted',
        };
    }

    /** $drafts is for admin previews. */
    public function scopeVisible(Builder $query, bool $drafts = false): void
    {
        $query->when(! $drafts, fn (Builder $query) => $query->where($this->qualifyColumn('status'), 'published'));
    }

    /** The explore page sorts by squared degrees; this converts that to km. */
    public function distanceKm(): ?float
    {
        $distance = $this->getAttribute('distance');

        return $distance === null || $distance >= self::UNKNOWN_DISTANCE ? null : sqrt((float) $distance) * 111.32;
    }

    public function money(string $field): ?string
    {
        $cents = $this->getAttribute($field);

        return $cents === null ? null : '$'.number_format($cents / 100, 2);
    }
}

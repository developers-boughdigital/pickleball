<?php

namespace App\Support;

use App\Models\Coach;
use App\Models\Locality;
use App\Models\Venue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The coaches players can find: published ones only, which means the coach said yes and we
 * checked the details. Used by the coaches page and the home page.
 */
class CoachDirectory
{
    /**
     * Every listed coach, with the venues they coach at that are on the site, and "points":
     * where they coach, as [lat, lng] pairs for "Near me". Coaches have no address of their
     * own, so the points are their home suburb, the suburbs they cover, and their venues.
     *
     * @return Collection<int, Coach>
     */
    public static function listed(): Collection
    {
        $coaches = Coach::query()->published()->withExists('availabilities')
            ->with(['venues' => fn ($query) => $query->visible()->orderBy('name')])
            ->orderBy('first_name')->orderBy('last_name')
            ->get();

        $suburbs = static::suburbPoints($coaches);

        return $coaches->each(function (Coach $coach) use ($suburbs) {
            $points = collect($coach->places())
                ->map(fn (string $place) => $suburbs[Str::upper($place).'|'.$coach->state] ?? $suburbs[Str::upper($place).'|'] ?? null)
                ->concat($coach->venues->filter(fn (Venue $venue) => $venue->latitude !== null && $venue->longitude !== null)
                    ->map(fn (Venue $venue) => [$venue->latitude, $venue->longitude]))
                ->filter()->values()->all();
            $coach->setAttribute('points', $points);
        });
    }

    /**
     * Profiles with a photo, a bio and a price first: they help a player choose.
     *
     * @param  Collection<int, Coach>  $coaches
     */
    public static function fullestFirst(Collection $coaches): Collection
    {
        return $coaches->sortByDesc(fn (Coach $coach) => (int) filled($coach->photo) * 4 + (int) filled($coach->bio) * 2 + (int) ($coach->fromPrice() !== null))->values();
    }

    /**
     * Coordinates for every suburb the coaches name, in one query. Keyed "SUBURB|STATE", plus
     * "SUBURB|" for a coach with no state (the first suburb of that name, Australia-wide).
     *
     * @param  Collection<int, Coach>  $coaches
     * @return array<string, array{0: float, 1: float}>
     */
    private static function suburbPoints(Collection $coaches): array
    {
        $names = $coaches->flatMap(fn (Coach $coach) => $coach->places())->map(fn (string $place) => Str::upper($place))->unique()->values();
        if ($names->isEmpty()) {
            return [];
        }

        $points = [];
        foreach ($names->chunk(500) as $chunk) {
            $rows = Locality::query()->whereIn(DB::raw('upper(suburb)'), $chunk->all())
                ->whereNotNull('latitude')->whereNotNull('longitude')
                ->get(['suburb', 'state', 'latitude', 'longitude']);
            foreach ($rows as $row) {
                $name = Str::upper($row->suburb);
                $points[$name.'|'.$row->state] ??= [$row->latitude, $row->longitude];
                $points[$name.'|'] ??= [$row->latitude, $row->longitude];
            }
        }

        return $points;
    }
}

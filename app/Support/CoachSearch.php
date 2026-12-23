<?php

namespace App\Support;

use App\Models\Club;
use App\Models\Coach;
use Illuminate\Support\Collection;

/**
 * The coaches page's filters (PUB-29). Each filter can say yes, no, or "we don't know": a coach
 * who hasn't told us their levels can't be ruled in or out. With "Include coaches who haven't
 * told us yet" ticked (the default), those coaches still show, after the ones that matched.
 */
class CoachSearch
{
    /** The filter groups that have options to count, with the option codes. */
    public const GROUPS = ['levels', 'types', 'accreditation', 'wwcc'];

    /**
     * @param  Collection<int, Coach>  $coaches  every coach in the state (or Australia), with ->km set
     * @param  array{distance: ?int, levels: list<string>, types: list<string>, accreditation: list<string>, wwcc: bool, unknown: bool}  $filters
     */
    public function __construct(private Collection $coaches, private array $filters) {}

    /**
     * The matches: sure ones first, then (when wanted) the ones we can't be sure about.
     *
     * @return array{sure: Collection<int, Coach>, unsure: Collection<int, Coach>}
     */
    public function results(): array
    {
        [$sure, $unsure] = [collect(), collect()];
        foreach ($this->coaches as $coach) {
            $answer = $this->answer($coach);
            if ($answer === true) {
                $sure->push($coach);
            } elseif ($answer === null && $this->filters['unknown']) {
                $unsure->push($coach);
            }
        }

        return ['sure' => $sure, 'unsure' => $unsure];
    }

    /**
     * How many coaches each option would show, given the other filters: "Clinic 4".
     *
     * @return array<string, array<string, int>> group => option => count
     */
    public function counts(): array
    {
        $options = [
            'levels' => array_keys(Club::LEVELS),
            'types' => array_keys(Coach::LESSON_KINDS),
            'accreditation' => array_keys(self::accreditations()),
            'wwcc' => ['1'],
        ];

        return collect($options)->map(function (array $codes, string $group) {
            // The coaches the other groups let through; this group's own ticks don't narrow its counts.
            $others = $this->coaches->filter(fn (Coach $coach) => $this->answer($coach, except: $group) !== false
                && ($this->filters['unknown'] || $this->answer($coach, except: $group) === true));

            return collect($codes)->mapWithKeys(fn (string $code) => [
                $code => $others->filter(fn (Coach $coach) => $this->test($coach, $group, $group === 'wwcc' ? true : [$code]) === true)->count(),
            ])->all();
        })->all();
    }

    /** Accreditations a player would look for ("Not accredited" isn't one). */
    public static function accreditations(): array
    {
        return array_diff_key(Coach::ACCREDITATIONS, ['unaccredited' => 1]);
    }

    /** True if every filter in use says yes, false if any says no, null if any doesn't know. */
    private function answer(Coach $coach, ?string $except = null): ?bool
    {
        $answer = true;
        foreach (['distance', ...self::GROUPS] as $group) {
            if ($group === $except) {
                continue;
            }
            $result = $this->test($coach, $group, $this->filters[$group]);
            if ($result === false) {
                return false;
            }
            if ($result === null) {
                $answer = null;
            }
        }

        return $answer;
    }

    /** One filter: true, false, or null when the coach hasn't told us. An unused filter is true. */
    private function test(Coach $coach, string $group, mixed $wanted): ?bool
    {
        if (! $wanted) {
            return true;
        }

        return match ($group) {
            'distance' => $coach->km === null ? null : $coach->km <= $wanted,
            'levels' => $coach->levels ? (bool) array_intersect($wanted, $coach->levels) : null,
            'types' => ($kinds = $coach->lessonKinds()) ? (bool) array_intersect($wanted, $kinds) : null,
            'accreditation' => $coach->accreditation ? in_array($coach->accreditation, $wanted, true) : null,
            // Juniors: yes only with the check sighted and in date; unknown until they've said either way.
            'wwcc' => $coach->coaches_juniors === null ? null : $coach->showsJuniors(),
        };
    }
}

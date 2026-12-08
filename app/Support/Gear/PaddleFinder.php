<?php

namespace App\Support\Gear;

use App\Models\Club;
use App\Models\Paddle;
use App\Models\PaddlePrice;
use App\Models\Venue;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The Paddle Finder. Answers come from the filters and from what people write about their game;
 * the filters win where both say something. Level, budget, shape, weight and the extra filters
 * rule paddles in or out. Play style and "what you want more of" decide the order.
 */
final class PaddleFinder
{
    public const LEVEL_DUPR = ['new' => 'under 2.0', 'beginner' => '2.0 to 2.9', 'intermediate' => '3.0 to 3.49', 'advanced' => '3.5 to 4.24', 'open' => '4.25 and up'];

    /** Key => [name, what it means]. */
    public const STYLES = [
        'power' => ['Power', 'Drives and put-aways'],
        'all_court' => ['All-court', 'A bit of both'],
        'control' => ['Control', 'Dinks, drops, resets'],
    ];

    /** Scores people can ask for more of. Key => [button label, what we heard]. */
    public const MORE = [
        'power' => ['Power', 'More power'],
        'control' => ['Control and touch', 'Soft touch'],
        'spin' => ['Spin', 'More spin'],
        'hand_speed' => ['Fast hands', 'Quick hands at the kitchen'],
        'forgiveness' => ['Forgiveness', 'A forgiving sweet spot'],
    ];

    /** Key => [label, from cents, to cents or null]. */
    public const BUDGETS = [
        'under-100' => ['Under $100', 0, 9999],
        '100-200' => ['$100 to $200', 10000, 20000],
        'up-to-250' => ['Up to $250', 0, 25000],
        '250-350' => ['$250 to $350', 25000, 35000],
        '350-plus' => ['$350+', 35000, null],
    ];

    public const CORES = [
        '13' => ['13 mm or less (more pop)', 0, 13.4],
        '14-15' => ['14 to 15 mm', 13.5, 15.4],
        '16' => ['16 mm (more control)', 15.5, 16.4],
        '17' => ['17 mm and up', 16.5, 99],
    ];

    public const GRIPS = [
        'small' => ['Small, 4 1/8"', 0, 4.18],
        'medium' => ['Medium, 4 1/4"', 4.19, 4.3],
        'large' => ['Large, 4 3/8"+', 4.31, 9],
    ];

    public const HANDLES = [
        'standard' => ['Standard, under 5.25"', 0, 5.24],
        'long' => ['Long, for two-handed backhand', 5.25, 99],
    ];

    public const ALSO = [
        'in_stock' => 'In stock now',
        'on_sale' => 'On sale',
        'australian' => 'Australian brand',
        'usap' => 'USA Pickleball approved',
        'elbow' => 'Gentle on elbow and wrist',
    ];

    public const FORMATS = ['doubles' => 'Doubles', 'singles' => 'Singles'];

    /** Every answer, with null or [] for "not said". */
    public array $answers = [
        'q' => '', 'level' => null, 'style' => null, 'more' => [], 'budget' => null, 'max' => null, 'sale' => true,
        'shape' => null, 'weight' => null, 'core' => null, 'face' => null, 'grip' => null, 'handle' => null,
        'core_type' => null, 'brand' => null, 'shop' => null, 'also' => [], 'format' => null, 'state' => null,
    ];

    public static function fromRequest(Request $request): self
    {
        $finder = new self;
        $pick = fn (string $key, array $options) => array_key_exists((string) $request->query($key), $options) ? (string) $request->query($key) : null;
        $list = fn (string $key, array $options) => array_values(array_intersect((array) $request->query($key, []), array_keys($options)));

        $text = Str::of((string) (is_string($request->query('q')) ? $request->query('q') : ''))->squish()->limit(1000, '')->value();
        $chosen = array_filter([
            'level' => $pick('level', Club::LEVELS),
            'style' => $pick('style', self::STYLES),
            'more' => array_slice($list('more', self::MORE), 0, 2),
            'budget' => $pick('budget', self::BUDGETS),
            'max' => ctype_digit((string) $request->query('max')) ? min((int) $request->query('max'), 200000) : null,
            'shape' => $pick('shape', Paddle::SHAPES),
            'weight' => $pick('weight', Paddle::WEIGHTS),
            'core' => $pick('core', self::CORES),
            'face' => $pick('face', Paddle::FACES),
            'grip' => $pick('grip', self::GRIPS),
            'handle' => $pick('handle', self::HANDLES),
            'core_type' => $pick('core_type', Paddle::CORE_TYPES),
            'brand' => is_string($request->query('brand')) ? Str::slug($request->query('brand')) ?: null : null,
            'shop' => is_string($request->query('shop')) ? Str::slug($request->query('shop')) ?: null : null,
            'also' => $list('also', self::ALSO),
            'format' => $pick('format', self::FORMATS),
            'state' => in_array($request->query('state'), Venue::STATES, true) ? $request->query('state') : null,
        ], fn ($value) => $value !== null && $value !== []);

        // What they wrote fills in anything the filters didn't say.
        $finder->answers = [...$finder->answers, ...self::read($text), ...$chosen, 'q' => $text];
        // "Count sale prices" is ticked unless the form says otherwise.
        $finder->answers['sale'] = $request->query('sale') !== '0';
        if ($finder->answers['budget'] && isset($chosen['budget']) && ! isset($chosen['max'])) {
            $finder->answers['max'] = null;
        }

        return $finder;
    }

    /**
     * Reads a description like "I'm a beginner in Victoria. I rely on power from the back
     * and quick hands at the net, mostly doubles, budget $250".
     */
    public static function read(string $text): array
    {
        $original = $text;
        $text = Str::lower($text);
        if ($text === '') {
            return [];
        }
        $has = fn (string $pattern) => (bool) preg_match('/\b(?:'.$pattern.')/u', $text);
        $found = [];

        if (preg_match('/\b(?:dupr|rated|rating)\D{0,12}(\d(?:\.\d{1,2})?)/', $text, $dupr)) {
            $rating = (float) $dupr[1];
            $found['level'] = match (true) {
                $rating < 2 => 'new',
                $rating < 3 => 'beginner',
                $rating < 3.5 => 'intermediate',
                $rating < 4.25 => 'advanced',
                default => 'open',
            };
        } else {
            $found['level'] = match (true) {
                $has('never played|new player|new to|brand new|just start|first paddle|complete beginner') => 'new',
                $has('beginner|learning|still new') => 'beginner',
                $has('intermediate|club player|social player') => 'intermediate',
                $has('advanced|competitive|ladder') => 'advanced',
                $has('open level|tournament player|pro level|professional') => 'open',
                default => null,
            };
        }

        $power = $has('power|drive|driving|bang|smash|put.?away|hit hard');
        $touch = $has('dink|soft|touch|drop|reset|control');
        $found['style'] = match (true) {
            $power && $touch => 'all_court',
            $power => 'power',
            $touch => 'control',
            default => null,
        };

        $found['more'] = array_slice(array_keys(array_filter([
            'power' => $power,
            'hand_speed' => $has('quick hands|fast hands|hand speed|hands battle|firefight|volley|sharp|at the kitchen|at the net|at the front'),
            'spin' => $has('spin|topspin|slice'),
            'forgiveness' => $has('forgiving|sweet spot|mishit|mis-hit|off.?cent'),
            'control' => ! $power && $touch,
        ])), 0, 2);

        $found['also'] = $has('elbow|wrist|sore arm|shoulder|injur') ? ['elbow'] : [];
        $found['handle'] = $has('two.?handed|2.?handed') ? 'long' : null;
        $found['format'] = $has('singles') && ! $has('doubles') ? 'singles' : ($has('doubles') ? 'doubles' : null);
        $found['weight'] = $has('light paddle|lightweight') ? 'light' : ($has('heavy paddle|heavier') ? 'heavy' : null);
        $found['shape'] = $has('elongated') ? 'elongated' : ($has('wide ?body') ? 'widebody' : ($has('hybrid') ? 'hybrid' : null));

        // "$250", "250 dollars", "under 150", "budget of 200"
        if (preg_match('/(?:\$\s?|budget\D{0,12}|under\s|up to\s|max(?:imum)?\s)(\d{2,4})(?:\s?dollars)?\b/', $text, $money)
            || preg_match('/\b(\d{2,4})\s?(?:dollars|aud|bucks)\b/', $text, $money)) {
            $found['max'] = (int) $money[1] * 100;
        }

        foreach (Venue::STATE_NAMES as $code => $name) {
            // Codes only in capitals: "act" and "sa" are words too.
            if ($has(Str::lower($name)) || preg_match('/\b'.$code.'\b/', $original)) {
                $found['state'] = $code;
                break;
            }
        }

        return array_filter($found, fn ($value) => $value !== null && $value !== []);
    }

    /** Anything said at all, by filter or in words. */
    public function asked(): bool
    {
        return collect($this->answers)->except(['sale', 'q'])->filter(fn ($value) => $value !== null && $value !== [])->isNotEmpty();
    }

    /** The answers as a query string, for "Change my answers" and the tweak links. */
    public function query(array $changes = []): array
    {
        $answers = [...$this->answers, ...$changes];
        $answers['sale'] = $answers['sale'] ? null : '0';

        return array_filter($answers, fn ($value) => $value !== null && $value !== '' && $value !== []);
    }

    /** @return list<string> "Beginner 2.0 to 2.9", "Power", "Up to $250", "Victoria"... */
    public function heard(): array
    {
        $a = $this->answers;

        return array_values(array_filter([
            $a['level'] ? Club::LEVELS[$a['level']].' '.self::LEVEL_DUPR[$a['level']] : null,
            $a['style'] ? self::STYLES[$a['style']][0] : null,
            ...array_map(fn (string $key) => self::MORE[$key][1], $a['more']),
            $a['format'] ? self::FORMATS[$a['format']] : null,
            $this->budgetLabel(),
            $a['shape'] ? Paddle::SHAPES[$a['shape']][0] : null,
            $a['weight'] ? Paddle::WEIGHTS[$a['weight']][0] : null,
            in_array('elbow', $a['also'], true) ? 'Gentle on the elbow' : null,
            $a['handle'] === 'long' ? 'Two-handed backhand' : null,
            $a['state'] ? Venue::STATE_NAMES[$a['state']] : null,
        ]));
    }

    public function budgetLabel(): ?string
    {
        return match (true) {
            $this->answers['max'] !== null => 'Up to '.self::money($this->answers['max']),
            $this->answers['budget'] !== null => self::BUDGETS[$this->answers['budget']][0],
            default => null,
        };
    }

    /** @return array{0: int, 1: ?int}|null cents */
    private function budgetRange(): ?array
    {
        if ($this->answers['max'] !== null) {
            return [0, $this->answers['max']];
        }

        return $this->answers['budget'] ? array_slice(self::BUDGETS[$this->answers['budget']], 1) : null;
    }

    /**
     * The price that counts for this search: only in-stock or one shop's when asked, and
     * without sale prices when "Count sale prices" is off (the shop's usual price is the RRP).
     */
    public function priceFor(Paddle $paddle): ?PaddlePrice
    {
        $a = $this->answers;

        return $paddle->rankedPrices()
            ->when(in_array('in_stock', $a['also'], true), fn ($prices) => $prices->where('in_stock', true))
            ->when($a['shop'], fn ($prices) => $prices->filter(fn (PaddlePrice $price) => $price->shop?->slug === $a['shop'] || ($a['shop'] === 'brand-store' && $price->isBrandStore())))
            ->first();
    }

    private function countedCents(Paddle $paddle): ?int
    {
        $price = $this->priceFor($paddle);
        if ($price && $price->on_sale && ! $this->answers['sale']) {
            return $paddle->rrp_cents ?? $price->price_cents;
        }

        return $price?->price_cents ?? ($this->answers['shop'] ? null : $paddle->rrp_cents);
    }

    public function passes(Paddle $paddle): bool
    {
        $a = $this->answers;
        $between = fn (?float $value, array $band) => $value !== null && $value >= $band[1] && $value <= $band[2];

        if ($a['level'] && $paddle->levelKeys() && ! in_array($a['level'], $paddle->levelKeys(), true)) {
            return false;
        }
        if ($range = $this->budgetRange()) {
            $cents = $this->countedCents($paddle);
            if ($cents === null || $cents < $range[0] || ($range[1] !== null && $cents > $range[1])) {
                return false;
            }
        }

        return (! $a['shape'] || $paddle->shape === $a['shape'])
            && (! $a['weight'] || $paddle->weightBand() === $a['weight'])
            && (! $a['core'] || $between($paddle->core_mm, self::CORES[$a['core']]))
            && (! $a['face'] || $paddle->face === $a['face'])
            && (! $a['grip'] || $between($paddle->grip_in, self::GRIPS[$a['grip']]))
            && (! $a['handle'] || $between($paddle->handle_in, self::HANDLES[$a['handle']]))
            && (! $a['core_type'] || $paddle->core_type === $a['core_type'])
            && (! $a['brand'] || $paddle->brand?->slug === $a['brand'])
            && (! $a['shop'] || $this->priceFor($paddle) !== null)
            && (! in_array('in_stock', $a['also'], true) || $paddle->prices->contains('in_stock', true))
            && (! in_array('on_sale', $a['also'], true) || $paddle->prices->contains('on_sale', true))
            && (! in_array('australian', $a['also'], true) || $paddle->brand?->is_australian)
            && (! in_array('usap', $a['also'], true) || $paddle->usap_approved)
            && (! in_array('elbow', $a['also'], true) || $paddle->elbow_friendly);
    }

    /** How much each score counts: 1 each, plus what they said. */
    public function weights(): array
    {
        $a = $this->answers;
        $weights = array_fill_keys(array_keys(Paddle::SCORES), 1.0);
        foreach (['power' => ['power' => 2], 'control' => ['control' => 2], 'all_court' => ['power' => 1, 'control' => 1]][$a['style']] ?? [] as $key => $extra) {
            $weights[$key] += $extra;
        }
        foreach ($a['more'] as $key) {
            $weights[$key] += 3;
        }
        if ($a['format'] === 'singles') {
            $weights['power'] += 1;
        } elseif ($a['format'] === 'doubles') {
            $weights['hand_speed'] += 0.5;
            $weights['control'] += 0.5;
        }
        if (in_array('elbow', $a['also'], true)) {
            $weights['forgiveness'] += 1;
        }

        return $weights;
    }

    /** The paddle's scores weighted by what they asked for, as a percentage. Unscored measures count as 5. */
    public function match(Paddle $paddle): int
    {
        $weights = $this->weights();
        $total = 0;
        foreach ($paddle->scores() as $key => $score) {
            $total += $weights[$key] * ($score ?? 5);
        }

        return (int) round($total / (10 * array_sum($weights)) * 100);
    }

    /**
     * Matching paddles, best match first; a cheaper paddle wins a tie.
     *
     * @param  Collection<int, Paddle>  $paddles
     * @return Collection<int, object{paddle: Paddle, match: int, price: ?PaddlePrice}>
     */
    public function rank(Collection $paddles): Collection
    {
        return $paddles->filter(fn (Paddle $paddle) => $this->passes($paddle))
            ->map(fn (Paddle $paddle) => (object) ['paddle' => $paddle, 'match' => $this->match($paddle), 'price' => $this->priceFor($paddle)])
            ->sortBy(fn (object $row) => [-$row->match, $row->price?->price_cents ?? PHP_INT_MAX, $row->paddle->fullName()])
            ->values();
    }

    /** The measures they care about most, in order: what they want more of, then their style. */
    public function priorities(): array
    {
        $style = ['power' => ['power'], 'control' => ['control'], 'all_court' => ['power', 'control']][$this->answers['style']] ?? [];

        return array_values(array_unique([...$this->answers['more'], ...$style]));
    }

    /** The score tile marked "Top for you": their best measure among what they asked for. */
    public function topFor(Paddle $paddle): ?string
    {
        $scores = array_filter($paddle->scores(), fn ($score) => $score !== null);
        $wanted = array_intersect_key($scores, array_flip($this->priorities())) ?: $scores;
        arsort($wanted);

        return array_key_first($wanted);
    }

    /** Why a paddle suits them, in a few sentences built from their answers and its numbers. */
    public function why(Paddle $paddle, ?PaddlePrice $price): string
    {
        $scores = $paddle->scores();
        $wanted = array_slice($this->priorities(), 0, 2);
        $sentences = [];

        if ($wanted) {
            $asked = collect($wanted)->map(fn (string $key) => Str::lower(Paddle::SCORES[$key][0]))->join(' and ');
            $got = collect($wanted)->map(fn (string $key) => Paddle::score($scores[$key]).' for '.Str::lower(Paddle::SCORES[$key][0]))->join(' and ');
            $sentences[] = "You asked for {$asked}. It scores {$got}.";
        }
        if ($paddle->summary) {
            $sentences[] = Str::ucfirst(rtrim($paddle->summary, '.')).'.';
        }
        if ($this->answers['level'] && in_array($this->answers['level'], $paddle->levelKeys(), true)) {
            $sentences[] = 'It suits '.Str::lower(Club::LEVELS[$this->answers['level']]).' players.';
        }
        $range = $this->budgetRange();
        if ($price && $range && $range[1] !== null && $range[1] - $price->price_cents >= 1000) {
            $sentences[] = 'It leaves '.self::money($range[1] - $price->price_cents).' of your '.self::money($range[1]).' budget for shoes and balls.';
        }

        return implode(' ', $sentences);
    }

    /** "$250", or "$79.99" with cents. */
    public static function money(int $cents): string
    {
        return '$'.($cents % 100 ? number_format($cents / 100, 2) : number_format(intdiv($cents, 100)));
    }
}

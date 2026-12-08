<?php

namespace App\Support\Gear;

use App\Models\Paddle;

/**
 * One formula for every paddle: each score starts at 5 out of 10 and the specs move it.
 * The admin form shows the result next to each score as a guide; the team can adjust
 * it after playing the paddle. The "How we score paddles" page explains the same rules.
 */
final class Scoring
{
    /** Plain-English version of the rules below, for the public page. */
    public const RULES = [
        'Every paddle starts at 5 out of 10 on each measure.',
        'Weight: every 10 g over 225 g adds power and stability, and takes away hand speed. Lighter paddles do the opposite.',
        'Core: thinner cores (13 to 14 mm) add power; thicker cores (16 mm and up) add control and soak up pace.',
        'Face: raw carbon adds the most spin and control, then carbon fibre, then graphite. Fibreglass adds pop but little spin.',
        'Shape: elongated paddles add reach and power but have a smaller sweet spot; widebody paddles are the most forgiving and quickest in hand battles.',
        'Swing weight and twist weight, when the brand lists them, fine-tune power, hand speed and forgiveness.',
        'Scores are rounded to the nearest half, kept between 1 and 10, and checked by our team.',
    ];

    /** @return array<string, ?float> */
    public static function fromSpecs(Paddle $paddle): array
    {
        $empty = array_fill_keys(array_keys(Paddle::SCORES), null);
        if (! $paddle->weight_g && ! $paddle->core_mm && ! $paddle->face && ! $paddle->shape) {
            return $empty;
        }

        $s = array_fill_keys(array_keys(Paddle::SCORES), 5.0);

        if ($paddle->weight_g) {
            $heavier = ($paddle->weight_g - 225) / 10;
            $s['power'] += $heavier;
            $s['hand_speed'] -= $heavier;
            $s['forgiveness'] += $heavier / 2;
        }

        if ($paddle->core_mm) {
            $thinner = (16 - $paddle->core_mm) / 2;
            $s['power'] += $thinner;
            $s['control'] -= $thinner;
            $s['forgiveness'] -= $thinner / 2;
        }

        [$spin, $control, $power] = match ($paddle->face) {
            'raw_carbon' => [2.5, 1, 0],
            'carbon' => [1.5, 1, 0],
            'graphite' => [0.5, 0.5, 0],
            'fibreglass' => [0, -0.5, 1],
            default => [0, 0, 0],
        };
        $s['spin'] += $spin;
        $s['control'] += $control;
        $s['power'] += $power;

        if ($paddle->shape === 'elongated') {
            $s['power'] += 1;
            $s['hand_speed'] -= 0.5;
            $s['forgiveness'] -= 1;
        } elseif ($paddle->shape === 'widebody') {
            $s['power'] -= 0.5;
            $s['hand_speed'] += 0.5;
            $s['forgiveness'] += 1.5;
        }

        if ($paddle->core_type === 'foam') {
            $s['power'] += 1;
            $s['forgiveness'] += 0.5;
        } elseif ($paddle->core_type === 'honeycomb_foam') {
            $s['power'] += 0.5;
        }

        if ($paddle->swing_weight) {
            $swing = ($paddle->swing_weight - 110) / 10;
            $s['power'] += $swing;
            $s['hand_speed'] -= $swing;
        }

        if ($paddle->twist_weight) {
            $s['forgiveness'] += $paddle->twist_weight - 6.2;
        }

        return array_map(fn (float $score) => max(1, min(10, round($score * 2) / 2)), $s);
    }
}

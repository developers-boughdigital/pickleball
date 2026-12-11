<?php

namespace App\Support\Concerns;

use Carbon\CarbonImmutable;
use DateInterval;
use DateTimeInterface;
use Illuminate\Support\Str;
use RuntimeException;

/** Reading the client's sheets: yes/no cells, Australian dates, dollar amounts, Excel cells as text. */
trait ReadsSheetCells
{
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
}

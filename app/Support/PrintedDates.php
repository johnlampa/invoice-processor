<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Throwable;

/**
 * Turns dates as printed into real ones. 12/04/2026 is April or December depending on the country,
 * so both readings are tried and the payment term usually shows which one makes sense.
 */
final readonly class PrintedDates
{
    private const LONGEST_TERM_DAYS = 120;

    private const NUMERIC = '/^(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4})$/';

    private function __construct(
        public ?string $issued,
        public ?string $due,
        public bool $ambiguous = false,
    ) {}

    public static function resolve(?string $issued, ?string $due): self
    {
        $readings = [];

        foreach ([true, false] as $monthFirst) {
            $reading = new self(self::parse($issued, $monthFirst), self::parse($due, $monthFirst));

            if ($reading->issued !== null && ($due === null || $reading->due !== null)) {
                $readings[] = $reading;
            }
        }

        if ($readings === []) {
            return new self(self::parse($issued, true), self::parse($due, true));
        }

        if (count($readings) === 1 || $readings[0] == $readings[1]) {
            return $readings[0];
        }

        $sensible = array_values(array_filter($readings, fn (self $r) => $r->hasSensibleTerm()));

        return count($sensible) === 1
            ? $sensible[0]
            : new self($readings[0]->issued, $readings[0]->due, ambiguous: true);
    }

    private function hasSensibleTerm(): bool
    {
        if ($this->due === null) {
            return true;
        }

        $days = Carbon::parse($this->issued)->diffInDays(Carbon::parse($this->due));

        return $days >= 0 && $days <= self::LONGEST_TERM_DAYS;
    }

    private static function parse(?string $printed, bool $monthFirst): ?string
    {
        $printed = trim((string) $printed);

        if (preg_match(self::NUMERIC, $printed, $m)) {
            [$month, $day] = $monthFirst ? [(int) $m[1], (int) $m[2]] : [(int) $m[2], (int) $m[1]];

            return checkdate($month, $day, (int) $m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $month, $day) : null;
        }

        // Without a year, or with a word like "today", there is no date to trust.
        if (! preg_match('/\b\d{4}\b/', $printed)) {
            return null;
        }

        try {
            return Carbon::parse($printed)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}

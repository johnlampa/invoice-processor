<?php

namespace App\Support;

/** Amounts are integer cents everywhere. Floats never hold money. */
class Money
{
    public static function parse(string|int|float|null $raw): ?int
    {
        if ($raw === null) {
            return null;
        }

        $text = trim((string) $raw);
        $negative = str_contains($text, '-') || (str_starts_with($text, '(') && str_ends_with($text, ')'));
        $digits = preg_replace('/[^\d.,]/', '', $text) ?? '';

        if (! preg_match('/\d/', $digits)) {
            return null;
        }

        // The last separator is a decimal point only when one or two digits follow it, so 1.234,50 and 1,234 both work.
        if (preg_match('/^(.*)[.,](\d{1,2})$/', $digits, $m)) {
            $whole = preg_replace('/\D/', '', $m[1]);
            $cents = str_pad($m[2], 2, '0');
        } else {
            $whole = preg_replace('/\D/', '', $digits);
            $cents = '00';
        }

        $value = (int) ($whole.$cents);

        return $negative ? -$value : $value;
    }

    public static function format(?int $cents, ?string $currency = 'USD'): string
    {
        if ($cents === null) {
            return 'Not found';
        }

        $symbol = $currency === 'USD' || $currency === null ? '$' : $currency.' ';

        return ($cents < 0 ? '-' : '').$symbol.number_format(abs($cents) / 100, 2);
    }

    public static function decimal(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}

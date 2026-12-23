<?php

namespace App\Support;

use Illuminate\Support\Str;

class Normalize
{
    /** Vendors write the same number as INV-0042, inv 42 or INV0042. */
    public static function invoiceNumber(string $number): string
    {
        $clean = Str::upper(preg_replace('/[^a-z0-9]+/i', '', $number) ?? '');
        $clean = preg_replace('/^(INVOICE|INV)(?=\d)/', '', $clean) ?? $clean;

        return ltrim($clean, '0') ?: '0';
    }

    public static function companyName(string $name): string
    {
        $clean = Str::lower(preg_replace('/[^a-z0-9 ]+/i', '', str_replace('&', ' and ', $name)) ?? '');

        return Str::squish(preg_replace('/\b(inc|llc|ltd|limited|corp|corporation|co|company)\b/', '', $clean) ?? $clean);
    }

    public static function identifier(?string $value): ?string
    {
        $clean = Str::upper(preg_replace('/[^a-z0-9]+/i', '', (string) $value) ?? '');

        return $clean === '' ? null : $clean;
    }
}

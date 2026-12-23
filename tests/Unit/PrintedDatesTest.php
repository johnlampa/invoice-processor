<?php

namespace Tests\Unit;

use App\Support\PrintedDates;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PrintedDatesTest extends TestCase
{
    #[DataProvider('dates')]
    public function test_it_reads_printed_dates(?string $issued, ?string $due, ?string $expectedIssued, ?string $expectedDue, bool $ambiguous): void
    {
        $dates = PrintedDates::resolve($issued, $due);

        $this->assertSame([$expectedIssued, $expectedDue, $ambiguous], [$dates->issued, $dates->due, $dates->ambiguous]);
    }

    /** @return array<string, array{?string, ?string, ?string, ?string, bool}> */
    public static function dates(): array
    {
        return [
            'words' => ['Dec 5, 2026', '4 Jan 2027', '2026-12-05', '2027-01-04', false],
            'iso' => ['2026-12-05', '2027-01-04', '2026-12-05', '2027-01-04', false],
            'us, settled by the term' => ['12/04/2026', '01/03/2027', '2026-12-04', '2027-01-03', false],
            'european, settled by the term' => ['04.12.2026', '03.01.2027', '2026-12-04', '2027-01-03', false],
            'only one order is possible' => ['25/11/2026', '09/12/2026', '2026-11-25', '2026-12-09', false],
            'same either way' => ['05/05/2026', '06/06/2026', '2026-05-05', '2026-06-06', false],
            'no way to tell' => ['03/04/2026', null, '2026-03-04', null, true],
            'due before issued' => ['Dec 5, 2026', 'Nov 25, 2026', '2026-12-05', '2026-11-25', false],
            'not a date' => ['today', 'on receipt', null, null, false],
            'impossible' => ['13/13/2026', null, null, null, false],
            'missing' => [null, null, null, null, false],
        ];
    }
}

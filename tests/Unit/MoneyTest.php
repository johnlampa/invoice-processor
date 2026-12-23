<?php

namespace Tests\Unit;

use App\Support\Money;
use App\Support\Normalize;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    #[DataProvider('amounts')]
    public function test_it_parses_printed_amounts(?string $printed, ?int $cents): void
    {
        $this->assertSame($cents, Money::parse($printed));
    }

    /** @return array<string, array{?string, ?int}> */
    public static function amounts(): array
    {
        return [
            'us' => ['$1,234.50', 123450],
            'european' => ['1.234,50 EUR', 123450],
            'thousands only' => ['1,234', 123400],
            'one decimal' => ['12.5', 1250],
            'millions' => ['1,234,567.89', 123456789],
            'negative' => ['-45.00', -4500],
            'accounting negative' => ['(45.00)', -4500],
            'zero' => ['0.00', 0],
            'words' => ['n/a', null],
            'missing' => [null, null],
        ];
    }

    public function test_invoice_numbers_are_compared_without_formatting(): void
    {
        foreach (['INV-2041', 'inv 02041', 'Invoice 2041', '2041'] as $number) {
            $this->assertSame('2041', Normalize::invoiceNumber($number));
        }

        $this->assertNotSame(Normalize::invoiceNumber('A-2041'), Normalize::invoiceNumber('2041'));
    }
}

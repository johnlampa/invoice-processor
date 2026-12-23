<?php

namespace App\Data;

use App\Exceptions\UnreadableInvoice;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Throwable;

final readonly class ExtractedInvoice
{
    /**
     * @param  list<ExtractedLine>  $lines
     * @param  list<string>  $unverified  fields that could not be found in the document text
     */
    public function __construct(
        public ?string $vendorName,
        public ?string $taxId,
        public ?string $invoiceNumber,
        public ?string $poNumber,
        public ?string $invoiceDate,
        public ?string $dueDate,
        public string $currency,
        public ?string $bankAccount,
        public ?int $subtotal,
        public ?int $tax,
        public ?int $total,
        public array $lines,
        public string $source,
        public array $unverified = [],
    ) {}

    /**
     * Amounts arrive as printed text and are parsed here, so an extractor never does arithmetic.
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $unverified
     */
    public static function fromArray(array $data, string $source, array $unverified = []): self
    {
        $validator = Validator::make($data, [
            'vendor_name' => ['nullable', 'string', 'max:190'],
            'tax_id' => ['nullable', 'string', 'max:60'],
            'invoice_number' => ['nullable', 'string', 'max:60'],
            'po_number' => ['nullable', 'string', 'max:60'],
            'invoice_date' => ['nullable', 'string', 'max:40'],
            'due_date' => ['nullable', 'string', 'max:40'],
            'currency' => ['nullable', 'string', 'size:3'],
            'bank_account' => ['nullable', 'string', 'max:60'],
            'subtotal' => ['nullable', 'string', 'max:30'],
            'tax' => ['nullable', 'string', 'max:30'],
            'total' => ['nullable', 'string', 'max:30'],
            'lines' => ['present', 'array', 'max:200'],
            'lines.*.sku' => ['nullable', 'string', 'max:60'],
            'lines.*.description' => ['required', 'string', 'max:300'],
            'lines.*.quantity' => ['required', 'numeric', 'between:-100000,100000'],
            'lines.*.unit_price' => ['required', 'string', 'max:30'],
            'lines.*.amount' => ['required', 'string', 'max:30'],
        ]);

        if ($validator->fails()) {
            throw new UnreadableInvoice($validator->errors()->first());
        }

        $valid = $validator->validated();
        $text = fn (string $key): ?string => ($value = trim((string) ($valid[$key] ?? ''))) === '' ? null : $value;

        return new self(
            vendorName: $text('vendor_name'),
            taxId: $text('tax_id'),
            invoiceNumber: $text('invoice_number'),
            poNumber: $text('po_number'),
            invoiceDate: self::date($text('invoice_date')),
            dueDate: self::date($text('due_date')),
            currency: strtoupper($text('currency') ?? 'USD'),
            bankAccount: $text('bank_account'),
            subtotal: Money::parse($text('subtotal')),
            tax: Money::parse($text('tax')),
            total: Money::parse($text('total')),
            lines: array_values(array_map(fn (array $line) => new ExtractedLine(
                sku: ($line['sku'] ?? null) ?: null,
                description: trim($line['description']),
                quantity: (float) $line['quantity'],
                unitPrice: Money::parse($line['unit_price']) ?? 0,
                amount: Money::parse($line['amount']) ?? 0,
            ), $valid['lines'])),
            source: $source,
            unverified: $unverified,
        );
    }

    private static function date(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        try {
            return Carbon::parse($raw)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }
}

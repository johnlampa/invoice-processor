<?php

namespace App\Services\Extraction;

use App\Contracts\InvoiceExtractor;
use App\Data\ExtractedInvoice;
use App\Exceptions\UnreadableInvoice;
use App\Models\Invoice;
use App\Support\PdfReader;

/** Reads invoices that print "Label: value" and one line per item. No AI involved. */
class TextExtractor implements InvoiceExtractor
{
    private const AMOUNT = '-?[$€£]?\s?\d[\d.,]*\d|\d';

    private const LABELS = [
        'invoice_number' => 'invoice\s*(?:number|no\.?|num|#)',
        'po_number' => '(?:p\.?o\.?|purchase order)\s*(?:number|no\.?|#)?',
        'invoice_date' => '(?:invoice date|date of issue|issued|date)',
        'due_date' => '(?:due date|payment due|due)',
        'tax_id' => '(?:tax id|ein|vat (?:id|no\.?))',
        'bank_account' => '(?:account(?: no\.?| number)?|iban)',
    ];

    public function __construct(private PdfReader $pdf) {}

    public function extract(string $path, ?Invoice $invoice = null): ExtractedInvoice
    {
        $text = $this->pdf->text($path);

        if (mb_strlen($text) < 40) {
            throw new UnreadableInvoice('This looks like a scan. It has no text to read.');
        }

        $data = array_map(fn (string $label) => $this->labelled($text, $label), self::LABELS);

        return ExtractedInvoice::fromArray([
            ...$data,
            'vendor_name' => $this->vendorName($text),
            'currency' => preg_match('/\b(USD|EUR|GBP|CAD)\b/', $text, $m) ? $m[1] : 'USD',
            'subtotal' => $this->amount($text, 'sub\s?total'),
            'tax' => $this->amount($text, '(?:sales tax|tax|vat)(?:\s*\([^)]*\))?'),
            'total' => $this->amount($text, '(?:total due|amount due|balance due|grand total|total)'),
            'lines' => $this->lines($text),
        ], 'rules');
    }

    private function labelled(string $text, string $label): ?string
    {
        return preg_match('/(?:^|\s{2,})'.$label.'[ \t]*[:#][ \t]*(\S(?:[^\n]*?\S)?)(?=\s{2,}|\n|$)/im', $text, $m) ? $m[1] : null;
    }

    private function amount(string $text, string $label): ?string
    {
        return preg_match('/(?:^|\s{2,})'.$label.'[ \t]*:?[ \t]*('.self::AMOUNT.')(?:[ \t]*[A-Z]{3})?[ \t]*$/im', $text, $m) ? $m[1] : null;
    }

    private function vendorName(string $text): ?string
    {
        $first = preg_split('/\s{2,}|\n/', trim($text))[0] ?? '';

        return $first === '' || strcasecmp($first, 'invoice') === 0 ? null : $first;
    }

    /** @return list<array<string, mixed>> */
    private function lines(string $text): array
    {
        $pattern = '/^\s*(?<sku>[A-Z]{2,}-[A-Z0-9-]+)\s+(?<description>\S.*?)\s{2,}(?<quantity>\d+(?:\.\d+)?)\s+(?<unit>'.self::AMOUNT.')\s+(?<amount>'.self::AMOUNT.')\s*$/m';
        preg_match_all($pattern, $text, $rows, PREG_SET_ORDER);

        return array_map(fn (array $row) => [
            'sku' => $row['sku'],
            'description' => $row['description'],
            'quantity' => $row['quantity'],
            'unit_price' => $row['unit'],
            'amount' => $row['amount'],
        ], $rows);
    }
}

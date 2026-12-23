<?php

namespace App\Services;

use App\Data\Finding;
use App\Enums\InvoiceStatus;
use App\Enums\Issue;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\PurchaseOrderLine;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

class InvoiceChecker
{
    /** @return list<Finding> */
    public function check(Invoice $invoice): array
    {
        return [
            ...$this->requiredFields($invoice),
            ...$this->arithmetic($invoice),
            ...$this->dates($invoice),
            ...$this->vendor($invoice),
            ...$this->duplicates($invoice),
            ...$this->order($invoice),
            ...$this->limits($invoice),
        ];
    }

    /** @return list<Finding> */
    private function requiredFields(Invoice $invoice): array
    {
        $findings = [];
        $required = ['invoice_number' => 'invoice number', 'invoice_date' => 'invoice date', 'total' => 'total'];

        foreach ($required as $field => $label) {
            if ($invoice->{$field} === null) {
                $findings[] = new Finding(Issue::MissingField, "No {$label} was found.");
            }
        }

        if ($invoice->lines->isEmpty()) {
            $findings[] = new Finding(Issue::MissingField, 'No line items were found.');
        }

        if ($invoice->unverified_fields) {
            $fields = str_replace('_', ' ', implode(', ', $invoice->unverified_fields));
            $findings[] = new Finding(Issue::UnverifiedField, "Could not confirm against the document text: {$fields}.");
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function arithmetic(Invoice $invoice): array
    {
        $findings = [];
        $mismatch = function (string $what, int $printed, int $expected) use (&$findings, $invoice) {
            if (abs($printed - $expected) > 1) {
                $findings[] = new Finding(Issue::TotalsMismatch, sprintf(
                    '%s is %s but should be %s.', $what,
                    Money::format($printed, $invoice->currency), Money::format($expected, $invoice->currency),
                ));
            }
        };

        foreach ($invoice->lines as $line) {
            $mismatch("Line \"{$line->description}\"", $line->amount, (int) round($line->quantity * $line->unit_price));
        }

        $lineTotal = (int) $invoice->lines->sum('amount');
        $subtotal = $invoice->subtotal ?? $lineTotal;

        if ($invoice->lines->isNotEmpty()) {
            $mismatch('The subtotal', $subtotal, $lineTotal);
        }

        if ($invoice->total !== null) {
            $mismatch('The total', $invoice->total, $subtotal + ($invoice->tax ?? 0));

            if ($invoice->total <= 0) {
                $findings[] = new Finding(Issue::TotalsMismatch, 'The total is not positive. Handle credit notes in the accounting system.');
            }
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function dates(Invoice $invoice): array
    {
        return match (true) {
            $invoice->invoice_date === null => [],
            $invoice->invoice_date->isAfter(now()->addDay()) => [new Finding(Issue::InvalidDate, 'The invoice date is in the future.')],
            $invoice->invoice_date->isBefore(now()->subYear()) => [new Finding(Issue::InvalidDate, 'The invoice is more than a year old.')],
            $invoice->due_date !== null && $invoice->due_date->isBefore($invoice->invoice_date) => [new Finding(Issue::InvalidDate, 'The due date is before the invoice date.')],
            default => [],
        };
    }

    /** @return list<Finding> */
    private function vendor(Invoice $invoice): array
    {
        $vendor = $invoice->vendor;

        if ($vendor === null) {
            return [new Finding(Issue::UnknownVendor, 'No approved vendor matches '.($invoice->vendor_name ?? 'this invoice').'.')];
        }

        if ($invoice->bank_account === null || $invoice->bank_account === $vendor->bank_account) {
            return [];
        }

        $onFile = $vendor->bank_account === null ? 'none on file' : 'on file: ending '.substr($vendor->bank_account, -4);

        return [new Finding(
            Issue::BankDetailsChanged,
            'The bank account ends in '.substr($invoice->bank_account, -4)." ({$onFile}). Call the vendor on a known number before paying.",
        )];
    }

    /** @return list<Finding> */
    private function duplicates(Invoice $invoice): array
    {
        if ($invoice->vendor_id === null) {
            return [];
        }

        // Only the later copy is flagged, otherwise two copies in review would block each other forever.
        $others = fn () => Invoice::query()
            ->whereKeyNot($invoice->id)
            ->where('vendor_id', $invoice->vendor_id)
            ->whereNotIn('status', [InvoiceStatus::Rejected, InvoiceStatus::Failed])
            ->where(fn (Builder $q) => $q
                ->where('id', '<', $invoice->id)
                ->orWhereIn('status', [InvoiceStatus::Approved, InvoiceStatus::Exported]));

        if ($invoice->invoice_number_key !== null
            && $same = $others()->where('invoice_number_key', $invoice->invoice_number_key)->first()) {
            return [new Finding(Issue::DuplicateInvoice, "Invoice {$same->invoice_number} from this vendor was already received on {$same->created_at->format('M j')}.")];
        }

        if ($invoice->total === null || $invoice->invoice_date === null) {
            return [];
        }

        $days = config('invoices.duplicate_window_days');
        $similar = $others()->where('total', $invoice->total)
            ->whereBetween('invoice_date', [
                $invoice->invoice_date->copy()->subDays($days)->startOfDay(),
                $invoice->invoice_date->copy()->addDays($days)->endOfDay(),
            ])
            ->first();

        return $similar === null ? [] : [new Finding(
            Issue::PossibleDuplicate,
            "Invoice {$similar->invoice_number} from this vendor has the same total and a similar date.",
        )];
    }

    /** @return list<Finding> */
    private function order(Invoice $invoice): array
    {
        $order = $invoice->purchaseOrder;

        if ($order === null) {
            return [new Finding(Issue::UnknownPo, $invoice->po_number === null
                ? 'No purchase order number was found.'
                : "Purchase order {$invoice->po_number} does not exist.")];
        }

        $findings = [];

        if ($invoice->vendor_id !== null && $order->vendor_id !== $invoice->vendor_id) {
            $findings[] = new Finding(Issue::PoVendorMismatch, "{$order->number} belongs to {$order->vendor->name}.");
        }

        if ($order->currency !== $invoice->currency) {
            $findings[] = new Finding(Issue::CurrencyMismatch, "{$order->number} is in {$order->currency}, the invoice is in {$invoice->currency}.");
        }

        return [...$findings, ...$this->orderLines($invoice)];
    }

    /**
     * Three-way match: what was ordered, what arrived, and what we are being charged for.
     *
     * @return list<Finding>
     */
    private function orderLines(Invoice $invoice): array
    {
        $findings = [];

        foreach ($invoice->lines->groupBy('purchase_order_line_id') as $lines) {
            /** @var ?PurchaseOrderLine $ordered */
            $ordered = $lines->first()?->purchaseOrderLine;

            if ($ordered === null) {
                foreach ($lines as $line) {
                    $findings[] = new Finding(Issue::LineNotOnPo, "\"{$line->description}\" (".Money::format($line->amount, $invoice->currency).') is not on the purchase order.');
                }

                continue;
            }

            $limit = (int) round($ordered->unit_price * (1 + config('invoices.price_tolerance')));
            $highest = (int) $lines->max(fn (InvoiceLine $line) => $line->unit_price);

            if ($highest > $limit) {
                $findings[] = new Finding(Issue::PriceAbovePo, sprintf(
                    '%s costs %s each. The order says %s.', $ordered->description,
                    Money::format($highest, $invoice->currency), Money::format($ordered->unit_price, $invoice->currency),
                ));
            }

            $billed = (float) $lines->sum('quantity');
            $billable = $ordered->quantity_received - $ordered->quantity_invoiced;

            if ($billed > $billable + 0.0005) {
                $findings[] = new Finding(Issue::QuantityNotReceived, sprintf(
                    '%s: billed for %s, but only %s received and not yet invoiced.',
                    $ordered->description, $this->number($billed), $this->number(max(0, $billable)),
                ));
            }
        }

        return $findings;
    }

    /** @return list<Finding> */
    private function limits(Invoice $invoice): array
    {
        $limit = config('invoices.auto_approval_limit');

        return $invoice->total !== null && $invoice->total > $limit
            ? [new Finding(Issue::OverAutoApprovalLimit, 'Invoices over '.Money::format($limit).' always need a person.')]
            : [];
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3), '0'), '.');
    }
}

<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\Vendor;
use App\Support\Normalize;
use Illuminate\Support\Collection;

class InvoiceMatcher
{
    /** Link an invoice to its vendor, purchase order and order lines. */
    public function match(Invoice $invoice, ?Vendor $chosenVendor = null): void
    {
        $order = $this->findOrder($invoice);

        $invoice->vendor()->associate($chosenVendor ?? $this->findVendor($invoice));
        $invoice->purchaseOrder()->associate($order);
        $invoice->save();

        $orderLines = $order === null ? new Collection : $order->lines;

        foreach ($invoice->lines()->get() as $line) {
            $line->purchaseOrderLine()->associate($this->findOrderLine($line, $orderLines))->save();
        }

        $invoice->load(['vendor', 'purchaseOrder.lines', 'lines.purchaseOrderLine']);
    }

    private function findVendor(Invoice $invoice): ?Vendor
    {
        // A tax ID is decisive. Falling back to the name when it is unknown would let an impostor borrow a real name.
        if ($invoice->tax_id !== null) {
            $vendor = Vendor::where('tax_id', $invoice->tax_id)->first();

            if ($vendor !== null || $invoice->vendor_name === null) {
                return $vendor;
            }

            return Vendor::where('name_key', Normalize::companyName($invoice->vendor_name))->whereNull('tax_id')->first();
        }

        return $invoice->vendor_name === null
            ? null
            : Vendor::where('name_key', Normalize::companyName($invoice->vendor_name))->first();
    }

    private function findOrder(Invoice $invoice): ?PurchaseOrder
    {
        $wanted = Normalize::identifier($invoice->po_number);

        if ($wanted === null) {
            return null;
        }

        return PurchaseOrder::with('lines')
            ->whereIn('number', array_unique([$invoice->po_number, $wanted, preg_replace('/^PO(?=\d)/', 'PO-', $wanted), 'PO-'.$wanted]))
            ->first();
    }

    /** @param Collection<int, PurchaseOrderLine> $orderLines */
    private function findOrderLine(InvoiceLine $line, Collection $orderLines): ?PurchaseOrderLine
    {
        if ($sku = Normalize::identifier($line->sku)) {
            return $orderLines->first(fn (PurchaseOrderLine $o) => Normalize::identifier($o->sku) === $sku);
        }

        $description = Normalize::identifier($line->description);

        return $orderLines->first(fn (PurchaseOrderLine $o) => Normalize::identifier($o->description) === $description);
    }
}

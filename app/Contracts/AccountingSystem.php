<?php

namespace App\Contracts;

use App\Models\Invoice;

interface AccountingSystem
{
    /**
     * Create a bill and return its ID. Must be safe to call more than once for the same invoice.
     */
    public function createBill(Invoice $invoice): string;
}

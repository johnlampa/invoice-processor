<?php

namespace App\Services\Accounting;

use App\Contracts\AccountingSystem;
use App\Models\Invoice;
use Illuminate\Support\Facades\Log;

/** Stands in for QuickBooks, Xero or an ERP so the project runs without an account. */
class SandboxAccounting implements AccountingSystem
{
    public function createBill(Invoice $invoice): string
    {
        Log::info('Sandbox bill created', ['invoice' => $invoice->id, 'total' => $invoice->total]);

        return 'BILL-'.strtoupper(substr(sha1($invoice->id), 0, 8));
    }
}

<?php

namespace App\Contracts;

use App\Data\ExtractedInvoice;
use App\Exceptions\UnreadableInvoice;
use App\Models\Invoice;

interface InvoiceExtractor
{
    /** @throws UnreadableInvoice */
    public function extract(string $path, ?Invoice $invoice = null): ExtractedInvoice;
}

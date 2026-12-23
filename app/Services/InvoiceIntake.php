<?php

namespace App\Services;

use App\Jobs\ProcessInvoice;
use App\Models\Invoice;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InvoiceIntake
{
    /** The same file always maps to the same invoice, however many times it is sent. */
    public function receive(string $contents, string $fileName, string $source, bool $process = true): Invoice
    {
        $hash = hash('sha256', $contents);
        $path = "invoices/{$hash}.pdf";

        if (! Invoice::where('file_hash', $hash)->exists()) {
            Storage::put($path, $contents);
        }

        $invoice = Invoice::firstOrCreate(['file_hash' => $hash], [
            'file_name' => Str::limit(basename($fileName), 180, ''),
            'file_path' => $path,
            'source' => $source,
        ]);

        if ($invoice->wasRecentlyCreated) {
            $invoice->record('received', context: ['source' => $source]);

            if ($process) {
                ProcessInvoice::dispatch($invoice);
            }
        }

        return $invoice;
    }
}

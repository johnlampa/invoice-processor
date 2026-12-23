<?php

namespace App\Jobs;

use App\Contracts\AccountingSystem;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

class ExportInvoice implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public int $uniqueFor = 3600;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public Invoice $invoice) {}

    public function uniqueId(): string
    {
        return $this->invoice->id;
    }

    public function handle(AccountingSystem $accounting): void
    {
        if ($this->invoice->status !== InvoiceStatus::Approved) {
            return;
        }

        $billId = $accounting->createBill($this->invoice);

        $this->invoice->update(['status' => InvoiceStatus::Exported, 'bill_id' => $billId, 'export_error' => null]);
        $this->invoice->record('exported', context: ['bill' => $billId]);
    }

    public function failed(?Throwable $e): void
    {
        $reason = Str::limit((string) $e?->getMessage(), 200);
        $this->invoice->update(['export_error' => $reason]);
        $this->invoice->record('export_failed', context: ['reason' => $reason]);
    }
}

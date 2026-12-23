<?php

namespace App\Jobs;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Services\InvoiceProcessor;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

class ProcessInvoice implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    public int $uniqueFor = 900;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public Invoice $invoice) {}

    public function uniqueId(): string
    {
        return $this->invoice->id;
    }

    public function handle(InvoiceProcessor $processor): void
    {
        $processor->process($this->invoice);
    }

    public function failed(?Throwable $e): void
    {
        // Never overwrite a decision that was already made.
        $updated = Invoice::whereKey($this->invoice->id)
            ->where('status', InvoiceStatus::Received)
            ->update(['status' => InvoiceStatus::Failed]);

        if ($updated === 0) {
            return;
        }

        $this->invoice->record('processing_failed', context: ['reason' => Str::limit((string) $e?->getMessage(), 200)]);
    }
}

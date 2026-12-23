<?php

namespace App\Services;

use App\Contracts\InvoiceExtractor;
use App\Data\ExtractedLine;
use App\Data\Finding;
use App\Enums\InvoiceStatus;
use App\Enums\Issue;
use App\Exceptions\UnreadableInvoice;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class InvoiceProcessor
{
    public function __construct(
        private InvoiceExtractor $extractor,
        private InvoiceMatcher $matcher,
        private InvoiceChecker $checker,
        private InvoiceApproval $approval,
    ) {}

    public function process(Invoice $invoice): void
    {
        if ($invoice->processed_at !== null) {
            return;
        }

        try {
            $data = $this->extractor->extract(Storage::path($invoice->file_path), $invoice);
        } catch (UnreadableInvoice $e) {
            $invoice->setFindings([new Finding(Issue::Unreadable, $e->getMessage().' Enter the details by hand.')]);
            $invoice->fill(['status' => InvoiceStatus::NeedsReview, 'processed_at' => now()])->save();
            $invoice->record('needs_review');

            return;
        }

        DB::transaction(function () use ($invoice, $data) {
            $invoice->fillFrom($data);
            $invoice->save();
            $invoice->lines()->delete();
            $invoice->lines()->createMany(array_map(fn (ExtractedLine $line) => [
                'sku' => $line->sku,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price' => $line->unitPrice,
                'amount' => $line->amount,
            ], $data->lines));

            $this->matcher->match($invoice);
            $findings = $this->checker->check($invoice);

            $invoice->setFindings($findings);
            $invoice->fill(['status' => InvoiceStatus::NeedsReview, 'processed_at' => now()])->save();
            $invoice->record('read', context: ['by' => $data->source, 'findings' => array_column($invoice->findings ?? [], 'issue')]);
        });

        if ($invoice->findings === []) {
            $this->approval->approveAutomatically($invoice);
        }
    }
}

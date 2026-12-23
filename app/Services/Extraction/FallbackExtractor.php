<?php

namespace App\Services\Extraction;

use App\Contracts\InvoiceExtractor;
use App\Data\ExtractedInvoice;
use App\Models\Invoice;
use Illuminate\Support\Str;
use Throwable;

class FallbackExtractor implements InvoiceExtractor
{
    public function __construct(
        private AiExtractor $ai,
        private TextExtractor $rules,
    ) {}

    public function extract(string $path, ?Invoice $invoice = null): ExtractedInvoice
    {
        try {
            return $this->ai->extract($path, $invoice);
        } catch (Throwable $e) {
            report($e);
            $invoice?->record('ai_fallback', context: ['reason' => Str::limit($e->getMessage(), 200)]);

            return $this->rules->extract($path, $invoice);
        }
    }
}

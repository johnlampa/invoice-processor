<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Models\AiRun;
use App\Models\Invoice;
use Carbon\CarbonInterface;

class Metrics
{
    /** @return array<string, int|float|null> */
    public function since(CarbonInterface $from): array
    {
        $invoices = Invoice::where('created_at', '>=', $from)->get(['id', 'status', 'auto_approved', 'total', 'findings']);
        $committed = $invoices->filter(fn (Invoice $i) => $i->status->isPaymentCommitted());
        $finished = $committed->count() + $invoices->where('status', InvoiceStatus::Rejected)->count();
        $automatic = $committed->where('auto_approved', true)->count();

        return [
            'received' => $invoices->count(),
            'waiting' => $invoices->whereIn('status', [InvoiceStatus::NeedsReview, InvoiceStatus::Failed])->count(),
            'approved' => $committed->count(),
            'approved_automatically' => $automatic,
            'automatic_rate' => $finished === 0 ? null : round($automatic / $finished, 2),
            'held_value' => (int) $invoices->where('status', InvoiceStatus::NeedsReview)->sum('total'),
            'ai_cost' => round((float) AiRun::where('created_at', '>=', $from)->sum('cost'), 4),
        ];
    }
}

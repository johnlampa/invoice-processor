<?php

namespace App\Http\Controllers\Api;

use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\WorkflowError;
use App\Services\Metrics;
use App\Support\Money;
use Illuminate\Http\JsonResponse;

class SummaryController extends Controller
{
    public function __invoke(Metrics $metrics): JsonResponse
    {
        $since = now()->subDay();

        return response()->json([
            'metrics' => $metrics->since($since),
            'workflow_errors' => WorkflowError::where('created_at', '>=', $since)->count(),
            'waiting' => Invoice::with('vendor')
                ->whereIn('status', [InvoiceStatus::NeedsReview, InvoiceStatus::Failed])
                ->orderByRaw('due_date is null, due_date')
                ->limit(25)
                ->get()
                ->map(fn (Invoice $invoice) => [
                    'vendor' => $invoice->vendor->name ?? $invoice->vendor_name ?? 'Unknown vendor',
                    'number' => $invoice->invoice_number,
                    'total' => Money::format($invoice->total, $invoice->currency),
                    'due_date' => $invoice->due_date?->toDateString(),
                    'reason' => $invoice->findings[0]['message'] ?? 'Ready to approve',
                    // n8n calls us by an internal hostname that staff cannot open.
                    'url' => rtrim(config('app.url'), '/').route('invoices.show', $invoice, false),
                ]),
        ]);
    }
}

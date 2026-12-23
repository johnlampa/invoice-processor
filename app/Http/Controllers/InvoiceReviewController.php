<?php

namespace App\Http\Controllers;

use App\Exceptions\ApprovalDenied;
use App\Models\Invoice;
use App\Models\Vendor;
use App\Services\InvoiceApproval;
use App\Support\Money;
use App\Support\Normalize;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InvoiceReviewController extends Controller
{
    public function __construct(private InvoiceApproval $approval) {}

    public function approve(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        return $this->attempt(
            fn () => $this->approval->approve($invoice, $request->user(), $data['note'] ?? null),
            redirect()->route('invoices.index'),
            'Invoice approved.',
        );
    }

    public function reject(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], ['note.required' => 'Add a note explaining the rejection.']);

        return $this->attempt(
            fn () => $this->approval->reject($invoice, $request->user(), $data['note']),
            redirect()->route('invoices.index'),
            'Invoice rejected.',
        );
    }

    public function confirmBank(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate(
            ['bank_note' => ['required', 'string', 'max:500']],
            ['bank_note.required' => 'Say who confirmed the new bank details, and how.'],
        );

        return $this->attempt(
            fn () => $this->approval->confirmBankDetails($invoice, $request->user(), $data['bank_note']),
            back(),
            'Bank details updated. Someone else needs to approve the payment.',
        );
    }

    public function correct(Request $request, Invoice $invoice): RedirectResponse
    {
        $money = fn (string $attribute, mixed $value, Closure $fail) => Money::parse($value) === null
            ? $fail('Enter an amount, for example 1250.00.')
            : null;

        $data = $request->validate([
            'vendor_id' => ['nullable', 'exists:vendors,id'],
            'invoice_number' => ['nullable', 'string', 'max:60'],
            'po_number' => ['nullable', 'string', 'max:60'],
            'invoice_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'subtotal' => ['nullable', 'string', $money],
            'tax' => ['nullable', 'string', $money],
            'total' => ['nullable', 'string', $money],
            'lines' => ['array', 'max:200'],
            'lines.*.sku' => ['nullable', 'string', 'max:60'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
            'lines.*.quantity' => ['nullable', 'required_with:lines.*.description', 'numeric', 'between:0,100000'],
            'lines.*.unit_price' => ['nullable', 'required_with:lines.*.description', 'string', $money],
            'lines.*.amount' => ['nullable', 'required_with:lines.*.description', 'string', $money],
        ]);

        $fields = [
            'invoice_number' => $data['invoice_number'] ?? null,
            'po_number' => $data['po_number'] ?? null,
            'invoice_date' => $data['invoice_date'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'subtotal' => Money::parse($data['subtotal'] ?? null),
            'tax' => Money::parse($data['tax'] ?? null),
            'total' => Money::parse($data['total'] ?? null),
        ];
        /** @var array<int, array<string, mixed>> $rows */
        $rows = $data['lines'] ?? [];
        $lines = collect($rows)
            ->filter(fn (array $line) => filled($line['description'] ?? null))
            ->map(fn (array $line) => [
                'sku' => Normalize::identifier($line['sku'] ?? null) === null ? null : $line['sku'],
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_price' => Money::parse($line['unit_price']),
                'amount' => Money::parse($line['amount']),
            ])
            ->values()
            ->all();

        return $this->attempt(
            fn () => $this->approval->correct($invoice, $request->user(), $fields, $lines, Vendor::find($data['vendor_id'] ?? null)),
            back(),
            'Saved and checked again.',
        );
    }

    private function attempt(callable $action, RedirectResponse $destination, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (ApprovalDenied $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return $destination->with('status', $message);
    }
}

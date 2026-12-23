<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\Issue;
use App\Exceptions\ApprovalDenied;
use App\Jobs\ExportInvoice;
use App\Models\Invoice;
use App\Models\PurchaseOrderLine;
use App\Models\User;
use App\Models\Vendor;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class InvoiceApproval
{
    public function __construct(
        private InvoiceMatcher $matcher,
        private InvoiceChecker $checker,
    ) {}

    public function approveAutomatically(Invoice $invoice): void
    {
        $this->commit($invoice, null, null);
    }

    public function approve(Invoice $invoice, User $user, ?string $note): void
    {
        if (($invoice->total ?? 0) > $user->approval_limit) {
            throw new ApprovalDenied('This is above your approval limit of '.Money::format($user->approval_limit).'.');
        }

        if ($invoice->bank_verified_by === $user->id) {
            throw new ApprovalDenied('You confirmed the new bank details, so someone else has to approve the payment.');
        }

        if ($invoice->findings && blank($note)) {
            throw new ApprovalDenied('Add a note explaining why the open issues are acceptable.');
        }

        if (! $this->commit($invoice, $user, $note)) {
            throw new ApprovalDenied('Something changed since you opened this invoice. Check the issues again.');
        }
    }

    public function reject(Invoice $invoice, User $user, string $note): void
    {
        DB::transaction(function () use ($invoice, $user, $note) {
            $this->lockForReview($invoice)->update([
                'status' => InvoiceStatus::Rejected,
                'reviewed_by' => $user->id,
                'review_note' => $note,
            ]);
            $invoice->record('rejected', $user->name, ['note' => $note]);
        });
    }

    /**
     * @param  array<string, mixed>  $fields
     * @param  list<array<string, mixed>>  $lines
     */
    public function correct(Invoice $invoice, User $user, array $fields, array $lines, ?Vendor $vendor): void
    {
        DB::transaction(function () use ($invoice, $user, $fields, $lines, $vendor) {
            $invoice = $this->lockForReview($invoice);
            $invoice->fill($fields);
            $changed = array_keys($invoice->getDirty());

            // A person has now looked at every field on the form, so nothing is left unconfirmed.
            $invoice->unverified_fields = null;
            $invoice->save();
            $invoice->lines()->delete();
            $invoice->lines()->createMany($lines);

            $this->matcher->match($invoice, $vendor);
            $invoice->setFindings($this->checker->check($invoice));
            $invoice->save();
            $invoice->record('corrected', $user->name, ['fields' => $changed]);
        });
    }

    public function confirmBankDetails(Invoice $invoice, User $user, string $note): void
    {
        DB::transaction(function () use ($invoice, $user, $note) {
            $invoice = $this->lockForReview($invoice);

            if ($invoice->vendor === null || ! $invoice->hasFinding(Issue::BankDetailsChanged)) {
                throw new ApprovalDenied('There are no new bank details to confirm.');
            }

            $invoice->vendor->update(['bank_account' => $invoice->bank_account]);
            $invoice->bank_verified_by = $user->id;
            $invoice->load('vendor');
            $invoice->setFindings($this->checker->check($invoice));
            $invoice->save();
            $invoice->record('bank_details_confirmed', $user->name, ['note' => $note]);
        });
    }

    /**
     * Re-run every check under lock, then approve. Another invoice may have used up the same order
     * line, or the same number may have been approved, since the checks first ran.
     */
    private function commit(Invoice $invoice, ?User $user, ?string $note): bool
    {
        $approved = DB::transaction(function () use ($invoice, $user, $note) {
            $invoice = $this->lockForReview($invoice);
            Vendor::whereKey($invoice->vendor_id)->lockForUpdate()->first();
            PurchaseOrderLine::where('purchase_order_id', $invoice->purchase_order_id)->orderBy('id')->lockForUpdate()->get();
            $invoice->load(['vendor', 'purchaseOrder.lines', 'lines.purchaseOrderLine']);

            $before = array_column($invoice->findings ?? [], 'message');
            $invoice->setFindings($this->checker->check($invoice));

            if (array_diff(array_column($invoice->findings ?? [], 'message'), $before) !== []) {
                $invoice->save();

                return false;
            }

            if ($invoice->isBlocked()) {
                throw new ApprovalDenied('Fix the blocking issues before approving.');
            }

            foreach ($invoice->lines as $line) {
                $line->purchaseOrderLine?->increment('quantity_invoiced', $line->quantity);
            }

            $invoice->fill([
                'status' => InvoiceStatus::Approved,
                'auto_approved' => $user === null,
                'reviewed_by' => $user?->id,
                'review_note' => $note,
                'approved_at' => now(),
            ])->save();
            $invoice->record('approved', $user->name ?? 'Automatic', $note ? ['note' => $note] : []);

            return true;
        });

        $invoice->refresh();

        if ($approved) {
            ExportInvoice::dispatch($invoice);
        }

        return $approved;
    }

    private function lockForReview(Invoice $invoice): Invoice
    {
        $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== InvoiceStatus::NeedsReview) {
            throw new ApprovalDenied('This invoice is no longer waiting for review.');
        }

        return $locked;
    }
}

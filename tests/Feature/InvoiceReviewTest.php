<?php

namespace Tests\Feature;

use App\Contracts\AccountingSystem;
use App\Enums\InvoiceStatus;
use App\Enums\Issue;
use App\Models\Invoice;
use App\Models\PurchaseOrderLine;
use App\Models\Vendor;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\SendsSamples;
use Tests\TestCase;

class InvoiceReviewTest extends TestCase
{
    use RefreshDatabase, SendsSamples;

    public function test_accepting_an_issue_needs_a_note(): void
    {
        $invoice = $this->send('18-surprise-fee.pdf');

        $this->actingAs($this->manager)->post(route('invoices.approve', $invoice))->assertSessionHas('error')->assertSessionMissing('status');
        $this->assertSame(InvoiceStatus::NeedsReview, $invoice->fresh()->status);

        $this->post(route('invoices.approve', $invoice), ['note' => 'We asked for the rush.'])->assertSessionMissing('error');
        $this->assertSame(InvoiceStatus::Exported, $invoice->fresh()->status);
        $this->assertSame($this->manager->id, $invoice->fresh()->reviewed_by);
    }

    public function test_blocking_issues_cannot_be_waved_through(): void
    {
        $invoice = $this->send('11-same-number-again.pdf');
        $this->assertSame(InvoiceStatus::Exported, $invoice->status, 'First use of the number is fine.');

        $original = $this->send('01-clean-boxes.pdf');
        $this->assertTrue($original->isBlocked());
        $this->actingAs($this->manager)->post(route('invoices.approve', $original), ['note' => 'Pay it anyway'])->assertSessionHas('error');
        $this->assertSame(InvoiceStatus::NeedsReview, $original->fresh()->status);
    }

    public function test_people_cannot_approve_above_their_limit(): void
    {
        $invoice = $this->send('18-surprise-fee.pdf');
        $this->clerk->update(['approval_limit' => $invoice->total - 1]);

        $this->actingAs($this->clerk)->post(route('invoices.approve', $invoice), ['note' => 'ok'])->assertSessionHas('error');
        $this->assertSame(InvoiceStatus::NeedsReview, $invoice->fresh()->status);
    }

    public function test_new_bank_details_need_two_people(): void
    {
        $invoice = $this->send('13-new-bank-account.pdf');
        $this->assertTrue($invoice->hasFinding(Issue::BankDetailsChanged));

        $this->actingAs($this->manager)
            ->post(route('invoices.confirm-bank', $invoice), ['bank_note' => 'Called Ana on the number on file.'])
            ->assertSessionMissing('error');
        $this->assertSame('000999888777', Vendor::firstWhere('name', 'Cascade Packaging LLC')->bank_account);

        $this->post(route('invoices.approve', $invoice))->assertSessionHas('error')->assertSessionMissing('status');
        $this->assertSame(InvoiceStatus::NeedsReview, $invoice->fresh()->status);

        $this->actingAs($this->clerk)->post(route('invoices.approve', $invoice))->assertSessionMissing('error');
        $this->assertSame(InvoiceStatus::Exported, $invoice->fresh()->status);
    }

    public function test_a_corrected_invoice_is_checked_again(): void
    {
        $invoice = $this->send('21-no-po-number.pdf');

        $this->actingAs($this->clerk)->post(route('invoices.correct', $invoice), $this->form($invoice, ['po_number' => 'PO-1021']))
            ->assertSessionHasNoErrors();

        $this->assertSame([], $invoice->fresh()->findings);
        $this->assertSame(InvoiceStatus::NeedsReview, $invoice->fresh()->status, 'A person still approves what a person edited.');
    }

    public function test_approval_stops_when_the_order_was_used_up_in_the_meantime(): void
    {
        $invoice = $this->send('18-surprise-fee.pdf');
        PurchaseOrderLine::whereRelation('purchaseOrder', 'number', $invoice->po_number)->update(['quantity_invoiced' => 200]);

        $this->actingAs($this->manager)->post(route('invoices.approve', $invoice), ['note' => 'Rush was agreed'])->assertSessionHas('error');

        $this->assertSame(InvoiceStatus::NeedsReview, $invoice->fresh()->status);
        $this->assertContains('quantity_not_received', array_column($invoice->fresh()->findings, 'issue'));
    }

    public function test_an_invoice_is_only_approved_once(): void
    {
        $invoice = $this->send('18-surprise-fee.pdf');
        $approve = fn () => $this->actingAs($this->manager)->post(route('invoices.approve', $invoice), ['note' => 'Agreed']);

        $approve();
        $approve()->assertSessionHas('error');

        $this->assertSame(200.0, PurchaseOrderLine::whereRelation('purchaseOrder', 'number', $invoice->po_number)->value('quantity_invoiced'));
    }

    public function test_a_failed_export_is_shown_and_can_be_retried(): void
    {
        $this->mock(AccountingSystem::class)->shouldReceive('createBill')->andThrow(new RuntimeException('Ledger is offline'));

        $this->upload('01-clean-boxes.pdf');
        $invoice = Invoice::sole();
        $this->assertSame(InvoiceStatus::Approved, $invoice->status);
        $this->actingAs($this->clerk)->get(route('invoices.index'))->assertSee('Export failed');

        $this->mock(AccountingSystem::class)->shouldReceive('createBill')->once()->andReturn('BILL-1');
        $this->post(route('invoices.retry', $invoice));
        $this->assertSame('BILL-1', $invoice->fresh()->bill_id);
    }

    public function test_rejecting_needs_a_reason_and_frees_the_number(): void
    {
        $first = $this->send('18-surprise-fee.pdf');
        $this->actingAs($this->clerk)->post(route('invoices.reject', $first))->assertSessionHasErrors('note');
        $this->post(route('invoices.reject', $first), ['note' => 'Wrong fee'])->assertSessionHasNoErrors();
        $this->assertSame(InvoiceStatus::Rejected, $first->fresh()->status);
    }

    public function test_pages_need_a_login_and_escape_invoice_text(): void
    {
        $invoice = $this->send('19-inflated-total.pdf');
        $invoice->update(['vendor_id' => null, 'vendor_name' => '<script>alert(1)</script>']);

        $this->get(route('invoices.show', $invoice))->assertRedirect(route('login'));
        $this->get(route('invoices.file', $invoice))->assertRedirect(route('login'));

        $this->actingAs($this->clerk)->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Must fix')
            ->assertDontSee('<script>alert(1)</script>', false);
        $this->get(route('invoices.file', $invoice))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('invoices.preview', $invoice))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('invoices.index', ['view' => 'all']))->assertOk();
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function form(Invoice $invoice, array $changes): array
    {
        return [
            'vendor_id' => $invoice->vendor_id,
            'invoice_number' => $invoice->invoice_number,
            'po_number' => $invoice->po_number,
            'invoice_date' => $invoice->invoice_date->toDateString(),
            'due_date' => $invoice->due_date->toDateString(),
            'subtotal' => Money::decimal($invoice->subtotal),
            'tax' => Money::decimal($invoice->tax),
            'total' => Money::decimal($invoice->total),
            'lines' => $invoice->lines->map(fn ($line) => [
                'sku' => $line->sku,
                'description' => $line->description,
                'quantity' => $line->quantity,
                'unit_price' => Money::decimal($line->unit_price),
                'amount' => Money::decimal($line->amount),
            ])->all(),
            ...$changes,
        ];
    }
}

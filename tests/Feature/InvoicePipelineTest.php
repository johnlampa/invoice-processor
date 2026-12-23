<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\PurchaseOrderLine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\SendsSamples;
use Tests\TestCase;

class InvoicePipelineTest extends TestCase
{
    use RefreshDatabase, SendsSamples;

    public function test_every_sample_gets_the_expected_decision(): void
    {
        // Layouts without labels and scans need the AI reader, which is covered separately.
        $needsAi = fn (array $s) => $s['scan'] || $s['expected']['vendor_name'] === 'Brightline Electrical Inc';

        foreach (File::json(database_path('samples/manifest.json'))['invoices'] as $sample) {
            $invoice = $this->send($sample['file']);

            if ($needsAi($sample)) {
                $this->assertSame(InvoiceStatus::NeedsReview, $invoice->status, $sample['file']);
            } elseif ($sample['auto_approve']) {
                $this->assertSame(InvoiceStatus::Exported, $invoice->status, $sample['file']);
                $this->assertSame($sample['expected']['total'], $invoice->total);
            } else {
                $this->assertSame(InvoiceStatus::NeedsReview, $invoice->status, $sample['file']);
                $this->assertContains($sample['issue'], array_column($invoice->findings, 'issue'), $sample['file']);
            }
        }
    }

    public function test_approval_uses_up_the_order_quantity(): void
    {
        $this->send('02-clean-partial-delivery.pdf');

        $line = PurchaseOrderLine::where('sku', 'BOX-18')->whereRelation('purchaseOrder', 'number', 'PO-1002')->first();
        $this->assertSame(300.0, $line->quantity_invoiced);
    }

    public function test_the_same_file_is_only_processed_once(): void
    {
        $first = $this->send('01-clean-boxes.pdf');
        $response = $this->upload('01-clean-boxes.pdf');

        $response->assertOk()->assertJson(['id' => $first->id]);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_lines', 2);
    }

    public function test_the_api_needs_a_token_and_a_real_pdf(): void
    {
        $this->postJson('/api/invoices')->assertUnauthorized();

        // A real upload, so the type is detected from the contents and not the name.
        $path = tempnam(sys_get_temp_dir(), 'upload');
        File::put($path, '<?php echo 1;');

        $this->withToken('test-token')->postJson('/api/invoices', [
            'source' => 'test',
            'file' => new UploadedFile($path, 'invoice.pdf', 'application/pdf', test: true),
        ])->assertUnprocessable();
    }

    public function test_a_damaged_pdf_goes_to_a_person(): void
    {
        $this->withToken('test-token')->post('/api/invoices', [
            'source' => 'test',
            'file' => UploadedFile::fake()->createWithContent('broken.pdf', "%PDF-1.4\nnothing here"),
        ])->assertAccepted();

        $invoice = Invoice::sole();
        $this->assertSame(InvoiceStatus::NeedsReview, $invoice->status);
        $this->assertSame('unreadable', $invoice->findings[0]['issue']);
    }

    public function test_a_broken_server_is_not_reported_as_a_bad_invoice(): void
    {
        Process::fake(['*' => Process::result(errorOutput: 'pdftotext: not found', exitCode: 127)]);

        $this->upload('01-clean-boxes.pdf');

        $invoice = Invoice::sole();
        $this->assertSame(InvoiceStatus::Failed, $invoice->status);
        $this->actingAs($this->clerk)->get(route('invoices.show', $invoice))->assertSee('Try again');
    }

    public function test_the_summary_lists_what_is_waiting(): void
    {
        $this->send('01-clean-boxes.pdf');
        $this->send('16-price-increase.pdf');

        $this->withToken('test-token')->getJson('/api/summary')
            ->assertOk()
            ->assertJsonPath('metrics.received', 2)
            ->assertJsonPath('metrics.approved_automatically', 1)
            ->assertJsonCount(1, 'waiting');
    }
}

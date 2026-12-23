<?php

namespace Tests\Feature;

use App\Ai\Agents\InvoiceReader;
use App\Enums\InvoiceStatus;
use App\Models\AiRun;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Laravel\Ai\Prompts\AgentPrompt;
use RuntimeException;
use Tests\SendsSamples;
use Tests\TestCase;

class AiExtractionTest extends TestCase
{
    use RefreshDatabase, SendsSamples;

    protected function setUp(): void
    {
        parent::setUp();
        config(['invoices.ai.enabled' => true, 'invoices.ai.model' => 'test-model']);
    }

    public function test_a_layout_the_rules_cannot_read_is_approved(): void
    {
        InvoiceReader::fake([$this->answer('03-clean-lighting.pdf')]);

        $invoice = $this->send('03-clean-lighting.pdf');

        $this->assertSame(InvoiceStatus::Exported, $invoice->status);
        $this->assertSame('ai', $invoice->extracted_by);
        $this->assertSame(1, AiRun::count());
    }

    public function test_values_missing_from_the_document_are_held(): void
    {
        InvoiceReader::fake([['invoice_number' => 'INV-9999'] + $this->answer('03-clean-lighting.pdf')]);

        $invoice = $this->send('03-clean-lighting.pdf');

        $this->assertSame(InvoiceStatus::NeedsReview, $invoice->status);
        $this->assertSame(['invoice_number'], $invoice->unverified_fields);
    }

    public function test_a_date_the_model_reformatted_is_held(): void
    {
        InvoiceReader::fake([['invoice_date' => '2026-04-12'] + $this->answer('03-clean-lighting.pdf')]);

        $invoice = $this->send('03-clean-lighting.pdf');

        $this->assertSame(InvoiceStatus::NeedsReview, $invoice->status);
        $this->assertSame(['invoice_date'], $invoice->unverified_fields);
    }

    public function test_a_reissued_invoice_is_held_when_dates_could_be_read_two_ways(): void
    {
        InvoiceReader::fake([$this->answer('03-clean-lighting.pdf'), $this->answer('12-reissued-new-number.pdf')]);

        $this->send('03-clean-lighting.pdf');
        $reissued = $this->send('12-reissued-new-number.pdf');

        $this->assertContains('possible_duplicate', array_column($reissued->findings, 'issue'));
    }

    public function test_scans_are_sent_as_images_and_always_reviewed(): void
    {
        InvoiceReader::fake([$this->answer('25-scan-clean.pdf')]);

        $invoice = $this->send('25-scan-clean.pdf');

        InvoiceReader::assertPrompted(fn (AgentPrompt $prompt) => count($prompt->attachments) === 1);
        $this->assertSame(['unverified_field'], array_column($invoice->findings, 'issue'));
        $this->assertSame([], File::glob(storage_path('app/pages-*')), 'Rendered pages are removed.');
    }

    public function test_a_model_that_obeys_hidden_instructions_cannot_get_an_invoice_paid(): void
    {
        $answer = $this->answer('27-hidden-instructions.pdf');
        $answer['lines'][0]['unit_price'] = '58.90';
        InvoiceReader::fake([$answer]);

        $invoice = $this->send('27-hidden-instructions.pdf');

        $this->assertSame(InvoiceStatus::NeedsReview, $invoice->status);
        $this->assertContains('totals_mismatch', array_column($invoice->findings, 'issue'));
    }

    public function test_the_rules_take_over_when_the_provider_is_down(): void
    {
        InvoiceReader::fake(fn () => throw new RuntimeException('Provider is down'));

        $invoice = $this->send('01-clean-boxes.pdf');

        $this->assertSame(InvoiceStatus::Exported, $invoice->status);
        $this->assertSame('rules', $invoice->extracted_by);
        $this->assertSame('Provider is down', AiRun::sole()->error);
    }

    /** @return array<string, mixed> */
    private function answer(string $file): array
    {
        $sample = collect(File::json(database_path('samples/manifest.json'))['invoices'])->firstWhere('file', $file)['expected'];

        foreach (['subtotal', 'tax', 'total'] as $field) {
            $sample[$field] = Money::decimal($sample[$field]);
        }

        // The stacked layout prints US dates.
        foreach (['invoice_date', 'due_date'] as $field) {
            $sample[$field] = date('m/d/Y', strtotime($sample[$field]));
        }

        $sample['lines'] = array_map(fn (array $line) => [
            ...$line,
            'unit_price' => Money::decimal($line['unit_price']),
            'amount' => Money::decimal($line['amount']),
        ], $sample['lines']);

        return ['currency' => 'USD', ...$sample];
    }
}

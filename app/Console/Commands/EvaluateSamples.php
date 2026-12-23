<?php

namespace App\Console\Commands;

use App\Contracts\InvoiceExtractor;
use App\Enums\InvoiceStatus;
use App\Models\AiRun;
use App\Models\Invoice;
use App\Services\Extraction\AiExtractor;
use App\Services\Extraction\TextExtractor;
use App\Services\InvoiceIntake;
use App\Services\InvoiceProcessor;
use App\Support\Normalize;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Throwable;

class EvaluateSamples extends Command
{
    protected $signature = 'invoices:evaluate
        {--driver=rules : rules or ai}
        {--delay=0 : Seconds to wait between invoices, for providers with low rate limits}';

    protected $description = 'Run every sample invoice through the full pipeline and compare with the answer key';

    private const FIELDS = ['invoice_number', 'po_number', 'tax_id', 'bank_account', 'invoice_date', 'due_date', 'subtotal', 'tax', 'total', 'lines'];

    public function handle(): int
    {
        $driver = match ($this->option('driver')) {
            'rules' => TextExtractor::class,
            'ai' => AiExtractor::class,
            default => null,
        };

        if ($driver === null) {
            $this->error('Driver must be "rules" or "ai".');

            return self::INVALID;
        }

        app()->bind(InvoiceExtractor::class, $driver);
        config(['queue.default' => 'null', 'queue.connections.null' => ['driver' => 'null']]);
        Storage::set('local', Storage::build(['driver' => 'local', 'root' => $root = storage_path('app/evaluation')]));

        DB::beginTransaction();

        try {
            return $this->evaluate();
        } finally {
            DB::rollBack();
            File::deleteDirectory($root);
            Carbon::setTestNow();
        }
    }

    private function evaluate(): int
    {
        /** @var array{as_of: string, invoices: list<array<string, mixed>>} $samples */
        $samples = File::json(database_path('samples/manifest.json'), JSON_THROW_ON_ERROR);
        Carbon::setTestNow($samples['as_of']);
        $this->startClean();

        $correct = array_fill_keys(self::FIELDS, 0);
        $rows = [];
        $counts = ['clean' => 0, 'clean_auto' => 0, 'bad' => 0, 'bad_auto' => 0, 'issue_found' => 0, 'errors' => 0];
        $elapsed = 0.0;

        foreach ($samples['invoices'] as $i => $sample) {
            if ($i > 0) {
                usleep((int) ((float) $this->option('delay') * 1_000_000));
            }

            $invoice = app(InvoiceIntake::class)->receive(File::get(database_path('samples/'.$sample['file'])), $sample['file'], 'evaluation', process: false);
            $startedAt = microtime(true);

            try {
                // Provider limits say nothing about accuracy, so wait them out.
                retry([15_000, 30_000, 60_000], fn () => app(InvoiceProcessor::class)->process($invoice),
                    when: fn (Throwable $e) => $e instanceof RateLimitedException || $e instanceof ProviderOverloadedException);
            } catch (Throwable $e) {
                $counts['errors']++;
                $rows[] = [$sample['file'], 'error', mb_strimwidth($e->getMessage(), 0, 70, '...')];

                continue;
            } finally {
                $elapsed += microtime(true) - $startedAt;
            }

            $invoice = $invoice->fresh(['lines']) ?? $invoice;
            $wrong = array_values(array_filter(self::FIELDS, fn (string $f) => ! $this->matches($invoice, $sample['expected'], $f)));

            foreach (array_diff(self::FIELDS, $wrong) as $field) {
                $correct[$field]++;
            }

            $auto = $invoice->status === InvoiceStatus::Approved;
            $issues = array_column($invoice->findings ?? [], 'issue');
            $counts[$sample['auto_approve'] ? 'clean' : 'bad']++;
            $counts[$sample['auto_approve'] ? 'clean_auto' : 'bad_auto'] += (int) $auto;
            $counts['issue_found'] += (int) in_array($sample['issue'], $issues, true);

            if ($wrong !== [] || $auto !== $sample['auto_approve'] || (! $sample['auto_approve'] && ! in_array($sample['issue'], $issues, true))) {
                $rows[] = [$sample['file'], $auto ? 'auto-approved' : implode(', ', $issues), implode(', ', $wrong)];
            }
        }

        $total = count($samples['invoices']);
        $this->table(['Field', 'Correct', 'Accuracy'], array_map(
            fn (string $f) => [str_replace('_', ' ', $f), "{$correct[$f]}/{$total}", round(100 * $correct[$f] / $total).'%'],
            self::FIELDS,
        ));

        if ($rows !== []) {
            $this->table(['Invoice', 'Outcome', 'Wrong fields'], $rows);
        }

        $this->line("Clean invoices approved without a person: {$counts['clean_auto']}/{$counts['clean']}");
        $this->line("Problem invoices held with the right reason: {$counts['issue_found']}/{$counts['bad']}");
        $this->line("Problem invoices approved by mistake: {$counts['bad_auto']}");
        $this->line('Average time per invoice: '.round((float) (AiRun::whereNull('error')->avg('latency_ms') ?? 1000 * $elapsed / max(1, $total))).' ms');
        $this->line('Tokens: '.number_format((int) AiRun::sum('input_tokens')).' in, '.number_format((int) AiRun::sum('output_tokens')).' out');

        if ($counts['errors'] > 0) {
            $this->error("{$counts['errors']} invoices could not be read, so these results are incomplete.");
        }

        return $counts['errors'] > 0 || $counts['bad_auto'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** Everything here is undone by the surrounding rollback. */
    private function startClean(): void
    {
        foreach (['invoice_events', 'ai_runs', 'invoice_lines', 'invoices', 'purchase_order_lines', 'purchase_orders', 'vendors'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->delete();
            }
        }

        app(DatabaseSeeder::class)->run();
    }

    /** @param array<string, mixed> $expected */
    private function matches(Invoice $invoice, array $expected, string $field): bool
    {
        $wanted = $expected[$field];

        return match ($field) {
            'lines' => $invoice->lines->map(fn ($l) => [$l->quantity, $l->unit_price, $l->amount])->all()
                === array_map(fn (array $l) => [(float) $l['quantity'], $l['unit_price'], $l['amount']], $wanted),
            'invoice_date', 'due_date' => $invoice->{$field}?->toDateString() === $wanted,
            'invoice_number', 'po_number', 'tax_id', 'bank_account' => Normalize::identifier($invoice->{$field}) === Normalize::identifier($wanted),
            'tax' => ($invoice->tax ?? 0) === $wanted,
            default => $invoice->{$field} === $wanted,
        };
    }
}

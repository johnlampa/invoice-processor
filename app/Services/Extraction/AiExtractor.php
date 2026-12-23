<?php

namespace App\Services\Extraction;

use App\Ai\Agents\InvoiceReader;
use App\Contracts\InvoiceExtractor;
use App\Data\ExtractedInvoice;
use App\Models\AiRun;
use App\Models\Invoice;
use App\Support\Normalize;
use App\Support\PdfReader;
use Illuminate\Support\Str;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Files\LocalImage;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Throwable;
use UnexpectedValueException;

class AiExtractor implements InvoiceExtractor
{
    /** Getting one of these wrong sends money to the wrong place, or twice. */
    private const VERIFIED = ['invoice_number', 'po_number', 'tax_id', 'bank_account', 'invoice_date', 'due_date', 'total'];

    public function __construct(private PdfReader $pdf) {}

    public function extract(string $path, ?Invoice $invoice = null): ExtractedInvoice
    {
        $text = $this->pdf->text($path);

        // Text is cheaper and more exact than pictures, so images are only for scans.
        $output = mb_strlen($text) >= 40
            ? $this->ask("<document>\n".preg_replace('/<\s*\/?\s*document\s*>/i', '', $text)."\n</document>", [], $invoice)
            : $this->pdf->withPageImages($path, config('invoices.ai.max_pages'), fn (array $pages) => $this->ask(
                'Read the attached invoice pages.',
                array_map(fn (string $page) => Image::fromPath($page, 'image/png'), $pages),
                $invoice,
            ));

        return ExtractedInvoice::fromArray($output, 'ai', $this->unverified($output, $text));
    }

    /**
     * @param  list<LocalImage>  $images
     * @return array<string, mixed>
     */
    private function ask(string $prompt, array $images, ?Invoice $invoice): array
    {
        $config = config('invoices.ai');
        $startedAt = hrtime(true);
        $run = new AiRun([
            'invoice_id' => $invoice?->id,
            'provider' => $config['provider'],
            'model' => $config['model'],
            'used_images' => $images !== [],
        ]);

        try {
            $response = (new InvoiceReader)->prompt(
                $prompt,
                $images,
                provider: $config['provider'],
                model: $config['model'],
                timeout: $config['timeout'],
            );

            if (! $response instanceof StructuredAgentResponse) {
                throw new UnexpectedValueException('The provider did not return structured output.');
            }

            $run->fill([
                'input_tokens' => $response->usage->inputTokens,
                'output_tokens' => $response->usage->outputTokens,
                'cost' => ($response->usage->inputTokens * $config['input_price']
                    + $response->usage->outputTokens * $config['output_price']) / 1_000_000,
            ]);

            return $response->toArray();
        } catch (Throwable $e) {
            $run->error = Str::limit($e->getMessage(), 490);

            throw $e;
        } finally {
            $run->latency_ms = (int) ((hrtime(true) - $startedAt) / 1_000_000);
            $run->save();
        }
    }

    /**
     * @param  array<string, mixed>  $output
     * @return list<string>
     */
    private function unverified(array $output, string $text): array
    {
        $haystack = (string) Normalize::identifier($text);

        return array_values(array_filter(self::VERIFIED, function (string $field) use ($output, $haystack) {
            $value = Normalize::identifier(is_scalar($output[$field] ?? null) ? (string) $output[$field] : null);

            return $value !== null && ! str_contains($haystack, $value);
        }));
    }
}

<?php

namespace App\Models;

use App\Data\ExtractedInvoice;
use App\Data\Finding;
use App\Enums\InvoiceStatus;
use App\Enums\Issue;
use App\Support\Normalize;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property InvoiceStatus $status
 * @property string $source
 * @property string $file_name
 * @property string $file_path
 * @property string $file_hash
 * @property ?int $vendor_id
 * @property ?int $purchase_order_id
 * @property ?string $vendor_name
 * @property ?string $tax_id
 * @property ?string $invoice_number
 * @property ?string $invoice_number_key
 * @property ?string $po_number
 * @property ?Carbon $invoice_date
 * @property ?Carbon $due_date
 * @property string $currency
 * @property ?string $bank_account
 * @property ?int $subtotal
 * @property ?int $tax
 * @property ?int $total
 * @property ?list<string> $unverified_fields
 * @property ?string $extracted_by
 * @property ?list<array{issue: string, message: string}> $findings
 * @property bool $auto_approved
 * @property ?int $reviewed_by
 * @property ?int $bank_verified_by
 * @property ?string $review_note
 * @property ?Carbon $approved_at
 * @property ?string $bill_id
 * @property ?string $export_error
 * @property ?Carbon $processed_at
 * @property Carbon $created_at
 * @property ?Vendor $vendor
 * @property ?PurchaseOrder $purchaseOrder
 * @property ?User $reviewer
 * @property Collection<int, InvoiceLine> $lines
 */
class Invoice extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected $attributes = ['status' => 'received', 'currency' => 'USD', 'auto_approved' => false];

    protected function casts(): array
    {
        return [
            'status' => InvoiceStatus::class,
            'invoice_date' => 'date',
            'due_date' => 'date',
            'unverified_fields' => 'array',
            'findings' => 'array',
            'auto_approved' => 'boolean',
            'approved_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('id');
    }

    /** @return HasMany<InvoiceEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(InvoiceEvent::class)->orderBy('id');
    }

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @param array<string, mixed> $context */
    public function record(string $type, ?string $actor = null, array $context = []): void
    {
        $this->events()->create(['type' => $type, 'actor' => $actor, 'context' => $context ?: null]);
    }

    public function fillFrom(ExtractedInvoice $data): void
    {
        $this->fill([
            'vendor_name' => $data->vendorName,
            'tax_id' => Normalize::identifier($data->taxId),
            'invoice_number' => $data->invoiceNumber,
            'po_number' => $data->poNumber,
            'invoice_date' => $data->invoiceDate,
            'due_date' => $data->dueDate,
            'currency' => $data->currency,
            'bank_account' => Normalize::identifier($data->bankAccount),
            'subtotal' => $data->subtotal,
            'tax' => $data->tax,
            'total' => $data->total,
            'unverified_fields' => $data->unverified ?: null,
            'extracted_by' => $data->source,
        ]);
    }

    protected static function booted(): void
    {
        static::saving(function (Invoice $invoice) {
            $invoice->invoice_number_key = $invoice->invoice_number === null
                ? null
                : Normalize::invoiceNumber($invoice->invoice_number);
        });
    }

    /** @param list<Finding> $findings */
    public function setFindings(array $findings): void
    {
        $this->findings = array_map(fn (Finding $f) => $f->toArray(), $findings);
    }

    /** @return list<Finding> */
    public function openFindings(): array
    {
        return array_map(fn (array $f) => new Finding(Issue::from($f['issue']), $f['message']), $this->findings ?? []);
    }

    public function hasFinding(Issue $issue): bool
    {
        return in_array($issue->value, array_column($this->findings ?? [], 'issue'), true);
    }

    public function isBlocked(): bool
    {
        return array_any($this->openFindings(), fn (Finding $f) => $f->issue->isBlocking());
    }
}

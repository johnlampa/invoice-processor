<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property ?int $purchase_order_line_id
 * @property ?string $sku
 * @property string $description
 * @property float $quantity
 * @property int $unit_price
 * @property int $amount
 * @property ?PurchaseOrderLine $purchaseOrderLine
 */
class InvoiceLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'unit_price' => 'integer', 'amount' => 'integer'];
    }

    /** @return BelongsTo<PurchaseOrderLine, $this> */
    public function purchaseOrderLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderLine::class);
    }
}

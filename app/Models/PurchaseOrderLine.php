<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $purchase_order_id
 * @property string $sku
 * @property string $description
 * @property float $quantity
 * @property float $quantity_received
 * @property float $quantity_invoiced
 * @property int $unit_price
 */
class PurchaseOrderLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    protected function casts(): array
    {
        return ['quantity' => 'float', 'quantity_received' => 'float', 'quantity_invoiced' => 'float', 'unit_price' => 'integer'];
    }
}

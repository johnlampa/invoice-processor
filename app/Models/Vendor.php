<?php

namespace App\Models;

use App\Support\Normalize;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $name_key
 * @property ?string $tax_id
 * @property ?string $bank_account
 */
class Vendor extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::saving(function (Vendor $vendor) {
            $vendor->name_key = Normalize::companyName($vendor->name);
            $vendor->tax_id = Normalize::identifier($vendor->tax_id);
            $vendor->bank_account = Normalize::identifier($vendor->bank_account);
        });
    }
}

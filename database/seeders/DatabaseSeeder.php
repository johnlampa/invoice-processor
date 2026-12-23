<?php

namespace Database\Seeders;

use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $samples = File::json(database_path('samples/manifest.json'), JSON_THROW_ON_ERROR);

        foreach ($samples['vendors'] as $vendor) {
            Vendor::firstOrCreate(['name' => $vendor['name']], $vendor);
        }

        foreach ($samples['purchase_orders'] as $order) {
            $model = PurchaseOrder::firstOrCreate(
                ['number' => $order['number']],
                ['vendor_id' => Vendor::where('name', $order['vendor'])->value('id')],
            );

            if ($model->wasRecentlyCreated) {
                $model->lines()->createMany($order['lines']);
            }
        }

        foreach ([['Sam Ortiz', 'clerk', 100000], ['Lena Park', 'manager', 5000000]] as [$name, $role, $limit]) {
            User::firstOrCreate(
                ['email' => "{$role}@harborsupply.test"],
                ['name' => $name, 'password' => 'password', 'approval_limit' => $limit],
            );
        }
    }
}

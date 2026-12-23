<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('approval_limit')->default(0);
        });

        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_key')->unique();
            $table->string('tax_id')->nullable()->unique();
            $table->string('bank_account')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->foreignId('vendor_id')->constrained();
            $table->char('currency', 3)->default('USD');
            $table->timestamps();
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->string('sku');
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->decimal('quantity_received', 12, 3)->default(0);
            $table->decimal('quantity_invoiced', 12, 3)->default(0);
            $table->unsignedBigInteger('unit_price');
            $table->unique(['purchase_order_id', 'sku']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('vendors');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('approval_limit'));
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('status')->index();
            $table->string('source');
            $table->string('file_name');
            $table->string('file_path');
            $table->char('file_hash', 64)->unique();

            $table->foreignId('vendor_id')->nullable()->constrained();
            $table->foreignId('purchase_order_id')->nullable()->constrained();
            $table->string('vendor_name')->nullable();
            $table->string('tax_id')->nullable();
            $table->string('invoice_number')->nullable();
            $table->string('invoice_number_key')->nullable();
            $table->string('po_number')->nullable();
            $table->date('invoice_date')->nullable();
            $table->date('due_date')->nullable();
            $table->char('currency', 3)->default('USD');
            $table->string('bank_account')->nullable();
            $table->bigInteger('subtotal')->nullable();
            $table->bigInteger('tax')->nullable();
            $table->bigInteger('total')->nullable();
            $table->json('unverified_fields')->nullable();
            $table->string('extracted_by')->nullable();

            $table->json('findings')->nullable();
            $table->boolean('auto_approved')->default(false);
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('bank_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_note', 500)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->string('bill_id')->nullable();
            $table->string('export_error', 500)->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'invoice_number_key']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_line_id')->nullable()->constrained();
            $table->string('sku')->nullable();
            $table->string('description');
            $table->decimal('quantity', 12, 3);
            $table->bigInteger('unit_price');
            $table->bigInteger('amount');
        });

        Schema::create('invoice_events', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('actor')->nullable();
            $table->json('context')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('ai_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('invoice_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('provider');
            $table->string('model')->nullable();
            $table->boolean('used_images')->default(false);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('cost', 12, 6)->default(0);
            $table->unsignedInteger('latency_ms');
            $table->string('error', 500)->nullable();
            $table->timestamp('created_at')->index();
        });

        Schema::create('workflow_errors', function (Blueprint $table) {
            $table->id();
            $table->string('workflow');
            $table->string('node')->nullable();
            $table->string('message', 1000);
            $table->string('execution_id')->nullable();
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        foreach (['workflow_errors', 'ai_runs', 'invoice_events', 'invoice_lines', 'invoices'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('order_id')->index();
            $table->uuid('product_id')->nullable();
            $table->uuid('variant_id')->nullable();
            $table->string('product_name', 120);
            $table->string('sku', 60);
            $table->string('color_name', 40)->nullable();
            $table->string('size', 6)->nullable();
            $table->string('image', 500)->nullable();
            $table->unsignedInteger('qty');
            $table->unsignedInteger('unit_price_cents');
            $table->unsignedInteger('list_price_cents');
            $table->unsignedInteger('unit_cost_cents')->default(0);
            $table->unsignedInteger('discount_cents')->default(0);
            $table->unsignedInteger('total_cents');
            $table->timestamps();
        });

        Schema::create('order_timeline_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('order_id')->index();
            $table->timestamp('at')->useCurrent();
            $table->index('at');
            $table->string('type', 30);
            $table->string('actor_id', 50)->nullable();
            $table->string('actor_name', 80)->nullable();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->string('message', 500)->nullable();
            $table->boolean('internal')->default(false);
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('order_id')->index();
            $table->string('method');
            $table->string('status')->default('pending')->index();
            $table->unsignedInteger('amount_cents');
            $table->unsignedSmallInteger('installments')->default(1);
            $table->unsignedInteger('fee_cents')->default(0);
            $table->string('card_brand', 20)->nullable();
            $table->char('card_last4', 4)->nullable();
            $table->string('card_holder_name', 80)->nullable();
            $table->text('pix_code')->nullable();
            $table->timestamp('pix_expires_at')->nullable();
            $table->string('boleto_digitable_line', 60)->nullable();
            $table->string('boleto_barcode', 60)->nullable();
            $table->date('boleto_due_at')->nullable();
            $table->string('refusal_reason', 200)->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('refunded_at')->nullable();
            $table->unsignedInteger('refunded_cents')->default(0);
            $table->string('gateway_id', 100)->nullable();
            $table->json('gateway_payload')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_status_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('payment_id')->index();
            $table->timestamp('at')->useCurrent();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->string('note', 200)->nullable();
        });

        Schema::create('shipments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('order_id')->index();
            $table->string('method');
            $table->string('carrier', 40);
            $table->string('tracking_code', 20)->nullable();
            $table->string('status')->default('pending');
            $table->unsignedInteger('price_cents')->default(0);
            $table->unsignedSmallInteger('deadline_days')->default(0);
            $table->timestamps();
        });

        Schema::create('shipment_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('shipment_id')->index();
            $table->timestamp('at')->useCurrent();
            $table->string('status', 30);
            $table->string('description', 200)->nullable();
            $table->string('location', 100)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shipment_events');
        Schema::dropIfExists('shipments');
        Schema::dropIfExists('payment_status_history');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('order_timeline_entries');
        Schema::dropIfExists('order_items');
    }
};

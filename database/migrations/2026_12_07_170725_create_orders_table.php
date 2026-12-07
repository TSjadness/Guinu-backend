<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('number', 12)->unique();
            $table->string('channel')->default('retail')->index();
            $table->string('status')->default('awaiting_payment')->index();
            $table->uuid('customer_id')->nullable()->index();
            $table->string('customer_name', 120)->nullable();
            $table->string('customer_email', 160)->nullable()->index();
            $table->char('customer_cpf', 11)->nullable();
            $table->char('customer_cnpj', 14)->nullable();
            $table->string('customer_phone', 13)->nullable();
            $table->string('ship_recipient', 120)->nullable();
            $table->char('ship_zip_code', 8)->nullable();
            $table->string('ship_street', 160)->nullable();
            $table->string('ship_number', 20)->nullable();
            $table->string('ship_complement', 80)->nullable();
            $table->string('ship_district', 80)->nullable();
            $table->string('ship_city', 80)->nullable();
            $table->char('ship_state', 2)->nullable();
            $table->unsignedInteger('subtotal_cents')->default(0);
            $table->unsignedInteger('discount_cents')->default(0);
            $table->unsignedInteger('payment_discount_cents')->default(0);
            $table->unsignedInteger('shipping_cents')->default(0);
            $table->unsignedInteger('interest_cents')->default(0);
            $table->unsignedInteger('total_cents')->default(0);
            $table->string('coupon_code', 24)->nullable();
            $table->string('shipping_method');
            $table->unsignedSmallInteger('shipping_deadline_days')->default(0);
            $table->string('payment_method');
            $table->unsignedSmallInteger('installments')->default(1);
            $table->string('tracking_code', 20)->nullable();
            $table->string('idempotency_key', 80)->unique();
            $table->text('internal_notes')->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->boolean('is_test')->default(false);
            $table->boolean('is_exchange_replacement')->default(false);
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};

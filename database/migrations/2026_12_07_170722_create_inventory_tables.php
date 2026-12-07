<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('variant_id')->unique();
            $table->uuid('product_id')->index();
            $table->string('sku', 60);
            $table->unsignedInteger('on_hand')->default(0);
            $table->unsignedInteger('reserved')->default(0);
            $table->unsignedSmallInteger('min_stock')->default(3);
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('variant_id')->index();
            $table->uuid('product_id');
            $table->string('sku', 60);
            $table->string('type', 20);
            $table->integer('qty');
            $table->unsignedInteger('on_hand_after');
            $table->unsignedInteger('reserved_after');
            $table->string('reason', 160)->nullable();
            $table->uuid('order_id')->nullable()->index();
            $table->uuid('user_id')->nullable();
            $table->string('idempotency_key', 100)->unique();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('stock_reservations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('order_id')->index();
            $table->uuid('variant_id')->index();
            $table->unsignedInteger('qty');
            $table->string('status')->default('active');
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('inventory_items');
    }
};

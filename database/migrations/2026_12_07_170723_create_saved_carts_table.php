<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_carts', function (Blueprint $table): void {
            $table->uuid('customer_id')->primary();
            $table->string('coupon_code', 24)->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('saved_cart_lines', function (Blueprint $table): void {
            $table->uuid('customer_id')->index();
            $table->uuid('variant_id');
            $table->uuid('product_id');
            $table->unsignedSmallInteger('qty')->default(1);
            $table->unsignedInteger('seen_price_cents')->nullable();
            $table->timestamp('added_at')->useCurrent();
            $table->primary(['customer_id', 'variant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_cart_lines');
        Schema::dropIfExists('saved_carts');
    }
};

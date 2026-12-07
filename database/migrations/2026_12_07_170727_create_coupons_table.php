<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('code', 24)->unique();
            $table->string('name', 60)->nullable();
            $table->string('description', 160)->default('');
            $table->string('type');
            $table->unsignedInteger('value')->default(0);
            $table->unsignedInteger('min_subtotal_cents')->default(0);
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('per_customer_limit')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('channel')->default('retail');
            $table->boolean('combinable_with_promotions')->default(false);
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('coupon_usages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('coupon_id')->index();
            $table->string('code', 24);
            $table->uuid('order_id')->nullable()->index();
            $table->string('customer_key', 160)->index();
            $table->unsignedInteger('discount_cents')->default(0);
            $table->string('status')->default('reserved')->index();
            $table->timestamps();
        });

        Schema::create('coupon_category', function (Blueprint $table): void {
            $table->uuid('coupon_id');
            $table->uuid('category_id');
            $table->primary(['coupon_id', 'category_id']);
        });

        Schema::create('coupon_collection', function (Blueprint $table): void {
            $table->uuid('coupon_id');
            $table->uuid('collection_id');
            $table->primary(['coupon_id', 'collection_id']);
        });

        Schema::create('coupon_product', function (Blueprint $table): void {
            $table->uuid('coupon_id');
            $table->uuid('product_id');
            $table->primary(['coupon_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_product');
        Schema::dropIfExists('coupon_collection');
        Schema::dropIfExists('coupon_category');
        Schema::dropIfExists('coupon_usages');
        Schema::dropIfExists('coupons');
    }
};

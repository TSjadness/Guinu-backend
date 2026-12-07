<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_variants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('product_id')->index();
            $table->string('sku', 60)->unique();
            $table->string('color_code', 40);
            $table->string('size', 6);
            $table->unsignedInteger('price_cents')->nullable();
            $table->unsignedInteger('wholesale_price_cents')->nullable();
            $table->unsignedSmallInteger('min_stock')->default(3);
            $table->boolean('active')->default(true);
            $table->unique(['product_id', 'color_code', 'size']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variants');
    }
};

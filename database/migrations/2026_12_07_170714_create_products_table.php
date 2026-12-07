<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('slug', 80)->unique();
            $table->string('short_description', 200)->default('');
            $table->text('description')->nullable();
            $table->string('sku_base', 24)->unique();
            $table->string('brand', 60)->default('GUINU');
            $table->uuid('category_id')->index();
            $table->string('status')->default('draft')->index();
            $table->boolean('featured')->default(false)->index();
            $table->boolean('is_new')->default(false)->index();
            $table->string('channel')->default('retail')->index();
            $table->unsignedInteger('cost_cents')->default(0);
            $table->unsignedInteger('price_cents');
            $table->unsignedInteger('promotion_price_cents')->nullable();
            $table->timestamp('promotion_starts_at')->nullable();
            $table->timestamp('promotion_ends_at')->nullable();
            $table->unsignedInteger('wholesale_price_cents')->nullable();
            $table->json('wholesale_closed_grid')->nullable();
            $table->json('specs')->nullable();
            $table->uuid('size_table_id')->nullable();
            $table->unsignedInteger('weight_grams')->default(250);
            $table->unsignedInteger('length_cm')->default(20);
            $table->unsignedInteger('width_cm')->default(20);
            $table->unsignedInteger('height_cm')->default(5);
            $table->json('fiscal')->nullable();
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 160)->nullable();
            $table->string('seo_og_image', 255)->nullable();
            $table->unsignedInteger('sold_count')->default(0);
            $table->boolean('has_sales')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_tags', function (Blueprint $table): void {
            $table->uuid('product_id')->index();
            $table->string('tag', 40);
            $table->primary(['product_id', 'tag']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_tags');
        Schema::dropIfExists('products');
    }
};

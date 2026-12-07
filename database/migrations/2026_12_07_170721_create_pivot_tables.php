<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('size_table_category', function (Blueprint $table): void {
            $table->uuid('size_table_id');
            $table->uuid('category_id');
            $table->primary(['size_table_id', 'category_id']);
        });

        Schema::create('collection_product', function (Blueprint $table): void {
            $table->uuid('collection_id');
            $table->uuid('product_id');
            $table->primary(['collection_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('collection_product');
        Schema::dropIfExists('size_table_category');
    }
};

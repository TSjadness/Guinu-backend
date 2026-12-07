<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('product_id')->index();
            $table->uuid('customer_id')->index();
            $table->uuid('order_id')->index();
            $table->string('author_name', 60);
            $table->unsignedTinyInteger('rating');
            $table->string('title', 80)->nullable();
            $table->text('body');
            $table->string('status')->default('pending')->index();
            $table->text('reply_body')->nullable();
            $table->timestamp('reply_at')->nullable();
            $table->uuid('reply_by')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->unique(['customer_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('order_id')->index();
            $table->string('order_number', 12);
            $table->uuid('customer_id')->nullable()->index();
            $table->string('type');
            $table->string('status')->default('requested')->index();
            $table->string('reason', 120);
            $table->string('details', 600)->nullable();
            $table->boolean('awaiting_customer')->default(false);
            $table->unsignedInteger('refund_cents')->default(0);
            $table->string('reverse_shipping_code', 50)->nullable();
            $table->uuid('replacement_order_id')->nullable();
            $table->timestamps();
        });

        Schema::create('return_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('return_id')->index();
            $table->uuid('order_item_id');
            $table->unsignedInteger('qty');
            $table->boolean('resellable')->default(true);
        });

        Schema::create('return_photos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('return_id')->index();
            $table->string('src', 500);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('return_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('return_id')->index();
            $table->timestamp('at')->useCurrent();
            $table->string('from_party');
            $table->string('author_name', 80);
            $table->string('text', 800);
            $table->boolean('requests_info')->default(false);
        });

        Schema::create('return_message_photos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('message_id')->index();
            $table->string('src', 500);
        });

        Schema::create('return_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('return_id')->index();
            $table->timestamp('at')->useCurrent();
            $table->string('status', 30);
            $table->string('note', 300)->nullable();
            $table->string('actor_name', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_history');
        Schema::dropIfExists('return_message_photos');
        Schema::dropIfExists('return_messages');
        Schema::dropIfExists('return_photos');
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('return_requests');
    }
};

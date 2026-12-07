<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('order_id')->index();
            $table->unsignedInteger('number')->unique();
            $table->string('series', 3)->default('900');
            $table->string('status')->default('issued');
            $table->unsignedInteger('total_cents');
            $table->text('notes')->nullable();
            $table->boolean('is_demo')->default(true);
            $table->timestamps();
        });

        Schema::create('invoice_history', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('invoice_id')->index();
            $table->timestamp('at')->useCurrent();
            $table->string('status', 30);
            $table->string('note', 300)->nullable();
            $table->string('actor_name', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_history');
        Schema::dropIfExists('invoices');
    }
};

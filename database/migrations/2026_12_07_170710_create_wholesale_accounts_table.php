<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wholesale_accounts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('customer_id')->unique();
            $table->char('cnpj', 14);
            $table->string('legal_name', 120);
            $table->string('trade_name', 120)->nullable();
            $table->string('state_registration', 40)->nullable();
            $table->string('contact_name', 80);
            $table->string('phone', 13);
            $table->string('email', 160);
            $table->char('zip_code', 8);
            $table->string('street', 160);
            $table->string('number', 20);
            $table->string('complement', 80)->nullable();
            $table->string('district', 80);
            $table->string('city', 80);
            $table->char('state', 2);
            $table->string('status')->default('pending');
            $table->uuid('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 300)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wholesale_accounts');
    }
};

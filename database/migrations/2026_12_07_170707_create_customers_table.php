<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type')->default('consumer')->index();
            $table->string('name', 120);
            $table->string('email', 160)->unique();
            $table->string('password');
            $table->string('avatar', 500)->nullable();
            $table->char('cpf', 11)->nullable()->index();
            $table->string('phone', 13);
            $table->date('birth_date')->nullable();
            $table->string('status')->default('active')->index();
            $table->boolean('marketing_opt_in')->default(false);
            $table->text('notes')->nullable();
            $table->unsignedInteger('stats_orders_count')->default(0);
            $table->unsignedBigInteger('stats_total_spent_cents')->default(0);
            $table->timestamp('stats_last_order_at')->nullable();
            $table->timestamp('data_deletion_requested_at')->nullable();
            $table->string('data_deletion_reason', 500)->nullable();
            $table->timestamp('anonymized_at')->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};

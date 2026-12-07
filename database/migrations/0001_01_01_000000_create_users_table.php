<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('email', 160)->unique();
            $table->string('name', 120);
            $table->string('role')->index();
            $table->string('password');
            $table->string('status')->default('active');
            $table->json('permissions')->default('{}');
            $table->uuid('customer_id')->nullable()->index();
            $table->string('phone', 20)->nullable();
            $table->text('avatar')->nullable();
            $table->json('admin_prefs')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamp('email_verified_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};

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
        Schema::create('settings', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->json('checkout')->nullable();
            $table->json('payments')->nullable();
            $table->json('shipping')->nullable();
            $table->json('wholesale')->nullable();
            $table->json('returns')->nullable();
            $table->json('uploads')->nullable();
            $table->json('fiscal')->nullable();
            $table->json('seo')->nullable();
            $table->json('commissions')->nullable();
            $table->json('pages')->nullable();
            $table->json('announcements')->nullable();
            $table->json('benefits')->nullable();
            $table->json('home_sections')->nullable();
            $table->json('brand_blocks')->nullable();
            $table->json('email_config')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};

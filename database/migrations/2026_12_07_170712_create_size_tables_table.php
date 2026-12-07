<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('size_tables', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 80);
            $table->string('garment_type');
            $table->json('columns');
            $table->json('rows');
            $table->string('image', 255)->nullable();
            $table->json('how_to_measure')->nullable();
            $table->string('notes', 500)->default('');
            $table->json('fit_rule')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('size_tables');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('slug_redirects', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('entity', 20);
            $table->string('old_slug', 80);
            $table->uuid('target_id');
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['entity', 'old_slug']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slug_redirects');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * As imagens dos banners podem vir como data URI (base64) do editor do admin,
     * bem maiores que os 500 caracteres originais. Amplia para longText.
     */
    public function up(): void
    {
        Schema::table('banners', function (Blueprint $table): void {
            $table->longText('image_desktop')->change();
            $table->longText('image_mobile')->change();
        });
    }

    public function down(): void
    {
        Schema::table('banners', function (Blueprint $table): void {
            $table->string('image_desktop', 500)->change();
            $table->string('image_mobile', 500)->change();
        });
    }
};

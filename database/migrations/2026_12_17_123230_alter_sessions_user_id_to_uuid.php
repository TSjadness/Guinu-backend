<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * As identidades (users e customers) usam UUID (char 36), mas a tabela padrão de
 * sessões criava `user_id` como bigint. Com a auth SPA por cookie, a sessão de um
 * usuário autenticado grava o UUID nessa coluna e a escrita falha — perdendo a
 * sessão. Converte `user_id` para string para aceitar o UUID.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sessions', function (Blueprint $table): void {
            $table->string('user_id', 36)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sessions', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->change();
        });
    }
};

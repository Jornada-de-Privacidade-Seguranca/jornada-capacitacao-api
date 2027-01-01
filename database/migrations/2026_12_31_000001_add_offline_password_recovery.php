<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('TB_USUARIO', function (Blueprint $table): void {
            $table->unsignedInteger('NU_VERSAO_SESSAO')->default(0);
            $table->boolean('ST_AVISO_RECUPERACAO_SENHA')->default(false);
        });

        Schema::create('TB_CODIGO_RECUPERACAO_SENHA', function (Blueprint $table): void {
            $table->increments('PK_CODIGO_RECUPERACAO');
            $table->unsignedInteger('FK_USUARIO');
            $table->string('DS_HASH', 255);
            $table->timestamp('DH_CRIADO_EM')->useCurrent();
            $table->timestamp('DH_USADO_EM')->nullable();

            $table->index(['FK_USUARIO', 'DH_USADO_EM']);
            $table->foreign('FK_USUARIO')->references('PK_USUARIO')->on('TB_USUARIO')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('TB_CODIGO_RECUPERACAO_SENHA');

        Schema::table('TB_USUARIO', function (Blueprint $table): void {
            $table->dropColumn(['NU_VERSAO_SESSAO', 'ST_AVISO_RECUPERACAO_SENHA']);
        });
    }
};

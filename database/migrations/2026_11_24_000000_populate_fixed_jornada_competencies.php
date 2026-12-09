<?php

use App\Support\JourneyCompetencyScriptLoader;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->ensureCompetencyTables();
        $this->expandCompetencyTextColumns();
        JourneyCompetencyScriptLoader::load();
    }

    public function down(): void
    {
        // Intentionally does not delete fixed reference data.
    }

    private function ensureCompetencyTables(): void
    {
        if (! Schema::hasTable('TB_COMPETENCIAS')) {
            Schema::create('TB_COMPETENCIAS', function (Blueprint $table): void {
                $table->increments('PK_COMPETENCIAS');
                $table->unsignedInteger('FK_DOMINIO_CONHECIMENTO')->nullable();
                $table->unsignedInteger('FK_AREA_CONHECIMENTO')->nullable();
                $table->unsignedInteger('FK_DIFICULDADE')->nullable();
                $table->string('NO_ORIGEM_COMPETENCIAS_PT', 500)->nullable();
                $table->string('NO_ORIGEM_COMPETENCIAS_EN', 500)->nullable();
                $table->string('NO_COMPETENCIAS_PT', 500)->nullable();
                $table->string('NO_COMPETENCIAS_EN', 500)->nullable();
                $table->string('DS_COMPETENCIAS_PT', 500)->nullable();
                $table->string('DS_COMPETENCIAS_EN', 500)->nullable();

                $table->foreign('FK_AREA_CONHECIMENTO')->references('PK_AREA_CONHECIMENTO')->on('TB_AREA_CONHECIMENTO');
                $table->foreign('FK_DIFICULDADE')->references('PK_DIFICULDADE')->on('TB_DIFICULDADE');
                $table->foreign('FK_DOMINIO_CONHECIMENTO')
                    ->references('PK_DOMINIO_CONHECIMENTO')
                    ->on('TB_DOMINIO_CONHECIMENTO');
            });
        }

        if (! Schema::hasTable('RL_PERFIS_COMPETENCIAS')) {
            Schema::create('RL_PERFIS_COMPETENCIAS', function (Blueprint $table): void {
                $table->increments('PK_PERFIS_COMPETENCIAS');
                $table->unsignedInteger('FK_PERFIS_JORNADA')->nullable();
                $table->unsignedInteger('FK_COMPETENCIAS')->nullable();

                $table->foreign('FK_PERFIS_JORNADA')->references('PK_PERFIS_JORNADA')->on('TB_PERFIS_JORNADA');
                $table->foreign('FK_COMPETENCIAS')->references('PK_COMPETENCIAS')->on('TB_COMPETENCIAS');
            });
        }
    }

    private function expandCompetencyTextColumns(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('TB_COMPETENCIAS', function (Blueprint $table): void {
            $table->string('NO_ORIGEM_COMPETENCIAS_PT', 500)->nullable()->change();
            $table->string('NO_ORIGEM_COMPETENCIAS_EN', 500)->nullable()->change();
            $table->string('NO_COMPETENCIAS_PT', 500)->nullable()->change();
            $table->string('NO_COMPETENCIAS_EN', 500)->nullable()->change();
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('TB_JORNADA')) {
            return;
        }

        if (Schema::hasColumn('TB_JORNADA', 'DH_INICIO')) {
            return;
        }

        Schema::table('TB_JORNADA', function (Blueprint $table): void {
            $table->timestamp('DH_INICIO')->nullable();
        });

        $createdAtColumn = DB::connection()->getQueryGrammar()->wrap('DH_CRIADO_EM');

        DB::table('TB_JORNADA')
            ->whereNull('DH_INICIO')
            ->whereNotNull('DH_CRIADO_EM')
            ->update(['DH_INICIO' => DB::raw($createdAtColumn)]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('TB_JORNADA') || ! Schema::hasColumn('TB_JORNADA', 'DH_INICIO')) {
            return;
        }

        Schema::table('TB_JORNADA', function (Blueprint $table): void {
            $table->dropColumn('DH_INICIO');
        });
    }
};

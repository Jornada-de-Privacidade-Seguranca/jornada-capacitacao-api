<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('TB_USUARIO')
            || ! Schema::hasColumn('TB_USUARIO', 'DS_EMAIL')
            || ! Schema::hasColumn('TB_USUARIO', 'DS_SENHA')
            || ! Schema::hasColumn('TB_USUARIO', 'ST_ATIVO')) {
            return;
        }

        $emailColumn = DB::connection()->getQueryGrammar()->wrap('DS_EMAIL');

        DB::table('TB_USUARIO')
            ->whereRaw("LOWER({$emailColumn}) = ?", ['admin@jornada.local'])
            ->update([
                'DS_SENHA' => null,
                'ST_ATIVO' => 0,
            ]);
    }

    public function down(): void
    {
        // Reactivating the legacy account could restore access with a known credential.
    }
};

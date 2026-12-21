<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JourneyStartTimestampMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_backfills_legacy_start_times_once_and_preserves_new_pending_rows(): void
    {
        Schema::table('TB_JORNADA', function ($table): void {
            $table->dropColumn('DH_INICIO');
        });

        $legacyJourneyId = DB::table('TB_JORNADA')->insertGetId([
            'DH_CRIADO_EM' => '2026-07-01 09:00:00',
            'DH_FIM' => null,
        ], 'PK_JORNADA');

        $migration = require database_path('migrations/2026_12_14_000001_add_started_at_to_journeys.php');
        $migration->up();

        $this->assertDatabaseHas('TB_JORNADA', [
            'PK_JORNADA' => $legacyJourneyId,
            'DH_CRIADO_EM' => '2026-07-01 09:00:00',
            'DH_INICIO' => '2026-07-01 09:00:00',
        ]);

        $pendingJourneyId = DB::table('TB_JORNADA')->insertGetId([
            'DH_CRIADO_EM' => '2026-07-02 09:00:00',
            'DH_INICIO' => null,
            'DH_FIM' => null,
        ], 'PK_JORNADA');

        $migration->up();

        $this->assertDatabaseHas('TB_JORNADA', [
            'PK_JORNADA' => $pendingJourneyId,
            'DH_CRIADO_EM' => '2026-07-02 09:00:00',
            'DH_INICIO' => null,
        ]);
    }
}

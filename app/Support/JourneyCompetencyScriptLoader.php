<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class JourneyCompetencyScriptLoader
{
    private const EXPECTED_COMPETENCY_COUNT = 256;

    private const EXPECTED_PROFILE_COMPETENCY_COUNT = 2556;

    private const SCRIPTS = [
        'V3__Inserts_competencias_privacidade.sql',
        'V4__Inserts_competencias_seguranca_informacao.sql',
        'V5__Inserts_rl_perfis_competencias_privacidade.sql',
        'V6__Inserts_rl_perfis_competencias_seguranca_informacao.sql',
    ];

    private const LEGACY_KNOWLEDGE_AREAS = [
        1 => 'Gestão de Privacidade',
        2 => 'Estratégias de Privacidade',
        3 => 'Documentos Orientativos',
        4 => 'Gestão de Riscos e Conformidade',
        5 => 'Conhecimentos em Tecnologia da Informação',
        6 => 'Privacy By Design',
        7 => 'Gestão de Segurança da Informação',
        8 => 'Gestão de Riscos',
        9 => 'Gestão do Uso dos Recursos Operacionais e de Comunicações',
        10 => 'Tratamento da Informação',
        11 => 'Gestão de Ativos',
        12 => 'Gestão de Incidentes Cibernéticos',
        13 => 'Gestão de Continuidade',
        14 => 'Segurança de Controle de Acesso',
        15 => 'Security By Design',
        16 => 'Gestão de Mudança',
        17 => 'Gestão de Conformidade',
    ];

    public static function load(): void
    {
        self::synchronizeKnowledgeAreas();

        if (self::fixedDatasetIsSynchronized()) {
            return;
        }

        $competencyCount = DB::table('TB_COMPETENCIAS')->count();
        $profileCompetencyCount = DB::table('RL_PERFIS_COMPETENCIAS')->count();

        if ($competencyCount !== 0 || $profileCompetencyCount !== 0) {
            throw new RuntimeException(sprintf(
                'The fixed journey competency data is incomplete (%d competencies, %d profile links).',
                $competencyCount,
                $profileCompetencyCount,
            ));
        }

        DB::transaction(function (): void {
            self::setPostgresSequence('TB_COMPETENCIAS', 'PK_COMPETENCIAS', 'public.sq_competencias', 1, false);

            foreach (self::SCRIPTS as $script) {
                $path = base_path('scripts/'.$script);
                $sql = file_get_contents($path);

                if ($sql === false) {
                    throw new RuntimeException(sprintf('Could not read fixed journey data script: %s.', $script));
                }

                DB::unprepared(self::quoteLegacyInsertIdentifiers($sql));
            }

            $competencyCount = DB::table('TB_COMPETENCIAS')->count();
            $profileCompetencyCount = DB::table('RL_PERFIS_COMPETENCIAS')->count();

            if (
                $competencyCount !== self::EXPECTED_COMPETENCY_COUNT
                || $profileCompetencyCount !== self::EXPECTED_PROFILE_COMPETENCY_COUNT
            ) {
                throw new RuntimeException(sprintf(
                    'Expected %d fixed competencies and %d profile links, loaded %d and %d.',
                    self::EXPECTED_COMPETENCY_COUNT,
                    self::EXPECTED_PROFILE_COMPETENCY_COUNT,
                    $competencyCount,
                    $profileCompetencyCount,
                ));
            }

            self::setPostgresSequence(
                'TB_COMPETENCIAS',
                'PK_COMPETENCIAS',
                'public.sq_competencias',
                self::EXPECTED_COMPETENCY_COUNT,
                true,
            );
            $lastProfileCompetencyId = (int) DB::table('RL_PERFIS_COMPETENCIAS')->max('PK_PERFIS_COMPETENCIAS');
            self::setPostgresSequence(
                'RL_PERFIS_COMPETENCIAS',
                'PK_PERFIS_COMPETENCIAS',
                'public.sq_perfis_competencias',
                max($lastProfileCompetencyId, 1),
                $lastProfileCompetencyId > 0,
            );
        });
    }

    public static function synchronizeKnowledgeAreas(): void
    {
        $areas = self::fixedKnowledgeAreas();
        $existing = self::existingKnowledgeAreaNames();
        $isLegacy = $existing === self::LEGACY_KNOWLEDGE_AREAS;

        DB::transaction(function () use ($areas, $existing, $isLegacy): void {
            if (! self::supportsExistingKnowledgeAreas($existing, $areas)) {
                throw new RuntimeException(
                    'Cannot synchronize knowledge areas because existing IDs do not match the known legacy or fixed dataset.',
                );
            }

            if ($isLegacy) {
                self::remapLegacyKnowledgeAreaReferences($areas);
            }

            foreach ($areas as $id => $attributes) {
                DB::table('TB_AREA_CONHECIMENTO')->updateOrInsert(
                    ['PK_AREA_CONHECIMENTO' => $id],
                    $attributes,
                );
            }

            self::setPostgresSequence('TB_AREA_CONHECIMENTO', 'PK_AREA_CONHECIMENTO', 'public.sq_area_conhecimento', 19, true);
        });
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    private static function fixedKnowledgeAreas(): array
    {
        $sql = file_get_contents(base_path('database/sql/jornada_fixed_data.sql'));

        if ($sql === false) {
            throw new RuntimeException('Could not read fixed journey reference data.');
        }

        $start = strpos($sql, '-- Insert TB_AREA_CONHECIMENTO');
        $end = strpos($sql, '-- Insert TB_DIFICULDADE');

        if ($start === false || $end === false || $end <= $start) {
            throw new RuntimeException('Could not find the fixed journey knowledge area section.');
        }

        $statements = self::extractInsertStatements(substr($sql, $start, $end - $start), 'TB_AREA_CONHECIMENTO');

        if (count($statements) !== 19) {
            throw new RuntimeException(sprintf('Expected 19 fixed knowledge areas, found %d.', count($statements)));
        }

        $areas = [];

        foreach ($statements as $index => $statement) {
            $values = self::splitSqlValues($statement['values']);

            if (count($statement['columns']) !== count($values)) {
                throw new RuntimeException('A fixed journey knowledge area row has an invalid column count.');
            }

            $areas[$index + 1] = array_combine($statement['columns'], $values);
        }

        return $areas;
    }

    /**
     * @return array<int, string>
     */
    private static function existingKnowledgeAreaNames(): array
    {
        return DB::table('TB_AREA_CONHECIMENTO')
            ->orderBy('PK_AREA_CONHECIMENTO')
            ->pluck('NO_AREA_CONHECIMENTO_PT', 'PK_AREA_CONHECIMENTO')
            ->map(static fn ($name): string => (string) $name)
            ->all();
    }

    /**
     * @param  array<int, string>  $existing
     * @param  array<int, array<string, string|null>>  $areas
     */
    private static function supportsExistingKnowledgeAreas(array $existing, array $areas): bool
    {
        if ($existing === []) {
            return true;
        }

        $expected = array_map(
            static fn (array $attributes): string => (string) $attributes['NO_AREA_CONHECIMENTO_PT'],
            $areas,
        );
        $partialFixed = array_slice($expected, 0, 17, true);
        $partialFixed[3] = 'Documentos Orientativos';

        return $existing === $expected
            || $existing === self::LEGACY_KNOWLEDGE_AREAS
            || $existing === $partialFixed;
    }

    /**
     * @param  array<int, array<string, string|null>>  $areas
     */
    private static function remapLegacyKnowledgeAreaReferences(array $areas): void
    {
        self::setPostgresSequence('TB_AREA_CONHECIMENTO', 'PK_AREA_CONHECIMENTO', 'public.sq_area_conhecimento', 17, true);
        self::insertMissingKnowledgeAreas($areas);
        self::shiftExistingAreaReferences();
        self::remapLegacyCompetencyReferences();
        self::remapLegacyWeightReferences();
        self::moveAreaReference('TB_COMPETENCIAS', 4, 5);
        self::moveAreaReference('TB_PESO_CRIT_COMPETENCIA', 4, 5);
        self::syncWeightSequence();
    }

    /** @param array<int, array<string, string|null>> $areas */
    private static function insertMissingKnowledgeAreas(array $areas): void
    {
        foreach ([18, 19] as $newAreaId) {
            if (DB::table('TB_AREA_CONHECIMENTO')->where('PK_AREA_CONHECIMENTO', $newAreaId)->exists()) {
                continue;
            }

            DB::table('TB_AREA_CONHECIMENTO')->insert([
                'PK_AREA_CONHECIMENTO' => $newAreaId,
                ...$areas[$newAreaId],
            ]);
        }
    }

    private static function shiftExistingAreaReferences(): void
    {
        foreach (range(17, 6) as $legacyId) {
            self::moveAreaReference('TB_COMPETENCIAS', $legacyId, $legacyId + 2);
            self::moveAreaReference('TB_PESO_CRIT_COMPETENCIA', $legacyId, $legacyId + 2);
        }
    }

    private static function remapLegacyCompetencyReferences(): void
    {
        if (! Schema::hasTable('TB_COMPETENCIAS') || ! Schema::hasColumn('TB_COMPETENCIAS', 'FK_AREA_CONHECIMENTO')) {
            return;
        }

        $fixedCompetencies = self::expectedCompetenciesFromScripts();
        $legacyCompetencies = DB::table('TB_COMPETENCIAS')->where('FK_AREA_CONHECIMENTO', 5)->get();

        foreach ($legacyCompetencies as $competency) {
            $expected = $fixedCompetencies[(int) $competency->PK_COMPETENCIAS] ?? null;
            if (self::matchesFixedCompetency($competency, $expected)) {
                continue;
            }

            $domainId = (int) $competency->FK_DOMINIO_CONHECIMENTO;

            if (! in_array($domainId, [1, 2], true)) {
                throw new RuntimeException('Cannot split legacy knowledge area 5 for competencies without a privacy or security domain.');
            }

            DB::table('TB_COMPETENCIAS')
                ->where('PK_COMPETENCIAS', $competency->PK_COMPETENCIAS)
                ->update(['FK_AREA_CONHECIMENTO' => $domainId === 1 ? 6 : 7]);
        }
    }

    private static function remapLegacyWeightReferences(): void
    {
        if (! Schema::hasTable('TB_PESO_CRIT_COMPETENCIA') || ! Schema::hasColumn('TB_PESO_CRIT_COMPETENCIA', 'FK_AREA_CONHECIMENTO')) {
            return;
        }

        $fixedWeights = self::expectedAreaWeightsFromFixedData();

        if (self::fixedAreaWeightsAreSynchronized($fixedWeights)) {
            return;
        }

        $weights = DB::table('TB_PESO_CRIT_COMPETENCIA as weights')
            ->leftJoin('TB_PERFIS_JORNADA as profiles', 'profiles.PK_PERFIS_JORNADA', '=', 'weights.FK_PERFIS_JORNADA')
            ->select(
                'weights.PK_PESO_CRIT_COMPETENCIA',
                'weights.FK_PERFIS_JORNADA',
                'weights.NU_PESO_CRIT_COMPETENCIA',
                'profiles.FK_DOMINIO_CONHECIMENTO',
            )
            ->where('weights.FK_AREA_CONHECIMENTO', 5)
            ->get();

        foreach ($weights as $weight) {
            $fixedAreaFiveWeight = $fixedWeights[$weight->FK_PERFIS_JORNADA.':5'] ?? null;

            if ($fixedAreaFiveWeight !== null && (float) $weight->NU_PESO_CRIT_COMPETENCIA === (float) $fixedAreaFiveWeight) {
                continue;
            }

            self::remapLegacyAreaFiveWeight($weight, $fixedWeights);
        }
    }

    /** @param array<string, string> $fixedWeights */
    private static function fixedAreaWeightsAreSynchronized(array $fixedWeights): bool
    {
        $actualWeights = DB::table('TB_PESO_CRIT_COMPETENCIA')->get();

        if ($actualWeights->count() !== count($fixedWeights)) {
            return false;
        }

        $seen = [];

        foreach ($actualWeights as $weight) {
            $key = $weight->FK_PERFIS_JORNADA.':'.$weight->FK_AREA_CONHECIMENTO;
            $expected = $fixedWeights[$key] ?? null;

            if (
                $expected === null
                || isset($seen[$key])
                || (float) $weight->NU_PESO_CRIT_COMPETENCIA !== (float) $expected
            ) {
                return false;
            }

            $seen[$key] = true;
        }

        return count($seen) === count($fixedWeights);
    }

    /**
     * @param  object{PK_PESO_CRIT_COMPETENCIA: int, FK_PERFIS_JORNADA: int, FK_DOMINIO_CONHECIMENTO: int|null}  $weight
     * @param  array<string, string>  $fixedWeights
     */
    private static function remapLegacyAreaFiveWeight(object $weight, array $fixedWeights): void
    {
        $domainId = (int) $weight->FK_DOMINIO_CONHECIMENTO;

        if (! in_array($domainId, [1, 2, 3], true)) {
            throw new RuntimeException('Cannot split legacy knowledge area 5 for weights without a known profile domain.');
        }

        $areas = $domainId === 1 ? [6] : ($domainId === 2 ? [7] : [6, 7]);

        foreach ($areas as $index => $areaId) {
            $fixedWeight = $fixedWeights[$weight->FK_PERFIS_JORNADA.':'.$areaId] ?? null;

            if ($fixedWeight === null) {
                throw new RuntimeException(sprintf(
                    'Missing fixed weight for profile %d and knowledge area %d.',
                    $weight->FK_PERFIS_JORNADA,
                    $areaId,
                ));
            }

            if ($index === 0) {
                DB::table('TB_PESO_CRIT_COMPETENCIA')
                    ->where('PK_PESO_CRIT_COMPETENCIA', $weight->PK_PESO_CRIT_COMPETENCIA)
                    ->update(['FK_AREA_CONHECIMENTO' => $areaId, 'NU_PESO_CRIT_COMPETENCIA' => $fixedWeight]);

                continue;
            }

            DB::table('TB_PESO_CRIT_COMPETENCIA')->insert([
                'FK_PERFIS_JORNADA' => $weight->FK_PERFIS_JORNADA,
                'FK_AREA_CONHECIMENTO' => $areaId,
                'NU_PESO_CRIT_COMPETENCIA' => $fixedWeight,
            ]);
        }
    }

    private static function syncWeightSequence(): void
    {
        if (! Schema::hasTable('TB_PESO_CRIT_COMPETENCIA')) {
            return;
        }

        $lastWeightId = (int) DB::table('TB_PESO_CRIT_COMPETENCIA')->max('PK_PESO_CRIT_COMPETENCIA');
        self::setPostgresSequence(
            'TB_PESO_CRIT_COMPETENCIA',
            'PK_PESO_CRIT_COMPETENCIA',
            'public.sq_peso_crit_competencia',
            max($lastWeightId, 1),
            $lastWeightId > 0,
        );
    }

    private static function moveAreaReference(string $table, int $from, int $to): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'FK_AREA_CONHECIMENTO')) {
            return;
        }

        if ($table === 'TB_COMPETENCIAS') {
            self::moveLegacyCompetencyAreaReferences($from, $to);

            return;
        }

        if ($table === 'TB_PESO_CRIT_COMPETENCIA') {
            self::moveLegacyWeightAreaReferences($from, $to);
        }
    }

    private static function moveLegacyCompetencyAreaReferences(int $from, int $to): void
    {
        $fixedCompetencies = self::expectedCompetenciesFromScripts();
        $competencies = DB::table('TB_COMPETENCIAS')->where('FK_AREA_CONHECIMENTO', $from)->get();

        foreach ($competencies as $competency) {
            if (self::matchesFixedCompetency($competency, $fixedCompetencies[(int) $competency->PK_COMPETENCIAS] ?? null)) {
                continue;
            }

            DB::table('TB_COMPETENCIAS')
                ->where('PK_COMPETENCIAS', $competency->PK_COMPETENCIAS)
                ->update(['FK_AREA_CONHECIMENTO' => $to]);
        }
    }

    private static function moveLegacyWeightAreaReferences(int $from, int $to): void
    {
        $fixedWeights = self::expectedAreaWeightsFromFixedData();
        $weights = DB::table('TB_PESO_CRIT_COMPETENCIA')->where('FK_AREA_CONHECIMENTO', $from)->get();

        foreach ($weights as $weight) {
            $fixedWeight = $fixedWeights[$weight->FK_PERFIS_JORNADA.':'.$from] ?? null;

            if ($fixedWeight !== null && (float) $weight->NU_PESO_CRIT_COMPETENCIA === (float) $fixedWeight) {
                continue;
            }

            DB::table('TB_PESO_CRIT_COMPETENCIA')
                ->where('PK_PESO_CRIT_COMPETENCIA', $weight->PK_PESO_CRIT_COMPETENCIA)
                ->update(['FK_AREA_CONHECIMENTO' => $to]);
        }
    }

    /**
     * @param  array<string, string|null>|null  $expected
     */
    private static function matchesFixedCompetency(object $competency, ?array $expected): bool
    {
        if ($expected === null) {
            return false;
        }

        foreach ($expected as $column => $value) {
            if ((string) $competency->{$column} !== (string) $value) {
                return false;
            }
        }

        return true;
    }

    private static function setPostgresSequence(
        string $table,
        string $primaryKey,
        string $legacySequence,
        int $value,
        bool $isCalled,
    ): void {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            if ($table === 'TB_COMPETENCIAS' && DB::connection()->getDriverName() === 'sqlite' && ! $isCalled) {
                DB::table('sqlite_sequence')->where('name', $table)->delete();
            }

            return;
        }

        $sequence = DB::selectOne('SELECT pg_get_serial_sequence(?, ?) AS sequence', ['"'.$table.'"', $primaryKey])?->sequence;
        $sequence ??= DB::selectOne('SELECT to_regclass(?) AS sequence', [$legacySequence])?->sequence;

        if ($sequence === null) {
            throw new RuntimeException(sprintf('Could not find a PostgreSQL sequence for %s.%s.', $table, $primaryKey));
        }

        DB::statement('SELECT setval(CAST(? AS regclass), ?, ?)', [$sequence, $value, $isCalled]);
    }

    /**
     * @return array<string, string>
     */
    private static function expectedAreaWeightsFromFixedData(): array
    {
        $sql = file_get_contents(base_path('database/sql/jornada_fixed_data.sql'));

        if ($sql === false) {
            throw new RuntimeException('Could not read fixed journey reference data.');
        }

        $weights = [];

        foreach (self::extractInsertStatements($sql, 'TB_PESO_CRIT_COMPETENCIA') as $statement) {
            $parts = self::splitSqlValues($statement['values']);

            if (count($parts) !== 3) {
                throw new RuntimeException('A fixed knowledge area weight row has an invalid column count.');
            }

            $weights[$parts[0].':'.$parts[1]] = $parts[2];
        }

        return $weights;
    }

    private static function fixedDatasetIsSynchronized(): bool
    {
        $competencies = self::expectedCompetenciesFromScripts();
        $links = self::expectedProfileCompetencyLinksFromScripts();

        if (count($competencies) !== self::EXPECTED_COMPETENCY_COUNT || count($links) !== self::EXPECTED_PROFILE_COMPETENCY_COUNT) {
            throw new RuntimeException('The fixed journey competency scripts do not match their expected dataset counts.');
        }

        $actualCompetencies = DB::table('TB_COMPETENCIAS')
            ->whereBetween('PK_COMPETENCIAS', [1, self::EXPECTED_COMPETENCY_COUNT])
            ->get()
            ->keyBy('PK_COMPETENCIAS');

        if ($actualCompetencies->count() !== self::EXPECTED_COMPETENCY_COUNT) {
            return false;
        }

        foreach ($competencies as $id => $expected) {
            $actual = $actualCompetencies->get($id);

            if ($actual === null) {
                return false;
            }

            foreach ($expected as $column => $value) {
                if ((string) $actual->{$column} !== (string) $value) {
                    return false;
                }
            }
        }

        if (DB::table('TB_COMPETENCIAS')->count() !== self::EXPECTED_COMPETENCY_COUNT) {
            return false;
        }

        $actualLinks = DB::table('RL_PERFIS_COMPETENCIAS')
            ->select('FK_PERFIS_JORNADA', 'FK_COMPETENCIAS')
            ->get()
            ->map(static fn ($link): string => $link->FK_PERFIS_JORNADA.':'.$link->FK_COMPETENCIAS)
            ->sort()
            ->values()
            ->all();

        sort($links);

        return count($actualLinks) === self::EXPECTED_PROFILE_COMPETENCY_COUNT && $actualLinks === $links;
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    private static function expectedCompetenciesFromScripts(): array
    {
        $expected = [];
        $id = 1;
        $columns = [
            'FK_DOMINIO_CONHECIMENTO',
            'FK_AREA_CONHECIMENTO',
            'FK_DIFICULDADE',
            'NO_ORIGEM_COMPETENCIAS_PT',
            'NO_ORIGEM_COMPETENCIAS_EN',
            'NO_COMPETENCIAS_PT',
            'NO_COMPETENCIAS_EN',
            'DS_COMPETENCIAS_PT',
            'DS_COMPETENCIAS_EN',
        ];

        foreach (array_slice(self::SCRIPTS, 0, 2) as $script) {
            $sql = file_get_contents(base_path('scripts/'.$script));

            if ($sql === false) {
                throw new RuntimeException(sprintf('Could not read fixed journey data script: %s.', $script));
            }

            foreach (self::extractInsertStatements($sql, 'tb_competencias') as $statement) {
                $parts = self::splitSqlValues($statement['values']);

                if (count($parts) !== count($columns)) {
                    throw new RuntimeException(sprintf('A competency row in %s has an invalid column count.', $script));
                }

                $expected[$id++] = array_combine($columns, $parts);
            }
        }

        return $expected;
    }

    /**
     * @return array<int, string>
     */
    private static function expectedProfileCompetencyLinksFromScripts(): array
    {
        $expected = [];

        foreach (array_slice(self::SCRIPTS, 2) as $script) {
            $sql = file_get_contents(base_path('scripts/'.$script));

            if ($sql === false) {
                throw new RuntimeException(sprintf('Could not read fixed journey data script: %s.', $script));
            }

            foreach (self::extractInsertStatements($sql, 'rl_perfis_competencias') as $statement) {
                $parts = self::splitSqlValues($statement['values']);

                if (count($parts) !== 2) {
                    throw new RuntimeException(sprintf('A profile competency row in %s has an invalid column count.', $script));
                }

                $expected[] = $parts[0].':'.$parts[1];
            }
        }

        return $expected;
    }

    /**
     * @return array<int, array{columns: array<int, string>, values: string}>
     */
    private static function extractInsertStatements(string $sql, string $table): array
    {
        preg_match_all(
            '/INSERT\s+INTO\s+(?:public\.)?"?'.preg_quote($table, '/').'"?\s*\(([^)]*)\)\s*VALUES\s*\(/i',
            $sql,
            $matches,
            PREG_OFFSET_CAPTURE,
        );

        $statements = [];

        foreach ($matches[0] as $index => [$insert, $offset]) {
            $openParenthesis = $offset + strlen($insert) - 1;
            $depth = 1;
            $insideString = false;

            for ($position = $openParenthesis + 1, $length = strlen($sql); $position < $length; $position++) {
                $character = $sql[$position];

                if ($character === "'" && $insideString && ($sql[$position + 1] ?? null) === "'") {
                    $position++;

                    continue;
                }

                if ($character === "'") {
                    $insideString = ! $insideString;

                    continue;
                }

                if ($insideString) {
                    continue;
                }

                if ($character === '(') {
                    $depth++;
                } elseif ($character === ')' && --$depth === 0) {
                    $columns = array_map(
                        static fn (string $column): string => strtoupper(trim($column, " \t\n\r\0\x0B\"")),
                        explode(',', $matches[1][$index][0]),
                    );
                    $statements[] = [
                        'columns' => $columns,
                        'values' => substr($sql, $openParenthesis + 1, $position - $openParenthesis - 1),
                    ];

                    break;
                }
            }
        }

        return $statements;
    }

    /**
     * @return array<int, string|null>
     */
    private static function splitSqlValues(string $values): array
    {
        $parts = [];
        $current = '';
        $insideString = false;

        for ($index = 0, $length = strlen($values); $index < $length; $index++) {
            $character = $values[$index];

            if ($character === "'" && $insideString && ($values[$index + 1] ?? null) === "'") {
                $current .= "''";
                $index++;

                continue;
            }

            if ($character === "'") {
                $insideString = ! $insideString;
                $current .= $character;

                continue;
            }

            if ($character === ',' && ! $insideString) {
                $parts[] = self::parseSqlValue(trim($current));
                $current = '';

                continue;
            }

            $current .= $character;
        }

        $parts[] = self::parseSqlValue(trim($current));

        return $parts;
    }

    private static function parseSqlValue(string $value): ?string
    {
        if (str_starts_with($value, "'") && str_ends_with($value, "'")) {
            return str_replace("''", "'", substr($value, 1, -1));
        }

        return strtoupper($value) === 'NULL' ? null : $value;
    }

    private static function quoteLegacyInsertIdentifiers(string $sql): string
    {
        return preg_replace_callback(
            '/(INSERT\s+INTO\s+)public\.([a-z0-9_]+)\s*\(([^)]*)\)/i',
            static function (array $matches): string {
                $table = strtoupper($matches[2]);
                $columns = array_map(
                    static fn (string $column): string => '"'.strtoupper(trim($column)).'"',
                    explode(',', $matches[3]),
                );

                return $matches[1].'"'.$table.'" ('.implode(', ', $columns).')';
            },
            $sql,
        ) ?? $sql;
    }
}

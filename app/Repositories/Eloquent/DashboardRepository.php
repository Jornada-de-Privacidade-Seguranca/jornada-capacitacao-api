<?php

namespace App\Repositories\Eloquent;

use App\Models\Journey;
use App\Repositories\Contracts\DashboardRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class DashboardRepository implements DashboardRepositoryInterface
{
    public function findUnfinishedJourney(int $userId): ?Journey
    {
        return $this->baseJourneyQuery($userId)
            ->whereNotNull('DH_INICIO')
            ->whereNull('DH_FIM')
            ->whereNull('DH_CANCELADA_EM')
            ->first();
    }

    public function findLatestCompletedJourney(int $userId): ?Journey
    {
        return $this->baseJourneyQuery($userId)
            ->whereNotNull('DH_FIM')
            ->reorder()
            ->orderByDesc('DH_FIM')
            ->orderByDesc('PK_JORNADA')
            ->first();
    }

    public function findRecentCompletedJourneys(int $userId, ?int $exceptJourneyId, int $limit): Collection
    {
        return $this->baseJourneyQuery($userId)
            ->whereNotNull('DH_FIM')
            ->when($exceptJourneyId !== null, function (Builder $query) use ($exceptJourneyId): void {
                $query->where('PK_JORNADA', '<>', $exceptJourneyId);
            })
            ->reorder()
            ->orderByDesc('DH_FIM')
            ->orderByDesc('PK_JORNADA')
            ->limit($limit)
            ->get();
    }

    private function baseJourneyQuery(int $userId): Builder
    {
        return Journey::query()
            ->with([
                'assignedBy',
                'journeyProfile.knowledgeDomain',
                'professionalExperience',
                'profileExperience',
                'englishSubcriterion',
                'higherEducationCourses.subcriterion',
            ])
            ->where('FK_USUARIO', $userId)
            ->orderByDesc('DH_CRIADO_EM')
            ->orderByDesc('PK_JORNADA');
    }
}

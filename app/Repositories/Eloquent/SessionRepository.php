<?php

namespace App\Repositories\Eloquent;

use App\Repositories\Contracts\SessionRepositoryInterface;
use Illuminate\Support\Facades\DB;

class SessionRepository implements SessionRepositoryInterface
{
    public function deleteByUserId(int $userId): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        return DB::connection(config('session.connection'))
            ->table((string) config('session.table', 'sessions'))
            ->where('user_id', $userId)
            ->delete();
    }
}

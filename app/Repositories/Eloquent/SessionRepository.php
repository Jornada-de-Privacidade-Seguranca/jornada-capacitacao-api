<?php

namespace App\Repositories\Eloquent;

use App\Repositories\Contracts\SessionRepositoryInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

class SessionRepository implements SessionRepositoryInterface
{
    public function deleteByUserId(int $userId): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        $connection = DB::connection(config('session.connection'));

        if ($connection !== DB::connection()) {
            throw new LogicException('Password reset requires sessions on the default database connection.');
        }

        return $connection
            ->table((string) config('session.table', 'sessions'))
            ->where('user_id', $userId)
            ->delete();
    }
}

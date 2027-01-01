<?php

namespace App\Repositories\Contracts;

use App\Models\PasswordRecoveryCode;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

interface PasswordRecoveryCodeRepositoryInterface
{
    /** @param list<string> $hashes */
    public function replaceForUser(int $userId, array $hashes, Carbon $createdAt): void;

    /** @return Collection<int, PasswordRecoveryCode> */
    public function activeForUserForUpdate(int $userId): Collection;

    public function consumeAndInvalidateOthers(int $userId, int $codeId, Carbon $usedAt): void;
}

<?php

namespace App\Repositories\Eloquent;

use App\Models\PasswordRecoveryCode;
use App\Repositories\Contracts\PasswordRecoveryCodeRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class PasswordRecoveryCodeRepository implements PasswordRecoveryCodeRepositoryInterface
{
    public function replaceForUser(int $userId, array $hashes, Carbon $createdAt): void
    {
        PasswordRecoveryCode::query()->where('FK_USUARIO', $userId)->delete();

        $rows = array_map(fn (string $hash): array => [
            'FK_USUARIO' => $userId,
            'DS_HASH' => $hash,
            'DH_CRIADO_EM' => $createdAt,
            'DH_USADO_EM' => null,
        ], $hashes);

        PasswordRecoveryCode::query()->insert($rows);
    }

    public function activeForUserForUpdate(int $userId): Collection
    {
        return PasswordRecoveryCode::query()
            ->where('FK_USUARIO', $userId)
            ->whereNull('DH_USADO_EM')
            ->orderBy('PK_CODIGO_RECUPERACAO')
            ->lockForUpdate()
            ->get();
    }

    public function consumeAndInvalidateOthers(int $userId, int $codeId, Carbon $usedAt): void
    {
        PasswordRecoveryCode::query()
            ->where('FK_USUARIO', $userId)
            ->where('PK_CODIGO_RECUPERACAO', $codeId)
            ->update(['DH_USADO_EM' => $usedAt]);

        PasswordRecoveryCode::query()
            ->where('FK_USUARIO', $userId)
            ->where('PK_CODIGO_RECUPERACAO', '!=', $codeId)
            ->delete();
    }
}

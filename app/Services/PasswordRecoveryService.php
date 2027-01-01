<?php

namespace App\Services;

use App\Exceptions\InvalidCurrentPasswordException;
use App\Exceptions\InvalidPasswordRecoveryCodeException;
use App\Models\Usuario;
use App\Repositories\Contracts\PasswordRecoveryCodeRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PasswordRecoveryService
{
    private const RECOVERY_CODE_COUNT = 10;

    private const ACTIVE_STATUS = 1;

    private static ?string $dummyHash = null;

    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly PasswordRecoveryCodeRepositoryInterface $codeRepository,
    ) {}

    /** @return list<string> */
    public function issueCodes(Usuario $authenticatedUser, string $currentPassword): array
    {
        return DB::transaction(function () use ($authenticatedUser, $currentPassword): array {
            $user = $this->userRepository->findByIdForUpdate((int) $authenticatedUser->PK_USUARIO);

            if ($user === null || (int) $user->ST_ATIVO !== self::ACTIVE_STATUS
                || ! Hash::check($currentPassword, (string) $user->DS_SENHA)) {
                throw new InvalidCurrentPasswordException;
            }

            $codes = [];
            $hashes = [];
            for ($index = 0; $index < self::RECOVERY_CODE_COUNT; $index++) {
                $code = strtoupper(bin2hex(random_bytes(16)));
                $codes[] = $code;
                $hashes[] = Hash::make($code);
            }

            $this->codeRepository->replaceForUser(
                (int) $user->PK_USUARIO,
                $hashes,
                now(),
            );

            return $codes;
        });
    }

    public function recoverPassword(string $email, string $recoveryCode, string $newPassword): void
    {
        $email = mb_strtolower(trim($email));
        $recoveryCode = strtoupper(trim($recoveryCode));

        DB::transaction(function () use ($email, $recoveryCode, $newPassword): void {
            $user = $this->userRepository->findByEmailForUpdate($email);
            $codes = $user === null ? collect() : $this->codeRepository->activeForUserForUpdate((int) $user->PK_USUARIO);
            $matchedCodeId = null;

            for ($index = 0; $index < self::RECOVERY_CODE_COUNT; $index++) {
                $storedHash = $codes->get($index)?->DS_HASH ?? $this->dummyHash();
                $matches = Hash::check($recoveryCode, (string) $storedHash);

                if ($matches && $codes->has($index)) {
                    $matchedCodeId = (int) $codes->get($index)->PK_CODIGO_RECUPERACAO;
                }
            }

            if ($user === null || (int) $user->ST_ATIVO !== self::ACTIVE_STATUS || $matchedCodeId === null) {
                throw new InvalidPasswordRecoveryCodeException;
            }

            $this->codeRepository->consumeAndInvalidateOthers(
                (int) $user->PK_USUARIO,
                $matchedCodeId,
                now(),
            );

            $this->userRepository->update($user, [
                'DS_SENHA' => Hash::make($newPassword),
                'NU_VERSAO_SESSAO' => (int) $user->NU_VERSAO_SESSAO + 1,
                'ST_AVISO_RECUPERACAO_SENHA' => true,
            ]);
        });
    }

    private function dummyHash(): string
    {
        return self::$dummyHash ??= Hash::make(Str::random(48));
    }
}

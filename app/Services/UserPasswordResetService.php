<?php

namespace App\Services;

use App\Mail\UserPasswordResetMail;
use App\Repositories\Contracts\PasswordResetTokenRepositoryInterface;
use App\Repositories\Contracts\SessionRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class UserPasswordResetService
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly PasswordResetTokenRepositoryInterface $tokenRepository,
        private readonly SessionRepositoryInterface $sessionRepository,
    ) {}

    public function sendResetLink(string $email): void
    {
        $email = mb_strtolower(trim($email));
        $token = null;
        $hashedToken = null;
        $mailer = (string) config('mail.default');
        $transport = config("mail.mailers.{$mailer}.transport");

        try {
            if ($transport === 'log') {
                Log::warning('Password reset email delivery skipped: log mailer configured.', [
                    'mailer' => $mailer,
                    'transport' => $transport,
                ]);

                return;
            }

            $eligible = DB::transaction(function () use ($email, &$token, &$hashedToken): bool {
                $user = $this->userRepository->findByEmailForUpdate($email);

                if ($user === null || (int) $user->ST_ATIVO !== 1 || $user->DS_SENHA === null) {
                    return false;
                }

                $token = Str::random(64);
                $hashedToken = Hash::make($token);
                $this->tokenRepository->replace($email, $hashedToken);

                return true;
            });

            if (! $eligible) {
                return;
            }

            $resetUrl = rtrim((string) config('app.frontend_url'), '/')
                .'/redefinir-senha?'.http_build_query([
                    'email' => $email,
                    'token' => $token,
                ]);

            Mail::to($email)->send(new UserPasswordResetMail(
                email: $email,
                resetUrl: $resetUrl,
                expiresInMinutes: (int) config('auth.passwords.users.expire', 60),
            ));
        } catch (Throwable $exception) {
            if ($hashedToken !== null) {
                try {
                    $this->tokenRepository->deleteIfMatches($email, $hashedToken);
                } catch (Throwable) {
                    // Keep public reset responses identical even when storage is unavailable.
                }
            }

            Log::warning('Password reset request could not be processed.', [
                'mailer' => $mailer,
                'transport' => $transport,
                'exception_class' => $exception::class,
                'exception_code' => $exception->getCode(),
            ]);
        }
    }

    public function resetPassword(string $email, string $token, string $password): bool
    {
        $email = mb_strtolower(trim($email));

        return DB::transaction(function () use ($email, $token, $password): bool {
            $user = $this->userRepository->findByEmailForUpdate($email);
            $record = $this->tokenRepository->findForUpdate($email);

            if ($user === null
                || (int) $user->ST_ATIVO !== 1
                || $user->DS_SENHA === null
                || $record === null
                || ! $this->isValidTokenRecord($record, $token)) {
                return false;
            }

            $this->userRepository->update($user, ['DS_SENHA' => Hash::make($password)]);
            $this->tokenRepository->delete($email);
            $this->sessionRepository->deleteByUserId((int) $user->PK_USUARIO);

            return true;
        });
    }

    private function isValidTokenRecord(object $record, string $token): bool
    {
        if (! is_string($record->created_at)
            || $record->created_at === ''
            || ! is_string($record->token)
            || $record->token === '') {
            return false;
        }

        try {
            $expiresAt = Carbon::parse($record->created_at)
                ->addMinutes((int) config('auth.passwords.users.expire', 60));
        } catch (Throwable) {
            return false;
        }

        return $expiresAt->isFuture() && Hash::check($token, $record->token);
    }
}

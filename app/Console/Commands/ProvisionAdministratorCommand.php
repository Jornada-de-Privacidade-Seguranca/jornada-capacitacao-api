<?php

namespace App\Console\Commands;

use App\Exceptions\AccountAlreadyExistsException;
use App\Services\UserInvitationService;
use Illuminate\Console\Command;
use Throwable;

class ProvisionAdministratorCommand extends Command
{
    protected $signature = 'jornada:provision-admin {email : Email address that will receive the one-time administrator invitation}';

    protected $description = 'Send a one-time invitation to provision an administrator account';

    public function handle(UserInvitationService $userInvitationService): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 100) {
            $this->error('Informe um endereço de e-mail válido com até 100 caracteres.');

            return self::FAILURE;
        }

        try {
            $userInvitationService->provisionAdministrator($email);
        } catch (AccountAlreadyExistsException) {
            $this->error('Já existe uma conta para esse e-mail. Use um endereço exclusivo para o novo administrador.');

            return self::FAILURE;
        } catch (Throwable) {
            $this->error('Não foi possível enviar o convite administrativo. Verifique a configuração de e-mail e tente novamente.');

            return self::FAILURE;
        }

        $this->info("Convite administrativo enviado para {$email}. A pessoa definirá a própria senha antes da ativação.");

        return self::SUCCESS;
    }
}

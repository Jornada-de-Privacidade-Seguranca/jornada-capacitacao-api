<?php

namespace App\Console\Commands;

use App\Exceptions\AccountAlreadyExistsException;
use App\Services\UserInvitationService;
use Illuminate\Console\Command;
use Throwable;

class ProvisionAdministratorCommand extends Command
{
    protected $signature = 'jornada:provision-admin {email : Email address for the one-time administrator invitation}';

    protected $description = 'Create and display a one-time administrator invitation link';

    public function handle(UserInvitationService $userInvitationService): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || mb_strlen($email) > 100) {
            $this->error('Informe um endereço de e-mail válido com até 100 caracteres.');

            return self::FAILURE;
        }

        try {
            $invitation = $userInvitationService->provisionAdministrator($email);
        } catch (AccountAlreadyExistsException) {
            $this->error('Já existe uma conta para esse e-mail. Use um endereço exclusivo para o novo administrador.');

            return self::FAILURE;
        } catch (Throwable) {
            $this->error('Não foi possível criar o convite administrativo.');

            return self::FAILURE;
        }

        $this->info("Convite administrativo criado para {$email}. Copie o link abaixo e compartilhe com a pessoa:");
        $this->line($invitation['invitation_url']);

        return self::SUCCESS;
    }
}

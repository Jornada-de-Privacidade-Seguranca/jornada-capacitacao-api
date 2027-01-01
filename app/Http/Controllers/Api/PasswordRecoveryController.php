<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InvalidCurrentPasswordException;
use App\Exceptions\InvalidPasswordRecoveryCodeException;
use App\Http\Requests\IssuePasswordRecoveryCodesRequest;
use App\Http\Requests\RecoverPasswordRequest;
use App\Services\PasswordRecoveryService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Throwable;

class PasswordRecoveryController
{
    public function __construct(private readonly PasswordRecoveryService $service) {}

    public function issue(IssuePasswordRecoveryCodesRequest $request): JsonResponse
    {
        try {
            $codes = $this->service->issueCodes(
                $request->user(),
                $request->validated('current_password'),
            );
        } catch (InvalidCurrentPasswordException) {
            return ApiResponse::error(
                message: 'Confirme sua senha atual para gerar novos códigos.',
                status: Response::HTTP_UNPROCESSABLE_ENTITY,
                code: 'INVALID_CURRENT_PASSWORD',
            );
        } catch (Throwable) {
            return ApiResponse::error(
                message: 'Nao foi possivel gerar os codigos de recuperacao.',
                status: Response::HTTP_INTERNAL_SERVER_ERROR,
                code: 'RECOVERY_CODES_ISSUE_FAILED',
            );
        }

        return ApiResponse::success(
            data: ['recovery_codes' => $codes],
            message: 'Guarde estes codigos em um local offline seguro. Eles nao poderao ser exibidos novamente.',
        );
    }

    public function recover(RecoverPasswordRequest $request): JsonResponse
    {
        try {
            $this->service->recoverPassword(
                $request->validated('email'),
                $request->validated('recovery_code'),
                $request->validated('password'),
            );
        } catch (InvalidPasswordRecoveryCodeException) {
            return ApiResponse::error(
                message: 'As informacoes de recuperacao sao invalidas.',
                status: Response::HTTP_UNPROCESSABLE_ENTITY,
                code: 'INVALID_RECOVERY_REQUEST',
            );
        } catch (Throwable) {
            return ApiResponse::error(
                message: 'Nao foi possivel redefinir a senha no momento.',
                status: Response::HTTP_INTERNAL_SERVER_ERROR,
                code: 'PASSWORD_RECOVERY_FAILED',
            );
        }

        return ApiResponse::success(
            data: null,
            message: 'Senha redefinida. Entre novamente; os outros codigos e sessoes foram invalidados.',
        );
    }
}

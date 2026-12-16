<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\CompletePasswordResetRequest;
use App\Http\Requests\RequestPasswordResetRequest;
use App\Services\UserPasswordResetService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Throwable;

class UserPasswordResetController
{
    public function __construct(private readonly UserPasswordResetService $service) {}

    public function request(RequestPasswordResetRequest $request): JsonResponse
    {
        $this->service->sendResetLink($request->validated('email'));

        return ApiResponse::success(
            data: null,
            message: 'Se existir uma conta com este e-mail, enviaremos instrucoes para redefinir a senha.',
        );
    }

    public function complete(CompletePasswordResetRequest $request): JsonResponse
    {
        try {
            $completed = $this->service->resetPassword(
                $request->validated('email'),
                $request->validated('token'),
                $request->validated('password'),
            );
        } catch (Throwable) {
            return ApiResponse::error(
                message: 'Nao foi possivel redefinir a senha no momento.',
                status: Response::HTTP_INTERNAL_SERVER_ERROR,
                code: 'PASSWORD_RESET_FAILED',
            );
        }

        if (! $completed) {
            return ApiResponse::error(
                message: 'O link de redefinicao e invalido, expirou ou ja foi utilizado.',
                status: Response::HTTP_UNPROCESSABLE_ENTITY,
                code: 'INVALID_PASSWORD_RESET_TOKEN',
            );
        }

        return ApiResponse::success(
            data: null,
            message: 'Senha redefinida com sucesso.',
        );
    }
}

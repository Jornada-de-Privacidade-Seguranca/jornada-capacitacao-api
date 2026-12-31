<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\AccountAlreadyExistsException;
use App\Http\Requests\RegisterUserRequest;
use App\Services\UserRegistrationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class UserRegistrationController
{
    private const SUCCESS_MESSAGE = 'Solicitação de cadastro recebida.';

    public function __construct(private readonly UserRegistrationService $userRegistrationService) {}

    public function __invoke(RegisterUserRequest $request): JsonResponse
    {
        try {
            $this->userRegistrationService->register($request->validated());
        } catch (AccountAlreadyExistsException) {
            return $this->acknowledgeRegistrationRequest();
        }

        return $this->acknowledgeRegistrationRequest();
    }

    private function acknowledgeRegistrationRequest(): JsonResponse
    {
        return ApiResponse::success(
            data: null,
            message: self::SUCCESS_MESSAGE,
            status: Response::HTTP_OK,
        );
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\IncompleteJourneyException;
use App\Exceptions\JourneyProfileNotFoundException;
use App\Exceptions\JourneyProfileSelectionException;
use App\Exceptions\OngoingJourneyExistsException;
use App\Http\Requests\ListUserJourneysRequest;
use App\Http\Requests\ShowJourneyRequest;
use App\Http\Requests\StoreUserJourneyRequest;
use App\Http\Resources\JourneyDetailResource;
use App\Http\Resources\JourneyListResource;
use App\Http\Resources\UserDomainMetricsResource;
use App\Services\JourneyService;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Throwable;

class UserJourneyController
{
    public function __construct(private readonly JourneyService $journeyService) {}

    public function index(ListUserJourneysRequest $request, int $user): JsonResponse
    {
        try {
            $journeys = $this->journeyService->listForUser(
                authenticatedUser: $request->user(),
                userId: $user,
                filters: $request->validated(),
            );
            $metrics = $this->journeyService->getDomainMetricsForUser(
                authenticatedUser: $request->user(),
                userId: $user,
            );
        } catch (ModelNotFoundException) {
            return ApiResponse::error(
                message: 'Usuario nao encontrado.',
                status: Response::HTTP_NOT_FOUND,
                code: 'USER_NOT_FOUND',
            );
        } catch (AccessDeniedHttpException) {
            return ApiResponse::error(
                message: 'Voce nao possui permissao para visualizar as jornadas deste usuario.',
                status: Response::HTTP_FORBIDDEN,
                code: 'PERMISSION_DENIED',
            );
        } catch (Throwable) {
            return ApiResponse::error(
                message: 'Nao foi possivel buscar as jornadas no momento.',
                status: Response::HTTP_INTERNAL_SERVER_ERROR,
                code: 'JOURNEYS_SEARCH_FAILED',
            );
        }

        return ApiResponse::paginated(
            resource: JourneyListResource::collection($journeys)->resolve(),
            paginator: $journeys,
            message: 'Jornadas retornadas com sucesso.',
            meta: [
                'domain_metrics' => $metrics['domains'],
                'metrics_summary' => $metrics['summary'],
            ],
        );
    }

    public function metrics(Request $request, int $user): JsonResponse
    {
        try {
            $metrics = $this->journeyService->getDomainMetricsForUser(
                authenticatedUser: $request->user(),
                userId: $user,
            );
        } catch (ModelNotFoundException) {
            return ApiResponse::error(
                message: 'Usuario nao encontrado.',
                status: Response::HTTP_NOT_FOUND,
                code: 'USER_NOT_FOUND',
            );
        } catch (AccessDeniedHttpException) {
            return ApiResponse::error(
                message: 'Voce nao possui permissao para visualizar as metricas deste usuario.',
                status: Response::HTTP_FORBIDDEN,
                code: 'PERMISSION_DENIED',
            );
        } catch (Throwable) {
            return ApiResponse::error(
                message: 'Nao foi possivel buscar as metricas no momento.',
                status: Response::HTTP_INTERNAL_SERVER_ERROR,
                code: 'METRICS_SEARCH_FAILED',
            );
        }

        return ApiResponse::success(
            data: (new UserDomainMetricsResource($metrics))->resolve(),
            message: 'Metricas por dominio recuperadas com sucesso.',
        );
    }

    public function store(StoreUserJourneyRequest $request): JsonResponse
    {
        try {
            $journey = $this->journeyService->startForUser(
                authenticatedUser: $request->user(),
                userId: $request->validatedUserId(),
                data: $request->validated(),
            );
        } catch (ModelNotFoundException) {
            return ApiResponse::error(
                message: 'Usuario nao encontrado.',
                status: Response::HTTP_NOT_FOUND,
                code: 'USER_NOT_FOUND',
            );
        } catch (AccessDeniedHttpException) {
            return ApiResponse::error(
                message: 'Voce nao possui permissao para iniciar uma jornada para este usuario.',
                status: Response::HTTP_FORBIDDEN,
                code: 'PERMISSION_DENIED',
            );
        } catch (JourneyProfileNotFoundException) {
            return ApiResponse::error(
                message: 'Perfil de jornada nao encontrado.',
                status: Response::HTTP_NOT_FOUND,
                code: 'JOURNEY_PROFILE_NOT_FOUND',
            );
        } catch (JourneyProfileSelectionException $exception) {
            $isSelectionRequired = $exception->reason === JourneyProfileSelectionException::REQUIRED;
            $message = $isSelectionRequired
                ? 'Selecione seu perfil de jornada antes de iniciar a primeira jornada.'
                : 'A primeira jornada deve usar o perfil de jornada selecionado.';

            return ApiResponse::error(
                message: $message,
                status: Response::HTTP_UNPROCESSABLE_ENTITY,
                code: $isSelectionRequired ? 'JOURNEY_PROFILE_SELECTION_REQUIRED' : 'JOURNEY_PROFILE_MISMATCH',
                errors: ['journey_profile_id' => [$message]],
            );
        } catch (OngoingJourneyExistsException) {
            return ApiResponse::error(
                message: 'Voce ja possui uma jornada em andamento. Finalize ou continue a jornada atual antes de iniciar uma nova.',
                status: Response::HTTP_CONFLICT,
                code: 'JOURNEY_IN_PROGRESS',
            );
        } catch (Throwable) {
            return ApiResponse::error(
                message: 'Nao foi possivel iniciar a jornada no momento.',
                status: Response::HTTP_INTERNAL_SERVER_ERROR,
                code: 'JOURNEY_CREATION_FAILED',
            );
        }

        return ApiResponse::success(
            data: (new JourneyListResource($journey))->resolve(),
            message: $journey->isPending()
                ? 'Jornada atribuida para inicio posterior com sucesso.'
                : 'Jornada iniciada com sucesso.',
            status: Response::HTTP_CREATED,
        );
    }

    public function show(ShowJourneyRequest $request): JsonResponse
    {
        try {
            $journeyDetail = $this->journeyService->findForAuthenticatedUser(
                authenticatedUser: $request->user(),
                journeyId: $request->validatedJourneyId(),
            );
        } catch (ModelNotFoundException) {
            return ApiResponse::error(
                message: 'Jornada nao encontrada.',
                status: Response::HTTP_NOT_FOUND,
                code: 'JOURNEY_NOT_FOUND',
            );
        } catch (AccessDeniedHttpException) {
            return ApiResponse::error(
                message: 'Voce nao possui permissao para visualizar esta jornada.',
                status: Response::HTTP_FORBIDDEN,
                code: 'PERMISSION_DENIED',
            );
        } catch (IncompleteJourneyException $exception) {
            return ApiResponse::error(
                message: 'Jornada concluida possui dados obrigatorios incompletos.',
                status: Response::HTTP_CONFLICT,
                code: 'INCOMPLETE_JOURNEY',
                errors: [
                    'fields' => $exception->missingFields(),
                ],
            );
        } catch (Throwable) {
            return ApiResponse::error(
                message: 'Nao foi possivel buscar os dados da jornada no momento.',
                status: Response::HTTP_INTERNAL_SERVER_ERROR,
                code: 'JOURNEY_SEARCH_FAILED',
            );
        }

        return ApiResponse::success(
            data: new JourneyDetailResource($journeyDetail),
            message: 'Jornada encontrada com sucesso.',
            status: Response::HTTP_OK,
        );
    }
}

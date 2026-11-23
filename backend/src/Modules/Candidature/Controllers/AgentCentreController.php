<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Candidature\Controllers;

use DomainException;
use JsonException;
use PDOException;
use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Candidature\Services\AgentCentreService;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;

final class AgentCentreController
{
    public function __construct(
        private readonly Request $request,
        private readonly AgentCentreService $service,
        private readonly SessionManager $sessionManager
    ) {
    }

    public function register(): void
    {
        $user = $this->sessionManager->getUser();

        if (
            $user === null
            || ($user['role'] ?? null) !== 'AGENT_CENTRE'
        ) {
            Response::error(
                'Accès réservé aux agents de centre.',
                403
            );
        }

        $agentId = filter_var(
            $user['id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $centerId = filter_var(
            $user['id_centre'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (
            !$agentId
            || !$centerId
            || $agentId <= 0
            || $centerId <= 0
        ) {
            Response::error(
                'Votre compte agent n’est pas correctement associé à un centre.',
                403
            );
        }

        try {
            $result = $this->service->register(
                $agentId,
                $centerId,
                $this->request->getBody(),
                $this->request->getClientIp() ?? '0.0.0.0'
            );

            Response::success(
                'La candidature physique a été enregistrée et soumise avec succès.',
                $result,
                201
            );
        } catch (DomainException $exception) {
            Response::error(
                $exception->getMessage(),
                422
            );
        } catch (JsonException $exception) {
            Response::error(
                'Le contenu JSON envoyé est invalide.',
                400
            );
        } catch (PDOException $exception) {
            error_log((string) $exception);

            Response::error(
                'Impossible d’enregistrer la candidature. Vérifiez les informations et réessayez.',
                409
            );
        }
    }
}

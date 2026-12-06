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

    public function dashboard(): void
    {
        $centerId = $this->getAuthorizedCenterId();
        Response::success(
            'Tableau de bord du centre récupéré.',
            $this->service->getDashboard($centerId)
        );
    }

    public function index(): void
    {
        $centerId = $this->getAuthorizedCenterId();
        $rows = $this->service->listCenterCandidatures($centerId);
        Response::success(
            'Candidatures du centre récupérées.',
            [
                'nombre' => count($rows),
                'candidatures' => $rows
            ]
        );
    }

    public function show(): void
    {
        $centerId = $this->getAuthorizedCenterId();
        $id = filter_var(
            $_GET['id_candidature'] ?? null,
            FILTER_VALIDATE_INT
        );
        if (!$id || $id <= 0) {
            Response::error('Identifiant de candidature invalide.', 422);
        }

        $row = $this->service->getCenterCandidature(
            $centerId,
            (int) $id
        );
        if ($row === null) {
            Response::error('Candidature introuvable dans ce centre.', 404);
        }

        Response::success(
            'Détail de la candidature récupéré.',
            ['candidature' => $row]
        );
    }

    public function search(): void
    {
        $centerId = $this->getAuthorizedCenterId();
        $search = isset($_GET['search'])
            ? trim((string) $_GET['search'])
            : '';
        $rows = $this->service->searchCenterCandidates(
            $centerId,
            $search
        );
        Response::success(
            'Recherche de candidats effectuée.',
            [
                'nombre' => count($rows),
                'candidats' => $rows
            ]
        );
    }

    private function getAuthorizedCenterId(): int
    {
        $user = $this->sessionManager->getUser();
        if (
            $user === null
            || ($user['role'] ?? null) !== 'AGENT_CENTRE'
        ) {
            Response::error('Accès réservé aux agents de centre.', 403);
        }

        $centerId = filter_var(
            $user['id_centre'] ?? null,
            FILTER_VALIDATE_INT
        );
        if (!$centerId || $centerId <= 0) {
            Response::error(
                'Votre compte agent n’est pas associé à un centre.',
                403
            );
        }
        return (int) $centerId;
    }

}

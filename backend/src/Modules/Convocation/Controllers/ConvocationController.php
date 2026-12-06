<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Convocation\Controllers;

use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Convocation\Services\ConvocationService;
use FstUcc\Backend\Modules\Convocation\Services\ConvocationPdfService;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class ConvocationController
{
    public function __construct(
        private readonly Request $request,
        private readonly ConvocationService $service,
        private readonly SessionManager $sessionManager
    ) {
    }

    public function sessions(): void
    {
        Response::success(
            'Sessions récupérées.',
            ['sessions' => $this->service->sessions()]
        );
    }

    public function eligible(): void
    {
        $sessionId = filter_var(
            $_GET['id_session'] ?? null,
            FILTER_VALIDATE_INT
        );
        if (!$sessionId || $sessionId <= 0) {
            Response::error('Session invalide.', 422);
        }
        try {
            $rows = $this->service->eligible((int) $sessionId);
            Response::success(
                'Candidats éligibles récupérés.',
                ['nombre' => count($rows), 'candidats' => $rows]
            );
        } catch (InvalidArgumentException|DomainException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de charger les candidats éligibles.', 500);
        }
    }

    public function rooms(): void
    {
        $sessionId = filter_var(
            $_GET['id_session'] ?? null,
            FILTER_VALIDATE_INT
        );
        if (!$sessionId || $sessionId <= 0) {
            Response::error('Session invalide.', 422);
        }
        try {
            Response::success(
                'Salles récupérées.',
                ['salles' => $this->service->rooms((int) $sessionId)]
            );
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de charger les salles.', 500);
        }
    }

    public function saveRoom(): void
    {
        $user = $this->sessionManager->getUser();
        if ($user === null || empty($user['id'])) {
            Response::error('Authentification requise.', 401);
        }
        $body = $this->request->getBody();
        $sessionId = filter_var($body['id_session'] ?? null, FILTER_VALIDATE_INT);
        $rawRoomId = $body['id_salle'] ?? null;
        $roomId = $rawRoomId === null || $rawRoomId === ''
            ? null
            : filter_var($rawRoomId, FILTER_VALIDATE_INT);
        $code = isset($body['code']) && is_string($body['code']) ? $body['code'] : '';
        $label = isset($body['libelle']) && is_string($body['libelle']) ? $body['libelle'] : '';
        $location = isset($body['localisation']) && is_string($body['localisation'])
            ? $body['localisation']
            : null;
        $capacity = filter_var($body['capacite'] ?? null, FILTER_VALIDATE_INT);
        if (!$sessionId || $sessionId <= 0
            || ($rawRoomId !== null && $rawRoomId !== '' && (!$roomId || $roomId <= 0))
            || $capacity === false) {
            Response::error('Données de salle invalides.', 422);
        }
        try {
            $result = $this->service->saveRoom(
                (int) $sessionId,
                $roomId === null ? null : (int) $roomId,
                $code,
                $label,
                $location,
                (int) $capacity,
                (int) $user['id'],
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            Response::success('Salle enregistrée.', $result);
        } catch (InvalidArgumentException|DomainException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible d’enregistrer la salle.', 500);
        }
    }

    public function assign(): void
    {
        $user = $this->sessionManager->getUser();
        if ($user === null || empty($user['id'])) {
            Response::error('Authentification requise.', 401);
        }
        $body = $this->request->getBody();
        $sessionId = filter_var($body['id_session'] ?? null, FILTER_VALIDATE_INT);
        $candidatureId = filter_var($body['id_candidature'] ?? null, FILTER_VALIDATE_INT);
        $roomId = filter_var($body['id_salle'] ?? null, FILTER_VALIDATE_INT);
        $horaire = isset($body['horaire']) && is_string($body['horaire'])
            ? trim($body['horaire'])
            : null;
        if (!$sessionId || !$candidatureId || !$roomId) {
            Response::error('Données d’attribution invalides.', 422);
        }
        try {
            $result = $this->service->assign(
                (int) $sessionId,
                (int) $candidatureId,
                (int) $roomId,
                (int) $user['id'],
                $horaire ?: null,
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            Response::success('Numéro de table attribué.', $result);
        } catch (InvalidArgumentException|DomainException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible d’attribuer le numéro de table.', 500);
        }
    }

    public function generate(): void
    {
        $user = $this->sessionManager->getUser();
        if ($user === null || empty($user['id'])) {
            Response::error('Authentification requise.', 401);
        }
        $body = $this->request->getBody();
        $sessionId = filter_var($body['id_session'] ?? null, FILTER_VALIDATE_INT);
        if (!$sessionId || $sessionId <= 0) {
            Response::error('Session invalide.', 422);
        }
        try {
            $result = $this->service->generate(
                (int) $sessionId,
                (int) $user['id'],
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            Response::success('Convocations générées.', $result);
        } catch (InvalidArgumentException|DomainException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de générer les convocations.', 500);
        }
    }

    public function mine(): void
    {
        $user = $this->sessionManager->getUser();
        if ($user === null || empty($user['id'])) {
            Response::error('Authentification requise.', 401);
        }
        $convocation = $this->service->candidateConvocation((int) $user['id']);
        if ($convocation === null) {
            Response::success('Aucune convocation disponible.', [
                'convocation' => null
            ]);
        }
        Response::success(
            'Convocation récupérée.',
            ['convocation' => $convocation]
        );
    }

    public function download(): void
    {
        $user = $this->sessionManager->getUser();
        if ($user === null || empty($user['id'])) {
            Response::error('Authentification requise.', 401);
        }
        $convocation = $this->service->candidateConvocation((int)$user['id']);
        if ($convocation === null) {
            Response::error('Aucune convocation disponible.',404);
        }
        $pdf = (new ConvocationPdfService())->generate($convocation);
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="convocation-fst-ucc.pdf"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
    }
}

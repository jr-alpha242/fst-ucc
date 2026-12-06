<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Evaluation\Controllers;

use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Evaluation\Services\EvaluationService;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class EvaluationController
{
    public function __construct(
        private readonly Request $request,
        private readonly EvaluationService $service,
        private readonly SessionManager $sessionManager
    ) {
    }

    public function generate(): void
    {
        $user = $this->sessionManager->getUser();
        $body = $this->request->getBody();
        $sessionId = filter_var($body['id_session'] ?? null, FILTER_VALIDATE_INT);
        if (!$sessionId || $sessionId <= 0) {
            Response::error('Session invalide.', 422);
        }
        try {
            $result = $this->service->generateAnonymats(
                (int) $sessionId,
                (int) $user['id'],
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            Response::success('Numéros d’anonymat générés.', $result);
        } catch (DomainException|InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de générer les anonymats.', 500);
        }
    }

    public function copies(): void
    {
        $user = $this->sessionManager->getUser();
        $query = $this->request->getQueryParams();
        $search = isset($query['search']) && is_string($query['search'])
            ? trim($query['search'])
            : null;
        $copies = $this->service->copies(
            (int) $user['id'],
            $search
        );
        Response::success(
            'Copies anonymisées récupérées.',
            [
                'nombre' => count($copies),
                'copies' => $copies
            ]
        );
    }

    public function copy(): void
    {
        $user = $this->sessionManager->getUser();
        $anonymat = isset($_GET['anonymat']) && is_string($_GET['anonymat'])
            ? trim($_GET['anonymat'])
            : '';
        try {
            $copy = $this->service->copy((int) $user['id'], $anonymat);
            if ($copy === null) {
                Response::error('Copie introuvable ou non attribuée.', 404);
            }
            Response::success(
                'Copie anonymisée récupérée.',
                ['copie' => $copy]
            );
        } catch (InvalidArgumentException|DomainException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de charger la copie.', 500);
        }
    }

    public function saveNote(): void
    {
        $user = $this->sessionManager->getUser();
        $body = $this->request->getBody();
        $anonymat = isset($body['numero_anonymat']) && is_string($body['numero_anonymat'])
            ? trim($body['numero_anonymat'])
            : '';
        $value = filter_var($body['valeur'] ?? null, FILTER_VALIDATE_FLOAT);
        $scale = filter_var($body['bareme'] ?? 20, FILTER_VALIDATE_FLOAT);
        if ($value === false || $scale === false) {
            Response::error('Note ou barème invalide.', 422);
        }
        try {
            $result = $this->service->saveNote(
                (int) $user['id'],
                $anonymat,
                (float) $value,
                (float) $scale,
                (int) $user['id'],
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            Response::success('Note enregistrée.', $result);
        } catch (InvalidArgumentException|DomainException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible d’enregistrer la note.', 500);
        }
    }

    public function coherence(): void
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
                'Contrôle de cohérence récupéré.',
                $this->service->coherence((int) $sessionId)
            );
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de contrôler les notes.', 500);
        }
    }

    public function consolidate(): void
    {
        $user = $this->sessionManager->getUser();
        $body = $this->request->getBody();
        $sessionId = filter_var($body['id_session'] ?? null, FILTER_VALIDATE_INT);
        if (!$sessionId || $sessionId <= 0) {
            Response::error('Session invalide.', 422);
        }
        try {
            $result = $this->service->consolidate(
                (int) $sessionId,
                (int) $user['id'],
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            Response::success('Résultats consolidés.', $result);
        } catch (DomainException|InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de consolider les résultats.', 500);
        }
    }

    public function assign(): void
    {
        $user = $this->sessionManager->getUser();
        $body = $this->request->getBody();
        $correctorId = filter_var($body['id_correcteur'] ?? null, FILTER_VALIDATE_INT);
        $matterId = filter_var($body['id_matiere'] ?? null, FILTER_VALIDATE_INT);
        $limit = filter_var($body['limite'] ?? 50, FILTER_VALIDATE_INT);
        if (!$correctorId || !$matterId) {
            Response::error('Correcteur ou matière invalide.', 422);
        }
        try {
            $result = $this->service->assignCopies(
                (int) $correctorId,
                (int) $matterId,
                (int) ($limit === false ? 50 : $limit),
                (int) $user['id'],
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            Response::success('Copies attribuées.', $result);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible d’attribuer les copies.', 500);
        }
    }
}

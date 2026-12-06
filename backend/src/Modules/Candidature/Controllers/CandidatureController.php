<?php
declare(strict_types=1);

namespace FstUcc\Backend\Modules\Candidature\Controllers;

use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use FstUcc\Backend\Modules\Candidature\Services\CandidatureService;
use DomainException;
use RuntimeException;
use Throwable;

final class CandidatureController
{
    public function __construct(
        private Request $request,
        private CandidatureService $service,
        private SessionManager $sessionManager
    ) {
    }

    public function referenceData(): void
    {
        $user = $this->sessionManager->getUser();
        if (
            !$user
            || ($user['role'] ?? null) !== 'CANDIDAT'
        ) {
            Response::error('Accès réservé aux candidats.', 403);
        }

        try {
            Response::success(
                'Référentiels P2 récupérés.',
                $this->service->getReferenceData()
            );
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de charger les référentiels.', 500);
        }
    }

    public function referenceDataForAgentCentre(): void
    {
        $user = $this->sessionManager->getUser();
        if (
            !$user
            || ($user['role'] ?? null) !== 'AGENT_CENTRE'
            || empty($user['id_centre'])
        ) {
            Response::error('Accès réservé à un agent de centre rattache à un centre.', 403);
        }

        try {
            Response::success(
                'Référentiels P2 récupérés pour l’agent de centre.',
                $this->service->getReferenceData()
            );
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de charger les référentiels.', 500);
        }
    }

    /**
     * UC2.1 - Créer une candidature.
     */
    public function create(): void
    {
        $user = $this->sessionManager->getUser();

        if (!$user || empty($user['id'])) {
            Response::error(
                'Vous devez être connecté pour effectuer cette opération.',
                401
            );
        }

        if (($user['role'] ?? null) !== 'CANDIDAT') {
            Response::error(
                'Seul un candidat peut créer une candidature.',
                403
            );
        }

        try {
            $data = $this->request->getBody();

            if (!is_array($data)) {
                Response::error(
                    'Les données envoyées sont invalides.',
                    400
                );
            }

            $filiereId = filter_var(
                $data['id_filiere'] ?? null,
                FILTER_VALIDATE_INT
            );

            $sessionId = filter_var(
                $data['id_session'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (
                $filiereId === false ||
                $sessionId === false ||
                $filiereId === null ||
                $sessionId === null ||
                $filiereId <= 0 ||
                $sessionId <= 0
            ) {
                Response::error(
                    'Veuillez sélectionner une filière et une session valides.',
                    422
                );
            }

            $result = $this->service->create(
                (int) $user['id'],
                (int) $filiereId,
                (int) $sessionId
            );

            Response::success(
                'Votre candidature a été créée avec succès.',
                ['candidature' => $result],
                201
            );

        } catch (DomainException $exception) {
            Response::error($exception->getMessage(), 409);

        } catch (RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);

        } catch (Throwable $exception) {
            error_log(
                "Erreur création candidature :\n"
                . get_class($exception) . "\n"
                . $exception->getMessage() . "\n"
                . $exception->getFile() . ':'
                . $exception->getLine() . "\n"
                . $exception->getTraceAsString()
            );

            Response::error(
                'Une erreur interne est survenue.',
                500
            );
        }
    }

    /**
     * UC2.2 - Soumettre une candidature.
     */
    public function submit(): void
    {
        $user = $this->sessionManager->getUser();

        if (!$user || empty($user['id'])) {
            Response::error(
                'Vous devez être connecté pour effectuer cette opération.',
                401
            );
        }

        if (($user['role'] ?? null) !== 'CANDIDAT') {
            Response::error(
                'Seul un candidat peut soumettre une candidature.',
                403
            );
        }

        try {
            $data = $this->request->getBody();

            if (!is_array($data)) {
                Response::error(
                    'Les données envoyées sont invalides.',
                    400
                );
            }

            $candidatureId = filter_var(
                $data['id_candidature'] ?? null,
                FILTER_VALIDATE_INT
            );

            $centerId = filter_var(
                $data['id_centre'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (
                $candidatureId === false ||
                $centerId === false ||
                $candidatureId === null ||
                $centerId === null ||
                $candidatureId <= 0 ||
                $centerId <= 0
            ) {
                Response::error(
                    'Veuillez fournir une candidature et un centre de collecte valides.',
                    422
                );
            }

            $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

            $result = $this->service->submit(
                (int) $user['id'],
                (int) $candidatureId,
                (int) $centerId,
                $ipAddress
            );

            Response::success(
                'Votre candidature a été soumise avec succès.',
                ['candidature' => $result],
                200
            );

        } catch (DomainException $exception) {
            Response::error(
                $exception->getMessage(),
                409
            );

        } catch (RuntimeException $exception) {
            Response::error(
                $exception->getMessage(),
                422
            );

        } catch (Throwable $exception) {
            error_log(
                "Erreur soumission candidature :\n"
                . get_class($exception) . "\n"
                . $exception->getMessage() . "\n"
                . $exception->getFile() . ':'
                . $exception->getLine() . "\n"
                . $exception->getTraceAsString()
            );

            Response::error(
                'Une erreur interne est survenue lors de la soumission.',
                500
            );
        }
    }
}

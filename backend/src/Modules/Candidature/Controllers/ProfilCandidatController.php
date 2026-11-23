<?php
declare(strict_types=1);

namespace FstUcc\Backend\Modules\Candidature\Controllers;

use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use FstUcc\Backend\Modules\Candidature\Services\ProfilCandidatService;
use FstUcc\Backend\Modules\Audit\Services\AuditService;
use DomainException;
use PDOException;
use Throwable;

final class ProfilCandidatController
{
    public function __construct(
        private Request $request,
        private ProfilCandidatService $service,
        private SessionManager $sessionManager,
        private AuditService $auditService
    ) {
    }

    /**
     * GET /api/candidat/profil
     */
    public function show(): void
    {
        $user = $this->sessionManager->getUser();

        if (!$user || empty($user['id'])) {
            Response::error(
                'Authentification requise.',
                401
            );
        }

        if (($user['role'] ?? null) !== 'CANDIDAT') {
            Response::error(
                'Cette opération est réservée aux candidats.',
                403
            );
        }

        try {
            $profile = $this->service->getMyProfile(
                (int) $user['id']
            );
            $this->recordSensitiveAccess(
                (int) $user['id'],
                'LECTURE_PROFIL'
            );

            Response::success(
                'Profil candidat récupéré avec succès.',
                [
                    'profil' => $profile
                ]
            );

        } catch (DomainException $exception) {
            Response::error(
                $exception->getMessage(),
                404
            );
        } catch (Throwable $exception) {
            error_log(
                'Erreur consultation profil candidat : '
                . $exception->getMessage()
            );

            Response::error(
                'Une erreur interne est survenue.',
                500
            );
        }
    }

    /**
     * POST /api/candidat/profil
     */
    public function update(): void
    {
        $user = $this->sessionManager->getUser();

        if (!$user || empty($user['id'])) {
            Response::error(
                'Authentification requise.',
                401
            );
        }

        if (($user['role'] ?? null) !== 'CANDIDAT') {
            Response::error(
                'Cette opération est réservée aux candidats.',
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

            $profile = $this->service->updateMyProfile(
                (int) $user['id'],
                $data
            );
            $this->recordSensitiveAccess(
                (int) $user['id'],
                'MODIFICATION_PROFIL'
            );

            Response::success(
                'Votre profil a été modifié avec succès.',
                [
                    'profil' => $profile
                ]
            );

        } catch (DomainException $exception) {
            Response::error(
                $exception->getMessage(),
                422
            );
        } catch (PDOException $exception) {
            error_log(
                'Erreur SQL modification profil : '
                . $exception->getMessage()
            );

            if ($exception->getCode() === '23000') {
                Response::error(
                    'Cette adresse e-mail est déjà utilisée.',
                    409
                );
            }

            Response::error(
                'Une erreur est survenue lors de la modification du profil.',
                500
            );
        } catch (Throwable $exception) {
            error_log(
                'Erreur modification profil candidat : '
                . $exception->getMessage()
            );

            Response::error(
                'Une erreur interne est survenue.',
                500
            );
        }
    }

    private function recordSensitiveAccess(
        int $actorId,
        string $operation
    ): void {
        $this->auditService->record(
            $actorId,
            'ACCES_DONNEES_SENSIBLES',
            $operation,
            null,
            ['module' => 'CANDIDAT'],
            'Opération autorisée.'
        );
    }
}

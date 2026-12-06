<?php
declare(strict_types=1);

namespace FstUcc\Backend\Modules\Candidature\Controllers;

use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use FstUcc\Backend\Modules\Candidature\Services\ConsultationCandidatureService;
use FstUcc\Backend\Modules\Audit\Services\AuditService;
use DomainException;
use RuntimeException;
use Throwable;

final class ConsultationCandidatureController
{
    public function __construct(
        private ConsultationCandidatureService $service,
        private SessionManager $sessionManager,
        private string $documentsDirectory,
        private AuditService $auditService
    ) {
    }

    private function getCandidateUser(): array
    {
        $user = $this->sessionManager->getUser();

        if (!$user || empty($user['id'])) {
            Response::error('Authentification requise.', 401);
        }

        if (($user['role'] ?? null) !== 'CANDIDAT') {
            Response::error(
                'Cette opération est réservée aux candidats.',
                403
            );
        }

        return $user;
    }

    /**
     * GET /api/candidatures
     */
    public function index(): void
    {
        $user = $this->getCandidateUser();

        try {
            $candidatures = $this->service->getMyCandidatures(
                (int) $user['id']
            );
            $this->recordSensitiveAccess(
                (int) $user['id'],
                'LISTE_CANDIDATURES',
                null
            );

            Response::success(
                'Liste de vos candidatures récupérée avec succès.',
                [
                    'nombre' => count($candidatures),
                    'candidatures' => $candidatures
                ]
            );
        } catch (DomainException $exception) {
            Response::error($exception->getMessage(), 404);
        } catch (Throwable $exception) {
            error_log(
                'Erreur consultation candidatures : '
                . $exception->getMessage()
            );

            Response::error(
                'Une erreur interne est survenue.',
                500
            );
        }
    }

    public function dashboard(): void
    {
        $user = $this->getCandidateUser();
        try {
            Response::success(
                'Tableau de bord candidat récupéré.',
                $this->service->getMyDashboard((int) $user['id'])
            );
        } catch (Throwable $exception) {
            error_log('Erreur tableau de bord candidat : ' . $exception);
            Response::error('Impossible de charger le tableau de bord.', 500);
        }
    }

    /**
     * GET /api/candidatures/detail?id_candidature=3
     */
    public function show(): void
    {
        $user = $this->getCandidateUser();

        try {
            $candidatureId = filter_var(
                $_GET['id_candidature'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (
                $candidatureId === false
                || $candidatureId === null
                || $candidatureId <= 0
            ) {
                Response::error(
                    'Veuillez fournir un identifiant de candidature valide.',
                    422
                );
            }

            $candidature = $this->service->getMyCandidatureDetail(
                (int) $user['id'],
                (int) $candidatureId
            );

            if ($candidature === null) {
                Response::error('Candidature introuvable.', 404);
            }
            $this->recordSensitiveAccess(
                (int) $user['id'],
                'DETAIL_CANDIDATURE',
                (int) $candidatureId
            );

            Response::success(
                'Détail de la candidature récupéré avec succès.',
                [
                    'candidature' => $candidature
                ]
            );
        } catch (DomainException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log(
                'Erreur détail candidature : '
                . $exception->getMessage()
            );

            Response::error(
                'Une erreur interne est survenue.',
                500
            );
        }
    }

    /**
     * GET /api/candidatures/pieces/download?id_piece=3
     */
    public function download(): void
    {
        $user = $this->getCandidateUser();

        try {
            $pieceId = filter_var(
                $_GET['id_piece'] ?? null,
                FILTER_VALIDATE_INT
            );

            if (
                $pieceId === false
                || $pieceId === null
                || $pieceId <= 0
            ) {
                Response::error(
                    'Veuillez fournir un identifiant de pièce valide.',
                    422
                );
            }

            $piece = $this->service->getMyPieceForDownload(
                (int) $user['id'],
                (int) $pieceId
            );

            if ($piece === null) {
                Response::error(
                    'Pièce justificative introuvable.',
                    404
                );
            }
            $this->recordSensitiveAccess(
                (int) $user['id'],
                'TELECHARGEMENT_PIECE',
                (int) $pieceId
            );

            $relativePath = $piece['chemin_stockage'] ?? '';

            if (
                !is_string($relativePath)
                || $relativePath === ''
                || str_contains($relativePath, "\0")
            ) {
                Response::error(
                    'Le chemin du document est invalide.',
                    404
                );
            }

            $root = realpath($this->documentsDirectory);

            if ($root === false) {
                Response::error(
                    'Le stockage des documents est indisponible.',
                    500
                );
            }

            $relativePath = str_replace(
                ['/', '\\'],
                DIRECTORY_SEPARATOR,
                $relativePath
            );

            $filePath = realpath(
                $root . DIRECTORY_SEPARATOR . $relativePath
            );

            $rootPrefix = rtrim(
                $root,
                DIRECTORY_SEPARATOR
            ) . DIRECTORY_SEPARATOR;

            $isInsideStorage = $filePath !== false
                && (
                    DIRECTORY_SEPARATOR === '\\'
                        ? stripos($filePath, $rootPrefix) === 0
                        : str_starts_with($filePath, $rootPrefix)
                );

            if (
                !$isInsideStorage
                || !is_file($filePath)
                || !is_readable($filePath)
            ) {
                Response::error(
                    'Le document demandé est introuvable.',
                    404
                );
            }

            $mimeType = $piece['type_mime']
                ?? 'application/octet-stream';

            if (
                !is_string($mimeType)
                || !preg_match(
                    '/^[a-zA-Z0-9][a-zA-Z0-9.+-]*\/[a-zA-Z0-9][a-zA-Z0-9.+-]*$/',
                    $mimeType
                )
            ) {
                $mimeType = 'application/octet-stream';
            }

            $filename = $piece['nom_original']
                ?? $piece['nom_stockage']
                ?? 'document';

            $filename = basename((string) $filename);
            $filename = str_replace(
                ["\r", "\n", '"'],
                '',
                $filename
            );

            if ($filename === '') {
                $filename = 'document';
            }

            if (headers_sent()) {
                throw new RuntimeException(
                    'Des données ont déjà été envoyées.'
                );
            }

            header('Content-Type: ' . $mimeType);
            header('Content-Length: ' . filesize($filePath));
            header(
                'Content-Disposition: attachment; filename="document"; filename*=UTF-8\'\''
                . rawurlencode($filename)
            );
            header('X-Content-Type-Options: nosniff');
            header(
                'Cache-Control: private, no-store, no-cache, must-revalidate'
            );

            readfile($filePath);
            exit;

        } catch (DomainException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log(
                'Erreur téléchargement pièce justificative : '
                . $exception->getMessage()
            );

            Response::error(
                'Une erreur est survenue lors du téléchargement.',
                500
            );
        }
    }

    private function recordSensitiveAccess(
        int $actorId,
        string $operation,
        ?int $resourceId
    ): void {
        $this->auditService->record(
            $actorId,
            'ACCES_DONNEES_SENSIBLES',
            'ACCES_SENSIBLE',
            null,
            [
                'module' => 'CANDIDATURE',
                'operation' => $operation,
                'resource_id' => $resourceId
            ],
            'Lecture autorisée.'
        );
    }
}

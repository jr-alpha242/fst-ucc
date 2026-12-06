<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Verification\Controllers;

use DomainException;
use InvalidArgumentException;
use RuntimeException;
use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use FstUcc\Backend\Modules\Verification\Services\InstructionService;
use Throwable;

final class InstructionController
{
    public function __construct(
        private readonly Request $request,
        private readonly InstructionService $service,
        private readonly SessionManager $sessionManager,
        private readonly string $documentsDirectory
    ) {
    }

    private function userAndCenter(): array
    {
        $user = $this->sessionManager->getUser();
        if ($user === null || empty($user['id'])) {
            Response::error('Authentification requise.', 401);
        }
        $role = (string) ($user['role'] ?? '');
        $center = filter_var($user['id_centre'] ?? null, FILTER_VALIDATE_INT);
        if (
            in_array($role, ['AGENT_ADMINISTRATIF', 'SECRETAIRE_ACADEMIQUE'], true)
        ) {
            return [$user, null];
        }
        if (!$center || $center <= 0) {
            Response::error('Votre compte n’est pas rattache à un centre.', 403);
        }
        return [$user, (int) $center];
    }

    public function index(): void
    {
        [$user, $center] = $this->userAndCenter();
        $query = $this->request->getQueryParams();
        $search = isset($query['search']) && is_string($query['search'])
            ? trim($query['search'])
            : '';
        $status = isset($query['statut']) && is_string($query['statut'])
            ? trim($query['statut'])
            : '';
        $dossiers = $this->service->listForCenter(
            $center,
            $search,
            $status
        );
        Response::success(
            'Dossiers à instruire récupérés.',
            [
                'nombre' => count($dossiers),
                'dossiers' => $dossiers
            ]
        );
    }

    public function centers(): void
    {
        [$user, $center] = $this->userAndCenter();
        Response::success(
            'Centres récupérés.',
            ['centres' => $this->service->listCenters()]
        );
    }

    public function show(): void
    {
        [$user, $center] = $this->userAndCenter();
        $id = filter_var($_GET['id_candidature'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id <= 0) {
            Response::error('Identifiant de candidature invalide.', 422);
        }
        $detail = $this->service->getDetail($center, (int) $id);
        if ($detail === null) {
            Response::error('Dossier introuvable dans votre périmètre.', 404);
        }
        Response::success(
            'Dossier récupéré.',
            ['dossier' => $detail]
        );
    }

    public function completeness(): void
    {
        [$user, $center] = $this->userAndCenter();
        $id = filter_var($_GET['id_candidature'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id <= 0) {
            Response::error('Identifiant de candidature invalide.', 422);
        }
        try {
            Response::success(
                'Contrôle de complétude effectué.',
                $this->service->checkCompleteness($center, (int) $id)
            );
        } catch (DomainException $exception) {
            Response::error($exception->getMessage(), 404);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de contrôler la complétude du dossier.', 500);
        }
    }

    public function start(): void
    {
        [$user, $center] = $this->userAndCenter();
        $body = $this->request->getBody();
        $id = filter_var($body['id_candidature'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id <= 0) {
            Response::error('Identifiant de candidature invalide.', 422);
        }
        try {
            $result = $this->service->startInstruction(
                $center,
                (int) $user['id'],
                (int) $id,
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            Response::success('Instruction commencée.', $result);
        } catch (DomainException|InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de commencer l’instruction.', 500);
        }
    }

    public function controlPiece(): void
    {
        [$user, $center] = $this->userAndCenter();
        $body = $this->request->getBody();
        $pieceId = filter_var($body['id_piece'] ?? null, FILTER_VALIDATE_INT);
        $status = isset($body['statut']) && is_string($body['statut'])
            ? $body['statut']
            : '';
        $motif = isset($body['motif']) && is_string($body['motif'])
            ? $body['motif']
            : null;
        if (!$pieceId || $pieceId <= 0) {
            Response::error('Identifiant de pièce invalide.', 422);
        }
        try {
            $result = $this->service->controlPiece(
                $center,
                (int) $user['id'],
                (string) ($user['role'] ?? 'SECRETAIRE_ACADEMIQUE'),
                (int) $pieceId,
                $status,
                $motif,
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            Response::success('Contrôle de pièce enregistré.', $result);
        } catch (DomainException|InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible d’enregistrer le contrôle.', 500);
        }
    }

    public function controlProfile(): void
    {
        [$user, $center] = $this->userAndCenter();
        $body = $this->request->getBody();
        $id = filter_var($body['id_candidature'] ?? null, FILTER_VALIDATE_INT);
        $eligible = filter_var($body['eligible'] ?? null, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $motif = isset($body['motif']) && is_string($body['motif']) ? $body['motif'] : '';
        if (!$id || $id <= 0 || $eligible === null) {
            Response::error('Données du contrôle d’éligibilité invalides.', 422);
        }
        try {
            $result = $this->service->controlProfile(
                $center,
                (int) $user['id'],
                (string) ($user['role'] ?? 'SECRETAIRE_ACADEMIQUE'),
                (int) $id,
                (bool) $eligible,
                $motif,
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            Response::success('Contrôle d’éligibilité enregistré.', $result);
        } catch (DomainException|InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible d’enregistrer le contrôle.', 500);
        }
    }

    public function correction(): void
    {
        [$user, $center] = $this->userAndCenter();
        $body = $this->request->getBody();
        $id = filter_var($body['id_candidature'] ?? null, FILTER_VALIDATE_INT);
        $days = filter_var($body['delai_jours'] ?? 15, FILTER_VALIDATE_INT);
        $motif = isset($body['motif']) && is_string($body['motif']) ? $body['motif'] : '';
        if (!$id || $id <= 0) {
            Response::error('Identifiant de candidature invalide.', 422);
        }
        try {
            $result = $this->service->requestCorrection(
                $center,
                (int) $user['id'],
                (string) ($user['role'] ?? 'SECRETAIRE_ACADEMIQUE'),
                (int) $id,
                $motif,
                (int) ($days === false ? 15 : $days),
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            Response::success('Demande de régularisation enregistrée.', $result);
        } catch (DomainException|InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible d’enregistrer la régularisation.', 500);
        }
    }

    public function reject(): void
    {
        [$user, $center] = $this->userAndCenter();
        $body = $this->request->getBody();
        $id = filter_var($body['id_candidature'] ?? null, FILTER_VALIDATE_INT);
        $motif = isset($body['motif']) && is_string($body['motif']) ? $body['motif'] : '';
        if (!$id || $id <= 0) {
            Response::error('Identifiant de candidature invalide.', 422);
        }
        try {
            $result = $this->service->reject(
                $center,
                (int) $user['id'],
                (string) ($user['role'] ?? 'SECRETAIRE_ACADEMIQUE'),
                (int) $id,
                $motif,
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            Response::success('Candidature rejetée avec motif.', $result);
        } catch (DomainException|InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible d’enregistrer le rejet.', 500);
        }
    }

    public function eligible(): void
    {
        [$user, $center] = $this->userAndCenter();
        $body = $this->request->getBody();
        $id = filter_var($body['id_candidature'] ?? null, FILTER_VALIDATE_INT);
        $motif = isset($body['motif']) && is_string($body['motif']) ? $body['motif'] : '';
        if (!$id || $id <= 0) {
            Response::error('Identifiant de candidature invalide.', 422);
        }
        try {
            $result = $this->service->declareEligible(
                $center,
                (int) $user['id'],
                (string) ($user['role'] ?? 'SECRETAIRE_ACADEMIQUE'),
                (int) $id,
                $motif,
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            Response::success('Dossier déclaré éligible.', $result);
        } catch (DomainException|InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de déclarer le dossier éligible.', 500);
        }
    }

    public function downloadPiece(): void
    {
        [$user, $center] = $this->userAndCenter();
        $pieceId = filter_var(
            $_GET['id_piece'] ?? null,
            FILTER_VALIDATE_INT
        );
        if (!$pieceId || $pieceId <= 0) {
            Response::error('Identifiant de pièce invalide.', 422);
        }

        $piece = $this->service->getPiece($center, (int) $pieceId);
        if ($piece === null) {
            Response::error('Pièce introuvable dans votre périmètre.', 404);
        }

        $root = realpath($this->documentsDirectory);
        $relative = str_replace(
            ['/', '\\'],
            DIRECTORY_SEPARATOR,
            (string) ($piece['chemin_stockage'] ?? '')
        );
        $path = $root === false
            ? false
            : realpath($root . DIRECTORY_SEPARATOR . $relative);
        $prefix = $root === false
            ? ''
            : rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $allowed = $path !== false
            && $prefix !== ''
            && (
                DIRECTORY_SEPARATOR === '\\'
                    ? stripos($path, $prefix) === 0
                    : str_starts_with($path, $prefix)
            );
        if (!$allowed || !is_file($path) || !is_readable($path)) {
            Response::error('Document introuvable.', 404);
        }

        $mime = (string) ($piece['type_mime'] ?? 'application/octet-stream');
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9.+-]*\/[a-zA-Z0-9][a-zA-Z0-9.+-]*$/', $mime)) {
            $mime = 'application/octet-stream';
        }
        $name = basename((string) ($piece['nom_original'] ?: $piece['nom_stockage']));
        $name = str_replace(["\r", "\n", '"'], '', $name);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        header('Content-Disposition: inline; filename="' . $name . '"');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
    }

    public function transfer(): void
    {
        [$user, $center] = $this->userAndCenter();
        $body = $this->request->getBody();
        $id = filter_var($body['id_candidature'] ?? null, FILTER_VALIDATE_INT);
        $destination = filter_var($body['id_centre_destination'] ?? null, FILTER_VALIDATE_INT);
        $motif = isset($body['motif']) && is_string($body['motif']) ? trim($body['motif']) : null;
        if (!$id || $id <= 0 || !$destination || $destination <= 0) {
            Response::error('Données de transfert invalides.', 422);
        }
        try {
            $result = $this->service->transfer(
                (int) $user['id'],
                (string) ($user['role'] ?? 'AGENT_ADMINISTRATIF'),
                (int) $id,
                (int) $destination,
                $motif,
                $center,
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            Response::success('Dossier transféré.', $result);
        } catch (DomainException|InvalidArgumentException|RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible d’effectuer le transfert.', 500);
        }
    }
}

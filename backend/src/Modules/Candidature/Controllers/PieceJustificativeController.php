<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Candidature\Controllers;

use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Candidature\Services\PieceJustificativeService;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use RuntimeException;
use Throwable;

final class PieceJustificativeController
{
    public function __construct(
        private PieceJustificativeService $service,
        private SessionManager $sessionManager
    ) {
    }

    public function upload(Request $request): void
    {
        $user = $this->sessionManager->getUser();

        if ($user === null || !isset($user['id'])) {
            Response::error('Authentification requise.', 401);
        }

        if (($user['role'] ?? null) !== 'CANDIDAT') {
            Response::error(
                'Seul un candidat peut déposer ses pièces justificatives.',
                403
            );
        }

        $candidatureId = filter_var(
            $_POST['id_candidature'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (
            $candidatureId === false
            || $candidatureId === null
            || $candidatureId <= 0
        ) {
            Response::error(
                'Identifiant de candidature invalide.',
                422
            );
        }

        $typePiece = $_POST['type_piece'] ?? null;

        if (!is_string($typePiece) || trim($typePiece) === '') {
            Response::error(
                'Veuillez sélectionner le type de pièce justificative.',
                422
            );
        }

        if (
            !isset($_FILES['fichier'])
            || !is_array($_FILES['fichier'])
        ) {
            Response::error('Veuillez joindre un fichier.', 422);
        }

        try {
            $result = $this->service->upload(
                (int) $user['id'],
                (int) $candidatureId,
                trim($typePiece),
                $_FILES['fichier']
            );

            Response::success(
                'Pièce justificative déposée avec succès.',
                ['piece' => $result],
                201
            );
        } catch (RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log(
                'Erreur dépôt pièce justificative : ' . $exception
            );

            Response::error(
                'Une erreur est survenue pendant le dépôt du document.',
                500
            );
        }
    }
}
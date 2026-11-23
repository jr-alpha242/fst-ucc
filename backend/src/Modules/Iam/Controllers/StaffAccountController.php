<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Controllers;

use FstUcc\Backend\Core\Controller;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use FstUcc\Backend\Modules\Iam\Services\StaffAccountService;
use InvalidArgumentException;
use PDOException;
use RuntimeException;
use Throwable;

class StaffAccountController extends Controller
{
    public function __construct(
        private readonly StaffAccountService $staffAccountService,
        private readonly SessionManager $sessionManager
    ) {
        parent::__construct();
    }

    public function index(): void
    {
        $actorId = $this->getActorId();
        $query = $this->request->getQueryParams();
        $search = (string) ($query['search'] ?? '');
        $role = $query['role'] ?? null;
        $status = $query['statut'] ?? null;
        $limit = filter_var(
            $query['limit'] ?? 25,
            FILTER_VALIDATE_INT
        );
        $offset = filter_var(
            $query['offset'] ?? 0,
            FILTER_VALIDATE_INT
        );

        try {
            $accounts = $this->staffAccountService->search(
                $actorId,
                $search,
                is_string($role) ? $role : null,
                is_string($status) ? $status : null,
                $limit === false ? 25 : (int) $limit,
                $offset === false ? 0 : (int) $offset
            );

            Response::success('Liste des comptes du personnel.', [
                ...$accounts
            ]);
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (RuntimeException $exception) {
            Response::error($exception->getMessage(), (int) $exception->getCode() ?: 403);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error("Une erreur interne est survenue.", 500);
        }
    }

    public function detail(): void
    {
        $actorId = $this->getActorId();
        $userId = filter_var(
            $this->request->getQueryParams()['id_utilisateur'] ?? null,
            FILTER_VALIDATE_INT
        );
        if ($userId === false || $userId === null || $userId <= 0) {
            Response::error("L'identifiant utilisateur est invalide.", 422);
        }

        try {
            Response::success(
                'Détail du compte récupéré.',
                ['account' => $this->staffAccountService->detail(
                    $actorId,
                    (int) $userId
                )]
            );
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 404);
        } catch (RuntimeException $exception) {
            Response::error(
                $exception->getMessage(),
                (int) $exception->getCode() ?: 403
            );
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de récupérer le détail du compte.', 500);
        }
    }

    public function centers(): void
    {
        $actorId = $this->getActorId();
        $query = $this->request->getQueryParams();

        try {
            $centers = $this->staffAccountService->searchCenters(
                $actorId,
                isset($query['search']) ? (string) $query['search'] : ''
            );

            Response::success('Liste des centres.', [
                'centers' => $centers
            ]);
        } catch (RuntimeException $exception) {
            Response::error(
                $exception->getMessage(),
                (int) $exception->getCode() ?: 403
            );
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error("Impossible de consulter les centres.", 500);
        }
    }

    /**
     * Créer un compte du personnel.
     */
    public function create(): void
    {
        $actorId = $this->getActorId();

        $identifier = $this->request->input('identifiant_connexion');
        $email = $this->request->input('email');
        $role = $this->request->input('role');
        $centerId = $this->readCenterId();

        if (
            !is_string($identifier)
            || !is_string($email)
            || !is_string($role)
        ) {
            Response::error(
                "L'identifiant, l'adresse e-mail et le rôle sont obligatoires.",
                422
            );
        }

        try {
            $result = $this->staffAccountService->create(
                $actorId,
                $identifier,
                $email,
                $role,
                $centerId
            );

            $message = $result['email_envoye']
                ? "Le compte a été créé. Un lien d'activation a été envoyé par e-mail."
                : "Le compte a été créé, mais l'e-mail d'activation n'a pas pu être envoyé.";

            Response::success($message, $result, 201);

        } catch (PDOException $exception) {
            $this->handleDatabaseException($exception);

        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);

        } catch (RuntimeException $exception) {
            $this->handleRuntimeException($exception);

        } catch (Throwable $exception) {
            error_log((string) $exception);

            Response::error(
                "Une erreur interne est survenue.",
                500
            );
        }
    }

    /**
     * Modifier un compte du personnel.
     */
    public function update(): void
    {
        $actorId = $this->getActorId();

        $userIdInput = $this->request->input('id_utilisateur');
        $identifier = $this->request->input('identifiant_connexion');
        $email = $this->request->input('email');
        $role = $this->request->input('role');
        $centerId = $this->readCenterId();

        if (
            !is_string($identifier)
            || !is_string($email)
            || !is_string($role)
        ) {
            Response::error(
                "L'identifiant, l'adresse e-mail et le rôle sont obligatoires.",
                422
            );
        }

        $userId = $this->readPositiveInteger(
            $userIdInput,
            "L'identifiant utilisateur est invalide."
        );

        try {
            $result = $this->staffAccountService->update(
                $actorId,
                $userId,
                $identifier,
                $email,
                $role,
                $centerId
            );

            Response::success(
                "Le compte du personnel a été modifié avec succès.",
                $result
            );

        } catch (PDOException $exception) {
            $this->handleDatabaseException($exception);

        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);

        } catch (RuntimeException $exception) {
            $this->handleRuntimeException($exception);

        } catch (Throwable $exception) {
            error_log((string) $exception);

            Response::error(
                "Une erreur interne est survenue lors de la modification du compte.",
                500
            );
        }
    }

    /**
     * Désactiver un compte du personnel.
     */
    public function deactivate(): void
    {
        $actorId = $this->getActorId();

        $userIdInput = $this->request->input('id_utilisateur');

        $userId = $this->readPositiveInteger(
            $userIdInput,
            "L'identifiant utilisateur est invalide."
        );

        try {
            $result = $this->staffAccountService->deactivate(
                $actorId,
                $userId
            );

            Response::success(
                "Le compte du personnel a été désactivé.",
                $result
            );

        } catch (PDOException $exception) {
            $this->handleDatabaseException($exception);

        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);

        } catch (RuntimeException $exception) {
            $this->handleRuntimeException($exception);

        } catch (Throwable $exception) {
            error_log((string) $exception);

            Response::error(
                "Une erreur interne est survenue lors de la désactivation du compte.",
                500
            );
        }
    }

    public function reactivate(): void
    {
        $actorId = $this->getActorId();
        $userId = $this->readPositiveInteger(
            $this->request->input('id_utilisateur'),
            "L'identifiant utilisateur est invalide."
        );

        try {
            $result = $this->staffAccountService->reactivate(
                $actorId,
                $userId
            );

            Response::success(
                "Le compte du personnel a été réactivé.",
                $result
            );
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (RuntimeException $exception) {
            Response::error(
                $exception->getMessage(),
                (int) $exception->getCode() ?: 403
            );
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error(
                "Une erreur interne est survenue lors de la réactivation.",
                500
            );
        }
    }

    /**
     * Récupérer l'identifiant de l'utilisateur connecté.
     */
    private function getActorId(): int
    {
        $currentUser = $this->sessionManager->getUser();

        if (
            $currentUser === null
            || !isset($currentUser['id'])
            || (int) $currentUser['id'] < 1
        ) {
            Response::error(
                "Vous devez être connecté pour effectuer cette opération.",
                401
            );
        }

        return (int) $currentUser['id'];
    }

    /**
     * Lire et vérifier l'identifiant du centre.
     */
    private function readCenterId(): ?int
    {
        $value = $this->request->input('id_centre');

        if ($value === null || $value === '') {
            return null;
        }

        return $this->readPositiveInteger(
            $value,
            "L'identifiant du centre est invalide."
        );
    }

    /**
     * Vérifier un entier strictement positif.
     */
    private function readPositiveInteger(
        mixed $value,
        string $message
    ): int {
        if (
            (!is_int($value) && !is_string($value))
            || !ctype_digit((string) $value)
            || (int) $value < 1
        ) {
            Response::error($message, 422);
        }

        return (int) $value;
    }

    /**
     * Traiter les erreurs SQL.
     */
    private function handleDatabaseException(
        PDOException $exception
    ): void {
        error_log((string) $exception);

        if ($exception->getCode() === '23000') {
            Response::error(
                "Cet identifiant ou cette adresse e-mail est déjà utilisé, ou une contrainte de la base de données a été violée.",
                409
            );
        }

        Response::error(
            "Une erreur est survenue lors de l'accès à la base de données.",
            500
        );
    }

    /**
     * Traiter les erreurs métier et d'autorisation.
     */
    private function handleRuntimeException(
        RuntimeException $exception
    ): void {
        if ($exception->getCode() === 403) {
            Response::error(
                $exception->getMessage(),
                403
            );
        }

        error_log((string) $exception);

        Response::error(
            "L'opération n'a pas pu être effectuée.",
            500
        );
    }
}

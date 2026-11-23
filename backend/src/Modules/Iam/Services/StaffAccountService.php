<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Services;

use FstUcc\Backend\Modules\Iam\Models\User;
use FstUcc\Backend\Modules\Iam\Models\Role;
use FstUcc\Backend\Modules\Iam\Repositories\UserRepository;
use FstUcc\Backend\Modules\Iam\Repositories\RolePermissionRepository;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

class StaffAccountService
{
    public function __construct(
        private readonly PDO $database,
        private readonly UserRepository $userRepository,
        private readonly AccountService $accountService,
        private readonly RolePermissionRepository $rolePermissions
    ) {
    }

    public function search(
        int $actorId,
        string $search,
        ?string $role,
        ?string $status,
        int $limit,
        int $offset
    ): array {
        $this->authorizeAdministrator($actorId);

        $search = trim($search);
        $limit = max(1, min($limit, 100));
        $offset = max(0, $offset);
        $rows = $this->userRepository->searchStaffAccounts(
            $search,
            $role,
            $status,
            $limit,
            $offset
        );

        return [
            'accounts' => array_map(
            static fn(array $row): array => [
                'id_utilisateur' => (int) $row['id_utilisateur'],
                'identifiant_connexion' => $row['identifiant_connexion'],
                'email' => $row['email'],
                'role' => $row['role'],
                'statut_compte' => $row['statut_compte'],
                'id_centre' => $row['id_centre'] !== null
                    ? (int) $row['id_centre']
                    : null,
                'centre_code' => $row['centre_code'] ?? null,
                'centre_libelle' => $row['centre_libelle'] ?? null
            ],
            $rows
            ),
            'pagination' => [
                'total' => $this->userRepository->countStaffAccounts(
                    $search,
                    $role,
                    $status
                ),
                'limit' => $limit,
                'offset' => $offset
            ]
        ];
    }

    public function detail(int $actorId, int $userId): array
    {
        $this->authorizeAdministrator($actorId);
        if ($userId <= 0) {
            throw new InvalidArgumentException('Identifiant de compte invalide.');
        }

        $account = $this->userRepository->findStaffAccountDetail($userId);
        if ($account === null) {
            throw new InvalidArgumentException('Compte du personnel introuvable.');
        }

        $account['id_utilisateur'] = (int) $account['id_utilisateur'];
        $account['id_centre'] = $account['id_centre'] !== null
            ? (int) $account['id_centre']
            : null;
        $account['roles'] = $this->rolePermissions->listUserRoles($userId);
        return $account;
    }

    public function searchCenters(int $actorId, string $search): array
    {
        $this->authorizeAdministrator($actorId);
        $search = trim($search);

        $sql = "
            SELECT id_centre, code, libelle, localisation, type_centre
            FROM centres_collecte
        ";
        $parameters = [];

        if ($search !== '') {
            $sql .= " WHERE code LIKE :search_code
                OR libelle LIKE :search_libelle
                OR localisation LIKE :search_localisation";
            $parameters['search_code'] = '%' . $search . '%';
            $parameters['search_libelle'] = '%' . $search . '%';
            $parameters['search_localisation'] = '%' . $search . '%';
        }

        $sql .= " ORDER BY libelle ASC LIMIT 100";
        $statement = $this->database->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Crée un compte du personnel.
     */
    public function create(
        int $actorId,
        string $identifier,
        string $email,
        string $role,
        ?int $centerId = null
    ): array {
        $this->authorizeAdministrator($actorId);

        $identifier = trim($identifier);
        $email = mb_strtolower(trim($email));
        $role = strtoupper(trim($role));

        $this->validateStaffData(
            $identifier,
            $email,
            $role,
            $centerId
        );

        if (
            $this->userRepository->findByIdentifiantConnexion($identifier)
            !== null
        ) {
            throw new InvalidArgumentException(
                "Cet identifiant de connexion est déjà utilisé."
            );
        }

        if ($this->userRepository->findByEmail($email) !== null) {
            throw new InvalidArgumentException(
                "Cette adresse e-mail est déjà utilisée."
            );
        }

        $temporaryPassword = bin2hex(random_bytes(32));

        $passwordHash = password_hash(
            $temporaryPassword,
            PASSWORD_DEFAULT
        );

        if ($passwordHash === false) {
            throw new RuntimeException(
                "Impossible de préparer le compte utilisateur."
            );
        }

        try {
            $this->database->beginTransaction();

            $userId = $this->userRepository->createPendingUser(
                $identifier,
                $passwordHash,
                $role,
                $email,
                $centerId
            );
            $this->rolePermissions->replaceUserRoles(
                $userId,
                [$role],
                $role
            );

            $this->writeAudit(
                $actorId,
                'COMPTE_PERSONNEL',
                'CREATION',
                null,
                [
                    'id_utilisateur' => $userId,
                    'identifiant' => $identifier,
                    'email' => $email,
                    'role' => $role,
                    'id_centre' => $centerId,
                    'statut' => User::STATUT_EN_ATTENTE_ACTIVATION
                ],
                'Compte créé avec succès.'
            );

            $this->database->commit();

        } catch (Throwable $exception) {
            $this->rollbackTransaction();
            throw $exception;
        }

        // L'envoi du courriel est effectué après le commit.
        $emailSent = $this->accountService->resendActivation($email);

        return [
            'id_utilisateur' => $userId,
            'identifiant_connexion' => $identifier,
            'email' => $email,
            'role' => $role,
            'statut_compte' => User::STATUT_EN_ATTENTE_ACTIVATION,
            'email_envoye' => $emailSent
        ];
    }

    /**
     * Modifie un compte du personnel.
     */
    public function update(
        int $actorId,
        int $userId,
        string $identifier,
        string $email,
        string $role,
        ?int $centerId = null
    ): array {
        $this->authorizeAdministrator($actorId);

        if ($userId <= 0) {
            throw new InvalidArgumentException(
                "L'identifiant du compte est invalide."
            );
        }

        if ($actorId === $userId) {
            throw new RuntimeException(
                "Vous ne pouvez pas modifier votre propre compte.",
                403
            );
        }

        $identifier = trim($identifier);
        $email = mb_strtolower(trim($email));
        $role = strtoupper(trim($role));

        $this->validateStaffData(
            $identifier,
            $email,
            $role,
            $centerId
        );

        try {
            $this->database->beginTransaction();

            $oldData = $this->loadStaffSnapshot($userId, true);

            if ($oldData === null) {
                throw new InvalidArgumentException(
                    "Le compte utilisateur demandé n'existe pas."
                );
            }

            if ($oldData['role'] === Role::CANDIDAT) {
                throw new InvalidArgumentException(
                    "La modification d'un compte candidat n'est pas autorisée."
                );
            }

            if (
                $this->userRepository->identifierExistsForAnotherUser(
                    $identifier,
                    $userId
                )
            ) {
                throw new InvalidArgumentException(
                    "Cet identifiant de connexion est déjà utilisé."
                );
            }

            if (
                $this->userRepository->emailExistsForAnotherUser(
                    $email,
                    $userId
                )
            ) {
                throw new InvalidArgumentException(
                    "Cette adresse e-mail est déjà utilisée."
                );
            }

            $newData = [
                'identifiant' => $identifier,
                'email' => $email,
                'role' => $role,
                'id_centre' => $centerId
            ];

            // Évite de traiter une absence de changement comme une erreur.
            $unchanged = (
                $oldData['identifiant'] === $identifier
                && $oldData['email'] === $email
                && $oldData['role'] === $role
                && $oldData['id_centre'] === $centerId
            );

            if ($unchanged) {
                $this->database->commit();

                return [
                    'id_utilisateur' => $userId,
                    'identifiant_connexion' => $identifier,
                    'email' => $email,
                    'role' => $role,
                    'statut_compte' => $oldData['statut'],
                    'id_centre' => $centerId,
                    'modification_effectuee' => false
                ];
            }

            $updated = $this->userRepository->updateStaffAccount(
                $userId,
                $identifier,
                $email,
                $role,
                $centerId
            );

            if (!$updated) {
                throw new RuntimeException(
                    "La modification du compte a échoué."
                );
            }
            $this->rolePermissions->setPrimaryRole($userId, $role);

            $this->writeAudit(
                $actorId,
                'COMPTE_PERSONNEL',
                'MODIFICATION',
                $oldData,
                $newData,
                'Compte modifié avec succès.'
            );

            $this->database->commit();

            return [
                'id_utilisateur' => $userId,
                'identifiant_connexion' => $identifier,
                'email' => $email,
                'role' => $role,
                'statut_compte' => $oldData['statut'],
                'id_centre' => $centerId,
                'modification_effectuee' => true
            ];

        } catch (Throwable $exception) {
            $this->rollbackTransaction();
            throw $exception;
        }
    }

    /**
     * Désactive un compte du personnel.
     */
    public function deactivate(
        int $actorId,
        int $userId
    ): array {
        $this->authorizeAdministrator($actorId);

        if ($userId <= 0) {
            throw new InvalidArgumentException(
                "L'identifiant du compte est invalide."
            );
        }

        if ($actorId === $userId) {
            throw new RuntimeException(
                "Vous ne pouvez pas désactiver votre propre compte.",
                403
            );
        }

        try {
            $this->database->beginTransaction();

            $oldData = $this->loadStaffSnapshot($userId, true);

            if ($oldData === null) {
                throw new InvalidArgumentException(
                    "Le compte utilisateur demandé n'existe pas."
                );
            }

            if ($oldData['role'] === Role::CANDIDAT) {
                throw new InvalidArgumentException(
                    "La désactivation d'un compte candidat n'est pas autorisée."
                );
            }

            if ($oldData['statut'] === User::STATUT_DESACTIVE) {
                throw new InvalidArgumentException(
                    "Ce compte est déjà désactivé."
                );
            }

            $assignedRoleCodes = array_column(
                $this->rolePermissions->listUserRoles($userId),
                'role_code'
            );
            if (
                in_array(Role::ADMINISTRATEUR, $assignedRoleCodes, true)
                && $oldData['statut'] === User::STATUT_ACTIF
                && $this->countActiveAdministrators() <= 1
            ) {
                throw new RuntimeException(
                    "Impossible de désactiver le dernier administrateur actif.",
                    403
                );
            }

            $deactivated = $this->userRepository
                ->deactivateStaffAccount($userId);

            if (!$deactivated) {
                throw new RuntimeException(
                    "La désactivation du compte a échoué."
                );
            }

            $this->userRepository->incrementAuthVersion($userId);

            $this->writeAudit(
                $actorId,
                'COMPTE_PERSONNEL',
                'DESACTIVATION',
                $oldData,
                [
                    'id_utilisateur' => $userId,
                    'statut' => User::STATUT_DESACTIVE
                ],
                'Compte désactivé avec succès.'
            );

            $this->database->commit();

            return [
                'id_utilisateur' => $userId,
                'statut_compte' => User::STATUT_DESACTIVE,
                'message' => 'Le compte a été désactivé avec succès.'
            ];

        } catch (Throwable $exception) {
            $this->rollbackTransaction();
            throw $exception;
        }
    }

    /**
     * Réactive un compte du personnel désactivé.
     */
    public function reactivate(int $actorId, int $userId): array
    {
        $this->authorizeAdministrator($actorId);

        if ($userId <= 0) {
            throw new InvalidArgumentException(
                "L'identifiant utilisateur est invalide."
            );
        }

        if ($actorId === $userId) {
            throw new RuntimeException(
                "Vous ne pouvez pas modifier votre propre compte.",
                403
            );
        }

        try {
            $this->database->beginTransaction();

            $oldData = $this->loadStaffSnapshot($userId, true);
            if ($oldData === null) {
                throw new InvalidArgumentException(
                    "Le compte utilisateur demandé n'existe pas."
                );
            }

            if ($oldData['role'] === Role::CANDIDAT) {
                throw new InvalidArgumentException(
                    "La réactivation d'un compte candidat n'est pas autorisée."
                );
            }

            if ($oldData['statut'] !== User::STATUT_DESACTIVE) {
                throw new InvalidArgumentException(
                    "Ce compte n'est pas désactivé."
                );
            }

            if (!$this->userRepository->reactivateStaffAccount($userId)) {
                throw new RuntimeException(
                    "La réactivation du compte a échoué."
                );
            }

            $this->userRepository->incrementAuthVersion($userId);
            $this->writeAudit(
                $actorId,
                'COMPTE_PERSONNEL',
                'REACTIVATION',
                $oldData,
                [
                    'id_utilisateur' => $userId,
                    'statut' => User::STATUT_ACTIF
                ],
                'Compte réactivé avec succès.'
            );
            $this->database->commit();

            return [
                'id_utilisateur' => $userId,
                'statut_compte' => User::STATUT_ACTIF
            ];
        } catch (Throwable $exception) {
            $this->rollbackTransaction();
            throw $exception;
        }
    }

    /**
     * Vérifie que l'utilisateur connecté est un administrateur actif.
     */
    private function authorizeAdministrator(int $actorId): void
    {
        if ($actorId < 1) {
            throw new RuntimeException(
                "Authentification requise.",
                403
            );
        }

        $administrator = $this->userRepository->findById($actorId);
        $roleCodes = array_column(
            $this->rolePermissions->listUserRoles($actorId),
            'role_code'
        );

        if (
            $administrator === null
            || !$administrator->canLogin()
            || !in_array(Role::ADMINISTRATEUR, $roleCodes, true)
        ) {
            throw new RuntimeException(
                "Vous n'êtes pas autorisé à gérer les comptes du personnel.",
                403
            );
        }
    }

    /**
     * Valide les informations du compte.
     */
    private function validateStaffData(
        string $identifier,
        string $email,
        string $role,
        ?int $centerId
    ): void {
        if (
            $identifier === ''
            || mb_strlen($identifier) > 100
        ) {
            throw new InvalidArgumentException(
                "L'identifiant de connexion est invalide."
            );
        }

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || mb_strlen($email) > 150
        ) {
            throw new InvalidArgumentException(
                "L'adresse e-mail est invalide."
            );
        }

        if (
            !Role::isValid($role)
            || $role === Role::CANDIDAT
        ) {
            throw new InvalidArgumentException(
                "Le rôle sélectionné n'est pas autorisé pour un compte du personnel."
            );
        }

        if (
            $role === Role::AGENT_CENTRE
            && $centerId === null
        ) {
            throw new InvalidArgumentException(
                "Le rattachement à un centre est obligatoire pour un agent de centre."
            );
        }

        if ($centerId !== null && !$this->centerExists($centerId)) {
            throw new InvalidArgumentException(
                "Le centre sélectionné n'existe pas."
            );
        }
    }

    /**
     * Vérifie l'existence du centre.
     */
    private function centerExists(int $centerId): bool
    {
        if ($centerId <= 0) {
            return false;
        }

        $sql = "
            SELECT 1
            FROM centres_collecte
            WHERE id_centre = :id_centre
            LIMIT 1
        ";

        $statement = $this->database->prepare($sql);
        $statement->execute(['id_centre' => $centerId]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Récupère les données d'un compte et verrouille sa ligne si demandé.
     */
    private function loadStaffSnapshot(
        int $userId,
        bool $forUpdate = false
    ): ?array {
        $sql = "
            SELECT
                id_utilisateur,
                identifiant_connexion,
                email,
                role,
                statut_compte,
                id_centre
            FROM utilisateurs_systeme
            WHERE id_utilisateur = :userId
            LIMIT 1
        ";

        if ($forUpdate) {
            $sql .= " FOR UPDATE";
        }

        $statement = $this->database->prepare($sql);
        $statement->execute(['userId' => $userId]);

        $data = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$data) {
            return null;
        }

        return [
            'id_utilisateur' => (int) $data['id_utilisateur'],
            'identifiant' => $data['identifiant_connexion'],
            'email' => $data['email'],
            'role' => $data['role'],
            'statut' => $data['statut_compte'],
            'id_centre' => $data['id_centre'] !== null
                ? (int) $data['id_centre']
                : null
        ];
    }

    /**
     * Compte les administrateurs actuellement actifs.
     */
    private function countActiveAdministrators(): int
    {
        $sql = "
            SELECT COUNT(DISTINCT u.id_utilisateur)
            FROM utilisateurs_systeme u
            INNER JOIN iam_user_roles ur
              ON ur.id_utilisateur = u.id_utilisateur
            WHERE ur.role_code = :role
              AND u.statut_compte = :statut
        ";

        $statement = $this->database->prepare($sql);
        $statement->execute([
            'role' => Role::ADMINISTRATEUR,
            'statut' => User::STATUT_ACTIF
        ]);

        return (int) $statement->fetchColumn();
    }

    /**
     * Enregistre une opération dans le journal d'audit.
     */
    private function writeAudit(
        int $actorId,
        string $object,
        string $action,
        ?array $oldValue,
        ?array $newValue,
        string $result
    ): void {
        $actor = $this->userRepository->findById($actorId);
        $roleCodes = array_column(
            $this->rolePermissions->listUserRoles($actorId),
            'role_code'
        );
        $primaryRole = $actor !== null
            ? $actor->getRole()
            : ($roleCodes[0] ?? null);
        $actorLabel = $actor !== null
            ? $actor->getIdentifiantConnexion()
            : 'ID:' . $actorId;

        $sql = "
            INSERT INTO journal_audit (
                utilisateur,
                id_utilisateur,
                role_utilisateur,
                objet,
                module,
                action,
                ancienne_valeur,
                nouvelle_valeur,
                adresse_ip,
                resultat
            ) VALUES (
                :utilisateur,
                :id_utilisateur,
                :role_utilisateur,
                :objet,
                :module,
                :action,
                :ancienne_valeur,
                :nouvelle_valeur,
                :adresse_ip,
                :resultat
            )
        ";

        $statement = $this->database->prepare($sql);

        $statement->execute([
            'utilisateur' => $actorLabel,
            'id_utilisateur' => $actorId,
            'role_utilisateur' => $primaryRole,
            'objet' => $object,
            'module' => 'IAM',
            'action' => $action,
            'ancienne_valeur' => $oldValue !== null
                ? json_encode(
                    $oldValue,
                    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                )
                : null,
            'nouvelle_valeur' => $newValue !== null
                ? json_encode(
                    $newValue,
                    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                )
                : null,
            'adresse_ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
            'resultat' => $result
        ]);
    }

    /**
     * Annule la transaction si elle est encore ouverte.
     */
    private function rollbackTransaction(): void
    {
        if ($this->database->inTransaction()) {
            $this->database->rollBack();
        }
    }
}

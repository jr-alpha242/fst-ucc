<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Repositories;

use FstUcc\Backend\Core\BaseRepository;
use FstUcc\Backend\Modules\Iam\Models\User;
use FstUcc\Backend\Modules\Iam\Models\Role;
use InvalidArgumentException;
use LogicException;
use PDO;

class UserRepository extends BaseRepository
{
    public function createPendingUser(
        string $identifier,
        string $passwordHash,
        string $role,
        string $email,
        ?int $centerId = null
    ): int {
        $identifier = trim($identifier);
        $email = strtolower(trim($email));
        $role = strtoupper(trim($role));

        $this->validateStaffData($identifier, $email, $role, $centerId);
        $this->validatePasswordHash($passwordHash);

        $sql = "
            INSERT INTO utilisateurs_systeme (
                identifiant_connexion,
                email,
                mot_de_passe_hash,
                role,
                statut_compte,
                id_centre
            ) VALUES (
                :identifier,
                :email,
                :passwordHash,
                :role,
                'EN_ATTENTE_ACTIVATION',
                :centerId
            )
        ";

        $statement = $this->database->prepare($sql);
        $statement->execute([
            'identifier' => $identifier,
            'email' => $email,
            'passwordHash' => $passwordHash,
            'role' => $role,
            'centerId' => $centerId
        ]);

        $userId = (int) $this->database->lastInsertId();

        if ($userId <= 0) {
            throw new LogicException(
                "La création du compte n'a pas retourné d'identifiant valide."
            );
        }

        return $userId;
    }

    public function createCandidateAccount(
        string $identifier,
        string $passwordHash,
        string $email,
        array $profile,
        ?int $existingCandidateId = null
    ): int {
        $this->validatePasswordHash($passwordHash);
        $identifier = trim($identifier);
        $email = strtolower(trim($email));

        if (
            $identifier === ''
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            throw new InvalidArgumentException(
                "Les informations du candidat sont invalides."
            );
        }

        $statement = $this->database->prepare("
            INSERT INTO utilisateurs_systeme (
                identifiant_connexion,
                mot_de_passe_hash,
                role,
                statut_compte,
                email,
                id_centre
            ) VALUES (
                :identifier,
                :passwordHash,
                'CANDIDAT',
                'ACTIF',
                :email,
                NULL
            )
        ");

        $statement->execute([
            'identifier' => $identifier,
            'passwordHash' => $passwordHash,
            'email' => $email
        ]);

        $userId = (int) $this->database->lastInsertId();
        if ($userId <= 0) {
            throw new LogicException(
                "La création du compte candidat a échoué."
            );
        }

        $roleStatement = $this->database->prepare(
            'INSERT INTO iam_user_roles
                (id_utilisateur, role_code, est_principal)
             VALUES (:user_id, :role_code, 1)'
        );
        $roleStatement->execute([
            'user_id' => $userId,
            'role_code' => Role::CANDIDAT
        ]);

        if ($existingCandidateId !== null) {
            $statement = $this->database->prepare(
                'UPDATE candidats
                 SET id_utilisateur = :user_id
                 WHERE id_candidat = :candidate_id
                   AND id_utilisateur IS NULL
                   AND LOWER(email) = :email'
            );
            $statement->execute([
                'user_id' => $userId,
                'candidate_id' => $existingCandidateId,
                'email' => $email
            ]);
            if ($statement->rowCount() !== 1) {
                throw new LogicException(
                    'Le profil candidat n’a pas pu être rattaché au compte.'
                );
            }

            return $userId;
        }

        $candidateIdentifier = 'CAND-' . strtoupper(bin2hex(random_bytes(6)));
        $statement = $this->database->prepare("
            INSERT INTO candidats (
                id_utilisateur,
                identifiant,
                nom,
                prenom,
                sexe,
                email,
                telephone,
                date_naissance,
                lieu_naissance,
                serie_bac,
                serie_bac_equivalente,
                statut_scolaire
            ) VALUES (
                :userId,
                :candidateIdentifier,
                :nom,
                :prenom,
                :sexe,
                :email,
                :telephone,
                :date_naissance,
                :lieu_naissance,
                :serie_bac,
                :serie_bac_equivalente,
                :statut_scolaire
            )
        ");

        $statement->execute([
            'userId' => $userId,
            'candidateIdentifier' => $candidateIdentifier,
            'nom' => $profile['nom'],
            'prenom' => $profile['prenom'],
            'sexe' => $profile['sexe'],
            'email' => $email,
            'telephone' => $profile['telephone'] ?? null,
            'date_naissance' => $profile['date_naissance'],
            'lieu_naissance' => $profile['lieu_naissance'],
            'serie_bac' => $profile['serie_bac'],
            'serie_bac_equivalente' => $profile['serie_bac_equivalente'],
            'statut_scolaire' => $profile['statut_scolaire']
        ]);

        return $userId;
    }

    public function findByIdentifiantConnexion(string $identifiant): ?User
    {
        $sql = "
            SELECT
                id_utilisateur,
                identifiant_connexion,
                mot_de_passe_hash,
                role,
                statut_compte,
                id_centre,
                email,
                auth_version
            FROM utilisateurs_systeme
            WHERE identifiant_connexion = :identifiant
            LIMIT 1
        ";

        $statement = $this->database->prepare($sql);
        $statement->execute(['identifiant' => trim($identifiant)]);

        $result = $statement->fetch(PDO::FETCH_ASSOC);

        return $result ? $this->hydrate($result) : null;
    }

    public function findByEmail(string $email): ?User
    {
        $sql = "
            SELECT
                id_utilisateur,
                identifiant_connexion,
                mot_de_passe_hash,
                role,
                statut_compte,
                id_centre,
                email,
                auth_version
            FROM utilisateurs_systeme
            WHERE email = :email
            LIMIT 1
        ";

        $statement = $this->database->prepare($sql);
        $statement->execute(['email' => strtolower(trim($email))]);

        $result = $statement->fetch(PDO::FETCH_ASSOC);

        return $result ? $this->hydrate($result) : null;
    }

    public function findById(int $id): ?User
    {
        if ($id <= 0) {
            return null;
        }

        $sql = "
            SELECT
                id_utilisateur,
                identifiant_connexion,
                mot_de_passe_hash,
                role,
                statut_compte,
                id_centre,
                email,
                auth_version
            FROM utilisateurs_systeme
            WHERE id_utilisateur = :id
            LIMIT 1
        ";

        $statement = $this->database->prepare($sql);
        $statement->execute(['id' => $id]);

        $result = $statement->fetch(PDO::FETCH_ASSOC);

        return $result ? $this->hydrate($result) : null;
    }

    public function identifierExistsForAnotherUser(
        string $identifier,
        int $userId
    ): bool {
        $sql = "
            SELECT 1
            FROM utilisateurs_systeme
            WHERE identifiant_connexion = :identifier
              AND id_utilisateur <> :userId
            LIMIT 1
        ";

        $statement = $this->database->prepare($sql);
        $statement->execute([
            'identifier' => trim($identifier),
            'userId' => $userId
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function emailExistsForAnotherUser(
        string $email,
        int $userId
    ): bool {
        $sql = "
            SELECT 1
            FROM utilisateurs_systeme
            WHERE email = :email
              AND id_utilisateur <> :userId
            LIMIT 1
        ";

        $statement = $this->database->prepare($sql);
        $statement->execute([
            'email' => strtolower(trim($email)),
            'userId' => $userId
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function activateAccount(int $userId): bool
    {
        if ($userId <= 0) {
            throw new LogicException(
                "L'identifiant utilisateur est invalide."
            );
        }

        $sql = "
            UPDATE utilisateurs_systeme
            SET statut_compte = 'ACTIF'
            WHERE id_utilisateur = :userId
              AND statut_compte = 'EN_ATTENTE_ACTIVATION'
        ";

        return $this->executeStatement($sql, [
            'userId' => $userId
        ]) === 1;
    }

    public function updatePassword(
        int $userId,
        string $passwordHash
    ): bool {
        if ($userId <= 0) {
            throw new LogicException(
                "L'identifiant utilisateur est invalide."
            );
        }

        $this->validatePasswordHash($passwordHash);

        $sql = "
            UPDATE utilisateurs_systeme
            SET mot_de_passe_hash = :passwordHash
            WHERE id_utilisateur = :userId
        ";

        return $this->executeStatement($sql, [
            'passwordHash' => $passwordHash,
            'userId' => $userId
        ]) === 1;
    }

    public function updateStaffAccount(
        int $userId,
        string $identifier,
        string $email,
        string $role,
        ?int $centerId = null
    ): bool {
        if ($userId <= 0) {
            throw new LogicException(
                "L'identifiant utilisateur est invalide."
            );
        }

        $identifier = trim($identifier);
        $email = strtolower(trim($email));
        $role = strtoupper(trim($role));

        $this->validateStaffData($identifier, $email, $role, $centerId);

        $existingUser = $this->findById($userId);

        if ($existingUser === null) {
            return false;
        }

        if ($existingUser->getRole() === Role::CANDIDAT) {
            throw new LogicException(
                "Un compte candidat ne peut pas être modifié ici."
            );
        }

        $sql = "
            UPDATE utilisateurs_systeme
            SET
                identifiant_connexion = :identifier,
                email = :email,
                role = :role,
                id_centre = :centerId
            WHERE id_utilisateur = :userId
              AND role <> 'CANDIDAT'
        ";

        return $this->executeStatement($sql, [
            'identifier' => $identifier,
            'email' => $email,
            'role' => $role,
            'centerId' => $centerId,
            'userId' => $userId
        ]) === 1;
    }

    public function deactivateStaffAccount(int $userId): bool
    {
        if ($userId <= 0) {
            throw new LogicException(
                "L'identifiant utilisateur est invalide."
            );
        }

        $sql = "
            UPDATE utilisateurs_systeme
            SET statut_compte = 'DESACTIVE'
            WHERE id_utilisateur = :userId
              AND role <> 'CANDIDAT'
              AND statut_compte <> 'DESACTIVE'
        ";

        return $this->executeStatement($sql, [
            'userId' => $userId
        ]) === 1;
    }

    public function reactivateStaffAccount(int $userId): bool
    {
        if ($userId <= 0) {
            throw new LogicException(
                "L'identifiant utilisateur est invalide."
            );
        }

        $sql = "
            UPDATE utilisateurs_systeme
            SET statut_compte = 'ACTIF'
            WHERE id_utilisateur = :userId
              AND role <> 'CANDIDAT'
              AND statut_compte = 'DESACTIVE'
        ";

        return $this->executeStatement($sql, [
            'userId' => $userId
        ]) === 1;
    }

    public function searchStaffAccounts(
        string $search,
        ?string $role,
        ?string $status,
        int $limit,
        int $offset
    ): array {
        $conditions = ["role <> 'CANDIDAT'"];
        $parameters = [];

        if ($search !== '') {
            $conditions[] = "(identifiant_connexion LIKE :search_identifier
                OR email LIKE :search_email)";
            $parameters['search_identifier'] = '%' . $search . '%';
            $parameters['search_email'] = '%' . $search . '%';
        }

        if ($role !== null && Role::isValid($role)) {
            $conditions[] = "role = :role";
            $parameters['role'] = $role;
        }

        if ($status !== null && in_array(
            $status,
            [
                User::STATUT_ACTIF,
                User::STATUT_SUSPENDU,
                User::STATUT_DESACTIVE,
                User::STATUT_EN_ATTENTE_ACTIVATION
            ],
            true
        )) {
            $conditions[] = "statut_compte = :status";
            $parameters['status'] = $status;
        }

        $limit = max(1, min($limit, 100));
        $offset = max(0, $offset);
        $where = implode(' AND ', $conditions);
        $sql =
            "SELECT u.id_utilisateur, u.identifiant_connexion, u.email, u.role,
                    u.statut_compte, u.id_centre,
                    c.code AS centre_code, c.libelle AS centre_libelle
             FROM utilisateurs_systeme u
             LEFT JOIN centres_collecte c ON c.id_centre = u.id_centre
             WHERE " . $where . "
             ORDER BY u.id_utilisateur DESC
             LIMIT " . $limit . " OFFSET " . $offset;

        $statement = $this->database->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countStaffAccounts(
        string $search,
        ?string $role,
        ?string $status
    ): int {
        $conditions = ["role <> 'CANDIDAT'"];
        $parameters = [];

        if ($search !== '') {
            $conditions[] = '(identifiant_connexion LIKE :search_identifier
                OR email LIKE :search_email)';
            $parameters['search_identifier'] = '%' . $search . '%';
            $parameters['search_email'] = '%' . $search . '%';
        }

        if ($role !== null && Role::isValid($role)) {
            $conditions[] = 'role = :role';
            $parameters['role'] = $role;
        }

        if ($status !== null && in_array(
            $status,
            [
                User::STATUT_ACTIF,
                User::STATUT_SUSPENDU,
                User::STATUT_DESACTIVE,
                User::STATUT_EN_ATTENTE_ACTIVATION
            ],
            true
        )) {
            $conditions[] = 'statut_compte = :status';
            $parameters['status'] = $status;
        }

        $statement = $this->database->prepare(
            'SELECT COUNT(*) FROM utilisateurs_systeme WHERE '
            . implode(' AND ', $conditions)
        );
        $statement->execute($parameters);

        return (int) $statement->fetchColumn();
    }

    public function findStaffAccountDetail(int $userId): ?array
    {
        $statement = $this->database->prepare(
            'SELECT u.id_utilisateur, u.identifiant_connexion, u.email,
                    u.role, u.statut_compte, u.id_centre,
                    c.code AS centre_code, c.libelle AS centre_libelle,
                    c.localisation AS centre_localisation
             FROM utilisateurs_systeme u
             LEFT JOIN centres_collecte c ON c.id_centre = u.id_centre
             WHERE u.id_utilisateur = :user_id AND u.role <> :candidate_role
             LIMIT 1'
        );
        $statement->execute([
            'user_id' => $userId,
            'candidate_role' => Role::CANDIDAT
        ]);

        $account = $statement->fetch(PDO::FETCH_ASSOC);
        return $account === false ? null : $account;
    }

    public function incrementAuthVersion(int $userId): bool
    {
        if ($userId <= 0) {
            throw new LogicException(
                "L'identifiant utilisateur est invalide."
            );
        }

        $sql = "
            UPDATE utilisateurs_systeme
            SET auth_version = auth_version + 1
            WHERE id_utilisateur = :userId
        ";

        return $this->executeStatement($sql, [
            'userId' => $userId
        ]) === 1;
    }

    private function validateStaffData(
        string $identifier,
        string $email,
        string $role,
        ?int $centerId
    ): void {
        if ($identifier === '' || mb_strlen($identifier) > 100) {
            throw new InvalidArgumentException(
                "Identifiant de connexion invalide."
            );
        }

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || mb_strlen($email) > 150
        ) {
            throw new InvalidArgumentException(
                "Adresse e-mail invalide."
            );
        }

        if (
            !Role::isValid($role)
            || $role === Role::CANDIDAT
        ) {
            throw new InvalidArgumentException(
                "Rôle du personnel invalide."
            );
        }

        if ($centerId !== null && $centerId <= 0) {
            throw new InvalidArgumentException("Centre invalide.");
        }

        if (
            $role === Role::AGENT_CENTRE
            && $centerId === null
        ) {
            throw new InvalidArgumentException(
                "Un agent de centre doit être associé à un centre."
            );
        }
    }

    private function validatePasswordHash(string $passwordHash): void
    {
        if (
            $passwordHash === ''
            || password_get_info($passwordHash)['algo'] === null
        ) {
            throw new InvalidArgumentException(
                "Le hash du mot de passe est invalide."
            );
        }
    }

    private function hydrate(array $data): User
    {
        return new User(
            (int) $data['id_utilisateur'],
            $data['identifiant_connexion'],
            $data['mot_de_passe_hash'],
            $data['role'],
            $data['statut_compte'],
            $data['id_centre'] !== null
                ? (int) $data['id_centre']
                : null,
            $data['email'] !== null ? $data['email'] : null,
            isset($data['auth_version']) ? (int) $data['auth_version'] : 0
        );
    }
}

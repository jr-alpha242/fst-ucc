<?php
declare(strict_types=1);

namespace FstUcc\Backend\Modules\Candidature\Repositories;

use PDO;
use Throwable;

final class ProfilCandidatRepository
{
    public function __construct(
        private PDO $connection
    ) {
    }

    /**
     * Retrouve le profil du candidat connecté.
     */
    public function findByUserId(int $userId): ?array
    {
        $sql = "
            SELECT
                c.id_candidat,
                c.identifiant,
                c.nom,
                c.prenom,
                c.email,
                c.telephone,
                c.date_naissance,
                c.lieu_naissance,
                c.serie_bac,
                c.statut_scolaire,
                u.identifiant_connexion
            FROM candidats c
            INNER JOIN utilisateurs_systeme u
                ON u.id_utilisateur = c.id_utilisateur
            WHERE c.id_utilisateur = :user_id
            LIMIT 1
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute(['user_id' => $userId]);

        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        return $result ?: null;
    }

    /**
     * Vérifie que l'adresse e-mail n'appartient pas
     * à un autre compte utilisateur.
     */
    public function emailExistsForAnotherUser(
        string $email,
        int $userId
    ): bool {
        $sql = "
            SELECT 1
            FROM utilisateurs_systeme
            WHERE email = :email
              AND id_utilisateur <> :user_id
            LIMIT 1
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute([
            'email' => $email,
            'user_id' => $userId
        ]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Vérifie que l'adresse e-mail n'appartient pas
     * au profil d'un autre candidat.
     */
    public function emailExistsForAnotherCandidate(
        string $email,
        int $candidateId
    ): bool {
        $sql = "
            SELECT 1
            FROM candidats
            WHERE email = :email
              AND id_candidat <> :candidate_id
            LIMIT 1
        ";

        $stmt = $this->connection->prepare($sql);
        $stmt->execute([
            'email' => $email,
            'candidate_id' => $candidateId
        ]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Modifie simultanément les informations du candidat
     * et l'adresse e-mail de son compte utilisateur.
     */
    public function updateProfile(
        int $userId,
        int $candidateId,
        array $data
    ): void {
        try {
            $this->connection->beginTransaction();

            $sqlCandidate = "
                UPDATE candidats
                SET
                    nom = :nom,
                    prenom = :prenom,
                    email = :email,
                    telephone = :telephone,
                    date_naissance = :date_naissance,
                    lieu_naissance = :lieu_naissance,
                    serie_bac = :serie_bac,
                    statut_scolaire = :statut_scolaire
                WHERE id_candidat = :candidate_id
                  AND id_utilisateur = :user_id
            ";

            $stmt = $this->connection->prepare($sqlCandidate);

            $stmt->execute([
                'nom' => $data['nom'],
                'prenom' => $data['prenom'],
                'email' => $data['email'],
                'telephone' => $data['telephone'],
                'date_naissance' => $data['date_naissance'],
                'lieu_naissance' => $data['lieu_naissance'],
                'serie_bac' => $data['serie_bac'],
                'statut_scolaire' => $data['statut_scolaire'],
                'candidate_id' => $candidateId,
                'user_id' => $userId
            ]);

            if ($stmt->rowCount() === 0) {
                // Une absence de modification peut aussi signifier
                // que les valeurs étaient déjà identiques.
                $check = $this->findByUserId($userId);

                if ($check === null) {
                    throw new \RuntimeException(
                        'Profil candidat introuvable.'
                    );
                }
            }

            $sqlUser = "
                UPDATE utilisateurs_systeme
                SET email = :email
                WHERE id_utilisateur = :user_id
                  AND role = 'CANDIDAT'
            ";

            $stmt = $this->connection->prepare($sqlUser);

            $stmt->execute([
                'email' => $data['email'],
                'user_id' => $userId
            ]);

            $this->connection->commit();

        } catch (Throwable $exception) {
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }
}

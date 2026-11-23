<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Repositories;

use FstUcc\Backend\Core\BaseRepository;
use LogicException;
use Throwable;

class TotpRepository extends BaseRepository
{
    /**
     * Recherche la configuration 2FA d'un utilisateur.
     */
    public function findByUserId(int $userId): ?array
    {
        $sql = "
            SELECT
                id_authentification_2fa,
                id_utilisateur,
                secret_totp_chiffre,
                est_active,
                date_activation,
                derniere_utilisation,
                date_creation,
                date_modification
            FROM authentifications_2fa
            WHERE id_utilisateur = :userId
            LIMIT 1
        ";

        return $this->fetchOne($sql, [
            'userId' => $userId
        ]);
    }

    /**
     * Enregistre un secret TOTP chiffré en attente d'activation.
     *
     * Une configuration déjà active ne peut pas être remplacée
     * par cette méthode.
     */
    public function savePendingSetup(
        int $userId,
        string $encryptedSecret
    ): void {
        if ($userId <= 0) {
            throw new LogicException(
                'L identifiant de l utilisateur est invalide.'
            );
        }

        if ($encryptedSecret === '') {
            throw new LogicException(
                'Le secret TOTP chiffre est obligatoire.'
            );
        }

        $this->beginTransaction();

        try {
            $existing = $this->fetchOne(
                "
                    SELECT id_authentification_2fa, est_active
                    FROM authentifications_2fa
                    WHERE id_utilisateur = :userId
                    LIMIT 1
                    FOR UPDATE
                ",
                ['userId' => $userId]
            );

            if ($existing !== null && (bool) $existing['est_active']) {
                throw new LogicException(
                    'La double authentification est deja active.'
                );
            }

            if ($existing !== null) {
                $this->executeStatement(
                    "
                        UPDATE authentifications_2fa
                        SET
                            secret_totp_chiffre = :secret,
                            est_active = FALSE,
                            date_activation = NULL,
                            derniere_utilisation = NULL
                        WHERE id_utilisateur = :userId
                    ",
                    [
                        'secret' => $encryptedSecret,
                        'userId' => $userId
                    ]
                );
            } else {
                $this->executeStatement(
                    "
                        INSERT INTO authentifications_2fa (
                            id_utilisateur,
                            secret_totp_chiffre,
                            est_active
                        )
                        VALUES (
                            :userId,
                            :secret,
                            FALSE
                        )
                    ",
                    [
                        'userId' => $userId,
                        'secret' => $encryptedSecret
                    ]
                );
            }

            $this->commit();
        } catch (Throwable $exception) {
            $this->rollback();

            throw $exception;
        }
    }

    /**
     * Active la double authentification d'un utilisateur.
     *
     * Retourne true si l'activation a été effectuée.
     */
    public function activateByUserId(int $userId): bool
    {
        $sql = "
            UPDATE authentifications_2fa
            SET
                est_active = TRUE,
                date_activation = CURRENT_TIMESTAMP
            WHERE id_utilisateur = :userId
              AND est_active = FALSE
        ";

        return $this->executeStatement($sql, [
            'userId' => $userId
        ]) === 1;
    }

    /**
     * Met à jour la date de dernière utilisation de la 2FA.
     */
    public function updateLastUsed(int $userId): bool
    {
        $sql = "
            UPDATE authentifications_2fa
            SET derniere_utilisation = CURRENT_TIMESTAMP
            WHERE id_utilisateur = :userId
              AND est_active = TRUE
        ";

        return $this->executeStatement($sql, [
            'userId' => $userId
        ]) === 1;
    }

    public function invalidateForAutonomousRecovery(int $userId): bool
    {
        if ($userId <= 0) {
            throw new LogicException('Identifiant utilisateur invalide.');
        }

        $configuration = $this->fetchOne(
            'SELECT id_authentification_2fa
             FROM authentifications_2fa
             WHERE id_utilisateur = :userId
             FOR UPDATE',
            ['userId' => $userId]
        );

        if ($configuration === null) {
            return false;
        }

        $authenticationId = (int) $configuration['id_authentification_2fa'];
        $this->executeStatement(
            'DELETE FROM codes_recuperation_2fa
             WHERE id_authentification_2fa = :authenticationId',
            ['authenticationId' => $authenticationId]
        );

        return $this->executeStatement(
            'UPDATE authentifications_2fa
             SET secret_totp_chiffre = "",
                 est_active = FALSE,
                 date_activation = NULL,
                 derniere_utilisation = NULL
             WHERE id_authentification_2fa = :authenticationId',
            ['authenticationId' => $authenticationId]
        ) === 1;
    }
}
<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Repositories;

use FstUcc\Backend\Core\BaseRepository;
use InvalidArgumentException;
use Throwable;

class RecoveryCodeRepository extends BaseRepository
{
    /**
     * Remplace les codes de récupération d'une configuration 2FA.
     *
     * Les codes reçus doivent déjà être hachés avec password_hash().
     */
    public function replaceForAuthentication(
        int $authenticationId,
        array $codeHashes
    ): void {
        if ($authenticationId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant de configuration 2FA invalide.'
            );
        }

        if ($codeHashes === []) {
            throw new InvalidArgumentException(
                'Au moins un code de récupération est obligatoire.'
            );
        }

        foreach ($codeHashes as $hash) {
            if (
                !is_string($hash) ||
                trim($hash) === '' ||
                strlen($hash) > 255
            ) {
                throw new InvalidArgumentException(
                    'Un hachage de code de récupération est invalide.'
                );
            }
        }

        if (count(array_unique($codeHashes)) !== count($codeHashes)) {
            throw new InvalidArgumentException(
                'Les hachages des codes doivent être uniques.'
            );
        }

        $this->beginTransaction();

        try {
            // Suppression de l'ancien lot de codes.
            $this->executeStatement(
                "
                    DELETE FROM codes_recuperation_2fa
                    WHERE id_authentification_2fa = :authenticationId
                ",
                ['authenticationId' => $authenticationId]
            );

            // Enregistrement du nouveau lot.
            $sql = "
                INSERT INTO codes_recuperation_2fa (
                    id_authentification_2fa,
                    code_hash
                )
                VALUES (
                    :authenticationId,
                    :codeHash
                )
            ";

            foreach ($codeHashes as $hash) {
                $this->executeStatement($sql, [
                    'authenticationId' => $authenticationId,
                    'codeHash' => $hash
                ]);
            }

            $this->commit();

        } catch (Throwable $exception) {
            $this->rollback();

            throw $exception;
        }
    }

    /**
     * Récupère les codes de récupération encore inutilisés.
     */
    public function findUnusedByAuthenticationId(
        int $authenticationId
    ): array {
        if ($authenticationId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant de configuration 2FA invalide.'
            );
        }

        $sql = "
            SELECT
                id_code_recuperation,
                id_authentification_2fa,
                code_hash,
                date_creation
            FROM codes_recuperation_2fa
            WHERE id_authentification_2fa = :authenticationId
              AND date_utilisation IS NULL
            ORDER BY id_code_recuperation ASC
        ";

        return $this->fetchAll($sql, [
            'authenticationId' => $authenticationId
        ]);
    }

    /**
     * Marque un code comme utilisé.
     *
     * La condition date_utilisation IS NULL empêche
     * la réutilisation du même code.
     */
    public function markAsUsed(int $recoveryCodeId): bool
    {
        if ($recoveryCodeId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant du code de récupération invalide.'
            );
        }

        $sql = "
            UPDATE codes_recuperation_2fa
            SET date_utilisation = CURRENT_TIMESTAMP
            WHERE id_code_recuperation = :recoveryCodeId
              AND date_utilisation IS NULL
        ";

        return $this->executeStatement($sql, [
            'recoveryCodeId' => $recoveryCodeId
        ]) === 1;
    }
}
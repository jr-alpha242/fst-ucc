<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Repositories;

use FstUcc\Backend\Core\BaseRepository;
use LogicException;

class AccountTokenRepository extends BaseRepository
{
    private const TYPES = [
        'ACTIVATION',
        'REINITIALISATION_MDP',
        'RECUPERATION_2FA'
    ];

    public function invalidatePreviousTokens(
        int $userId,
        string $tokenType,
        ?int $exceptTokenId = null
    ): void
    {
        $this->validateParameters($userId, $tokenType);

        $sql = "UPDATE jetons_compte
                SET date_invalidation = CURRENT_TIMESTAMP
                WHERE id_utilisateur = :userId
                  AND type_jeton = :tokenType
                  AND date_utilisation IS NULL
                  AND date_invalidation IS NULL";
        $parameters = ['userId' => $userId, 'tokenType' => $tokenType];

        if ($exceptTokenId !== null) {
            $sql .= ' AND id_jeton <> :exceptTokenId';
            $parameters['exceptTokenId'] = $exceptTokenId;
        }

        $this->executeStatement($sql, $parameters);
    }

    public function createToken(
        int $userId,
        string $tokenType,
        string $tokenHash,
        int $validHours
    ): int {
        $this->validateParameters($userId, $tokenType);

        if (
            !preg_match('/^[a-f0-9]{64}$/', $tokenHash)
            || $validHours < 1
            || $validHours > 168
        ) {
            throw new LogicException("Les paramètres du jeton sont invalides.");
        }

        $this->executeStatement(
            "INSERT INTO jetons_compte
                (id_utilisateur, type_jeton, empreinte_jeton, date_expiration)
             VALUES
                (:userId, :tokenType, :tokenHash,
                 DATE_ADD(CURRENT_TIMESTAMP, INTERVAL " . $validHours . " HOUR))",
            [
                'userId' => $userId,
                'tokenType' => $tokenType,
                'tokenHash' => $tokenHash
            ]
        );

        return (int) $this->lastInsertId();
    }

    public function invalidateToken(int $tokenId): bool
    {
        if ($tokenId <= 0) {
            throw new LogicException("L'identifiant du jeton est invalide.");
        }

        return $this->executeStatement(
            "UPDATE jetons_compte
             SET date_invalidation = CURRENT_TIMESTAMP
             WHERE id_jeton = :tokenId
               AND date_utilisation IS NULL
               AND date_invalidation IS NULL",
            ['tokenId' => $tokenId]
        ) === 1;
    }

    public function findValidTokenForUpdate(string $tokenHash, string $tokenType): ?array
    {
        $this->validateHashAndType($tokenHash, $tokenType);

        return $this->fetchOne(
            "SELECT id_jeton, id_utilisateur, type_jeton, date_expiration
             FROM jetons_compte
             WHERE empreinte_jeton = :tokenHash
               AND type_jeton = :tokenType
               AND date_utilisation IS NULL
               AND date_invalidation IS NULL
               AND date_expiration > CURRENT_TIMESTAMP
             LIMIT 1
             FOR UPDATE",
            ['tokenHash' => $tokenHash, 'tokenType' => $tokenType]
        );
    }

    public function markAsUsed(int $tokenId): bool
    {
        if ($tokenId <= 0) {
            throw new LogicException("L'identifiant du jeton est invalide.");
        }

        return $this->executeStatement(
            "UPDATE jetons_compte
             SET date_utilisation = CURRENT_TIMESTAMP
             WHERE id_jeton = :tokenId
               AND date_utilisation IS NULL
               AND date_invalidation IS NULL
               AND date_expiration > CURRENT_TIMESTAMP",
            ['tokenId' => $tokenId]
        ) === 1;
    }

    private function validateParameters(int $userId, string $tokenType): void
    {
        if ($userId <= 0 || !in_array($tokenType, self::TYPES, true)) {
            throw new LogicException("Les paramètres du jeton sont invalides.");
        }
    }

    private function validateHashAndType(string $tokenHash, string $tokenType): void
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $tokenHash)
            || !in_array($tokenType, self::TYPES, true)) {
            throw new LogicException("Le jeton ou son type est invalide.");
        }
    }
}

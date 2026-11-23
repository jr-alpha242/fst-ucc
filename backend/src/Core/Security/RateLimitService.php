<?php

namespace FstUcc\Backend\Core\Security;

use PDO;
use InvalidArgumentException;
use RuntimeException;

class RateLimitService
{
    private PDO $database;

    private string $secretKey;

    private const ACTIONS = [
        'CONNEXION',
        'VERIFICATION_2FA',
        'RECUPERATION_2FA',
        'ACTIVATION_COMPTE',
        'REINITIALISATION_MDP'
    ];

    private const TARGETS = [
        'IDENTIFIANT',
        'ADRESSE_IP',
        'UTILISATEUR'
    ];

    /**
     * Initialise le service avec PDO et la clé secrète.
     */
    public function __construct(PDO $database, string $secretKey)
    {
        if (!preg_match('/^[a-fA-F0-9]{64}$/', $secretKey)) {
            throw new RuntimeException(
                'La clé APP_RATE_LIMIT_KEY est invalide.'
            );
        }

        $this->database = $database;
        $this->secretKey = $secretKey;
    }

    /**
     * Vérifie si une cible est actuellement bloquée.
     */
    public function isBlocked(
        string $action,
        string $targetType,
        string $targetValue
    ): bool {
        $this->validateIdentity($action, $targetType, $targetValue);

        $fingerprint = $this->generateFingerprint($targetValue);

        $sql = "
            SELECT id_limite
            FROM limites_tentatives_authentification
            WHERE type_action = :action
              AND type_cible = :target
              AND empreinte_cible = :fingerprint
              AND bloque_jusqua IS NOT NULL
              AND bloque_jusqua > NOW()
            LIMIT 1
        ";

        $statement = $this->database->prepare($sql);

        $statement->execute([
            'action' => $action,
            'target' => $targetType,
            'fingerprint' => $fingerprint
        ]);

        return $statement->fetch(PDO::FETCH_ASSOC) !== false;
    }

    /**
     * Enregistre un échec et applique un blocage si nécessaire.
     *
     * $maxAttempts : nombre maximal d'échecs autorisés.
     * $windowSeconds : durée de la fenêtre de comptage.
     * $blockSeconds : durée du blocage.
     */
    public function recordFailure(
        string $action,
        string $targetType,
        string $targetValue,
        int $maxAttempts,
        int $windowSeconds,
        int $blockSeconds
    ): void {
        $this->validateIdentity($action, $targetType, $targetValue);

        if (
            $maxAttempts < 2 ||
            $windowSeconds <= 0 ||
            $blockSeconds <= 0
        ) {
            throw new InvalidArgumentException(
                'Les paramètres de limitation sont invalides.'
            );
        }

        $fingerprint = $this->generateFingerprint($targetValue);

        $sql = "
            INSERT INTO limites_tentatives_authentification (
                type_action,
                type_cible,
                empreinte_cible,
                nombre_echecs,
                debut_fenetre,
                derniere_tentative,
                bloque_jusqua
            )
            VALUES (
                :action,
                :target,
                :fingerprint,
                1,
                NOW(),
                NOW(),
                NULL
            )
            ON DUPLICATE KEY UPDATE

                bloque_jusqua = CASE

                    WHEN TIMESTAMPDIFF(
                        SECOND,
                        debut_fenetre,
                        NOW()
                    ) >= :window_for_block THEN

                        CASE
                            WHEN 1 >= :max_for_first_attempt THEN
                                DATE_ADD(
                                    NOW(),
                                    INTERVAL :block_for_first_attempt SECOND
                                )
                            ELSE NULL
                        END

                    WHEN nombre_echecs + 1 >= :max_for_increment THEN
                        DATE_ADD(
                            NOW(),
                            INTERVAL :block_for_increment SECOND
                        )

                    ELSE bloque_jusqua

                END,

                nombre_echecs = CASE
                    WHEN TIMESTAMPDIFF(
                        SECOND,
                        debut_fenetre,
                        NOW()
                    ) >= :window_for_count THEN 1
                    ELSE nombre_echecs + 1
                END,

                debut_fenetre = CASE
                    WHEN TIMESTAMPDIFF(
                        SECOND,
                        debut_fenetre,
                        NOW()
                    ) >= :window_for_start THEN NOW()
                    ELSE debut_fenetre
                END,

                derniere_tentative = NOW()
        ";

        $statement = $this->database->prepare($sql);

        $statement->execute([
            'action' => $action,
            'target' => $targetType,
            'fingerprint' => $fingerprint,

            'window_for_block' => $windowSeconds,
            'max_for_first_attempt' => $maxAttempts,
            'block_for_first_attempt' => $blockSeconds,

            'max_for_increment' => $maxAttempts,
            'block_for_increment' => $blockSeconds,

            'window_for_count' => $windowSeconds,
            'window_for_start' => $windowSeconds
        ]);
    }

    /**
     * Supprime le compteur d'échecs d'une cible.
     */
    public function reset(
        string $action,
        string $targetType,
        string $targetValue
    ): void {
        $this->validateIdentity($action, $targetType, $targetValue);

        $fingerprint = $this->generateFingerprint($targetValue);

        $sql = "
            DELETE FROM limites_tentatives_authentification
            WHERE type_action = :action
              AND type_cible = :target
              AND empreinte_cible = :fingerprint
        ";

        $statement = $this->database->prepare($sql);

        $statement->execute([
            'action' => $action,
            'target' => $targetType,
            'fingerprint' => $fingerprint
        ]);
    }

    /**
     * Vérifie les paramètres d'identification.
     */
    private function validateIdentity(
        string $action,
        string $targetType,
        string $targetValue
    ): void {
        if (!in_array($action, self::ACTIONS, true)) {
            throw new InvalidArgumentException(
                'Le type d’action est invalide.'
            );
        }

        if (!in_array($targetType, self::TARGETS, true)) {
            throw new InvalidArgumentException(
                'Le type de cible est invalide.'
            );
        }

        if (trim($targetValue) === '') {
            throw new InvalidArgumentException(
                'La valeur de la cible ne peut pas être vide.'
            );
        }
    }

    /**
     * Génère une empreinte HMAC-SHA256 de la cible.
     */
    private function generateFingerprint(string $value): string
    {
        return hash_hmac(
            'sha256',
            trim($value),
            $this->secretKey
        );
    }
}

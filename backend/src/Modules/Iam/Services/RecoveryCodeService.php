<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Services;

use FstUcc\Backend\Modules\Iam\Repositories\RecoveryCodeRepository;
use InvalidArgumentException;
use RuntimeException;

class RecoveryCodeService
{
    private const NUMBER_OF_CODES = 10;

    /**
     * Initialise le service avec son repository.
     */
    public function __construct(
        private readonly RecoveryCodeRepository $repository
    ) {
    }

    /**
     * Génère dix codes de récupération et enregistre leurs hachages.
     *
     * Les codes en clair sont retournés une seule fois
     * pour permettre à l'utilisateur de les sauvegarder.
     *
     * @return array<int, string>
     */
    public function generateForAuthentication(
        int $authenticationId
    ): array {
        if ($authenticationId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant de configuration 2FA invalide.'
            );
        }

        $codes = [];

        while (count($codes) < self::NUMBER_OF_CODES) {
            $randomPart = strtoupper(bin2hex(random_bytes(6)));

            $code = substr($randomPart, 0, 4)
                . '-'
                . substr($randomPart, 4, 4)
                . '-'
                . substr($randomPart, 8, 4);

            $codes[$code] = true;
        }

        $plainCodes = array_keys($codes);
        $codeHashes = [];

        foreach ($plainCodes as $code) {
            $hash = password_hash($code, PASSWORD_DEFAULT);

            if ($hash === false) {
                throw new RuntimeException(
                    'Impossible de hacher un code de récupération.'
                );
            }

            $codeHashes[] = $hash;
        }

        $this->repository->replaceForAuthentication(
            $authenticationId,
            $codeHashes
        );

        return $plainCodes;
    }

    /**
     * Vérifie un code et le consomme s'il est valide.
     *
     * Un code déjà utilisé ne peut plus être accepté.
     */
    public function verifyAndConsume(
        int $authenticationId,
        string $code
    ): bool {
        if ($authenticationId <= 0) {
            return false;
        }

        $code = strtoupper(trim($code));

        if (
            preg_match(
                '/\A[A-F0-9]{4}(?:-[A-F0-9]{4}){2}\z/',
                $code
            ) !== 1
        ) {
            return false;
        }

        $unusedCodes = $this->repository
            ->findUnusedByAuthenticationId($authenticationId);

        foreach ($unusedCodes as $recoveryCode) {
            if (!password_verify($code, $recoveryCode['code_hash'])) {
                continue;
            }

            return $this->repository->markAsUsed(
                (int) $recoveryCode['id_code_recuperation']
            );
        }

        return false;
    }
}
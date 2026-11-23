<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Services;

use FstUcc\Backend\Modules\Iam\Repositories\TotpRepository;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

class TwoFactorAuthService
{
    public function __construct(
        private readonly TotpService $totpService,
        private readonly TotpSecretEncryptionService $encryptionService,
        private readonly TotpRepository $totpRepository,
        private readonly RecoveryCodeService $recoveryCodeService
    ) {
    }

    /**
     * Démarre la configuration de la 2FA.
     *
     * @return array{secret: string, qr_code_data_uri: string}
     */
    public function beginSetup(
        int $userId,
        string $accountLabel
    ): array {
        if ($userId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant utilisateur invalide.'
            );
        }

        $existing = $this->totpRepository->findByUserId($userId);

        if ($existing !== null && (bool) $existing['est_active']) {
            throw new LogicException(
                'La double authentification est déjà activée.'
            );
        }

        $setup = $this->totpService->generateSetup($accountLabel);

        $this->totpRepository->savePendingSetup(
            $userId,
            $setup['secret_encrypted']
        );

        return [
            'secret' => $setup['secret'],
            'qr_code_data_uri' => $setup['qr_code_data_uri'],
        ];
    }

    /**
     * Confirme le premier code et active la 2FA.
     *
     * @return array<int, string> Codes de récupération à afficher une seule fois.
     */
    public function confirmSetup(
        int $userId,
        string $code
    ): array {
        if ($userId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant utilisateur invalide.'
            );
        }

        $configuration = $this->totpRepository->findByUserId($userId);

        if (
            $configuration === null ||
            (bool) $configuration['est_active']
        ) {
            throw new LogicException(
                'Aucune configuration 2FA en attente.'
            );
        }

        $secret = $this->encryptionService->decrypt(
            $configuration['secret_totp_chiffre']
        );

        if (!$this->totpService->verifyCode($secret, $code)) {
            throw new InvalidArgumentException(
                'Le code de vérification est incorrect.'
            );
        }

        if (!$this->totpRepository->activateByUserId($userId)) {
            throw new RuntimeException(
                'Impossible d’activer la double authentification.'
            );
        }

        $authenticationId = (int) $configuration[
            'id_authentification_2fa'
        ];

        return $this->recoveryCodeService
            ->generateForAuthentication($authenticationId);
    }

    /**
     * Vérifie un code TOTP ou un code de récupération à la connexion.
     */
    public function verifyLoginCode(
        int $userId,
        string $code
    ): bool {
        if ($userId <= 0 || trim($code) === '') {
            return false;
        }

        $configuration = $this->totpRepository->findByUserId($userId);

        if (
            $configuration === null ||
            !(bool) $configuration['est_active']
        ) {
            return false;
        }

        $secret = $this->encryptionService->decrypt(
            $configuration['secret_totp_chiffre']
        );

        if ($this->totpService->verifyCode($secret, trim($code))) {
            $this->totpRepository->updateLastUsed($userId);
            return true;
        }

        $authenticationId = (int) $configuration[
            'id_authentification_2fa'
        ];

        if (
            $this->recoveryCodeService->verifyAndConsume(
                $authenticationId,
                $code
            )
        ) {
            $this->totpRepository->updateLastUsed($userId);
            return true;
        }

        return false;
    }

    /**
     * Indique si la 2FA est activée pour un utilisateur.
     */
    /**
     * Renouvelle les codes de recuperation apres verification TOTP.
     *
     * Les anciens codes sont invalides des le remplacement du lot.
     *
     * @return array<int, string>
     */
    public function regenerateRecoveryCodes(
        int $userId,
        string $totpCode
    ): array {
        if ($userId <= 0) {
            throw new InvalidArgumentException(
                'Identifiant utilisateur invalide.'
            );
        }

        $configuration = $this->totpRepository->findByUserId($userId);

        if (
            $configuration === null ||
            !(bool) $configuration['est_active']
        ) {
            throw new LogicException(
                'La double authentification est inactive.'
            );
        }

        $secret = $this->encryptionService->decrypt(
            $configuration['secret_totp_chiffre']
        );

        if (!$this->totpService->verifyCode($secret, trim($totpCode))) {
            throw new InvalidArgumentException(
                'Le code TOTP est incorrect.'
            );
        }

        $authenticationId = (int) $configuration[
            'id_authentification_2fa'
        ];

        $newCodes = $this->recoveryCodeService
            ->generateForAuthentication($authenticationId);

        $this->totpRepository->updateLastUsed($userId);

        return $newCodes;
    }

    public function isEnabled(int $userId): bool
    {
        if ($userId <= 0) {
            return false;
        }

        $configuration = $this->totpRepository->findByUserId($userId);

        return $configuration !== null
            && (bool) $configuration['est_active'];
    }

}
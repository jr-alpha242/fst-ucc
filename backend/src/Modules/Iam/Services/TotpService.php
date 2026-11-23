<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Services;

use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use InvalidArgumentException;
use OTPHP\TOTP;

class TotpService
{
    private const ISSUER = 'FST-UCC';
    private const PERIOD = 30;
    private const DIGITS = 6;
    private const DIGEST = 'sha1';
    private const QR_CODE_SIZE = 300;

    public function __construct(
        private readonly TotpSecretEncryptionService $encryptionService
    ) {
    }

    /**
     * Génère les informations nécessaires à l'activation de la 2FA.
     *
     * Le secret chiffré est destiné à être enregistré en base de données.
     * Le secret lisible doit être présenté à l'utilisateur uniquement
     * pendant la configuration de son authentification.
     *
     * @return array{
     *     secret: string,
     *     secret_encrypted: string,
     *     qr_code_data_uri: string
     * }
     */
    public function generateSetup(string $accountLabel): array
    {
        $accountLabel = trim($accountLabel);

        if ($accountLabel === '') {
            throw new InvalidArgumentException(
                'L identifiant du compte est obligatoire.'
            );
        }

        $totp = TOTP::generate()
            ->withIssuer(self::ISSUER)
            ->withLabel($accountLabel)
            ->withPeriod(self::PERIOD)
            ->withDigits(self::DIGITS)
            ->withDigest(self::DIGEST);

        $secret = $totp->getSecret();

        $encryptedSecret = $this->encryptionService->encrypt($secret);

        $qrCode = new QrCode(
            data: $totp->getProvisioningUri(),
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: self::QR_CODE_SIZE,
            margin: 10
        );

        $writer = new PngWriter();

        $qrCodeResult = $writer->write($qrCode);

        return [
            'secret' => $secret,
            'secret_encrypted' => $encryptedSecret,
            'qr_code_data_uri' => $qrCodeResult->getDataUri(),
        ];
    }

    /**
     * Vérifie un code TOTP à six chiffres.
     *
     * La tolérance de 30 secondes permet de tenir compte
     * d'un léger décalage entre les horloges.
     */
    public function verifyCode(string $secret, string $code): bool
    {
        if (
            $secret === '' ||
            preg_match('/\A[0-9]{6}\z/', $code) !== 1
        ) {
            return false;
        }

        $totp = TOTP::createFromSecret($secret)
            ->withPeriod(self::PERIOD)
            ->withDigits(self::DIGITS)
            ->withDigest(self::DIGEST);

        return $totp->verify(
            $code,
            null,
            self::PERIOD - 1
        );
    }
}
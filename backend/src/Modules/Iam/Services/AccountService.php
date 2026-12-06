<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Services;

use FstUcc\Backend\Core\Mail\EmailService;
use FstUcc\Backend\Modules\Audit\Services\AuditService;
use FstUcc\Backend\Modules\Iam\Models\Role;
use FstUcc\Backend\Modules\Iam\Repositories\AccountTokenRepository;
use FstUcc\Backend\Modules\Iam\Repositories\TotpRepository;
use FstUcc\Backend\Modules\Iam\Repositories\UserRepository;
use FstUcc\Backend\Modules\Iam\Validators\CandidateRegistrationValidator;
use FstUcc\Backend\Modules\Iam\Validators\CandidateProfileMatcher;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

class AccountService
{
    private const ACTIVATION = 'ACTIVATION';
    private const RESET = 'REINITIALISATION_MDP';
    private const TWO_FACTOR_RECOVERY = 'RECUPERATION_2FA';

    private const BRAND_NAME = 'FST-UCC';
    private const BRAND_COLOR = '#17365D';
    private const ACCENT_COLOR = '#C5A253';

    public function __construct(
        private readonly PDO $database,
        private readonly UserRepository $users,
        private readonly AccountTokenRepository $tokens,
        private readonly EmailService $email,
        private readonly string $frontendUrl,
        private readonly AuditService $audit,
        private readonly TotpRepository $totpRepository,
        private readonly string $registrationChallengeKey
    ) {
        if (!filter_var($this->frontendUrl, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException(
                "APP_FRONTEND_URL est invalide."
            );
        }
        if (strlen($this->registrationChallengeKey) < 32) {
            throw new InvalidArgumentException(
                'La clé de vérification de l’inscription est invalide.'
            );
        }
    }

    public function requestCandidateRegistrationCode(string $emailAddress): string
    {
        $email = CandidateRegistrationValidator::validateEmailAddress($emailAddress);
        $challengeId = bin2hex(random_bytes(32));
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $challengeHash = hash_hmac(
            'sha256',
            $challengeId,
            $this->registrationChallengeKey
        );
        $emailHash = hash_hmac(
            'sha256',
            $email,
            $this->registrationChallengeKey
        );
        $codeHash = password_hash($code, PASSWORD_DEFAULT);

        if ($codeHash === false) {
            throw new RuntimeException(
                'Impossible de préparer le code de vérification.'
            );
        }

        $this->database->beginTransaction();
        try {
            $recent = $this->database->prepare(
                'SELECT challenge_hash
                 FROM candidate_registration_challenges
                 WHERE email_hash = :email_hash
                   AND consumed_at IS NULL
                   AND verified_at IS NULL
                   AND expires_at > CURRENT_TIMESTAMP
                   AND created_at >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 60 SECOND)
                 LIMIT 1
                 FOR UPDATE'
            );
            $recent->execute(['email_hash' => $emailHash]);
            $recentChallenge = $recent->fetch(PDO::FETCH_ASSOC);
            if (is_array($recentChallenge)) {
                $this->database->commit();
                return (string) $recentChallenge['challenge_hash'];
            }

            $invalidate = $this->database->prepare(
                'UPDATE candidate_registration_challenges
                 SET consumed_at = CURRENT_TIMESTAMP
                 WHERE email_hash = :email_hash AND consumed_at IS NULL'
            );
            $invalidate->execute(['email_hash' => $emailHash]);

            $insert = $this->database->prepare(
                'INSERT INTO candidate_registration_challenges
                    (challenge_hash, email_hash, code_hash, expires_at)
                 VALUES
                    (:challenge_hash, :email_hash, :code_hash,
                     DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 10 MINUTE))'
            );
            $insert->execute([
                'challenge_hash' => $challengeHash,
                'email_hash' => $emailHash,
                'code_hash' => $codeHash
            ]);
            $this->database->commit();
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }

        try {
            [$htmlContent, $textContent] = $this->buildCandidateVerificationEmail(
                $code
            );
            $this->email->send(
                $email,
                'Candidat',
                'Votre code de vérification FST-UCC',
                $htmlContent,
                $textContent
            );
        } catch (Throwable $exception) {
            $invalidate = $this->database->prepare(
                'UPDATE candidate_registration_challenges
                 SET consumed_at = CURRENT_TIMESTAMP
                 WHERE challenge_hash = :challenge_hash'
            );
            $invalidate->execute(['challenge_hash' => $challengeHash]);
            throw $exception;
        }

        return $challengeId;
    }

    public function verifyCandidateRegistrationCode(
        string $challengeId,
        string $code
    ): void {
        if (
            !preg_match('/^[a-f0-9]{64}$/', $challengeId)
            || !preg_match('/^[0-9]{6}$/', $code)
        ) {
            throw new InvalidArgumentException(
                'Le code est invalide ou expiré.'
            );
        }

        $challengeHash = hash_hmac(
            'sha256',
            $challengeId,
            $this->registrationChallengeKey
        );
        $this->database->beginTransaction();
        try {
            $statement = $this->database->prepare(
                'SELECT challenge_hash, code_hash, attempts, consumed_at, verified_at
                 FROM candidate_registration_challenges
                 WHERE challenge_hash IN (:direct_challenge_hash, :hashed_challenge_hash)
                   AND expires_at > CURRENT_TIMESTAMP
                 FOR UPDATE'
            );
            $statement->execute([
                'direct_challenge_hash' => $challengeId,
                'hashed_challenge_hash' => $challengeHash
            ]);
            $challenge = $statement->fetch(PDO::FETCH_ASSOC);
            if (
                !is_array($challenge)
                || $challenge['consumed_at'] !== null
                || $challenge['verified_at'] !== null
                || (int) $challenge['attempts'] >= 5
            ) {
                throw new InvalidArgumentException(
                    'Le code est invalide ou expiré.'
                );
            }
            $challengeHash = (string) $challenge['challenge_hash'];

            if (!password_verify($code, (string) $challenge['code_hash'])) {
                $attempts = (int) $challenge['attempts'] + 1;
                $update = $this->database->prepare(
                    'UPDATE candidate_registration_challenges
                     SET attempts = :attempts,
                         consumed_at = IF(:attempts_limit >= 5,
                                           CURRENT_TIMESTAMP, consumed_at)
                     WHERE challenge_hash = :challenge_hash'
                );
                $update->execute([
                    'attempts' => $attempts,
                    'attempts_limit' => $attempts,
                    'challenge_hash' => $challengeHash
                ]);
                $this->database->commit();
                throw new InvalidArgumentException(
                    'Le code est invalide ou expiré.'
                );
            }

            $update = $this->database->prepare(
                'UPDATE candidate_registration_challenges
                 SET verified_at = CURRENT_TIMESTAMP
                 WHERE challenge_hash = :challenge_hash'
            );
            $update->execute(['challenge_hash' => $challengeHash]);
            $this->database->commit();
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    public function resendActivation(string $emailAddress): bool
    {
        $user = $this->users->findByEmail(
            $this->normalizeEmail($emailAddress)
        );

        if (
            $user === null
            || $user->getStatutCompte() !== 'EN_ATTENTE_ACTIVATION'
            || $user->getEmail() === null
        ) {
            return false;
        }

        $recipientName = $this->findCandidateDisplayName((int) $user->getId())
            ?? $user->getIdentifiantConnexion();

        return $this->issueAndSend(
            (int) $user->getId(),
            self::ACTIVATION,
            $user->getEmail(),
            $recipientName,
            24,
            '🚀 Activez votre compte FST-UCC',
            'activation-compte',
            $user->getRole()
        );
    }

    public function requestPasswordReset(string $emailAddress): bool
    {
        $user = $this->users->findByEmail(
            $this->normalizeEmail($emailAddress)
        );

        if (
            $user === null
            || !$user->canLogin()
            || $user->getEmail() === null
        ) {
            return false;
        }

        $recipientName = $this->findCandidateDisplayName((int) $user->getId())
            ?? $user->getIdentifiantConnexion();

        return $this->issueAndSend(
            (int) $user->getId(),
            self::RESET,
            $user->getEmail(),
            $recipientName,
            1,
            'Réinitialisation de votre mot de passe FST-UCC',
            'reinitialiser-mot-de-passe',
            $user->getRole()
        );
    }

    public function activateAccount(
        string $rawToken,
        string $password
    ): void {
        $this->validatePassword($password);

        $this->consumeTokenAndChangeAccount(
            $rawToken,
            self::ACTIVATION,
            $password
        );
    }

    public function resetPassword(
        string $rawToken,
        string $password
    ): void {
        $this->validatePassword($password);

        $this->consumeTokenAndChangeAccount(
            $rawToken,
            self::RESET,
            $password
        );
    }

    public function requestTwoFactorRecovery(string $identifierOrEmail): bool
    {
        $value = trim($identifierOrEmail);
        $user = filter_var($value, FILTER_VALIDATE_EMAIL)
            ? $this->users->findByEmail(strtolower($value))
            : $this->users->findByIdentifiantConnexion($value);

        if (
            $user === null
            || !$user->canLogin()
            || $user->getEmail() === null
            || !Role::requiresTwoFactor($user->getRole())
        ) {
            return false;
        }

        $recipientName = $this->findCandidateDisplayName((int) $user->getId())
            ?? $user->getIdentifiantConnexion();

        $sent = $this->issueAndSend(
            (int) $user->getId(),
            self::TWO_FACTOR_RECOVERY,
            $user->getEmail(),
            $recipientName,
            1,
            'Récupération sécurisée de votre double authentification FST-UCC',
            'recuperation-2fa',
            $user->getRole()
        );

        $this->audit->record(
            (int) $user->getId(),
            'RECUPERATION_2FA',
            $sent
                ? 'DEMANDE_RECUPERATION_ENVOYEE'
                : 'ECHEC_DEMANDE_RECUPERATION',
            null,
            null,
            $sent
                ? 'Demande de récupération enregistrée.'
                : 'Échec du transport de récupération.'
        );

        return $sent;
    }

    public function validateTwoFactorRecovery(string $rawToken): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            throw new InvalidArgumentException(
                'Le lien de récupération est invalide ou expiré.'
            );
        }

        $token = $this->tokens->findValidTokenForUpdate(
            hash('sha256', $rawToken),
            self::TWO_FACTOR_RECOVERY
        );

        if ($token === null) {
            throw new InvalidArgumentException(
                'Le lien de récupération est invalide, expiré ou déjà utilisé.'
            );
        }

        $userId = (int) $token['id_utilisateur'];
        $user = $this->users->findById($userId);
        if (
            $user === null
            || !$user->canLogin()
            || !Role::requiresTwoFactor($user->getRole())
        ) {
            throw new InvalidArgumentException(
                'Le compte cible n’est pas éligible à la récupération 2FA.'
            );
        }

        return [
            'id_utilisateur' => $userId,
            'identifiant' => $user->getIdentifiantConnexion(),
            'role' => $user->getRole()
        ];
    }

    public function consumeTwoFactorRecovery(string $rawToken): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            throw new InvalidArgumentException(
                'Le lien de récupération est invalide ou expiré.'
            );
        }

        $this->database->beginTransaction();
        try {
            $token = $this->tokens->findValidTokenForUpdate(
                hash('sha256', $rawToken),
                self::TWO_FACTOR_RECOVERY
            );
            if ($token === null) {
                throw new InvalidArgumentException(
                    'Le lien de récupération est invalide, expiré ou déjà utilisé.'
                );
            }

            $userId = (int) $token['id_utilisateur'];
            $user = $this->users->findById($userId);
            if (
                $user === null
                || !$user->canLogin()
                || !Role::requiresTwoFactor($user->getRole())
            ) {
                throw new InvalidArgumentException(
                    'Le compte cible n’est pas éligible à la récupération 2FA.'
                );
            }

            if (!$this->tokens->markAsUsed((int) $token['id_jeton'])) {
                throw new InvalidArgumentException(
                    'Le lien de récupération a déjà été utilisé ou a expiré.'
                );
            }

            $this->tokens->invalidatePreviousTokens(
                $userId,
                self::TWO_FACTOR_RECOVERY
            );

            $this->totpRepository->invalidateForAutonomousRecovery($userId);
            $this->users->incrementAuthVersion($userId);

            $this->audit->record(
                $userId,
                'RECUPERATION_2FA',
                'RECUPERATION_CONFIRMEE',
                null,
                [
                    'id_utilisateur' => $userId,
                    'ancien_dispositif_invalide' => true,
                    'anciens_codes_invalides' => true,
                    'reenrollement_obligatoire' => true
                ],
                'Récupération validée. Nouvel enrôlement obligatoire.'
            );

            $this->database->commit();

            return [
                'id_utilisateur' => $userId,
                'identifiant' => $user->getIdentifiantConnexion(),
                'role' => $user->getRole()
            ];
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    public function registerCandidate(array $data): array
    {
        $data = CandidateRegistrationValidator::validate($data);
        $identifier = $data['identifiant_connexion'];
        $email = $data['email'];
        $password = $data['password'];
        $registrationChallenge = $data['email_verification_token'] ?? null;

        $this->validatePassword($password);

        if (
            !is_string($registrationChallenge)
            || !preg_match('/^[a-f0-9]{64}$/', $registrationChallenge)
        ) {
            throw new InvalidArgumentException(
                'Veuillez vérifier votre adresse e-mail avant de continuer.'
            );
        }

        $challengeHash = hash_hmac(
            'sha256',
            $registrationChallenge,
            $this->registrationChallengeKey
        );
        $emailHash = hash_hmac(
            'sha256',
            $email,
            $this->registrationChallengeKey
        );
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if ($passwordHash === false) {
            throw new RuntimeException(
                "Impossible de sécuriser le mot de passe."
            );
        }

        try {
            $this->database->beginTransaction();
            $challengeStatement = $this->database->prepare(
                'SELECT challenge_hash
                 FROM candidate_registration_challenges
                 WHERE challenge_hash = :challenge_hash
                   AND email_hash = :email_hash
                   AND verified_at IS NOT NULL
                   AND consumed_at IS NULL
                   AND expires_at > CURRENT_TIMESTAMP
                 FOR UPDATE'
            );
            $challengeStatement->execute([
                'challenge_hash' => $challengeHash,
                'email_hash' => $emailHash
            ]);
            if ($challengeStatement->fetchColumn() === false) {
                throw new InvalidArgumentException(
                    'Veuillez vérifier votre adresse e-mail avant de continuer.'
                );
            }

            if ($this->users->findByIdentifiantConnexion($identifier) !== null) {
                throw new InvalidArgumentException(
                    'Cet identifiant de connexion est déjà utilisé.'
                );
            }
            if ($this->users->findByEmail($email) !== null) {
                throw new InvalidArgumentException(
                    'Cette adresse e-mail est déjà utilisée.'
                );
            }

            $candidateStatement = $this->database->prepare(
                'SELECT id_candidat, id_utilisateur, nom, prenom, sexe, email,
                        telephone,
                        date_naissance, lieu_naissance, serie_bac,
                        serie_bac_equivalente, statut_scolaire
                 FROM candidats
                 WHERE LOWER(email) = :email
                 LIMIT 2
                 FOR UPDATE'
            );
            $candidateStatement->execute(['email' => $email]);
            $matchingEmailCandidates = $candidateStatement->fetchAll(PDO::FETCH_ASSOC);
            if (count($matchingEmailCandidates) > 1) {
                throw new RuntimeException(
                    'Plusieurs profils candidat utilisent cette adresse e-mail.'
                );
            }

            $existingCandidate = $matchingEmailCandidates[0] ?? null;
            $candidateId = null;
            if (is_array($existingCandidate)) {
                $candidateId = (int) $existingCandidate['id_candidat'];
                if (
                    $existingCandidate['id_utilisateur'] !== null
                    || !CandidateProfileMatcher::matches($existingCandidate, $data)
                ) {
                    throw new InvalidArgumentException(
                        'Les informations ne correspondent pas au profil candidat enregistré.'
                    );
                }
            }

            $userId = $this->users->createCandidateAccount(
                $identifier,
                $passwordHash,
                $email,
                [
                    'nom' => $data['nom'],
                    'prenom' => $data['prenom'],
                    'telephone' => isset($data['telephone']) && is_string($data['telephone'])
                        ? trim($data['telephone'])
                        : null,
                    'date_naissance' => $data['date_naissance'],
                    'lieu_naissance' => $data['lieu_naissance'],
                    'serie_bac' => $data['serie_bac'],
                    'serie_bac_equivalente' => $data['serie_bac_equivalente'],
                    'statut_scolaire' => $data['statut_scolaire'],
                    'sexe' => $data['sexe']
                ],
                $candidateId
            );

            $consumeChallenge = $this->database->prepare(
                'UPDATE candidate_registration_challenges
                 SET consumed_at = CURRENT_TIMESTAMP
                 WHERE challenge_hash = :challenge_hash
                   AND consumed_at IS NULL'
            );
            $consumeChallenge->execute(['challenge_hash' => $challengeHash]);
            if ($consumeChallenge->rowCount() !== 1) {
                throw new RuntimeException(
                    'La vérification de l’adresse e-mail a déjà été utilisée.'
                );
            }

            $this->audit->record(
                $userId,
                'COMPTE',
                $candidateId === null
                    ? 'INSCRIPTION_CANDIDAT'
                    : 'RATTACHEMENT_COMPTE_CANDIDAT',
                null,
                [
                    'id_utilisateur' => $userId,
                    'identifiant' => $identifier,
                    'email' => $email,
                    'id_candidat' => $candidateId,
                    'role' => 'CANDIDAT'
                ],
                $candidateId === null
                    ? 'Compte candidat créé.'
                    : 'Compte rattaché au profil candidat existant.'
            );

            $this->database->commit();

            return [
                'id_utilisateur' => $userId,
                'id_candidat' => $candidateId,
                'profil_rattache' => $candidateId !== null,
                'identifiant_connexion' => $identifier,
                'email' => $email,
                'role' => 'CANDIDAT'
            ];
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    public function searchBirthPlaces(string $search): array
    {
        $search = trim($search);
        if (mb_strlen($search) < 2) {
            return [];
        }

        $departments = [
            'Brazzaville',
            'Pointe-Noire',
            'Kouilou',
            'Niari',
            'Lékoumou',
            'Bouenza',
            'Pool',
            'Plateaux',
            'Cuvette',
            'Cuvette-Ouest',
            'Sangha',
            'Likouala'
        ];

        $escape = static fn(string $value): string => str_replace(
            ['!', '%', '_'],
            ['!!', '!%', '!_'],
            $value
        );
        $prefix = $escape($search) . '%';

        $statement = $this->database->prepare("
            SELECT DISTINCT lieu_naissance
            FROM candidats
            WHERE lieu_naissance LIKE :candidate_prefix ESCAPE '!'
            ORDER BY lieu_naissance
            LIMIT 20
        ");
        $statement->execute(['candidate_prefix' => $prefix]);
        $fromDatabase = $statement->fetchAll(PDO::FETCH_COLUMN);

        $matches = array_filter(
            $departments,
            static fn(string $place): bool =>
                mb_stripos($place, $search) === 0
        );

        $suggestions = array_values(array_unique(array_merge(
            $matches,
            array_filter($fromDatabase, 'is_string')
        )));

        return array_slice($suggestions, 0, 20);
    }

    private function issueAndSend(
        int $userId,
        string $type,
        string $recipient,
        string $recipientName,
        int $validHours,
        string $subject,
        string $frontendPath,
        string $role
    ): bool {
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);

        $tokenId = 0;
        $this->database->beginTransaction();

        try {
            $tokenId = $this->tokens->createToken(
                $userId,
                $type,
                $tokenHash,
                $validHours
            );

            $this->database->commit();
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }

            throw $exception;
        }

        $link = rtrim($this->frontendUrl, '/')
            . '/' . $frontendPath
            . '?token=' . rawurlencode($rawToken);

        $duration = $validHours === 1
            ? '1 heure'
            : $validHours . ' heures';

        $html = $this->buildEmailHtml(
            $type,
            $recipientName,
            $role,
            $link,
            $duration
        );

        $text = $this->buildEmailText(
            $type,
            $recipientName,
            $role,
            $link,
            $duration
        );

        try {
            $this->email->send(
                $recipient,
                $recipientName,
                $subject,
                $html,
                $text
            );
        } catch (Throwable $exception) {
            $this->invalidateFailedDeliveryToken($tokenId);
            error_log(
                'Échec de livraison du courrier FST-UCC. '
                . 'Aucun lien ni jeton n’a été enregistré. '
                . $exception->getMessage()
            );
            $this->audit->record(
                $userId,
                'COMPTE',
                $type === self::TWO_FACTOR_RECOVERY
                    ? 'ECHEC_DEMANDE_RECUPERATION_2FA'
                    : ($type === self::RESET
                        ? 'ECHEC_DEMANDE_REINITIALISATION_MOT_DE_PASSE'
                        : 'ECHEC_ENVOI_ACTIVATION_COMPTE'),
                null,
                null,
                'Échec du transport e-mail. Aucun lien utilisable n’est resté actif.'
            );
            return false;
        }

        $this->database->beginTransaction();
        try {
            $this->tokens->invalidatePreviousTokens(
                $userId,
                $type,
                $tokenId
            );
            $this->database->commit();
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            error_log(
                'Le nouveau courrier FST-UCC a été livré, mais les anciens '
                . 'jetons n’ont pas pu être invalidés : '
                . $exception->getMessage()
            );
            throw new RuntimeException(
                'Le lien a été envoyé, mais la sécurisation des anciens liens a échoué.',
                0,
                $exception
            );
        }

        $this->audit->record(
            $userId,
            'COMPTE',
            $type === self::TWO_FACTOR_RECOVERY
                ? 'LIEN_RECUPERATION_2FA_ENVOYE'
                : ($type === self::RESET
                    ? 'DEMANDE_REINITIALISATION_MOT_DE_PASSE'
                    : 'LIEN_ACTIVATION_ENVOYE'),
            null,
            null,
            'Lien sécurisé envoyé au titulaire du compte.'
        );

        return true;
    }

    private function invalidateFailedDeliveryToken(int $tokenId): void
    {
        if ($tokenId <= 0) {
            return;
        }

        try {
            $this->database->beginTransaction();
            $this->tokens->invalidateToken($tokenId);
            $this->database->commit();
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            error_log(
                'Impossible d’invalider le jeton dont le courrier n’a pas été livré : '
                . $exception->getMessage()
            );
        }
    }

    private function findCandidateDisplayName(int $userId): ?string
    {
        if ($userId <= 0) {
            return null;
        }

        $statement = $this->database->prepare(
            'SELECT nom, prenom
             FROM candidats
             WHERE id_utilisateur = :user_id
             LIMIT 1'
        );
        $statement->execute(['user_id' => $userId]);
        $candidate = $statement->fetch(\PDO::FETCH_ASSOC);

        if ($candidate === false) {
            return null;
        }

        $name = trim(
            (string) ($candidate['prenom'] ?? '')
            . ' '
            . (string) ($candidate['nom'] ?? '')
        );

        return $name !== '' ? $name : null;
    }

    private function buildEmailHtml(
        string $type,
        string $recipientName,
        string $role,
        string $link,
        string $duration
    ): string {
        $isRecovery = $type === self::TWO_FACTOR_RECOVERY;
        $isActivation = $type === self::ACTIVATION;

        if ($isRecovery) {
            $title = 'Récupération sécurisée de votre double authentification';
            $intro = 'Une demande de récupération de votre double authentification FST-UCC a été effectuée.';
            $instruction = 'Cliquez sur le bouton ci-dessous pour confirmer la récupération. Cette validation invalidera votre ancien dispositif 2FA et vous obligera à effectuer un nouvel enrôlement.';
            $button = 'Vérifier ma récupération';
            $security = 'Si vous n’êtes pas à l’origine de cette demande, ignorez ce message. Votre compte ne sera pas modifié.';
        } elseif ($isActivation) {
            $title = 'Bienvenue sur la plateforme FST-UCC !';
            $intro = 'Votre compte a été créé avec succès sur la plateforme de gestion des candidatures de la Faculté des Sciences et Techniques de l’Université Catholique du Congo.';
            $instruction = 'Pour finaliser la création de votre compte et accéder à votre espace de travail, veuillez cliquer sur le bouton ci-dessous.';
            $button = 'Activer mon compte';
            $security = 'Si vous n’êtes pas à l’origine de cette création de compte, vous pouvez ignorer ce message.';
        } else {
            $title = 'Réinitialisation de votre mot de passe';
            $intro = 'Une demande de réinitialisation du mot de passe de votre compte FST-UCC a été effectuée.';
            $instruction = 'Pour définir un nouveau mot de passe, veuillez cliquer sur le bouton ci-dessous.';
            $button = 'Réinitialiser mon mot de passe';
            $security = 'Si vous n’êtes pas à l’origine de cette demande, ignorez ce message.';
        }

        $safeName = htmlspecialchars(
            $recipientName,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $safeRole = htmlspecialchars(
            $this->getRoleLabel($role),
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $safeLink = htmlspecialchars(
            $link,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $safeTitle = htmlspecialchars(
            $title,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $safeDuration = htmlspecialchars(
            $duration,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $safeIntro = htmlspecialchars(
            $intro,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $safeInstruction = htmlspecialchars(
            $instruction,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $safeButton = htmlspecialchars(
            $button,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $safeSecurity = htmlspecialchars(
            $security,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );

        $safeBrandColor = self::BRAND_COLOR;
        $safeAccentColor = self::ACCENT_COLOR;

        return '<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="light">
<title>' . $safeTitle . '</title>
</head>
<body style="margin:0;padding:0;background-color:#f3f5f9;font-family:Arial,Helvetica,sans-serif;color:#263445;">

<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f3f5f9;padding:35px 12px;">
<tr>
<td align="center">

<table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:600px;background-color:#ffffff;border-radius:12px;overflow:hidden;">

<tr>
<td align="center" style="background-color:' . $safeBrandColor . ';padding:30px 20px;border-bottom:5px solid ' . $safeAccentColor . ';">

<div style="font-size:28px;font-weight:bold;letter-spacing:2px;color:#ffffff;">
FST-UCC
</div>

<div style="font-size:11px;letter-spacing:1.5px;color:#e5eaf2;margin-top:8px;">
FACULTÉ DES SCIENCES ET TECHNIQUES
</div>

<div style="font-size:12px;color:#ffffff;margin-top:5px;">
Plateforme de gestion des candidatures
</div>

</td>
</tr>

<tr>
<td style="padding:38px 35px 20px;">

<h1 style="margin:0 0 25px;text-align:center;font-size:25px;line-height:1.4;color:' . $safeBrandColor . ';">
' . $safeTitle . '
</h1>

<p style="font-size:15px;line-height:1.7;margin:0 0 15px;">
Bonjour <strong>' . $safeName . '</strong>,
</p>

<p style="font-size:14px;line-height:1.8;margin:0 0 15px;color:#4b5563;">
' . $safeIntro . '
</p>

<table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f6f8fb;border-left:4px solid ' . $safeAccentColor . ';margin:22px 0;">
<tr>
<td style="padding:15px 18px;">
<div style="font-size:12px;color:#64748b;margin-bottom:5px;">
VOTRE PROFIL
</div>
<div style="font-size:15px;font-weight:bold;color:' . $safeBrandColor . ';">
' . $safeRole . '
</div>
</td>
</tr>
</table>

<p style="font-size:14px;line-height:1.8;margin:0 0 25px;color:#4b5563;">
' . $safeInstruction . '
</p>

<table role="presentation" cellspacing="0" cellpadding="0" border="0" align="center" style="margin:0 auto 25px;">
<tr>
<td align="center" bgcolor="' . $safeBrandColor . '" style="border-radius:6px;">
<a href="' . $safeLink . '" target="_blank" style="display:inline-block;padding:16px 30px;color:#ffffff;text-decoration:none;font-size:14px;font-weight:bold;letter-spacing:0.3px;">
' . $safeButton . '
</a>
</td>
</tr>
</table>

<p style="text-align:center;font-size:12px;color:#64748b;line-height:1.7;margin:0 0 22px;">
Ce lien sécurisé est valable pendant <strong>' . $safeDuration . '</strong>.
</p>

<hr style="border:0;border-top:1px solid #e8edf3;margin:25px 0;">

<p style="font-size:12px;line-height:1.7;color:#64748b;margin:0 0 12px;">
<strong>Information de sécurité</strong><br>
' . $safeSecurity . '
</p>

<p style="font-size:12px;line-height:1.7;color:#64748b;margin:0;">
Si le bouton ne fonctionne pas, vous pouvez copier ce lien dans votre navigateur :
<br>
<a href="' . $safeLink . '" style="color:' . $safeBrandColor . ';word-break:break-all;">
' . $safeLink . '
</a>
</p>

</td>
</tr>

<tr>
<td align="center" style="background-color:#f6f8fb;padding:23px 20px;border-top:1px solid #e8edf3;">

<p style="font-size:13px;font-weight:bold;color:' . $safeBrandColor . ';margin:0 0 8px;">
FST-UCC
</p>

<p style="font-size:11px;line-height:1.6;color:#7b8794;margin:0 0 8px;">
Faculté des Sciences et Techniques<br>
Université Catholique du Congo
</p>

<p style="font-size:10px;color:#9aa3af;margin:0;">
Ce message est automatique. Merci de ne pas y répondre.
</p>

</td>
</tr>

</table>

</td>
</tr>
</table>

</body>
</html>';
    }

    private function buildEmailText(
        string $type,
        string $recipientName,
        string $role,
        string $link,
        string $duration
    ): string {
        if ($type === self::TWO_FACTOR_RECOVERY) {
            $title = 'Récupération sécurisée de votre double authentification FST-UCC';
            $instruction = 'Une demande de récupération a été effectuée. Ouvrez le lien ci-dessous pour confirmer la procédure.';
            $action = 'Vérifier ma récupération';
        } elseif ($type === self::ACTIVATION) {
            $title = 'Bienvenue sur la plateforme FST-UCC !';
            $instruction = 'Votre compte a été créé avec succès. Pour finaliser son activation, utilisez le lien ci-dessous :';
            $action = 'Activer mon compte';
        } else {
            $title = 'Réinitialisation de votre mot de passe FST-UCC';
            $instruction = 'Une demande de réinitialisation a été effectuée. Pour définir un nouveau mot de passe, utilisez le lien ci-dessous :';
            $action = 'Réinitialiser mon mot de passe';
        }

        return $title . "\n\n"
            . 'Bonjour ' . $recipientName . ",\n\n"
            . $instruction . "\n\n"
            . $action . " :\n"
            . $link . "\n\n"
            . 'Profil : ' . $this->getRoleLabel($role) . "\n"
            . 'Validité du lien : ' . $duration . "\n\n"
            . 'Si vous n’êtes pas à l’origine de cette demande, ignorez ce message.'
            . "\n\n"
            . "FST-UCC\n"
            . "Faculté des Sciences et Techniques\n"
            . "Université Catholique du Congo\n\n"
            . "Message automatique, merci de ne pas répondre.";
    }

    private function getRoleLabel(string $role): string
    {
        return match (strtoupper(trim($role))) {
            'ADMINISTRATEUR' => 'Administrateur',
            'DSI' => 'Direction des systèmes d’information',
            'SECRETAIRE_ACADEMIQUE' => 'Secrétaire académique',
            'MEMBRE_COMMISSION' => 'Membre de la commission',
            'CORRECTEUR' => 'Enseignant correcteur',
            'RESPONSABLE_FACULTE' => 'Responsable de faculté',
            'AGENT_CENTRE' => 'Agent de centre',
            'CANDIDAT' => 'Candidat',
            default => 'Utilisateur de la plateforme',
        };
    }

    private function consumeTokenAndChangeAccount(
        string $rawToken,
        string $type,
        string $password
    ): void {
        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            throw new InvalidArgumentException(
                "Le lien est invalide ou a expiré."
            );
        }

        $hash = hash('sha256', $rawToken);
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        if ($passwordHash === false) {
            throw new RuntimeException(
                "Impossible de sécuriser le mot de passe."
            );
        }

        $this->database->beginTransaction();

        try {
            $token = $this->tokens->findValidTokenForUpdate(
                $hash,
                $type
            );

            if ($token === null) {
                throw new InvalidArgumentException(
                    "Le lien est invalide, expiré ou déjà utilisé."
                );
            }

            $userId = (int) $token['id_utilisateur'];

            if ($type === self::ACTIVATION) {
                if (
                    !$this->users->updatePassword($userId, $passwordHash)
                    || !$this->users->activateAccount($userId)
                ) {
                    throw new InvalidArgumentException(
                        "Ce compte ne peut plus être activé."
                    );
                }
            } else {
                if (!$this->users->updatePassword($userId, $passwordHash)) {
                    throw new RuntimeException(
                        "La mise à jour du mot de passe a échoué."
                    );
                }
            }

            if (!$this->tokens->markAsUsed((int) $token['id_jeton'])) {
                throw new InvalidArgumentException(
                    "Le lien a déjà été utilisé ou a expiré."
                );
            }

            $this->tokens->invalidatePreviousTokens($userId, $type);

            if ($type === self::RESET) {
                $this->users->incrementAuthVersion($userId);
            }

            $this->audit->record(
                $userId,
                'COMPTE',
                $type === self::RESET
                    ? 'REINITIALISATION_MOT_DE_PASSE'
                    : 'ACTIVATION_COMPTE',
                null,
                ['id_utilisateur' => $userId],
                'Opération terminée.'
            );

            $this->database->commit();
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }

            throw $exception;
        }
    }

    private function validatePassword(string $password): void
    {
        if (strlen($password) < 12 || strlen($password) > 72) {
            throw new InvalidArgumentException(
                'Le mot de passe doit contenir entre 12 et 72 octets.'
            );
        }

        $categories = 0;
        if (preg_match('/[A-Z]/', $password) === 1) $categories++;
        if (preg_match('/[a-z]/', $password) === 1) $categories++;
        if (preg_match('/[0-9]/', $password) === 1) $categories++;
        if (preg_match('/[^A-Za-z0-9]/', $password) === 1) $categories++;

        if ($categories < 4) {
            throw new InvalidArgumentException(
                'Le mot de passe doit contenir une majuscule, une minuscule, un chiffre et un symbole.'
            );
        }
    }

    private function buildCandidateVerificationEmail(string $code): array
    {
        $safeCode = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
        $html = <<<HTML
<!doctype html>
<html lang="fr">
  <head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Vérification de votre adresse e-mail</title>
  </head>
  <body style="margin:0;padding:0;background:#f3f6fa;font-family:Arial,'Helvetica Neue',sans-serif;color:#203044;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;background:#f3f6fa;">
      <tr>
        <td align="center" style="padding:32px 16px;">
          <table role="presentation" width="600" cellspacing="0" cellpadding="0" style="max-width:600px;width:100%;border-collapse:collapse;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #dfe7ef;">
            <tr>
              <td style="padding:24px 32px;background:#17365d;color:#ffffff;">
                <div style="font-size:22px;font-weight:700;letter-spacing:.4px;">FST-UCC</div>
                <div style="margin-top:4px;font-size:13px;color:#dce7f5;">Faculté des Sciences et Techniques</div>
              </td>
            </tr>
            <tr>
              <td style="padding:32px;">
                <h1 style="margin:0 0 18px;font-size:24px;line-height:32px;color:#17365d;">Vérification de votre adresse e-mail</h1>
                <p style="margin:0 0 16px;font-size:15px;line-height:24px;">Bonjour,</p>
                <p style="margin:0 0 20px;font-size:15px;line-height:24px;">Dans le cadre de votre procédure de candidature à la Faculté des Sciences et Techniques de l’Université Catholique du Congo, veuillez confirmer votre adresse e-mail.</p>
                <p style="margin:0 0 10px;font-size:15px;line-height:24px;">Utilisez le code de vérification ci-dessous :</p>
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;margin:8px 0 20px;">
                  <tr>
                    <td align="center" style="padding:18px;background:#eef3f8;border:1px solid #cad7e5;border-radius:8px;">
                      <span style="font-size:32px;line-height:40px;font-weight:700;letter-spacing:8px;color:#17365d;">{$safeCode}</span>
                    </td>
                  </tr>
                </table>
                <p style="margin:0 0 12px;font-size:15px;line-height:24px;"><strong>Ce code est valable pendant 10 minutes.</strong></p>
                <p style="margin:0;font-size:14px;line-height:22px;color:#64748b;">Si vous n’êtes pas à l’origine de cette demande, vous pouvez simplement ignorer ce message.</p>
              </td>
            </tr>
            <tr>
              <td style="padding:20px 32px;background:#f7f9fc;border-top:1px solid #e5ebf2;font-size:13px;line-height:20px;color:#64748b;">
                Cordialement,<br>
                <strong style="color:#203044;">L’équipe de la plateforme de candidature FST-UCC</strong><br>
                Faculté des Sciences et Techniques — Université Catholique du Congo
              </td>
            </tr>
          </table>
        </td>
      </tr>
    </table>
  </body>
</html>
HTML;

        $text = "FST-UCC\n\nVérification de votre adresse e-mail\n\n"
            . "Bonjour,\n\n"
            . "Dans le cadre de votre procédure de candidature à la Faculté des Sciences et Techniques de l’Université Catholique du Congo, veuillez confirmer votre adresse e-mail.\n\n"
            . "Code de vérification : {$code}\n\n"
            . "Ce code est valable pendant 10 minutes.\n\n"
            . "Si vous n’êtes pas à l’origine de cette demande, vous pouvez simplement ignorer ce message.\n\n"
            . "Cordialement,\nL’équipe de la plateforme de candidature\n"
            . "Faculté des Sciences et Techniques — Université Catholique du Congo";

        return [$html, $text];
    }

    private function normalizeEmail(string $email): string
    {
        $email = strtolower(trim($email));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException(
                "L'adresse e-mail est invalide."
            );
        }

        return $email;
    }
}

<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Controllers;

use FstUcc\Backend\Core\Controller;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Core\Security\RateLimitService;
use FstUcc\Backend\Modules\Iam\Models\Role;
use FstUcc\Backend\Modules\Iam\Repositories\UserRepository;
use FstUcc\Backend\Modules\Iam\Repositories\RolePermissionRepository;
use FstUcc\Backend\Modules\Iam\Services\AuthService;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use FstUcc\Backend\Modules\Iam\Services\TwoFactorAuthService;
use FstUcc\Backend\Modules\Iam\Validators\AuthValidator;
use FstUcc\Backend\Modules\Audit\Services\AuditService;
use InvalidArgumentException;
use LogicException;
use Throwable;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly SessionManager $sessionManager,
        private readonly TwoFactorAuthService $twoFactorService,
        private readonly UserRepository $userRepository,
        private readonly RolePermissionRepository $rolePermissionRepository,
        private readonly RateLimitService $rateLimitService,
        private readonly AuditService $auditService
    ) {
        parent::__construct();
    }

    /**
     * Première étape : identifiant et mot de passe.
     */
    public function login(): void
    {
        $data = $this->request->getBody();
        $validator = new AuthValidator();

        if (!$validator->validateLogin($data)) {
            Response::error(
                'Les données de connexion sont invalides.',
                422,
                $validator->getErrors()
            );
        }

        $identifiant = $data['identifiant_connexion'] ?? null;
        $password = $data['password'] ?? null;

        if (!is_string($identifiant) || !is_string($password)) {
            Response::error(
                'Les données de connexion sont invalides.',
                422
            );
        }

        $identifiant = trim($identifiant);
        $clientIp = $this->request->getClientIp();

        // Vérification de la limite par identifiant.
        if ($this->rateLimitService->isBlocked(
            'CONNEXION',
            'IDENTIFIANT',
            $identifiant
        )) {
            $this->recordAuthEvent(
                null,
                'CONNEXION_REFUSEE',
                'Limite de tentatives atteinte.',
                $identifiant
            );
            Response::error(
                'Trop de tentatives de connexion. Réessayez ultérieurement.',
                429
            );
        }

        // Vérification de la limite par adresse IP.
        if (
            $clientIp !== null &&
            $this->rateLimitService->isBlocked(
                'CONNEXION',
                'ADRESSE_IP',
                $clientIp
            )
        ) {
            $this->recordAuthEvent(
                null,
                'CONNEXION_REFUSEE',
                'Limite de tentatives depuis cette adresse atteinte.',
                $identifiant
            );
            Response::error(
                'Trop de tentatives de connexion depuis cette adresse. Réessayez ultérieurement.',
                429
            );
        }

        $user = $this->authService->authenticate(
            $identifiant,
            $password
        );

        // Identifiant ou mot de passe incorrect.
        if ($user === null) {
            $this->recordAuthEvent(
                null,
                'CONNEXION_REFUSEE',
                'Identifiant ou mot de passe invalide, ou compte indisponible.',
                $identifiant
            );
            $this->rateLimitService->recordFailure(
                'CONNEXION',
                'IDENTIFIANT',
                $identifiant,
                5,
                900,
                900
            );

            if ($clientIp !== null) {
                $this->rateLimitService->recordFailure(
                    'CONNEXION',
                    'ADRESSE_IP',
                    $clientIp,
                    30,
                    900,
                    900
                );
            }

            Response::error(
                'Identifiant ou mot de passe incorrect, ou compte indisponible.',
                401
            );
        }

        // Le mot de passe est correct : réinitialisation des compteurs.
        $this->rateLimitService->reset(
            'CONNEXION',
            'IDENTIFIANT',
            $identifiant
        );

        if ($clientIp !== null) {
            $this->rateLimitService->reset(
                'CONNEXION',
                'ADRESSE_IP',
                $clientIp
            );
        }

        // Les comptes du personnel doivent effectuer la vérification 2FA.
        if (Role::requiresTwoFactor($user->getRole())) {
            $enabled = $this->twoFactorService->isEnabled(
                (int) $user->getId()
            );

            $this->sessionManager->beginTwoFactorChallenge(
                $user,
                !$enabled
            );
            $this->recordAuthEvent(
                (int) $user->getId(),
                'CONNEXION_MDP_ACCEPTE',
                'Deuxième facteur requis.'
            );

            Response::success(
                $enabled
                    ? 'Mot de passe accepté. Vérifiez votre deuxième facteur.'
                    : 'Mot de passe accepté. La configuration 2FA est obligatoire.',
                [
                    'next_step' => $enabled
                        ? 'TWO_FACTOR_VERIFICATION'
                        : 'TWO_FACTOR_SETUP'
                ],
                202
            );
        }

        // Connexion directe pour les comptes ne nécessitant pas la 2FA.
        $this->recordAuthEvent(
            (int) $user->getId(),
            'CONNEXION_REUSSIE',
            'Authentification réussie.'
        );
        $this->sessionManager->login($user);

        Response::success(
            'Connexion réussie.',
            [
                'user' => $this->presentUser($user)
            ]
        );
    }

    /**
     * Génération du secret et du QR code pour l'enrôlement 2FA.
     */
    public function beginTwoFactorSetup(): void
    {
        $pending = $this->requirePendingChallenge();

        if (!$pending['setup_required']) {
            Response::error(
                'La configuration 2FA n’est pas nécessaire pour ce compte.',
                409
            );
        }

        try {
            $setup = $this->twoFactorService->beginSetup(
                (int) $pending['id'],
                (string) $pending['identifiant']
            );
            $this->recordAuthEvent(
                (int) $pending['id'],
                'CONFIGURATION_2FA_DEMANDEE',
                'Configuration 2FA démarrée.'
            );

            Response::success(
                'Scannez le QR code avec votre application d’authentification.',
                $setup
            );
        } catch (LogicException $exception) {
            Response::error($exception->getMessage(), 409);
        }
    }

    /**
     * Confirmation du premier code après enrôlement.
     */
    public function confirmTwoFactorSetup(): void
    {
        $pending = $this->requirePendingChallenge();

        if (!$pending['setup_required']) {
            Response::error(
                'Aucun enrôlement 2FA en attente.',
                409
            );
        }

        $userId = (int) $pending['id'];
        $targetValue = (string) $userId;

        // Vérification du blocage avant la validation du code.
        if ($this->rateLimitService->isBlocked(
            'VERIFICATION_2FA',
            'UTILISATEUR',
            $targetValue
        )) {
            Response::error(
                'Trop de codes 2FA incorrects. Réessayez ultérieurement.',
                429
            );
        }

        $code = $this->request->input('code');

        if (!is_string($code) || trim($code) === '') {
            Response::error(
                'Le code de vérification est obligatoire.',
                422
            );
        }

        try {
            $recoveryCodes = $this->twoFactorService->confirmSetup(
                $userId,
                trim($code)
            );

            // La confirmation a réussi : réinitialisation du compteur.
            $this->rateLimitService->reset(
                'VERIFICATION_2FA',
                'UTILISATEUR',
                $targetValue
            );

            $user = $this->userRepository->findById($userId);

            if ($user === null || !$user->canLogin()) {
                $this->sessionManager->logout();

                Response::error(
                    'Compte utilisateur indisponible.',
                    401
                );
            }

            $this->recordAuthEvent(
                $userId,
                'CONFIGURATION_2FA_REUSSIE',
                'Double authentification configurée.'
            );
            $this->sessionManager->completeTwoFactorLogin($user);

            Response::success(
                'Double authentification activée. Connexion réussie.',
                [
                    'user' => $this->presentUser($user),
                    'recovery_codes' => $recoveryCodes
                ]
            );
        } catch (InvalidArgumentException $exception) {
            $this->recordAuthEvent(
                $userId,
                'CONFIGURATION_2FA_REFUSEE',
                'Code de configuration 2FA invalide.'
            );
            $this->rateLimitService->recordFailure(
                'VERIFICATION_2FA',
                'UTILISATEUR',
                $targetValue,
                5,
                300,
                300
            );

            Response::error(
                $exception->getMessage(),
                422
            );
        } catch (LogicException $exception) {
            Response::error(
                $exception->getMessage(),
                409
            );
        }
    }

    /**
     * Deuxième étape de connexion : TOTP ou code de récupération.
     */
    public function verifyTwoFactor(): void
    {
        $pending = $this->requirePendingChallenge();

        if ($pending['setup_required']) {
            Response::error(
                'Vous devez d’abord configurer la double authentification.',
                409
            );
        }

        $userId = (int) $pending['id'];
        $targetValue = (string) $userId;

        // Vérification du blocage avant la validation du code.
        if ($this->rateLimitService->isBlocked(
            'VERIFICATION_2FA',
            'UTILISATEUR',
            $targetValue
        )) {
            Response::error(
                'Trop de codes 2FA incorrects. Réessayez ultérieurement.',
                429
            );
        }

        $code = $this->request->input('code');

        if (!is_string($code) || trim($code) === '') {
            Response::error(
                'Le code de vérification est obligatoire.',
                422
            );
        }

        // Vérification du code TOTP ou du code de récupération.
        if (!$this->twoFactorService->verifyLoginCode(
            $userId,
            trim($code)
        )) {
            $this->recordAuthEvent(
                $userId,
                'VERIFICATION_2FA_REFUSEE',
                'Code 2FA invalide.'
            );
            $this->rateLimitService->recordFailure(
                'VERIFICATION_2FA',
                'UTILISATEUR',
                $targetValue,
                5,
                300,
                300
            );

            Response::error(
                'Code de vérification incorrect.',
                401
            );
        }

        // Vérification réussie : suppression du compteur d'échecs.
        $this->rateLimitService->reset(
            'VERIFICATION_2FA',
            'UTILISATEUR',
            $targetValue
        );

        $user = $this->userRepository->findById($userId);

        if ($user === null || !$user->canLogin()) {
            $this->sessionManager->logout();

            Response::error(
                'Compte utilisateur indisponible.',
                401
            );
        }

        $this->recordAuthEvent(
            $userId,
            'CONNEXION_2FA_REUSSIE',
            'Vérification 2FA réussie.'
        );
        $this->sessionManager->completeTwoFactorLogin($user);

        Response::success(
            'Connexion réussie après vérification 2FA.',
            [
                'user' => $this->presentUser($user)
            ]
        );
    }

    /**
     * Renouvelle les codes de récupération du compte connecté.
     */
    public function regenerateRecoveryCodes(): void
    {
        $sessionUser = $this->sessionManager->getUser();

        if ($sessionUser === null) {
            Response::error(
                'Authentification requise.',
                401
            );
        }

        $userId = (int) ($sessionUser['id'] ?? 0);
        $sessionRole = (string) ($sessionUser['role'] ?? '');

        if ($userId <= 0 || !Role::requiresTwoFactor($sessionRole)) {
            Response::error(
                'Cette opération est réservée aux comptes protégés par 2FA.',
                403
            );
        }

        $user = $this->userRepository->findById($userId);

        if (
            $user === null ||
            !$user->canLogin() ||
            $user->getRole() !== $sessionRole
        ) {
            $this->sessionManager->logout();

            Response::error(
                'Compte utilisateur indisponible. Reconnectez-vous.',
                401
            );
        }

        $targetValue = (string) $userId;

        // Vérification de la limite de renouvellement.
        if ($this->rateLimitService->isBlocked(
            'RECUPERATION_2FA',
            'UTILISATEUR',
            $targetValue
        )) {
            Response::error(
                'Trop de tentatives de renouvellement. Réessayez ultérieurement.',
                429
            );
        }

        $code = $this->request->input('code');

        if (!is_string($code) || trim($code) === '') {
            Response::error(
                'Le code TOTP est obligatoire.',
                422
            );
        }

        try {
            $recoveryCodes = $this->twoFactorService
                ->regenerateRecoveryCodes(
                    $userId,
                    trim($code)
                );
            $this->recordAuthEvent(
                $userId,
                'CODES_RECUPERATION_RENOUVELES',
                'Codes de récupération renouvelés.'
            );

            // Renouvellement réussi : réinitialisation du compteur.
            $this->rateLimitService->reset(
                'RECUPERATION_2FA',
                'UTILISATEUR',
                $targetValue
            );

            Response::success(
                'Les codes de récupération ont été renouvelés.',
                [
                    'recovery_codes' => $recoveryCodes
                ]
            );
        } catch (InvalidArgumentException $exception) {
            $this->recordAuthEvent(
                $userId,
                'RENOUVELLEMENT_CODES_REFUSE',
                'Code 2FA de confirmation invalide.'
            );
            $this->rateLimitService->recordFailure(
                'RECUPERATION_2FA',
                'UTILISATEUR',
                $targetValue,
                5,
                900,
                900
            );

            Response::error(
                $exception->getMessage(),
                401
            );
        } catch (LogicException $exception) {
            Response::error(
                $exception->getMessage(),
                409
            );
        }
    }


    /**
     * Retourne les informations de l'utilisateur connecté.
     */
    public function me(): void
    {
        $user = $this->sessionManager->getUser();

        if ($user === null) {
            Response::error(
                'Authentification requise.',
                401
            );
        }

        $userId = (int) ($user['id'] ?? 0);
        $current = $this->userRepository->findById($userId);
        if ($current === null) {
            $this->sessionManager->logout();
            Response::error('Compte utilisateur indisponible.', 401);
        }

        Response::success(
            'Utilisateur connecté.',
            ['user' => $this->presentUser($current)]
        );
    }

    /**
     * Déconnexion de l'utilisateur.
     */
    public function logout(): void
    {
        $user = $this->sessionManager->getUser();
        try {
            $this->recordAuthEvent(
                isset($user['id']) ? (int) $user['id'] : null,
                'DECONNEXION',
                'Session déconnectée.',
                $user === null ? 'ANONYME' : null
            );
        } catch (Throwable $exception) {
            error_log(
                'Logout audit persistence failed ('
                . get_class($exception)
                . ').'
            );
        } finally {
            $this->sessionManager->logout();
        }

        Response::success(
            'Déconnexion réussie.'
        );
    }

    /**
     * Vérifie l'existence d'une authentification 2FA en attente.
     */
    private function requirePendingChallenge(): array
    {
        $pending = $this->sessionManager->getPendingTwoFactorUser();

        if ($pending === null) {
            Response::error(
                'Aucune vérification 2FA en attente ou délai expiré. Reconnectez-vous.',
                401
            );
        }

        return $pending;
    }

    private function presentUser(\FstUcc\Backend\Modules\Iam\Models\User $user): array
    {
        $roles = $this->rolePermissionRepository->listUserRoles(
            (int) $user->getId()
        );
        if ($roles === []) {
            $roles = [[
                'role_code' => $user->getRole(),
                'libelle' => Role::getLabel($user->getRole()),
                'est_principal' => 1
            ]];
        }

        return [
            'id' => $user->getId(),
            'identifiant' => $user->getIdentifiantConnexion(),
            'role' => $user->getRole(),
            'roles' => $roles,
            'permissions' => $this->rolePermissionRepository->permissionsForUser(
                (int) $user->getId()
            ),
            'id_centre' => $user->getIdCentre()
        ];
    }

    private function recordAuthEvent(
        ?int $actorId,
        string $action,
        string $result,
        ?string $actorLabel = null
    ): void {
        $this->auditService->record(
            $actorId,
            'AUTHENTIFICATION',
            $action,
            null,
            null,
            $result,
            $this->request->getClientIp(),
            null,
            'AUTH',
            $actorLabel
        );
    }
}

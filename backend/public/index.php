<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Bootstrap\AppBootstrap;
use FstUcc\Backend\Config\Database;
use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Core\Router;
use FstUcc\Backend\Core\Security\RateLimitService;
use FstUcc\Backend\Core\Mail\EmailService;

// IAM - Controllers
use FstUcc\Backend\Modules\Iam\Controllers\AuthController;
use FstUcc\Backend\Modules\Iam\Controllers\AccountController;
use FstUcc\Backend\Modules\Iam\Controllers\StaffAccountController;
use FstUcc\Backend\Modules\Iam\Controllers\RolePermissionController;
use FstUcc\Backend\Modules\Iam\Controllers\IamDashboardController;

// IAM - Repositories
use FstUcc\Backend\Modules\Iam\Repositories\RecoveryCodeRepository;
use FstUcc\Backend\Modules\Iam\Repositories\TotpRepository;
use FstUcc\Backend\Modules\Iam\Repositories\UserRepository;
use FstUcc\Backend\Modules\Iam\Repositories\AccountTokenRepository;
use FstUcc\Backend\Modules\Iam\Repositories\RolePermissionRepository;

// IAM - Services
use FstUcc\Backend\Modules\Iam\Services\AuthService;
use FstUcc\Backend\Modules\Iam\Services\RecoveryCodeService;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use FstUcc\Backend\Modules\Iam\Services\TotpSecretEncryptionService;
use FstUcc\Backend\Modules\Iam\Services\TotpService;
use FstUcc\Backend\Modules\Iam\Services\TwoFactorAuthService;
use FstUcc\Backend\Modules\Iam\Services\AccountService;
use FstUcc\Backend\Modules\Iam\Services\StaffAccountService;
use FstUcc\Backend\Modules\Iam\Services\AccessPolicy;
use FstUcc\Backend\Modules\Iam\Services\RolePermissionService;
use FstUcc\Backend\Modules\Iam\Services\IamDashboardService;
use FstUcc\Backend\Modules\Iam\Models\Role;

// Candidature - Controllers
use FstUcc\Backend\Modules\Candidature\Controllers\CandidatureController;
use FstUcc\Backend\Modules\Candidature\Controllers\PieceJustificativeController;
use FstUcc\Backend\Modules\Candidature\Controllers\ConsultationCandidatureController;
use FstUcc\Backend\Modules\Candidature\Controllers\ProfilCandidatController;
use FstUcc\Backend\Modules\Candidature\Controllers\AgentCentreController;

// Candidature - Repositories
use FstUcc\Backend\Modules\Candidature\Repositories\CandidatureRepository;
use FstUcc\Backend\Modules\Candidature\Repositories\PieceJustificativeRepository;
use FstUcc\Backend\Modules\Candidature\Repositories\ConsultationCandidatureRepository;
use FstUcc\Backend\Modules\Candidature\Repositories\ProfilCandidatRepository;
use FstUcc\Backend\Modules\Candidature\Repositories\AgentCentreRepository;

// Candidature - Services
use FstUcc\Backend\Modules\Candidature\Services\CandidatureService;
use FstUcc\Backend\Modules\Candidature\Services\PieceJustificativeService;
use FstUcc\Backend\Modules\Candidature\Services\ConsultationCandidatureService;
use FstUcc\Backend\Modules\Candidature\Services\ProfilCandidatService;
use FstUcc\Backend\Modules\Candidature\Services\AgentCentreService;

// Audit - Repositories et Services
use FstUcc\Backend\Modules\Audit\Repositories\AuditRepository;
use FstUcc\Backend\Modules\Audit\Services\AuditService;
use FstUcc\Backend\Modules\Audit\Controllers\AuditController;

// Workflow - Repositories et Services
use FstUcc\Backend\Modules\Workflow\Repositories\WorkflowRepository;
use FstUcc\Backend\Modules\Workflow\Services\WorkflowService;

AppBootstrap::boot();

try {

    // =====================================================
    // 1. CONNEXION À LA BASE DE DONNÉES MÉTIER
    // =====================================================

    $database = Database::getMetierConnection();


    // =====================================================
    // 2. REPOSITORIES IAM
    // =====================================================

    $userRepository = new UserRepository($database);

    $totpRepository = new TotpRepository($database);

    $recoveryCodeRepository = new RecoveryCodeRepository($database);

    $accountTokenRepository = new AccountTokenRepository($database);
    $rolePermissionRepository = new RolePermissionRepository($database);


    // =====================================================
    // 3. CHIFFREMENT 2FA
    // =====================================================

    $encryptionKey = $_ENV['APP_2FA_ENCRYPTION_KEY'] ?? '';

    if (!is_string($encryptionKey) || trim($encryptionKey) === '') {
        throw new RuntimeException(
            'La clé de chiffrement 2FA est absente de la configuration.'
        );
    }

    $encryptionService = new TotpSecretEncryptionService(
        $encryptionKey
    );


    // =====================================================
    // 4. SERVICES 2FA
    // =====================================================

    $totpService = new TotpService($encryptionService);

    $recoveryCodeService = new RecoveryCodeService(
        $recoveryCodeRepository
    );

    $twoFactorService = new TwoFactorAuthService(
        $totpService,
        $encryptionService,
        $totpRepository,
        $recoveryCodeService
    );


    // =====================================================
    // 5. GESTION DES SESSIONS
    // =====================================================

    $sessionManager = new SessionManager();


    // =====================================================
    // 6. AUTHENTIFICATION
    // =====================================================

    $authService = new AuthService($userRepository);


    // =====================================================
    // 7. RATE LIMIT
    // =====================================================

    $rateLimitKey = $_ENV['APP_RATE_LIMIT_KEY'] ?? '';

    if (!is_string($rateLimitKey) || trim($rateLimitKey) === '') {
        throw new RuntimeException(
            'La clé APP_RATE_LIMIT_KEY est absente de la configuration.'
        );
    }

    $rateLimitService = new RateLimitService(
        $database,
        $rateLimitKey
    );


    // =====================================================
    // 8. SERVICE EMAIL
    // =====================================================

    $emailService = new EmailService(
        $_ENV['BREVO_API_KEY'] ?? '',
        $_ENV['BREVO_SENDER_EMAIL'] ?? '',
        $_ENV['BREVO_SENDER_NAME'] ?? 'FST-UCC',
        $_ENV['APP_MAIL_PROVIDER'] ?? 'brevo',
        $_ENV['MAILPIT_BASE_URL'] ?? 'http://127.0.0.1:8025'
    );

    $auditRepository = new AuditRepository($database);
    $auditService = new AuditService($auditRepository);

    // =====================================================
    // 9. ACTIVATION ET RÉINITIALISATION DES COMPTES
    // =====================================================

    $frontendUrl = $_ENV['APP_FRONTEND_URL'] ?? '';

    $accountService = new AccountService(
        $database,
        $userRepository,
        $accountTokenRepository,
        $emailService,
        $frontendUrl,
        $auditService,
        $totpRepository
    );


    // =====================================================
    // 10. COMPTES DU PERSONNEL
    // =====================================================

    $staffAccountService = new StaffAccountService(
        $database,
        $userRepository,
        $accountService,
        $rolePermissionRepository
    );


    // =====================================================
    // 11. MODULE AUDIT
    // =====================================================

    $rolePermissionService = new RolePermissionService(
        $database,
        $rolePermissionRepository,
        $userRepository,
        $auditService
    );
    $dashboardService = new IamDashboardService($database);

    $auditController = new AuditController(
        $auditService,
        $sessionManager
    );
    $rolePermissionController = new RolePermissionController(
        $rolePermissionService,
        $sessionManager
    );
    $dashboardController = new IamDashboardController($dashboardService);


    // =====================================================
    // 12. MODULE WORKFLOW
    // =====================================================

    $workflowRepository = new WorkflowRepository($database);

    $workflowService = new WorkflowService(
        $database,
        $workflowRepository,
        $auditService
    );


    // =====================================================
    // 13. STOCKAGE DES PIÈCES JUSTIFICATIVES
    // =====================================================

    $documentsDirectory = dirname(__DIR__, 2)
        . DIRECTORY_SEPARATOR
        . 'docs';

    if (!is_dir($documentsDirectory)) {
        throw new RuntimeException(
            'Le dossier central de stockage des documents est introuvable.'
        );
    }

    $pieceJustificativeRepository = new PieceJustificativeRepository(
        $database
    );

    $pieceJustificativeService = new PieceJustificativeService(
        $pieceJustificativeRepository,
        $documentsDirectory,
        $database,
        $workflowService,
        $auditService
    );

    $pieceJustificativeController = new PieceJustificativeController(
        $pieceJustificativeService,
        $sessionManager
    );


    // =====================================================
    // 14. MODULE CANDIDATURE
    // =====================================================

    $candidatureRepository = new CandidatureRepository($database);

    $candidatureService = new CandidatureService(
        $candidatureRepository,
        $database,
        $workflowService
    );

    $candidatureController = new CandidatureController(
        new Request(),
        $candidatureService,
        $sessionManager
    );


    // =====================================================
    // 15. ENREGISTREMENT PHYSIQUE PAR UN AGENT DE CENTRE
    // =====================================================

    $agentCentreRepository = new AgentCentreRepository($database);

    $agentCentreService = new AgentCentreService(
        $database,
        $agentCentreRepository,
        $workflowService
    );

    $agentCentreController = new AgentCentreController(
        new Request(),
        $agentCentreService,
        $sessionManager
    );


    // =====================================================
    // 16. CONSULTATION DES CANDIDATURES ET DES PIÈCES
    // =====================================================

    $consultationRepository = new ConsultationCandidatureRepository(
        $database
    );

    $consultationService = new ConsultationCandidatureService(
        $consultationRepository
    );

    $consultationController = new ConsultationCandidatureController(
        $consultationService,
        $sessionManager,
        $documentsDirectory,
        $auditService
    );


    // =====================================================
    // 17. PROFIL DU CANDIDAT
    // =====================================================

    $profilCandidatRepository = new ProfilCandidatRepository(
        $database
    );

    $profilCandidatService = new ProfilCandidatService(
        $profilCandidatRepository
    );

    $profilCandidatController = new ProfilCandidatController(
        new Request(),
        $profilCandidatService,
        $sessionManager,
        $auditService
    );


    // =====================================================
    // 18. CONTRÔLEURS IAM
    // =====================================================

    $authController = new AuthController(
        $authService,
        $sessionManager,
        $twoFactorService,
        $userRepository,
        $rolePermissionRepository,
        $rateLimitService,
        $auditService
    );

    $accountController = new AccountController(
        $accountService,
        $rateLimitService
    );

    $staffAccountController = new StaffAccountController(
        $staffAccountService,
        $sessionManager
    );


    // =====================================================
    // 19. ROUTEUR
    // =====================================================

    $router = new Router();


    // =====================================================
    // 20. PROTECTION CSRF
    // =====================================================

    $router->setCsrfValidator(
        static function (Request $request) use ($sessionManager): void {

            $token = $request->getHeader('X-CSRF-Token');

            if (!$sessionManager->validateCsrfToken($token)) {
                Response::error(
                    'Jeton CSRF absent ou invalide. Actualisez votre session.',
                    403
                );
            }
        }
    );


    // =====================================================
    // 21. CONTRÔLE DES SESSIONS AUTHENTIFIÉES
    // =====================================================

    $router->setAuthenticationValidator(
        static function (Request $request) use (
            $sessionManager,
            $userRepository
        ): void {

            $sessionUser = $sessionManager->getUser();

            if (
                $sessionUser === null
                || !isset($sessionUser['id'])
                || !is_numeric($sessionUser['id'])
                || (int) $sessionUser['id'] <= 0
            ) {
                $sessionManager->logout();

                Response::error(
                    'Authentification requise. Veuillez vous reconnecter.',
                    401
                );
            }

            $databaseUser = $userRepository->findById(
                (int) $sessionUser['id']
            );

            if (
                $databaseUser === null
                || !$databaseUser->canLogin()
            ) {
                $sessionManager->logout();

                Response::error(
                    'Votre compte est inactif ou indisponible. Veuillez vous reconnecter.',
                    401
                );
            }

            $sessionCenterId = $sessionUser['id_centre'] ?? null;

            if (
                (int) $sessionUser['id'] !== $databaseUser->getId()
                || ($sessionUser['identifiant'] ?? null)
                    !== $databaseUser->getIdentifiantConnexion()
                || ($sessionUser['role'] ?? null)
                    !== $databaseUser->getRole()
                || $sessionCenterId !== $databaseUser->getIdCentre()
                || (int) ($sessionUser['auth_version'] ?? -1)
                    !== $databaseUser->getAuthVersion()
            ) {
                $sessionManager->logout();

                Response::error(
                    'Les informations de votre session ont changé. Veuillez vous reconnecter.',
                    401
                );
            }
        }
    );

    $router->setAuthorizationValidator(
        static function (
            Request $request,
            array $allowedRoles,
            ?string $requiredPermission = null
        ) use ($sessionManager, $rolePermissionRepository): void {
            $sessionUser = $sessionManager->getUser();
            $role = is_array($sessionUser)
                ? (string) ($sessionUser['role'] ?? '')
                : null;

            if ($allowedRoles !== [] && !AccessPolicy::isRoleAllowed($role, $allowedRoles)) {
                $userId = is_array($sessionUser)
                    ? (int) ($sessionUser['id'] ?? 0)
                    : 0;
                $assignedRoles = $userId > 0
                    ? array_column(
                        $rolePermissionRepository->listUserRoles($userId),
                        'role_code'
                    )
                    : [];

                if (array_intersect($allowedRoles, $assignedRoles) === []) {
                    Response::error(
                        'Vous n’avez pas l’autorisation d’effectuer cette opération.',
                        403
                    );
                }
            }

            if (
                $requiredPermission !== null
                && (
                    !is_array($sessionUser)
                    || !$rolePermissionRepository->hasPermission(
                        (int) ($sessionUser['id'] ?? 0),
                        $requiredPermission
                    )
                )
            ) {
                Response::error(
                    'Vous ne disposez pas de l’habilitation nécessaire.',
                    403
                );
            }
        }
    );


    // =====================================================
    // 22. ROUTES PUBLIQUES
    // =====================================================

    $router->get(
        '/api/auth/csrf',
        static function () use ($sessionManager): void {

            Response::success(
                'Jeton CSRF généré.',
                [
                    'csrf_token' => $sessionManager->getCsrfToken()
                ]
            );
        }
    );

    $router->get(
        '/',
        static function (): void {

            Response::success(
                'Backend FST-UCC opérationnel.',
                [
                    'application' => $_ENV['APP_NAME'] ?? 'FST-UCC',
                    'environment' => $_ENV['APP_ENV'] ?? 'local',
                    'version' => '1.0.0'
                ]
            );
        }
    );


    // =====================================================
    // 23. AUTHENTIFICATION ET 2FA
    // =====================================================

    $router->post(
        '/api/auth/login',
        [$authController, 'login']
    );

    $router->post(
        '/api/auth/2fa/setup',
        [$authController, 'beginTwoFactorSetup']
    );

    $router->post(
        '/api/auth/2fa/confirm',
        [$authController, 'confirmTwoFactorSetup']
    );

    $router->post(
        '/api/auth/2fa/verify',
        [$authController, 'verifyTwoFactor']
    );

    $router->post(
        '/api/auth/2fa/recovery-codes/regenerate',
        [$authController, 'regenerateRecoveryCodes'],
        true
    );

    $router->get(
        '/api/auth/me',
        [$authController, 'me'],
        true
    );

    $router->post(
        '/api/auth/logout',
        [$authController, 'logout'],
        true
    );


    // =====================================================
    // 24. ACTIVATION DES COMPTES
    // =====================================================

    $router->post(
        '/api/account/activation/resend',
        [$accountController, 'resendActivation']
    );

    $router->post(
        '/api/account/activation/complete',
        [$accountController, 'activate']
    );


    // =====================================================
    // 25. RÉINITIALISATION DES MOTS DE PASSE
    // =====================================================

    $router->post(
        '/api/account/password/forgot',
        [$accountController, 'requestPasswordReset']
    );

    $router->post(
        '/api/account/password/reset',
        [$accountController, 'resetPassword']
    );

    $router->post(
        '/api/account/2fa/recovery/request',
        [$accountController, 'requestTwoFactorRecovery']
    );

    $router->post(
        '/api/account/2fa/recovery/validate',
        [$accountController, 'validateTwoFactorRecovery']
    );

    $router->post(
        '/api/account/2fa/recovery/confirm',
        [$accountController, 'consumeTwoFactorRecovery']
    );

    $router->post(
        '/api/account/register-candidate',
        [$accountController, 'registerCandidate']
    );

    $router->get(
        '/api/account/birthplaces',
        [$accountController, 'birthPlaces']
    );


    // =====================================================
    // 26. GESTION DES COMPTES DU PERSONNEL
    // =====================================================

    $router->get(
        '/api/staff/accounts',
        [$staffAccountController, 'index'],
        true,
        AccessPolicy::administrator(),
        'iam.accounts.manage'
    );

    $router->get(
        '/api/staff/centers',
        [$staffAccountController, 'centers'],
        true,
        AccessPolicy::administrator(),
        'iam.accounts.manage'
    );

    $router->get(
        '/api/staff/accounts/detail',
        [$staffAccountController, 'detail'],
        true,
        AccessPolicy::administrator(),
        'iam.accounts.manage'
    );

    $router->post(
        '/api/staff/accounts',
        [$staffAccountController, 'create'],
        true,
        AccessPolicy::administrator(),
        'iam.accounts.manage'
    );

    $router->post(
        '/api/staff/accounts/update',
        [$staffAccountController, 'update'],
        true,
        AccessPolicy::administrator(),
        'iam.accounts.manage'
    );

    $router->post(
        '/api/staff/accounts/deactivate',
        [$staffAccountController, 'deactivate'],
        true,
        AccessPolicy::administrator(),
        'iam.accounts.manage'
    );

    $router->post(
        '/api/staff/accounts/reactivate',
        [$staffAccountController, 'reactivate'],
        true,
        AccessPolicy::administrator(),
        'iam.accounts.manage'
    );

    $router->get(
        '/api/audit',
        [$auditController, 'index'],
        true,
        [],
        'iam.audit.read'
    );

    $router->get(
        '/api/audit/sensitive',
        [$auditController, 'sensitive'],
        true,
        [],
        'iam.audit.sensitive_read'
    );

    $router->get(
        '/api/iam/dashboard/admin',
        [$dashboardController, 'administrator'],
        true,
        AccessPolicy::administrator(),
        'iam.dashboard.admin'
    );

    $router->get(
        '/api/iam/dashboard/security',
        [$dashboardController, 'security'],
        true,
        [],
        'iam.dashboard.security'
    );

    $router->get(
        '/api/iam/roles',
        [$rolePermissionController, 'index'],
        true,
        AccessPolicy::administrator(),
        'iam.roles.manage'
    );

    $router->post(
        '/api/iam/roles/permissions',
        [$rolePermissionController, 'updateRolePermissions'],
        true,
        AccessPolicy::administrator(),
        'iam.roles.manage'
    );

    $router->get(
        '/api/iam/users/roles',
        [$rolePermissionController, 'userRoles'],
        true,
        AccessPolicy::administrator(),
        'iam.roles.manage'
    );

    $router->post(
        '/api/iam/users/roles',
        [$rolePermissionController, 'assignUserRoles'],
        true,
        AccessPolicy::administrator(),
        'iam.roles.manage'
    );


    // =====================================================
    // 27. MODULE CANDIDATURE - CRÉATION
    // =====================================================

    $router->post(
        '/api/candidatures',
        [$candidatureController, 'create'],
        true
    );


    // =====================================================
    // 28. MODULE CANDIDATURE - SOUMISSION EN LIGNE
    // =====================================================

    $router->post(
        '/api/candidatures/submit',
        [$candidatureController, 'submit'],
        true
    );


    // =====================================================
    // 29. ENREGISTREMENT PHYSIQUE PAR UN AGENT
    // =====================================================

    $router->post(
        '/api/candidatures/enregistrer-au-centre',
        [$agentCentreController, 'register'],
        true
    );


    // =====================================================
    // 30. CONSULTATION DES CANDIDATURES
    // =====================================================

    $router->get(
        '/api/candidatures',
        [$consultationController, 'index'],
        true
    );

    $router->get(
        '/api/candidatures/detail',
        [$consultationController, 'show'],
        true
    );


    // =====================================================
    // 31. DÉPÔT ET TÉLÉCHARGEMENT DES PIÈCES
    // =====================================================

    $router->post(
        '/api/candidatures/pieces/upload',
        [$pieceJustificativeController, 'upload'],
        true
    );

    $router->get(
        '/api/candidatures/pieces/download',
        [$consultationController, 'download'],
        true
    );


    // =====================================================
    // 32. PROFIL DU CANDIDAT
    // =====================================================

    $router->get(
        '/api/candidat/profil',
        [$profilCandidatController, 'show'],
        true
    );

    $router->post(
        '/api/candidat/profil',
        [$profilCandidatController, 'update'],
        true
    );


    // =====================================================
    // 33. EXÉCUTION DU ROUTEUR
    // =====================================================

    $router->dispatch();

} catch (Throwable $exception) {

    error_log((string) $exception);

    Response::error(
        'Une erreur interne est survenue.',
        500
    );
}

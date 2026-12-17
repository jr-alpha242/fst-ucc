<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

use FstUcc\Backend\Bootstrap\AppBootstrap;
use FstUcc\Backend\Config\Database;
use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Core\Router;
use FstUcc\Backend\Core\CorsPolicy;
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

// Verification P3
use FstUcc\Backend\Modules\Verification\Controllers\InstructionController;
use FstUcc\Backend\Modules\Verification\Repositories\InstructionRepository;
use FstUcc\Backend\Modules\Verification\Services\InstructionService;
// Convocation P4
use FstUcc\Backend\Modules\Convocation\Controllers\ConvocationController;
use FstUcc\Backend\Modules\Convocation\Repositories\ConvocationRepository;
use FstUcc\Backend\Modules\Convocation\Services\ConvocationService;
// Evaluation P5
use FstUcc\Backend\Modules\Evaluation\Controllers\EvaluationController;
use FstUcc\Backend\Modules\Evaluation\Repositories\EvaluationRepository;
use FstUcc\Backend\Modules\Evaluation\Services\EvaluationService;
use FstUcc\Backend\Modules\Evaluation\Services\AnonymatEncryptionService;
// P6-P12
use FstUcc\Backend\Modules\Deliberation\Controllers\DeliberationController;
use FstUcc\Backend\Modules\Deliberation\Repositories\DeliberationRepository;
use FstUcc\Backend\Modules\Deliberation\Services\DeliberationService;
use FstUcc\Backend\Modules\Publication\Controllers\PublicationController;
use FstUcc\Backend\Modules\Parametrage\Controllers\ParametrageController;
use FstUcc\Backend\Modules\Workflow\Controllers\WorkflowController;
use FstUcc\Backend\Modules\Notification\Controllers\NotificationController;
use FstUcc\Backend\Modules\Interop\Controllers\InteropController;

AppBootstrap::boot();
CorsPolicy::handle((string) ($_ENV['APP_FRONTEND_URL'] ?? ''));

try {
 
    // 1. CONNEXION À LA BASE DE DONNÉES MÉTIER
   
    $database = Database::getMetierConnection();

    // 2. REPOSITORIES IAM
    
    $userRepository = new UserRepository($database);

    $totpRepository = new TotpRepository($database);

    $recoveryCodeRepository = new RecoveryCodeRepository($database);

    $accountTokenRepository = new AccountTokenRepository($database);
    $rolePermissionRepository = new RolePermissionRepository($database);
  
    // 3. CHIFFREMENT 2FA
  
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

    // 5. GESTION DES SESSIONS 

    $sessionManager = new SessionManager();

    // 6. AUTHENTIFICATION
    $authService = new AuthService($userRepository);

    // 7. RATE LIMIT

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


    // 8. SERVICE EMAIL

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
        $totpRepository,
        hash('sha256', $rateLimitKey . ':candidate-registration')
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
    // 17B. MODULE P3 — VÉRIFICATION ET INSTRUCTION
    // =====================================================

    $instructionRepository = new InstructionRepository($database);
    $instructionService = new InstructionService(
        $database,
        $instructionRepository,
        $workflowService,
        $auditService
    );
    $instructionController = new InstructionController(
        new Request(),
        $instructionService,
        $sessionManager,
        $documentsDirectory
    );

    // =====================================================
    // 17C. MODULE P4 — CONVOCATION
    // =====================================================

    $convocationRepository = new ConvocationRepository($database);
    $convocationService = new ConvocationService(
        $database,
        $convocationRepository,
        $auditService,
        $emailService
    );
    $convocationController = new ConvocationController(
        new Request(),
        $convocationService,
        $sessionManager
    );

    // =====================================================
    // 17D. MODULE P5 — ÉVALUATION ANONYMISÉE
    // =====================================================

    $evaluationRepository = new EvaluationRepository(
        $evaluationDatabase,
        $database
    );
    $evaluationService = new EvaluationService(
        $evaluationRepository,
        $auditService,
        new AnonymatEncryptionService(
            $_ENV['APP_ANONYMAT_ENCRYPTION_KEY'] ?? ''
        )
    );
    $evaluationController = new EvaluationController(
        new Request(),
        $evaluationService,
        $sessionManager
    );

    // =====================================================
    // 17E. MODULES P6 À P12
    // =====================================================

    $deliberationRepository = new DeliberationRepository(
        $database,
        $evaluationDatabase
    );
    $deliberationService = new DeliberationService(
        $deliberationRepository,
        $auditService,
        $evaluationDatabase,
        new AnonymatEncryptionService(
            $_ENV['APP_ANONYMAT_ENCRYPTION_KEY'] ?? ''
        )
    );
    $deliberationController = new DeliberationController(
        new Request(),
        $deliberationService,
        $sessionManager
    );

    $publicationController = new PublicationController(
        new Request(),
        $database,
        $sessionManager
    );
    $parametrageController = new ParametrageController(
        new Request(),
        $database,
        $sessionManager,
        $auditService
    );
    $workflowController = new WorkflowController(
        new Request(),
        $database,
        $workflowService
    );
    $notificationController = new NotificationController(
        new Request(),
        $database,
        $emailService
    );
    $interopController = new InteropController(
        new Request(),
        $database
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

    $router->post(
        '/api/account/register-candidate/email-code',
        [$accountController, 'requestCandidateRegistrationCode']
    );

    $router->post(
        '/api/account/register-candidate/email-verify',
        [$accountController, 'verifyCandidateRegistrationCode']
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
        true,
        [Role::CANDIDAT],
        'p2.candidature.create'
    );

    $router->get(
        '/api/candidatures/referentiels',
        [$candidatureController, 'referenceData'],
        true,
        [Role::CANDIDAT],
        'p2.candidature.read'
    );


    // =====================================================
    // 28. MODULE CANDIDATURE - SOUMISSION EN LIGNE
    // =====================================================

    $router->post(
        '/api/candidatures/submit',
        [$candidatureController, 'submit'],
        true,
        [Role::CANDIDAT],
        'p2.candidature.submit'
    );


    // =====================================================
    // 29. ENREGISTREMENT PHYSIQUE PAR UN AGENT
    // =====================================================

    $router->post(
        '/api/candidatures/enregistrer-au-centre',
        [$agentCentreController, 'register'],
        true,
        [Role::AGENT_CENTRE],
        'p2.agent_center.manage'
    );

    $router->get(
        '/api/agent-centre/dashboard',
        [$agentCentreController, 'dashboard'],
        true,
        [Role::AGENT_CENTRE],
        'p2.agent_center.dashboard'
    );

    $router->get(
        '/api/agent-centre/candidatures',
        [$agentCentreController, 'index'],
        true,
        [Role::AGENT_CENTRE],
        'p2.agent_center.manage'
    );

    $router->get(
        '/api/agent-centre/candidatures/detail',
        [$agentCentreController, 'show'],
        true,
        [Role::AGENT_CENTRE],
        'p2.agent_center.manage'
    );

    $router->get(
        '/api/agent-centre/candidats/rechercher',
        [$agentCentreController, 'search'],
        true,
        [Role::AGENT_CENTRE],
        'p2.agent_center.manage'
    );

    $router->get(
        '/api/agent-centre/referentiels',
        [$candidatureController, 'referenceDataForAgentCentre'],
        true,
        [Role::AGENT_CENTRE],
        'p2.agent_center.manage'
    );


    // =====================================================
    // 30. CONSULTATION DES CANDIDATURES
    // =====================================================

    $router->get(
        '/api/candidatures',
        [$consultationController, 'index'],
        true,
        [Role::CANDIDAT],
        'p2.candidature.read'
    );

    $router->get(
        '/api/candidat/dashboard',
        [$consultationController, 'dashboard'],
        true,
        [Role::CANDIDAT],
        'p2.candidature.read'
    );

    $router->get(
        '/api/candidatures/detail',
        [$consultationController, 'show'],
        true,
        [Role::CANDIDAT],
        'p2.candidature.read'
    );


    // =====================================================
    // 31. DÉPÔT ET TÉLÉCHARGEMENT DES PIÈCES
    // =====================================================

    $router->post(
        '/api/candidatures/pieces/upload',
        [$pieceJustificativeController, 'upload'],
        true,
        [Role::CANDIDAT],
        'p2.candidature.piece'
    );

    $router->get(
        '/api/candidatures/pieces/download',
        [$consultationController, 'download'],
        true,
        [Role::CANDIDAT],
        'p2.candidature.read'
    );


    // =====================================================
    // 32. PROFIL DU CANDIDAT
    // =====================================================

    $router->get(
        '/api/candidat/profil',
        [$profilCandidatController, 'show'],
        true,
        [Role::CANDIDAT],
        'p2.candidature.read'
    );

    $router->post(
        '/api/candidat/profil',
        [$profilCandidatController, 'update'],
        true,
        [Role::CANDIDAT],
        'p2.candidature.read'
    );


    // =====================================================
    // 32B. MODULE P3 — VÉRIFICATION ET INSTRUCTION
    // =====================================================

    $router->get(
        '/api/p3/dossiers',
        [$instructionController, 'index'],
        true,
        [Role::AGENT_ADMINISTRATIF, Role::SECRETAIRE_ACADEMIQUE],
        'p3.dossiers.list'
    );

    $router->get(
        '/api/p3/dossiers/detail',
        [$instructionController, 'show'],
        true,
        [Role::AGENT_ADMINISTRATIF, Role::SECRETAIRE_ACADEMIQUE],
        'p3.dossiers.list'
    );

    $router->get(
        '/api/p3/dossiers/completude',
        [$instructionController, 'completeness'],
        true,
        [Role::AGENT_ADMINISTRATIF, Role::SECRETAIRE_ACADEMIQUE],
        'p3.dossiers.list'
    );

    $router->get(
        '/api/p3/centres',
        [$instructionController, 'centers'],
        true,
        [Role::AGENT_ADMINISTRATIF],
        'p3.transfer.manage'
    );

    $router->get(
        '/api/p3/pieces/download',
        [$instructionController, 'downloadPiece'],
        true,
        [Role::AGENT_ADMINISTRATIF, Role::SECRETAIRE_ACADEMIQUE],
        'p3.dossiers.list'
    );

    $router->post(
        '/api/p3/instruction/start',
        [$instructionController, 'start'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p3.instruction.manage'
    );

    $router->post(
        '/api/p3/pieces/control',
        [$instructionController, 'controlPiece'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p3.piece.control'
    );

    $router->post(
        '/api/p3/profil/control',
        [$instructionController, 'controlProfile'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p3.instruction.manage'
    );

    $router->post(
        '/api/p3/correction',
        [$instructionController, 'correction'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p3.instruction.manage'
    );

    $router->post(
        '/api/p3/rejet',
        [$instructionController, 'reject'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p3.instruction.manage'
    );

    $router->post(
        '/api/p3/eligible',
        [$instructionController, 'eligible'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p3.instruction.manage'
    );

    $router->post(
        '/api/p3/transfert',
        [$instructionController, 'transfer'],
        true,
        [Role::AGENT_ADMINISTRATIF],
        'p3.transfer.manage'
    );


    // =====================================================
    // 33A. MODULE P4 — CONVOCATION
    // =====================================================

    $router->get(
        '/api/p4/sessions',
        [$convocationController, 'sessions'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p4.convocation.manage'
    );

    $router->get(
        '/api/p4/eligible',
        [$convocationController, 'eligible'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p4.convocation.manage'
    );

    $router->get(
        '/api/p4/salles',
        [$convocationController, 'rooms'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p4.convocation.manage'
    );

    $router->post(
        '/api/p4/salles',
        [$convocationController, 'saveRoom'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p4.convocation.manage'
    );

    $router->post(
        '/api/p4/table',
        [$convocationController, 'assign'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p4.table.assign'
    );

    $router->post(
        '/api/p4/generate',
        [$convocationController, 'generate'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p4.convocation.manage'
    );

    $router->get(
        '/api/p4/mine',
        [$convocationController, 'mine'],
        true,
        [Role::CANDIDAT],
        'p4.convocation.read'
    );
    $router->get(
        '/api/p4/download',
        [$convocationController, 'download'],
        true,
        [Role::CANDIDAT],
        'p4.convocation.read'
    );


    // =====================================================
    // 33B. MODULE P5 — ÉVALUATION ANONYMISÉE
    // =====================================================

    $router->post(
        '/api/p5/anonymats/generate',
        [$evaluationController, 'generate'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p5.anonymat.manage'
    );

    $router->post(
        '/api/p5/copies/assign',
        [$evaluationController, 'assign'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p5.anonymat.manage'
    );

    $router->get(
        '/api/p5/copies',
        [$evaluationController, 'copies'],
        true,
        [Role::CORRECTEUR],
        'p5.copies.correct'
    );

    $router->get(
        '/api/p5/copies/detail',
        [$evaluationController, 'copy'],
        true,
        [Role::CORRECTEUR],
        'p5.copies.correct'
    );

    $router->post(
        '/api/p5/notes',
        [$evaluationController, 'saveNote'],
        true,
        [Role::CORRECTEUR],
        'p5.notes.manage'
    );

    $router->get(
        '/api/p5/coherence',
        [$evaluationController, 'coherence'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p5.results.control'
    );

    $router->post(
        '/api/p5/consolidate',
        [$evaluationController, 'consolidate'],
        true,
        [Role::SECRETAIRE_ACADEMIQUE],
        'p5.results.consolidate'
    );


    // =====================================================
    // 33C. MODULES P6 À P12
    // =====================================================

    $router->post(
        '/api/p6/seuil',
        [$deliberationController, 'threshold'],
        true,
        [Role::MEMBRE_COMMISSION],
        'p6.deliberation.manage'
    );
    $router->get(
        '/api/p6/liste-provisoire',
        [$deliberationController, 'provisional'],
        true,
        [Role::MEMBRE_COMMISSION, Role::RESPONSABLE_FACULTE],
        'p6.deliberation.manage'
    );
    $router->post(
        '/api/p6/cloture',
        [$deliberationController, 'close'],
        true,
        [Role::MEMBRE_COMMISSION, Role::RESPONSABLE_FACULTE],
        'p6.deliberation.close'
    );
    $router->get(
        '/api/p6/cas-limites',
        [$deliberationController, 'limitCases'],
        true,
        [Role::MEMBRE_COMMISSION, Role::RESPONSABLE_FACULTE],
        'p6.deliberation.manage'
    );
    $router->post(
        '/api/p6/arbitrage',
        [$deliberationController, 'arbitrate'],
        true,
        [Role::MEMBRE_COMMISSION],
        'p6.deliberation.manage'
    );
    $router->post(
        '/api/p6/decisions',
        [$deliberationController, 'produceDecisions'],
        true,
        [Role::MEMBRE_COMMISSION, Role::RESPONSABLE_FACULTE],
        'p6.deliberation.close'
    );

    $router->post(
        '/api/p7/publication/programmer',
        [$publicationController, 'schedule'],
        true,
        [Role::RESPONSABLE_FACULTE],
        'p7.publication.manage'
    );
    $router->post(
        '/api/p7/resultats/produire',
        [$publicationController, 'produce'],
        true,
        [Role::RESPONSABLE_FACULTE],
        'p7.publication.manage'
    );
    $router->post(
        '/api/p7/publication',
        [$publicationController, 'publish'],
        true,
        [Role::RESPONSABLE_FACULTE],
        'p7.publication.manage'
    );
    $router->get(
        '/api/p7/resultat',
        [$publicationController, 'mine'],
        true,
        [Role::CANDIDAT],
        'p7.result.read'
    );

    $router->get(
        '/api/p8/parametrage',
        [$parametrageController, 'index'],
        true,
        [Role::RESPONSABLE_FACULTE],
        'p8.param.manage'
    );
    $router->post(
        '/api/p8/session',
        [$parametrageController, 'updateSession'],
        true,
        [Role::RESPONSABLE_FACULTE],
        'p8.param.manage'
    );
    $router->post(
        '/api/p8/sessions',
        [$parametrageController, 'createSession'],
        true,
        [Role::RESPONSABLE_FACULTE],
        'p8.param.manage'
    );
    $router->post(
        '/api/p8/series',
        [$parametrageController, 'updateSeries'],
        true,
        [Role::RESPONSABLE_FACULTE],
        'p8.param.manage'
    );
    $router->post(
        '/api/p8/delai',
        [$parametrageController, 'updateRegularizationDelay'],
        true,
        [Role::RESPONSABLE_FACULTE],
        'p8.param.manage'
    );
    $router->post(
        '/api/p8/agents/rattacher',
        [$parametrageController, 'attachAgent'],
        true,
        [Role::RESPONSABLE_FACULTE],
        'p8.param.manage'
    );
    $router->post(
        '/api/p8/centres',
        [$parametrageController, 'saveCenter'],
        true,
        [Role::RESPONSABLE_FACULTE],
        'p8.param.manage'
    );
    $router->post(
        '/api/p8/centres/supprimer',
        [$parametrageController, 'deleteCenter'],
        true,
        [Role::RESPONSABLE_FACULTE],
        'p8.param.manage'
    );

    $router->get(
        '/api/p9/historique',
        [$workflowController, 'history'],
        true,
        [Role::ADMINISTRATEUR],
        'p9.workflow.manage'
    );
    $router->post(
        '/api/p9/expirer-regularisations',
        [$workflowController, 'expireRegularizations'],
        true,
        [Role::ADMINISTRATEUR],
        'p9.workflow.manage'
    );

    $router->post(
        '/api/p11/notifications',
        [$notificationController, 'queue'],
        true,
        [Role::ADMINISTRATEUR],
        'p11.notification.manage'
    );
    $router->get(
        '/api/p11/notifications',
        [$notificationController, 'index'],
        true,
        [Role::ADMINISTRATEUR],
        'p11.notification.manage'
    );
    $router->post(
        '/api/p11/notifications/retry',
        [$notificationController, 'retry'],
        true,
        [Role::ADMINISTRATEUR],
        'p11.notification.manage'
    );
    $router->get(
        '/api/p11/modeles',
        [$notificationController, 'templates'],
        true,
        [Role::ADMINISTRATEUR],
        'p11.notification.manage'
    );
    $router->post(
        '/api/p11/modeles',
        [$notificationController, 'upsertTemplate'],
        true,
        [Role::ADMINISTRATEUR],
        'p11.notification.manage'
    );

    $router->get(
        '/api/p10/audit/export',
        [$auditController, 'export'],
        true,
        [Role::DSI],
        'p10.audit.export'
    );

    $router->get(
        '/api/p12/resultats-publies',
        [$interopController, 'published'],
        true,
        [Role::DSI],
        'p12.results.read'
    );
    $router->get(
        '/api/p12/export',
        [$interopController, 'export'],
        true,
        [Role::DSI],
        'p12.integration.manage'
    );
    $router->post(
        '/api/p12/acces',
        [$interopController, 'createAccess'],
        true,
        [Role::DSI],
        'p12.integration.manage'
    );
    $router->get(
        '/api/p12/acces',
        [$interopController, 'indexAccesses'],
        true,
        [Role::DSI],
        'p12.integration.manage'
    );
    $router->post(
        '/api/p12/acces/revoquer',
        [$interopController, 'revoke'],
        true,
        [Role::DSI],
        'p12.integration.manage'
    );
    $router->get(
        '/api/externe/p12/resultats-publies',
        [$interopController, 'externalPublished']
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

<?php

declare(strict_types=1);

use FstUcc\Backend\Bootstrap\AppBootstrap;
use FstUcc\Backend\Config\Database;
use FstUcc\Backend\Core\Security\RateLimitService;
use FstUcc\Backend\Modules\Audit\Repositories\AuditRepository;
use FstUcc\Backend\Modules\Audit\Services\AuditService;
use FstUcc\Backend\Modules\Iam\Controllers\AuthController;
use FstUcc\Backend\Modules\Iam\Repositories\RecoveryCodeRepository;
use FstUcc\Backend\Modules\Iam\Repositories\RolePermissionRepository;
use FstUcc\Backend\Modules\Iam\Repositories\TotpRepository;
use FstUcc\Backend\Modules\Iam\Repositories\UserRepository;
use FstUcc\Backend\Modules\Iam\Services\AuthService;
use FstUcc\Backend\Modules\Iam\Services\RecoveryCodeService;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use FstUcc\Backend\Modules\Iam\Services\TotpSecretEncryptionService;
use FstUcc\Backend\Modules\Iam\Services\TotpService;
use FstUcc\Backend\Modules\Iam\Services\TwoFactorAuthService;

require dirname(__DIR__) . '/vendor/autoload.php';

if (($argv[1] ?? '') === '--child') {
    AppBootstrap::boot();
    $logPath = getenv('FST_UCC_LOGOUT_TEST_LOG');
    if (!is_string($logPath) || $logPath === '') {
        fwrite(STDERR, "Test log path is missing." . PHP_EOL);
        exit(2);
    }
    ini_set('error_log', $logPath);

    $database = Database::getMetierConnection();
    if ($database->query('SELECT DATABASE()')->fetchColumn() !== 'app_metier') {
        throw new RuntimeException('Tests must use the local app_metier connection.');
    }
    $database->exec(
        'CREATE TEMPORARY TABLE journal_audit (fixture_only TINYINT NOT NULL)'
    );

    $encryption = new TotpSecretEncryptionService(
        base64_encode(random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES))
    );
    $userRepository = new UserRepository($database);
    $controller = new AuthController(
        new AuthService($userRepository),
        new SessionManager(),
        new TwoFactorAuthService(
            new TotpService($encryption),
            $encryption,
            new TotpRepository($database),
            new RecoveryCodeService(new RecoveryCodeRepository($database))
        ),
        $userRepository,
        new RolePermissionRepository($database),
        new RateLimitService($database, $_ENV['APP_RATE_LIMIT_KEY']),
        new AuditService(new AuditRepository($database))
    );

    register_shutdown_function(static function (): void {
        echo PHP_EOL,
            'TEST_SESSION_DESTROYED=',
            session_status() === PHP_SESSION_NONE ? 'yes' : 'no',
            PHP_EOL;
    });

    $controller->logout();
    exit(3);
}

$logPath = sys_get_temp_dir()
    . DIRECTORY_SEPARATOR
    . 'fst-ucc-logout-test-'
    . bin2hex(random_bytes(8))
    . '.log';
putenv('FST_UCC_LOGOUT_TEST_LOG=' . $logPath);

try {
    $command = [PHP_BINARY, __FILE__, '--child'];
    $pipes = [];
    $process = proc_open(
        $command,
        [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w']
        ],
        $pipes
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start logout test subprocess.');
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);

    $marker = 'TEST_SESSION_DESTROYED=yes';
    $log = is_file($logPath) ? file_get_contents($logPath) : false;
    if (
        $exitCode !== 0
        || !is_string($stdout)
        || strpos($stdout, '"success": true') === false
        || strpos($stdout, $marker) === false
        || !is_string($log)
        || strpos($log, 'Logout audit persistence failed (PDOException).') === false
    ) {
        throw new RuntimeException(
            'Logout test assertions failed: exit=' . $exitCode
            . '; response_ok='
            . (is_string($stdout) && strpos($stdout, '"success": true') !== false ? 'yes' : 'no')
            . '; session_destroyed='
            . (is_string($stdout) && strpos($stdout, $marker) !== false ? 'yes' : 'no')
            . '; failure_logged='
            . (is_string($log) && strpos($log, 'Logout audit persistence failed (PDOException).') !== false ? 'yes' : 'no')
            . '; stderr_length=' . (is_string($stderr) ? strlen($stderr) : 0)
        );
    }

    echo "PASS: logout response succeeds, the session is destroyed, and the audit failure is logged without exception details." . PHP_EOL;
} catch (Throwable $exception) {
    fwrite(
        STDERR,
        'FAIL: ' . get_class($exception) . ': '
        . $exception->getMessage() . PHP_EOL
    );
    exit(1);
} finally {
    putenv('FST_UCC_LOGOUT_TEST_LOG');
    if (is_file($logPath)) {
        unlink($logPath);
    }
}

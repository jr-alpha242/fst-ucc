<?php

declare(strict_types=1);

use FstUcc\Backend\Bootstrap\AppBootstrap;
use FstUcc\Backend\Config\Database;
use FstUcc\Backend\Modules\Audit\Repositories\AuditRepository;
use FstUcc\Backend\Modules\Audit\Services\AuditService;
use FstUcc\Backend\Modules\Workflow\Repositories\WorkflowRepository;
use FstUcc\Backend\Modules\Workflow\Services\WorkflowService;

require dirname(__DIR__) . '/vendor/autoload.php';

AppBootstrap::boot();

$database = Database::getMetierConnection();
$workflow = new WorkflowService(
    $database,
    new WorkflowRepository($database),
    new AuditService(new AuditRepository($database))
);

try {
    $database->beginTransaction();
    $count = $workflow->expireRegularizations($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $database->commit();
    fwrite(STDOUT, sprintf("%d régularisation(s) expirée(s).%s", $count, PHP_EOL));
} catch (Throwable $exception) {
    if ($database->inTransaction()) {
        $database->rollBack();
    }
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}

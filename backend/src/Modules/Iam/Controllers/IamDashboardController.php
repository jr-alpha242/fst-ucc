<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Controllers;

use FstUcc\Backend\Core\Controller;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Iam\Services\IamDashboardService;
use Throwable;

final class IamDashboardController extends Controller
{
    public function __construct(private readonly IamDashboardService $service)
    {
        parent::__construct();
    }

    public function administrator(): void
    {
        $this->respond(
            fn(): array => $this->service->administrator(),
            'Tableau de bord administrateur.'
        );
    }

    public function security(): void
    {
        $this->respond(
            fn(): array => $this->service->security(),
            'Tableau de bord sécurité.'
        );
    }

    private function respond(callable $provider, string $message): void
    {
        try {
            Response::success($message, $provider());
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de récupérer les indicateurs IAM.', 500);
        }
    }
}

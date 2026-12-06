<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Audit\Controllers;

use FstUcc\Backend\Core\Controller;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Audit\Services\AuditService;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use Throwable;

final class AuditController extends Controller
{
    public function __construct(
        private readonly AuditService $auditService,
        private readonly SessionManager $sessionManager
    ) {
        parent::__construct();
    }

    public function index(): void
    {
        $this->consult(false);
    }

    public function sensitive(): void
    {
        $this->consult(true);
    }

    public function export(): void
    {
        $query=$this->request?->getQueryParams();
        $rows=$this->auditService->search(
            isset($query['search'])&&is_string($query['search'])?$query['search']:null,
            isset($query['action'])&&is_string($query['action'])?$query['action']:null,
            isset($query['objet'])&&is_string($query['objet'])?$query['objet']:null,
            isset($query['from'])&&is_string($query['from'])?$query['from']:null,
            isset($query['to'])&&is_string($query['to'])?$query['to']:null,
            5000,
            0,
            isset($query['user'])&&is_string($query['user'])?$query['user']:null,
            false,
            isset($query['role'])&&is_string($query['role'])?$query['role']:null,
            isset($query['module'])&&is_string($query['module'])?$query['module']:null
        );
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="journal-audit.json"');
        echo json_encode(['nombre'=>count($rows),'evenements'=>$rows],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
    }

    private function consult(bool $includeDetails): void
    {
        $query = $this->request->getQueryParams();
        $limit = filter_var($query['limit'] ?? 25, FILTER_VALIDATE_INT);
        $offset = filter_var($query['offset'] ?? 0, FILTER_VALIDATE_INT);
        $limit = $limit === false ? 25 : max(1, min((int) $limit, 100));
        $offset = $offset === false ? 0 : max(0, (int) $offset);
        $search = isset($query['search']) ? trim((string) $query['search']) : null;
        $user = isset($query['utilisateur'])
            ? trim((string) $query['utilisateur'])
            : null;
        $action = isset($query['action']) ? trim((string) $query['action']) : null;
        $object = isset($query['objet']) ? trim((string) $query['objet']) : null;
        $role = isset($query['role']) ? trim((string) $query['role']) : null;
        $module = isset($query['module']) ? trim((string) $query['module']) : null;

        try {
            $from = $this->dateFilter($query['from'] ?? null, false);
            $to = $this->dateFilter($query['to'] ?? null, true);
            $latestId = $this->auditService->latestId();
            $requestedSnapshot = filter_var(
                $query['snapshot'] ?? $latestId,
                FILTER_VALIDATE_INT
            );
            if ($requestedSnapshot === false || $requestedSnapshot < 0) {
                throw new \InvalidArgumentException('Instantané de pagination invalide.');
            }
            $snapshot = min($requestedSnapshot, $latestId);
            $filters = [$search, $action, $object, $from, $to, $user, $role, $module, $snapshot];
            $rows = $this->auditService->search(
                $search,
                $action,
                $object,
                $from,
                $to,
                $limit,
                $offset,
                $user,
                $includeDetails,
                $role,
                $module,
                $snapshot
            );
            $total = $this->auditService->count(...$filters);

            $sessionUser = $this->sessionManager->getUser();
            $actorId = is_array($sessionUser)
                ? (int) ($sessionUser['id'] ?? 0)
                : 0;

            if ($actorId > 0) {
                $this->auditService->record(
                    $actorId,
                    $includeDetails ? 'ACCES_DONNEES_SENSIBLES' : 'JOURNAL_AUDIT',
                    'ACCES_SENSIBLE',
                    null,
                    [
                        'filtres' => [
                            'search' => $search,
                            'utilisateur' => $user,
                            'action' => $action,
                            'objet' => $object,
                            'role' => $role,
                            'module' => $module,
                            'from' => $from,
                            'to' => $to,
                            'limit' => $limit,
                            'offset' => $offset,
                            'snapshot' => $snapshot
                        ]
                    ],
                    'Consultation autorisée.'
                );
            }

            Response::success(
                $includeDetails
                    ? 'Accès sensibles récupérés.'
                    : 'Journal d’audit récupéré.',
                [
                    'entries' => $rows,
                    'pagination' => [
                        'total' => $total,
                        'limit' => $limit,
                        'offset' => $offset,
                        'page' => $total === 0 ? 1 : (int) floor($offset / $limit) + 1,
                        'pages' => max(1, (int) ceil($total / $limit)),
                        'snapshot' => $snapshot,
                        'has_more' => $offset + count($rows) < $total
                    ]
                ]
            );
        } catch (\InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error(
                'Le journal d’audit n’a pas pu être consulté.',
                500
            );
        }
    }

    private function dateFilter(mixed $value, bool $endOfDay): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (!is_string($value)) {
            throw new \InvalidArgumentException('Format de date invalide.');
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException('Format de date invalide.');
        }

        return $date->format(
            $endOfDay ? 'Y-m-d 23:59:59.999' : 'Y-m-d 00:00:00'
        );
    }
}

<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Services;

use PDO;

final class IamDashboardService
{
    public function __construct(private readonly PDO $database)
    {
    }

    public function administrator(): array
    {
        $statusRows = $this->database->query(
            'SELECT statut_compte, COUNT(*) AS quantity
             FROM utilisateurs_systeme GROUP BY statut_compte'
        )->fetchAll(PDO::FETCH_KEY_PAIR);

        $roleRows = $this->database->query(
            'SELECT role_code, COUNT(*) AS quantity
             FROM iam_user_roles
             GROUP BY role_code
             ORDER BY quantity DESC, role_code'
        )->fetchAll(PDO::FETCH_ASSOC);

        return [
            'accounts_total' => array_sum(array_map('intval', $statusRows)),
            'accounts_active' => (int) ($statusRows['ACTIF'] ?? 0),
            'accounts_disabled' => (int) ($statusRows['DESACTIVE'] ?? 0),
            'accounts_pending' => (int) ($statusRows['EN_ATTENTE_ACTIVATION'] ?? 0),
            'roles' => array_map(
                static fn(array $row): array => [
                    'role_code' => $row['role_code'],
                    'quantity' => (int) $row['quantity']
                ],
                $roleRows
            ),
            'recent_activity' => $this->recentActivity()
        ];
    }

    public function security(): array
    {
        $statement = $this->database->query(
            "SELECT
                COUNT(*) AS events_total,
                SUM(action = 'ACCES_SENSIBLE') AS sensitive_accesses,
                SUM(action LIKE '%ECHEC%' OR resultat LIKE '%échec%') AS failures
             FROM journal_audit
             WHERE horodatage >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 30 DAY)"
        );
        $counts = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'events_30_days' => (int) ($counts['events_total'] ?? 0),
            'sensitive_accesses_30_days' => (int) ($counts['sensitive_accesses'] ?? 0),
            'failures_30_days' => (int) ($counts['failures'] ?? 0),
            'recent_activity' => $this->recentActivity(true)
        ];
    }

    private function recentActivity(bool $securityOnly = false): array
    {
        $sql = 'SELECT id_audit, horodatage, utilisateur, objet, action, resultat
                FROM journal_audit';
        if ($securityOnly) {
            $sql .= " WHERE objet = 'ACCES_DONNEES_SENSIBLES'
                      OR action = 'ACCES_SENSIBLE'
                      OR objet = 'SECURITE'";
        }
        $sql .= ' ORDER BY horodatage DESC, id_audit DESC LIMIT 8';

        return $this->database->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }
}

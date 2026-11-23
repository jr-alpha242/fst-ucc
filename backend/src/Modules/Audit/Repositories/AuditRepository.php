<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Audit\Repositories;

use PDO;

final class AuditRepository
{
    public function __construct(
        private readonly PDO $database
    ) {
    }

    public function record(
        ?int $actorId,
        string $object,
        string $action,
        ?array $oldValue,
        ?array $newValue,
        string $result,
        ?string $ipAddress = null,
        ?string $roleCode = null,
        ?string $module = null,
        ?string $actorLabel = null
    ): void {
        if ($actorId !== null && $actorId > 0) {
            $actor = $this->database->prepare(
                'SELECT u.identifiant_connexion,
                        COALESCE(
                            (SELECT ur.role_code
                             FROM iam_user_roles ur
                             WHERE ur.id_utilisateur = u.id_utilisateur
                               AND ur.est_principal = 1
                             LIMIT 1),
                            u.role
                        ) AS role_code
                 FROM utilisateurs_systeme u
                 WHERE u.id_utilisateur = :actor_id'
            );
            $actor->execute(['actor_id' => $actorId]);
            $actorData = $actor->fetch(PDO::FETCH_ASSOC);
            if ($actorData !== false) {
                $actorLabel ??= (string) $actorData['identifiant_connexion'];
                $roleCode ??= (string) $actorData['role_code'];
            }
        }

        $sql = "
            INSERT INTO journal_audit (
                utilisateur,
                id_utilisateur,
                role_utilisateur,
                objet,
                module,
                action,
                ancienne_valeur,
                nouvelle_valeur,
                adresse_ip,
                resultat
            ) VALUES (
                :utilisateur,
                :id_utilisateur,
                :role_utilisateur,
                :objet,
                :module,
                :action,
                :ancienne_valeur,
                :nouvelle_valeur,
                :adresse_ip,
                :resultat
            )
        ";

        $statement = $this->database->prepare($sql);

        $statement->execute([
            'utilisateur' => $actorLabel
                ?? ($actorId !== null && $actorId > 0 ? 'ID:' . $actorId : 'ANONYME'),
            'id_utilisateur' => $actorId !== null && $actorId > 0 ? $actorId : null,
            'role_utilisateur' => $roleCode,
            'objet' => $object,
            'module' => $module ?? 'AUTRE',
            'action' => $action,
            'ancienne_valeur' => $oldValue !== null
                ? json_encode($oldValue, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                : null,
            'nouvelle_valeur' => $newValue !== null
                ? json_encode($newValue, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                : null,
            'adresse_ip' => $ipAddress ?? ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
            'resultat' => $result
        ]);
    }

    public function search(
        ?string $search,
        ?string $action,
        ?string $object,
        ?string $from,
        ?string $to,
        int $limit,
        int $offset,
        ?string $user = null,
        bool $includeDetails = false,
        ?string $role = null,
        ?string $module = null,
        ?int $snapshot = null
    ): array {
        [$where, $parameters] = $this->buildFilters(
            $search,
            $action,
            $object,
            $from,
            $to,
            $user,
            $role,
            $module,
            $snapshot
        );
        $limit = max(1, min($limit, 100));
        $offset = max(0, $offset);
        $columns = $includeDetails
            ? 'id_audit, horodatage, utilisateur, id_utilisateur,
               role_utilisateur, module, objet, action,
               ancienne_valeur, nouvelle_valeur, adresse_ip, resultat'
            : 'id_audit, horodatage, utilisateur, id_utilisateur,
               role_utilisateur, module, objet, action, resultat';
        $sql = 'SELECT ' . $columns . ' FROM journal_audit' . $where
            . ' ORDER BY horodatage DESC, id_audit DESC'
            . ' LIMIT ' . $limit . ' OFFSET ' . $offset;

        $statement = $this->database->prepare($sql);
        $statement->execute($parameters);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function count(
        ?string $search,
        ?string $action,
        ?string $object,
        ?string $from,
        ?string $to,
        ?string $user = null,
        ?string $role = null,
        ?string $module = null,
        ?int $snapshot = null
    ): int {
        [$where, $parameters] = $this->buildFilters(
            $search,
            $action,
            $object,
            $from,
            $to,
            $user,
            $role,
            $module,
            $snapshot
        );
        $statement = $this->database->prepare(
            'SELECT COUNT(*) FROM journal_audit' . $where
        );
        $statement->execute($parameters);

        return (int) $statement->fetchColumn();
    }

    public function latestId(): int
    {
        return (int) $this->database->query(
            'SELECT COALESCE(MAX(id_audit), 0) FROM journal_audit'
        )->fetchColumn();
    }

    private function buildFilters(
        ?string $search,
        ?string $action,
        ?string $object,
        ?string $from,
        ?string $to,
        ?string $user,
        ?string $role,
        ?string $module,
        ?int $snapshot
    ): array {
        $conditions = [];
        $parameters = [];

        if ($search !== null && $search !== '') {
            $conditions[] = "(utilisateur LIKE :search_user
                OR objet LIKE :search_object
                OR action LIKE :search_action
                OR resultat LIKE :search_result
                OR ancienne_valeur LIKE :search_old
                OR nouvelle_valeur LIKE :search_new)";
            $like = '%' . $search . '%';
            foreach ([
                'search_user',
                'search_object',
                'search_action',
                'search_result',
                'search_old',
                'search_new'
            ] as $parameter) {
                $parameters[$parameter] = $like;
            }
        }

        if ($user !== null && $user !== '') {
            $conditions[] = 'utilisateur LIKE :user_filter';
            $parameters['user_filter'] = '%' . $user . '%';
        }
        if ($role !== null && $role !== '') {
            $conditions[] = 'role_utilisateur = :role_filter';
            $parameters['role_filter'] = $role;
        }
        if ($module !== null && $module !== '') {
            $conditions[] = 'module = :module_filter';
            $parameters['module_filter'] = $module;
        }
        if ($action !== null && $action !== '') {
            $conditions[] = 'action LIKE :action_filter';
            $parameters['action_filter'] = '%' . $action . '%';
        }
        if ($object !== null && $object !== '') {
            $conditions[] = 'objet = :object_filter';
            $parameters['object_filter'] = $object;
        }
        if ($from !== null && $from !== '') {
            $conditions[] = 'horodatage >= :date_from';
            $parameters['date_from'] = $from;
        }
        if ($to !== null && $to !== '') {
            $conditions[] = 'horodatage <= :date_to';
            $parameters['date_to'] = $to;
        }
        if ($snapshot !== null) {
            $conditions[] = 'id_audit <= :snapshot_id';
            $parameters['snapshot_id'] = $snapshot;
        }

        return [
            $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions),
            $parameters
        ];
    }
}

<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Convocation\Services;

use FstUcc\Backend\Modules\Audit\Services\AuditService;
use FstUcc\Backend\Core\Mail\EmailService;
use FstUcc\Backend\Modules\Convocation\Repositories\ConvocationRepository;
use DomainException;
use InvalidArgumentException;
use PDO;

final class ConvocationService
{
    public function __construct(
        private readonly PDO $database,
        private readonly ConvocationRepository $repository,
        private readonly AuditService $auditService,
        private readonly ?EmailService $emailService = null
    ) {
    }

    public function sessions(): array
    {
        return $this->repository->sessions();
    }

    public function rooms(int $sessionId): array
    {
        $session = $this->repository->sessionExists($sessionId);
        if ($session === null) {
            throw new InvalidArgumentException('Session introuvable.');
        }
        return $this->repository->rooms($sessionId);
    }

    public function saveRoom(
        int $sessionId,
        ?int $roomId,
        string $code,
        string $label,
        ?string $location,
        int $capacity,
        int $actorId,
        string $ipAddress
    ): array {
        if ($this->repository->sessionExists($sessionId) === null) {
            throw new InvalidArgumentException('Session introuvable.');
        }
        $code = strtoupper(trim($code));
        $label = trim($label);
        $location = $location !== null && trim($location) !== ''
            ? trim($location)
            : null;
        if ($code === '' || $label === '' || $capacity < 1) {
            throw new InvalidArgumentException(
                'Le code, le libellé et une capacité positive sont obligatoires.'
            );
        }
        if (mb_strlen($code) > 30 || mb_strlen($label) > 150
            || ($location !== null && mb_strlen($location) > 200)) {
            throw new InvalidArgumentException('Les informations de salle dépassent les longueurs autorisées.');
        }

        $this->database->beginTransaction();
        try {
            if ($roomId === null) {
                $savedRoomId = $this->repository->createRoom(
                    $sessionId,
                    $code,
                    $label,
                    $location,
                    $capacity
                );
                $action = 'CREATION_SALLE';
            } else {
                $existing = $this->repository->roomForUpdate($roomId);
                if ($existing === null || (int) $existing['id_session'] !== $sessionId) {
                    throw new InvalidArgumentException('Salle introuvable pour cette session.');
                }
                if ($capacity < $this->repository->roomOccupancy($roomId)) {
                    throw new DomainException(
                        'La capacité ne peut pas être inférieure au nombre de places déjà affectées.'
                    );
                }
                $this->repository->updateRoom(
                    $roomId,
                    $code,
                    $label,
                    $location,
                    $capacity
                );
                $savedRoomId = $roomId;
                $action = 'MODIFICATION_SALLE';
            }

            $this->auditService->record(
                $actorId,
                'CONVOCATION',
                $action,
                null,
                [
                    'id_salle' => $savedRoomId,
                    'id_session' => $sessionId,
                    'code' => $code,
                    'capacite' => $capacity
                ],
                'Salle d’examen enregistrée.',
                $ipAddress
            );
            $this->database->commit();
            return ['id_salle' => $savedRoomId];
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    public function eligible(int $sessionId): array
    {
        $session = $this->repository->sessionExists($sessionId);
        if ($session === null) {
            throw new InvalidArgumentException('Session introuvable.');
        }
        return $this->repository->eligibleCandidates($sessionId);
    }

    public function assign(
        int $sessionId,
        int $candidatureId,
        int $roomId,
        int $actorId,
        ?string $horaire,
        string $ipAddress
    ): array {
        $session = $this->repository->sessionExists($sessionId);
        if ($session === null) {
            throw new InvalidArgumentException('Session introuvable.');
        }
        $tableNumber = 'T-' . str_pad((string) $sessionId, 3, '0', STR_PAD_LEFT)
            . '-' . str_pad((string) $candidatureId, 5, '0', STR_PAD_LEFT);

        $this->database->beginTransaction();
        try {
            $room = $this->repository->roomForUpdate($roomId);
            if ($room === null || (int) $room['id_session'] !== $sessionId) {
                throw new InvalidArgumentException('Salle introuvable pour cette session.');
            }
            if ((int) $room['capacite'] <= 0) {
                throw new InvalidArgumentException('La capacité de la salle n’est pas définie.');
            }
            if ($this->repository->roomOccupancy($roomId) >= (int) $room['capacite']) {
                throw new DomainException('La capacité de cette salle est atteinte.');
            }

            $eligible = $this->repository->eligibleCandidates($sessionId);
            $found = false;
            foreach ($eligible as $candidate) {
                if ((int) $candidate['id_candidature'] === $candidatureId) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                throw new DomainException('Seuls les dossiers éligibles peuvent recevoir une attribution.');
            }

            $this->repository->assignTable(
                $candidatureId,
                $roomId,
                $tableNumber,
                $actorId,
                $horaire
            );
            $this->auditService->record(
                $actorId,
                'CONVOCATION',
                'ATTRIBUTION_TABLE',
                null,
                [
                    'id_candidature' => $candidatureId,
                    'id_salle' => $roomId,
                    'numero_table' => $tableNumber
                ],
                'Numéro de table attribué.',
                $ipAddress
            );
            $this->database->commit();
            return [
                'numero_table' => $tableNumber,
                'id_salle' => $roomId
            ];
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    public function generate(int $sessionId, int $actorId, string $ipAddress): array
    {
        $session = $this->repository->sessionExists($sessionId);
        if ($session === null) {
            throw new InvalidArgumentException('Session introuvable.');
        }
        if (empty($session['date_test'])) {
            throw new InvalidArgumentException('La date du test n’est pas définie pour cette session.');
        }

        $eligible = $this->repository->eligibleCandidates($sessionId);
        if ($eligible === []) {
            throw new DomainException('Aucune candidature éligible dans cette session.');
        }

        $generated = [];
        $this->database->beginTransaction();
        try {
            foreach ($eligible as $candidate) {
                $assignment = $this->repository->getAssignment((int) $candidate['id_candidature']);
                if ($assignment === null) {
                    throw new DomainException(
                        'Tous les candidats éligibles doivent être affectés à une salle.'
                    );
                }
                $id = $this->repository->generateConvocation(
                    $candidate,
                    $assignment,
                    (int) $candidate['id_dossier']
                );
                $generated[] = [
                    'id_convocation' => $id,
                    'id_candidature' => (int) $candidate['id_candidature'],
                    'numero_table' => $assignment['numero_table']
                ];
                $email = trim((string) ($candidate['email'] ?? ''));
                if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $cleEvenement = 'CONVOCATION-' . $id;
                    $existingNotification = $this->database->prepare(
                        'SELECT id_notification
                         FROM notifications_email
                         WHERE cle_evenement=:cle_evenement
                         LIMIT 1'
                    );
                    $existingNotification->execute([
                        'cle_evenement' => $cleEvenement
                    ]);
                    if ($existingNotification->fetchColumn() !== false) {
                        continue;
                    }
                    $notification = $this->database->prepare(
                        "INSERT INTO notifications_email
                         (destinataire,type_notification,modele,cle_evenement,objet,corps,statut,tentatives)
                         VALUES (:email,'CONVOCATION','convocation',:cle_evenement,
                                 'Votre convocation FST-UCC est disponible',
                                 :corps,'EN_ATTENTE',0)"
                    );
                    $subject = 'Votre convocation FST-UCC est disponible';
                    $body = 'Bonjour ' . $candidate['prenom'] . ' ' . $candidate['nom']
                        . ', votre convocation est disponible. Numéro de table : '
                        . $assignment['numero_table'] . '. Salle : '
                        . $assignment['salle'] . '.';
                    $notification->execute([
                        'email' => $email,
                        'corps' => $body,
                        'cle_evenement' => $cleEvenement
                    ]);
                    $notificationId = (int) $this->database->lastInsertId();
                    if ($this->emailService !== null) {
                        try {
                            $this->emailService->send(
                                $email,
                                trim($candidate['prenom'] . ' ' . $candidate['nom']),
                                $subject,
                                nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8')),
                                $body
                            );
                            $sent = $this->database->prepare(
                                'UPDATE notifications_email
                                 SET statut="ENVOYE",tentatives=tentatives+1,date_envoi=CURRENT_TIMESTAMP
                                 WHERE id_notification=:id'
                            );
                            $sent->execute(['id' => $notificationId]);
                        } catch (\Throwable $emailException) {
                            $failed = $this->database->prepare(
                                'UPDATE notifications_email
                                 SET statut="ECHEC",tentatives=tentatives+1,
                                     erreur="Erreur technique d’acheminement"
                                 WHERE id_notification=:id'
                            );
                            $failed->execute(['id' => $notificationId]);
                        }
                    }
                }
            }
            $this->auditService->record(
                $actorId,
                'CONVOCATION',
                'GENERATION_SESSION',
                null,
                [
                    'id_session' => $sessionId,
                    'nombre_convocations' => count($generated)
                ],
                'Convocations de session générées.',
                $ipAddress
            );
            $this->database->commit();
            return [
                'nombre' => count($generated),
                'convocations' => $generated
            ];
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    public function candidateConvocation(int $userId): ?array
    {
        return $this->repository->candidateConvocation($userId);
    }
}

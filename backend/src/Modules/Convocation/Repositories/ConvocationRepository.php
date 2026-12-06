<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Convocation\Repositories;

use PDO;

final class ConvocationRepository
{
    public function __construct(private readonly PDO $database)
    {
    }

    public function eligibleCandidates(int $sessionId): array
    {
        $statement = $this->database->prepare(
            "SELECT c.id_candidature, c.numero_candidature,
                    ca.id_candidat, ca.nom, ca.prenom, ca.email,
                    f.libelle AS filiere,
                    s.libelle AS session, s.date_test,
                    dc.id_dossier, dc.numero_dossier,
                    d.id_centre
             FROM candidatures c
             INNER JOIN candidats ca ON ca.id_candidat = c.id_candidat
             INNER JOIN filieres f ON f.id_filiere = c.id_filiere
             INNER JOIN sessions_admission s ON s.id_session = c.id_session
             LEFT JOIN dossiers_candidature dc ON dc.id_candidature = c.id_candidature
             LEFT JOIN depots d ON d.id_candidature = c.id_candidature
             WHERE c.id_session = :session
               AND c.etat_workflow = 'ELIGIBLE'
             ORDER BY ca.nom ASC, ca.prenom ASC, c.id_candidature ASC"
        );
        $statement->execute(['session' => $sessionId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function sessionExists(int $sessionId): ?array
    {
        $statement = $this->database->prepare(
            'SELECT id_session, libelle, annee_academique, date_test,
                    date_limite_depot
             FROM sessions_admission
             WHERE id_session = :session
             LIMIT 1'
        );
        $statement->execute(['session' => $sessionId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function sessions(): array
    {
        return $this->database->query(
            'SELECT id_session, libelle, annee_academique, date_test
             FROM sessions_admission
             ORDER BY date_test DESC, id_session DESC'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function rooms(int $sessionId): array
    {
        $statement = $this->database->prepare(
            "SELECT s.id_salle, s.code, s.libelle, s.localisation, s.capacite,
                    COUNT(a.id_affectation) AS places_occupees,
                    GREATEST(s.capacite - COUNT(a.id_affectation), 0) AS places_disponibles
             FROM salles_examen s
             LEFT JOIN affectations_salle a ON a.id_salle = s.id_salle
             WHERE s.id_session = :session
             GROUP BY s.id_salle, s.code, s.libelle, s.localisation, s.capacite
             ORDER BY s.code ASC"
        );
        $statement->execute(['session' => $sessionId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function roomForUpdate(int $roomId): ?array
    {
        $statement = $this->database->prepare(
            'SELECT id_salle, id_session, code, libelle, localisation, capacite
             FROM salles_examen
             WHERE id_salle = :room
             FOR UPDATE'
        );
        $statement->execute(['room' => $roomId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function createRoom(
        int $sessionId,
        string $code,
        string $label,
        ?string $location,
        int $capacity
    ): int {
        $statement = $this->database->prepare(
            'INSERT INTO salles_examen
             (id_session, code, libelle, localisation, capacite)
             VALUES (:session, :code, :label, :location, :capacity)'
        );
        $statement->execute([
            'session' => $sessionId,
            'code' => $code,
            'label' => $label,
            'location' => $location,
            'capacity' => $capacity
        ]);
        return (int) $this->database->lastInsertId();
    }

    public function updateRoom(
        int $roomId,
        string $code,
        string $label,
        ?string $location,
        int $capacity
    ): void {
        $statement = $this->database->prepare(
            'UPDATE salles_examen
             SET code = :code, libelle = :label, localisation = :location,
                 capacite = :capacity
             WHERE id_salle = :room'
        );
        $statement->execute([
            'code' => $code,
            'label' => $label,
            'location' => $location,
            'capacity' => $capacity,
            'room' => $roomId
        ]);
    }

    public function roomOccupancy(int $roomId): int
    {
        $statement = $this->database->prepare(
            "SELECT COUNT(*)
             FROM affectations_salle
             WHERE id_salle = :room"
        );
        $statement->execute(['room' => $roomId]);
        return (int) $statement->fetchColumn();
    }

    public function roomCapacity(int $roomId): ?array
    {
        $statement = $this->database->prepare(
            'SELECT id_salle, id_session, code, libelle, capacite
             FROM salles_examen
             WHERE id_salle = :room
             LIMIT 1'
        );
        $statement->execute(['room' => $roomId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function assignTable(int $candidatureId, int $roomId, string $tableNumber, int $actorId, ?string $horaire): void
    {
        $statement = $this->database->prepare(
            "INSERT INTO affectations_salle
              (id_candidature, id_salle, numero_table, horaire,
               statut, id_utilisateur)
             VALUES
              (:candidature, :room, :numero_table, :horaire,
               'PROVISOIRE', :actor)
             ON DUPLICATE KEY UPDATE
               id_salle = VALUES(id_salle),
               numero_table = VALUES(numero_table),
               horaire = VALUES(horaire),
               statut = 'PROVISOIRE',
               id_utilisateur = VALUES(id_utilisateur)"
        );
        $statement->execute([
            'candidature' => $candidatureId,
            'room' => $roomId,
            'numero_table' => $tableNumber,
            'horaire' => $horaire,
            'actor' => $actorId
        ]);
    }

    public function getAssignment(int $candidatureId): ?array
    {
        $statement = $this->database->prepare(
            "SELECT a.*, s.code AS salle_code, s.libelle AS salle,
                    s.localisation
             FROM affectations_salle a
             INNER JOIN salles_examen s ON s.id_salle = a.id_salle
             WHERE a.id_candidature = :candidature
             LIMIT 1"
        );
        $statement->execute(['candidature' => $candidatureId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function generateConvocation(array $candidate, array $assignment, int $dossierId): int
    {
        $existing = $this->database->prepare(
            'SELECT id_convocation
             FROM convocations
             WHERE id_dossier = :dossier
             LIMIT 1'
        );
        $existing->execute(['dossier' => $dossierId]);
        $id = $existing->fetchColumn();
        if ($id !== false) {
            return (int) $id;
        }

        $statement = $this->database->prepare(
            "INSERT INTO convocations
              (numero_table, centre_examen, salle, horaire,
               date_convocation, id_dossier, statut)
             VALUES
              (:numero_table, :centre, :salle, :horaire,
               NOW(), :dossier, 'GENERE')"
        );
        $statement->execute([
            'numero_table' => $assignment['numero_table'],
            'centre' => (string) ($assignment['localisation'] ?? $assignment['salle']),
            'salle' => (string) $assignment['salle'],
            'horaire' => $assignment['horaire'] ?? $candidate['date_test'],
            'dossier' => $dossierId
        ]);
        return (int) $this->database->lastInsertId();
    }

    public function candidateConvocation(int $userId): ?array
    {
        $statement = $this->database->prepare(
            "SELECT co.id_convocation, co.numero_table, co.centre_examen,
                    co.salle, co.horaire, co.date_convocation,
                    co.chemin_document,
                    c.id_candidature, c.numero_candidature,
                    ca.nom, ca.prenom,
                    f.libelle AS filiere,
                    s.libelle AS session
             FROM candidats ca
             INNER JOIN candidatures c ON c.id_candidat = ca.id_candidat
             INNER JOIN filieres f ON f.id_filiere = c.id_filiere
             INNER JOIN sessions_admission s ON s.id_session = c.id_session
             INNER JOIN dossiers_candidature dc ON dc.id_candidature = c.id_candidature
             INNER JOIN convocations co ON co.id_dossier = dc.id_dossier
             WHERE ca.id_utilisateur = :user
             ORDER BY co.date_convocation DESC
             LIMIT 1"
        );
        $statement->execute(['user' => $userId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }
}

<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Publication\Repositories;

use PDO;

final class PublicationRepository
{
    public function __construct(private readonly PDO $database) {}

    public function isClosed(int $sessionId): bool
    {
        $statement = $this->database->prepare(
            'SELECT 1 FROM clotures_deliberation WHERE id_session=:session LIMIT 1'
        );
        $statement->execute(['session' => $sessionId]);
        return $statement->fetchColumn() !== false;
    }

    public function candidateDecision(int $candidateId): ?array
    {
        $statement = $this->database->prepare(
            'SELECT id_decision,sens,motif,date_decision
             FROM decisions_admission
             WHERE id_candidature=:candidate
             LIMIT 1'
        );
        $statement->execute(['candidate' => $candidateId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function produceIndividualResults(int $sessionId): int
    {
        $statement = $this->database->prepare(
            "SELECT d.id_decision,c.id_candidature
             FROM candidatures c
             INNER JOIN decisions_admission d ON d.id_candidature=c.id_candidature
             WHERE c.id_session=:session
               AND d.id_decision IS NOT NULL"
        );
        $statement->execute(['session' => $sessionId]);
        $decisions = $statement->fetchAll(PDO::FETCH_ASSOC);
        $produced = 0;
        foreach ($decisions as $decision) {
            $existing = $this->database->prepare(
                'SELECT id_resultat FROM resultats_individuels
                 WHERE id_decision=:decision LIMIT 1'
            );
            $existing->execute(['decision' => (int) $decision['id_decision']]);
            if ($existing->fetchColumn() !== false) {
                continue;
            }
            $insert = $this->database->prepare(
                'INSERT INTO resultats_individuels
                 (mention,rang,id_decision,id_publication)
                 VALUES (NULL,NULL,:decision,NULL)'
            );
            $insert->execute(['decision' => (int) $decision['id_decision']]);
            $produced++;
        }
        return $produced;
    }

    public function schedule(int $sessionId, string $datePublication, int $actorId): void
    {
        $statement = $this->database->prepare(
            'INSERT INTO publications_session
             (id_session,date_programmee,statut,id_utilisateur)
             VALUES (:session,:date,"PROGRAMMEE",:actor)
             ON DUPLICATE KEY UPDATE
               date_programmee=VALUES(date_programmee),
               statut="PROGRAMMEE",
               id_utilisateur=VALUES(id_utilisateur)'
        );
        $statement->execute([
            'session' => $sessionId,
            'date' => $datePublication,
            'actor' => $actorId
        ]);
    }

    public function publish(int $sessionId, int $actorId, ?string $datePublication = null): void
    {
        $publication = $this->database->prepare(
            'INSERT IGNORE INTO publications_resultats
             (date_publication,canaux)
             VALUES (COALESCE(:date_publication,CURRENT_TIMESTAMP),"AFFICHAGE,SITE_WEB,EMAIL")'
        );
        $publication->execute(['date_publication' => $datePublication]);

        $idPublication = (int) $this->database->lastInsertId();
        if ($idPublication <= 0) {
            $existing = $this->database->prepare(
                'SELECT id_publication
                 FROM publications_resultats
                 ORDER BY id_publication DESC LIMIT 1'
            );
            $existing->execute();
            $idPublication = (int) $existing->fetchColumn();
        }

        $statement = $this->database->prepare(
            'UPDATE resultats_individuels r
             INNER JOIN decisions_admission d ON d.id_decision=r.id_decision
             INNER JOIN candidatures c ON c.id_candidature=d.id_candidature
             SET r.id_publication=:publication
             WHERE c.id_session=:session'
        );
        $statement->execute([
            'publication' => $idPublication,
            'session' => $sessionId
        ]);

        $sessionPublication = $this->database->prepare(
            'INSERT INTO publications_session
             (id_session,date_publication,statut,id_utilisateur)
             VALUES (:session,COALESCE(:date_insert,CURRENT_TIMESTAMP),"PUBLIE",:actor)
             ON DUPLICATE KEY UPDATE
               date_publication=COALESCE(:date_update,CURRENT_TIMESTAMP),
               statut="PUBLIE",
               id_utilisateur=VALUES(id_utilisateur)'
        );
        $sessionPublication->execute([
            'session' => $sessionId,
            'date_insert' => $datePublication,
            'date_update' => $datePublication,
            'actor' => $actorId
        ]);
    }

    public function mine(int $userId): ?array
    {
        $statement = $this->database->prepare(
            "SELECT r.id_resultat,r.mention,r.rang,d.sens,d.motif,
                    c.numero_candidature,f.libelle AS filiere,
                    s.libelle AS session
             FROM candidats ca
             INNER JOIN candidatures c ON c.id_candidat=ca.id_candidat
             INNER JOIN filieres f ON f.id_filiere=c.id_filiere
             INNER JOIN sessions_admission s ON s.id_session=c.id_session
             INNER JOIN decisions_admission d ON d.id_candidature=c.id_candidature
             INNER JOIN resultats_individuels r ON r.id_decision=d.id_decision
             INNER JOIN publications_session ps ON ps.id_session=c.id_session
             WHERE ca.id_utilisateur=:user
               AND ps.statut='PUBLIE'
               AND r.id_publication IS NOT NULL
             LIMIT 1"
        );
        $statement->execute(['user' => $userId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }
}

<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Verification\Repositories;

use PDO;

final class InstructionRepository
{
    public function __construct(private readonly PDO $database)
    {
    }

    public function listForCenter(?int $centerId, string $search = '', string $status = ''): array
    {
        $conditions = [];
        $params = [];
        if ($centerId !== null) {
            $conditions[] = 'd.id_centre = :center';
            $params['center'] = $centerId;
        }
        if ($search !== '') {
            $conditions[] = '(c.numero_candidature LIKE :search1
                OR dc.numero_dossier LIKE :search2
                OR ca.nom LIKE :search3
                OR ca.prenom LIKE :search4
                OR f.libelle LIKE :search5)';
            $like = '%' . $search . '%';
            $params['search1'] = $like;
            $params['search2'] = $like;
            $params['search3'] = $like;
            $params['search4'] = $like;
            $params['search5'] = $like;
        }
        if ($status !== '') {
            $conditions[] = 'c.etat_workflow = :status';
            $params['status'] = strtoupper(trim($status));
        }
        $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);

        $statement = $this->database->prepare(
            "SELECT c.id_candidature, c.numero_candidature, c.date_creation,
                    c.etat_workflow, ca.nom, ca.prenom, ca.email,
                    f.libelle AS filiere, s.libelle AS session,
                    dc.id_dossier, dc.numero_dossier,
                    dc.statut_conformite, dc.delai_regularisation,
                    d.id_centre
             FROM candidatures c
             INNER JOIN candidats ca ON ca.id_candidat = c.id_candidat
             INNER JOIN filieres f ON f.id_filiere = c.id_filiere
             INNER JOIN sessions_admission s ON s.id_session = c.id_session
             LEFT JOIN dossiers_candidature dc ON dc.id_candidature = c.id_candidature
             LEFT JOIN depots d ON d.id_candidature = c.id_candidature
             $where
             ORDER BY c.date_creation DESC
             LIMIT 100"
        );
        $statement->execute($params);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findForCenter(?int $centerId, int $candidatureId): ?array
    {
        $statement = $this->database->prepare(
            "SELECT c.*, ca.nom, ca.prenom, ca.email, ca.telephone,
                    ca.date_naissance, ca.lieu_naissance, ca.sexe,
                    ca.serie_bac, ca.statut_scolaire,
                    f.libelle AS filiere, s.libelle AS session,
                    dc.id_dossier, dc.numero_dossier,
                    dc.statut_conformite, dc.delai_regularisation,
                    d.id_centre
             FROM candidatures c
             INNER JOIN candidats ca ON ca.id_candidat = c.id_candidat
             INNER JOIN filieres f ON f.id_filiere = c.id_filiere
             INNER JOIN sessions_admission s ON s.id_session = c.id_session
             LEFT JOIN dossiers_candidature dc ON dc.id_candidature = c.id_candidature
             LEFT JOIN depots d ON d.id_candidature = c.id_candidature
             WHERE c.id_candidature = :candidature
               " . ($centerId === null ? '' : 'AND d.id_centre = :center') . "
             LIMIT 1"
        );
        $params = [
            'candidature' => $candidatureId,
        ];
        if ($centerId !== null) {
            $params['center'] = $centerId;
        }
        $statement->execute($params);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        $pieces = $this->database->prepare(
            "SELECT id_piece, type, statut_validite, nom_original,
                    nom_stockage, type_mime, taille_octets, date_upload,
                    date_verification, date_controle, motif_non_conformite,
                    id_verificateur
             FROM pieces_justificatives
             WHERE id_dossier = :dossier
             ORDER BY date_upload DESC, id_piece DESC"
        );
        $pieces->execute(['dossier' => (int) $row['id_dossier']]);
        $row['pieces'] = $pieces->fetchAll(PDO::FETCH_ASSOC);

        $history = $this->database->prepare(
            "SELECT id_instruction, role_utilisateur, type_decision,
                    resultat, motif, id_piece, id_centre_origine,
                    id_centre_destination, date_decision
             FROM instructions_dossier
             WHERE id_candidature = :candidature
             ORDER BY date_decision ASC, id_instruction ASC"
        );
        $history->execute(['candidature' => $candidatureId]);
        $row['historique_instruction'] = $history->fetchAll(PDO::FETCH_ASSOC);

        $stateHistory = $this->database->prepare(
            "SELECT ancien_etat, nouvel_etat, motif, date_transition
             FROM historique_etats_candidature
             WHERE id_candidature = :candidature
             ORDER BY date_transition ASC, id_historique ASC"
        );
        $stateHistory->execute(['candidature' => $candidatureId]);
        $row['historique_etats'] = $stateHistory->fetchAll(PDO::FETCH_ASSOC);
        return $row;
    }

    public function findPieceForCenter(?int $centerId, int $pieceId): ?array
    {
        $statement = $this->database->prepare(
            "SELECT p.*, c.id_candidature
             FROM pieces_justificatives p
             INNER JOIN dossiers_candidature dc ON dc.id_dossier = p.id_dossier
             INNER JOIN candidatures c ON c.id_candidature = dc.id_candidature
             INNER JOIN depots d ON d.id_candidature = c.id_candidature
             WHERE p.id_piece = :piece
               " . ($centerId === null ? '' : 'AND d.id_centre = :center') . "
             LIMIT 1"
        );
        $params = ['piece' => $pieceId];
        if ($centerId !== null) {
            $params['center'] = $centerId;
        }
        $statement->execute($params);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function controlPiece(
        int $pieceId,
        int $actorId,
        string $actorRole,
        string $status,
        ?string $motif
    ): void {
        $statement = $this->database->prepare(
            "UPDATE pieces_justificatives
             SET statut_validite = :status,
                 motif_non_conformite = :motif,
                 date_verification = CURRENT_DATE,
                 date_controle = CURRENT_TIMESTAMP,
                 id_verificateur = :actor
             WHERE id_piece = :piece"
        );
        $statement->execute([
            'status' => $status,
            'motif' => $motif,
            'actor' => $actorId,
            'piece' => $pieceId
        ]);
    }

    public function recordInstruction(array $data): void
    {
        $statement = $this->database->prepare(
            "INSERT INTO instructions_dossier
              (id_candidature, id_utilisateur, role_utilisateur,
               type_decision, resultat, motif, id_piece,
               id_centre_origine, id_centre_destination)
             VALUES
              (:candidature, :utilisateur, :role,
               :type_decision, :resultat, :motif, :piece,
               :origine, :destination)"
        );
        $statement->execute([
            'candidature' => $data['id_candidature'],
            'utilisateur' => $data['id_utilisateur'],
            'role' => $data['role_utilisateur'],
            'type_decision' => $data['type_decision'],
            'resultat' => $data['resultat'],
            'motif' => $data['motif'] ?? null,
            'piece' => $data['id_piece'] ?? null,
            'origine' => $data['id_centre_origine'] ?? null,
            'destination' => $data['id_centre_destination'] ?? null
        ]);
    }

    public function updateDeadline(int $candidatureId, string $deadline): void
    {
        $statement = $this->database->prepare(
            "UPDATE dossiers_candidature
             SET delai_regularisation = :deadline,
                 statut_conformite = 'A_CORRIGER'
             WHERE id_candidature = :candidature"
        );
        $statement->execute([
            'deadline' => $deadline,
            'candidature' => $candidatureId
        ]);
    }

    public function transfer(int $candidatureId, int $origin, int $destination, int $actorId, ?string $motif): void
    {
        $this->database->beginTransaction();
        try {
            $depot = $this->database->prepare(
                "UPDATE depots
                 SET id_centre = :destination
                 WHERE id_candidature = :candidature
                   AND id_centre = :origin"
            );
            $depot->execute([
                'destination' => $destination,
                'candidature' => $candidatureId,
                'origin' => $origin
            ]);
            if ($depot->rowCount() !== 1) {
                throw new \RuntimeException('Centre d’origine invalide ou dossier introuvable.');
            }

            $transfer = $this->database->prepare(
                "INSERT INTO transferts_candidatures
                  (id_candidature, id_centre_origine, id_centre_destination,
                   id_utilisateur, motif)
                 VALUES (:candidature, :origin, :destination, :actor, :motif)"
            );
            $transfer->execute([
                'candidature' => $candidatureId,
                'origin' => $origin,
                'destination' => $destination,
                'actor' => $actorId,
                'motif' => $motif
            ]);
            $this->database->commit();
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            throw $exception;
        }
    }

    public function findCenter(int $centerId): ?array
    {
        $statement = $this->database->prepare(
            'SELECT id_centre, code, libelle FROM centres_collecte WHERE id_centre = :center'
        );
        $statement->execute(['center' => $centerId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function listCenters(): array
    {
        return $this->database->query(
            'SELECT id_centre, code, libelle
             FROM centres_collecte
             ORDER BY libelle ASC'
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function hasAllRequiredPieces(int $candidatureId): bool
    {
        return $this->missingRequiredPieces($candidatureId) === [];
    }

    public function missingRequiredPieces(int $candidatureId): array
    {
        $required = [
            'PHOTO_IDENTITE',
            'ACTE_NAISSANCE',
            'ATTESTATION_TERMINALE',
            'RELEVE_BAC'
        ];
        $statement = $this->database->prepare(
            "SELECT COUNT(*)
             FROM pieces_justificatives p
             INNER JOIN dossiers_candidature dc ON dc.id_dossier = p.id_dossier
             WHERE dc.id_candidature = :candidature
               AND p.chemin_stockage IS NOT NULL
               AND p.nom_stockage IS NOT NULL
               AND p.type = :type"
        );
        $missing = [];
        foreach ($required as $type) {
            $statement->execute([
                'candidature' => $candidatureId,
                'type' => $type
            ]);
            if ((int) $statement->fetchColumn() < 1) {
                $missing[] = $type;
            }
        }
        $alternative = $this->database->prepare(
            "SELECT COUNT(*)
             FROM pieces_justificatives p
             INNER JOIN dossiers_candidature dc ON dc.id_dossier = p.id_dossier
             WHERE dc.id_candidature = :candidature
               AND p.chemin_stockage IS NOT NULL
               AND p.nom_stockage IS NOT NULL
               AND p.type IN ('DIPLOME_BAC','LISTE_ADMIS_BAC')"
        );
        $alternative->execute(['candidature' => $candidatureId]);
        if ((int) $alternative->fetchColumn() < 1) {
            $missing[] = 'DIPLOME_BAC ou LISTE_ADMIS_BAC';
        }
        return $missing;
    }

    public function allPiecesConforme(int $candidatureId): bool
    {
        $statement = $this->database->prepare(
            "SELECT COUNT(*)
             FROM pieces_justificatives p
             INNER JOIN dossiers_candidature dc ON dc.id_dossier = p.id_dossier
             WHERE dc.id_candidature = :candidature
               AND p.chemin_stockage IS NOT NULL"
        );
        $statement->execute(['candidature' => $candidatureId]);
        $count = (int) $statement->fetchColumn();
        if ($count < 1) {
            return false;
        }
        $nonConforme = $this->database->prepare(
            "SELECT COUNT(*)
             FROM pieces_justificatives p
             INNER JOIN dossiers_candidature dc ON dc.id_dossier = p.id_dossier
             WHERE dc.id_candidature = :candidature
               AND p.chemin_stockage IS NOT NULL
               AND p.statut_validite <> 'CONFORME'"
        );
        $nonConforme->execute(['candidature' => $candidatureId]);
        return (int) $nonConforme->fetchColumn() === 0;
    }

    public function hasProfileEligibilityDecision(int $candidatureId, bool $eligible): bool
    {
        $statement = $this->database->prepare(
            "SELECT 1
             FROM instructions_dossier
             WHERE id_candidature = :candidature
               AND type_decision = 'ELIGIBILITE_PROFIL'
               AND resultat = :resultat
             ORDER BY date_decision DESC, id_instruction DESC
             LIMIT 1"
        );
        $statement->execute([
            'candidature' => $candidatureId,
            'resultat' => $eligible ? 'ELIGIBLE' : 'NON_ELIGIBLE'
        ]);
        return $statement->fetchColumn() !== false;
    }
}

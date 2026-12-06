<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Candidature\Repositories;

use PDO;

final class PieceJustificativeRepository
{
    public function __construct(
        private PDO $database
    ) {
    }

    /**
     * Vérifie la propriété du dossier et verrouille les données
     * pendant l'opération de dépôt ou de régularisation.
     */
    public function findOwnedDossier(
        int $userId,
        int $candidatureId
    ): ?array {
        $sql = "
            SELECT
                d.id_dossier,
                d.statut_conformite,
                d.delai_regularisation,
                (
                    d.delai_regularisation IS NOT NULL
                    AND d.delai_regularisation > NOW()
                ) AS delai_regularisation_valide,
                c.id_candidature,
                c.etat_workflow,
                ca.nom,
                ca.prenom
            FROM candidats ca
            INNER JOIN candidatures c
                ON c.id_candidat = ca.id_candidat
            INNER JOIN dossiers_candidature d
                ON d.id_candidature = c.id_candidature
            WHERE ca.id_utilisateur = :user_id
              AND c.id_candidature = :candidature_id
            LIMIT 1
            FOR UPDATE
        ";

        $statement = $this->database->prepare($sql);

        $statement->execute([
            'user_id' => $userId,
            'candidature_id' => $candidatureId,
        ]);

        $result = $statement->fetch(PDO::FETCH_ASSOC);

        return $result ?: null;
    }

    /**
     * Recherche une pièce non conforme qui n'a pas encore été remplacée.
     */
    public function findPendingCorrectionPiece(
        int $dossierId,
        string $typePiece
    ): ?array {
        $sql = "
            SELECT
                id_piece,
                type,
                motif_non_conformite
            FROM pieces_justificatives
            WHERE id_dossier = :dossier_id
              AND type = :type
              AND statut_validite = 'NON_CONFORME'
              AND id_piece_remplacee IS NULL
              AND NOT EXISTS (
                  SELECT 1
                  FROM pieces_justificatives remplacement
                  WHERE remplacement.id_piece_remplacee = pieces_justificatives.id_piece
              )
            ORDER BY id_piece ASC
            LIMIT 1
            FOR UPDATE
        ";

        $statement = $this->database->prepare($sql);

        $statement->execute([
            'dossier_id' => $dossierId,
            'type' => $typePiece,
        ]);

        $result = $statement->fetch(PDO::FETCH_ASSOC);

        return $result ?: null;
    }

    /**
     * Compte les pièces non conformes qui n'ont pas encore
     * reçu de pièce de remplacement.
     */
    public function countOutstandingCorrections(
        int $dossierId
    ): int {
        $sql = "
            SELECT COUNT(*)
            FROM pieces_justificatives ancienne
            LEFT JOIN pieces_justificatives nouvelle
                ON nouvelle.id_piece_remplacee = ancienne.id_piece
            WHERE ancienne.id_dossier = :dossier_id
              AND ancienne.statut_validite = 'NON_CONFORME'
              AND nouvelle.id_piece IS NULL
        ";

        $statement = $this->database->prepare($sql);

        $statement->execute([
            'dossier_id' => $dossierId,
        ]);

        return (int) $statement->fetchColumn();
    }

    /**
     * Vérifie si le même fichier existe déjà dans le dossier.
     */
    public function existsByHash(
        int $dossierId,
        string $hash
    ): bool {
        $sql = "
            SELECT id_piece
            FROM pieces_justificatives
            WHERE id_dossier = :dossier_id
              AND empreinte_sha256 = :hash
            LIMIT 1
        ";

        $statement = $this->database->prepare($sql);

        $statement->execute([
            'dossier_id' => $dossierId,
            'hash' => $hash,
        ]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Crée une pièce justificative.
     * id_piece_remplacee reste NULL pour un dépôt initial.
     */
    public function create(array $data): int
    {
        $sql = "
            INSERT INTO pieces_justificatives (
                type,
                statut_validite,
                id_dossier,
                id_piece_remplacee,
                nom_original,
                nom_stockage,
                chemin_stockage,
                type_mime,
                taille_octets,
                empreinte_sha256,
                date_upload
            ) VALUES (
                :type,
                'EN_ATTENTE',
                :id_dossier,
                :id_piece_remplacee,
                :nom_original,
                NULL,
                NULL,
                :type_mime,
                :taille_octets,
                :empreinte_sha256,
                NOW()
            )
        ";

        $statement = $this->database->prepare($sql);

        $statement->execute([
            'type' => $data['type'],
            'id_dossier' => $data['id_dossier'],
            'id_piece_remplacee' => $data['id_piece_remplacee'],
            'nom_original' => $data['nom_original'],
            'type_mime' => $data['type_mime'],
            'taille_octets' => $data['taille_octets'],
            'empreinte_sha256' => $data['empreinte_sha256'],
        ]);

        return (int) $this->database->lastInsertId();
    }

    /**
     * Met à jour le nom et le chemin du fichier stocké.
     */
    public function updateStorageInfo(
        int $pieceId,
        string $storedName,
        string $relativePath
    ): void {
        $sql = "
            UPDATE pieces_justificatives
            SET nom_stockage = :nom_stockage,
                chemin_stockage = :chemin_stockage
            WHERE id_piece = :id_piece
        ";

        $statement = $this->database->prepare($sql);

        $statement->execute([
            'nom_stockage' => $storedName,
            'chemin_stockage' => $relativePath,
            'id_piece' => $pieceId,
        ]);
    }

    /**
     * Supprime un enregistrement créé si le stockage échoue.
     */
    public function deleteById(int $pieceId): void
    {
        $sql = "
            DELETE FROM pieces_justificatives
            WHERE id_piece = :id_piece
        ";

        $statement = $this->database->prepare($sql);
        $statement->execute([
            'id_piece' => $pieceId,
        ]);
    }
}

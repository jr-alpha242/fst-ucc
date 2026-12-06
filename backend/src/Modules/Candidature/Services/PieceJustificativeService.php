<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Candidature\Services;

use FstUcc\Backend\Modules\Candidature\Repositories\PieceJustificativeRepository;
use FstUcc\Backend\Modules\Workflow\Services\WorkflowService;
use FstUcc\Backend\Modules\Audit\Services\AuditService;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class PieceJustificativeService
{
    private const MAX_FILE_SIZE = 5 * 1024 * 1024;

    private const ALLOWED_MIME_TYPES = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    private const ALLOWED_DOCUMENT_TYPES = [
        'PHOTO_IDENTITE',
        'ACTE_NAISSANCE',
        'ATTESTATION_TERMINALE',
        'RELEVE_BAC',
        'DIPLOME_BAC',
        'LISTE_ADMIS_BAC',
    ];

    private string $storageRoot;

    public function __construct(
        private PieceJustificativeRepository $repository,
        string $storageRoot,
        private PDO $database,
        private WorkflowService $workflowService,
        private AuditService $auditService
    ) {
        $this->storageRoot = rtrim(
            $storageRoot,
            DIRECTORY_SEPARATOR
        );

        if (
            !is_dir($this->storageRoot)
            && !mkdir($this->storageRoot, 0750, true)
            && !is_dir($this->storageRoot)
        ) {
            throw new RuntimeException(
                'Impossible de créer le dossier de stockage des documents.'
            );
        }
    }

    /**
     * Dépose une pièce initiale ou remplace une pièce non conforme.
     */
    public function upload(
        int $userId,
        int $candidatureId,
        string $typePiece,
        array $file
    ): array {
        if ($userId <= 0 || $candidatureId <= 0) {
            throw new RuntimeException('Identifiants invalides.');
        }

        $typePiece = strtoupper(trim($typePiece));

        if (!in_array(
            $typePiece,
            self::ALLOWED_DOCUMENT_TYPES,
            true
        )) {
            throw new RuntimeException(
                'Le type de pièce justificative sélectionné est invalide.'
            );
        }

        // 1. Vérifier le fichier reçu.
        $this->validateUpload($file);

        $temporaryPath = $file['tmp_name'];

        $originalName = basename(
            str_replace('\\', '/', (string) $file['name'])
        );

        $originalName = trim($originalName);

        if ($originalName === '') {
            throw new RuntimeException(
                'Le nom du fichier est invalide.'
            );
        }

        $originalName = mb_substr(
            $originalName,
            0,
            255,
            'UTF-8'
        );

        $fileSize = (int) $file['size'];

        // 2. Contrôler le véritable type MIME.
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mimeType = $finfo->file($temporaryPath);

        if (
            !is_string($mimeType)
            || !isset(self::ALLOWED_MIME_TYPES[$mimeType])
        ) {
            throw new RuntimeException(
                'Format non autorisé. Formats acceptés : PDF, JPG et PNG.'
            );
        }

        // 3. Calculer l'empreinte du fichier.
        $hash = hash_file('sha256', $temporaryPath);

        if (!is_string($hash)) {
            throw new RuntimeException(
                'Impossible de vérifier le contenu du fichier.'
            );
        }

        // 4. Préparer le répertoire de stockage.
        $storageDirectory = $this->storageRoot
            . DIRECTORY_SEPARATOR
            . 'candidatures'
            . DIRECTORY_SEPARATOR
            . $candidatureId
            . DIRECTORY_SEPARATOR
            . 'pieces';

        if (
            !is_dir($storageDirectory)
            && !mkdir($storageDirectory, 0750, true)
            && !is_dir($storageDirectory)
        ) {
            throw new RuntimeException(
                'Impossible de préparer le dossier de destination.'
            );
        }

        $pieceId = 0;
        $anciennePieceId = null;
        $destination = null;
        $fileMoved = false;

        try {
            // 5. Début de la transaction.
            if (!$this->database->beginTransaction()) {
                throw new RuntimeException(
                    'Impossible de démarrer la transaction.'
                );
            }

            // 6. Vérifier la propriété et verrouiller le dossier.
            $dossier = $this->repository->findOwnedDossier(
                $userId,
                $candidatureId
            );

            if ($dossier === null) {
                throw new RuntimeException(
                    'Candidature introuvable ou accès non autorisé.'
                );
            }

            $dossierId = (int) $dossier['id_dossier'];

            $etat = strtoupper(
                (string) ($dossier['etat_workflow'] ?? '')
            );

            // 7. Déterminer s'il s'agit d'un dépôt initial
            // ou d'une régularisation.
            if ($etat === 'BROUILLON') {
                $anciennePieceId = null;
            } elseif ($etat === 'A_CORRIGER') {
                // Le délai doit exister et ne pas être dépassé.
                if (
                    (int) ($dossier['delai_regularisation_valide'] ?? 0)
                    !== 1
                ) {
                    throw new RuntimeException(
                        'Le délai de régularisation est absent ou expiré.'
                    );
                }

                // Seule une pièce déclarée non conforme peut être remplacée.
                $anciennePiece = $this->repository
                    ->findPendingCorrectionPiece(
                        $dossierId,
                        $typePiece
                    );

                if ($anciennePiece === null) {
                    throw new RuntimeException(
                        'Cette pièce ne fait pas partie des corrections demandées ou a déjà été remplacée.'
                    );
                }

                $anciennePieceId = (int) $anciennePiece['id_piece'];
            } else {
                throw new RuntimeException(
                    'Le dépôt de pièces n’est plus autorisé pour cette candidature.'
                );
            }

            // 8. Refuser les fichiers déjà déposés.
            if ($this->repository->existsByHash($dossierId, $hash)) {
                throw new RuntimeException(
                    'Ce document a déjà été déposé dans ce dossier.'
                );
            }

            // 9. Créer l'enregistrement en base.
            try {
                $pieceId = $this->repository->create([
                    'type' => $typePiece,
                    'id_dossier' => $dossierId,
                    'id_piece_remplacee' => $anciennePieceId,
                    'nom_original' => $originalName,
                    'type_mime' => $mimeType,
                    'taille_octets' => $fileSize,
                    'empreinte_sha256' => $hash,
                ]);
            } catch (PDOException $exception) {
                $errorInfo = $exception->errorInfo ?? [];

                if (
                    ($errorInfo[0] ?? null) === '23000'
                    && (int) ($errorInfo[1] ?? 0) === 1062
                    && $this->repository->existsByHash($dossierId, $hash)
                ) {
                    throw new RuntimeException(
                        'Ce document a déjà été déposé dans ce dossier.',
                        0,
                        $exception
                    );
                }

                if (
                    ($errorInfo[0] ?? null) === '23000'
                    && (int) ($errorInfo[1] ?? 0) === 1062
                    && $anciennePieceId !== null
                ) {
                    throw new RuntimeException(
                        'Cette pièce a déjà été remplacée. Elle ne peut plus être remplacée une seconde fois.',
                        0,
                        $exception
                    );
                }

                throw $exception;
            }

            // 10. Construire le nom du fichier.
            $nom = $this->sanitizeFilenamePart(
                (string) $dossier['nom']
            );

            $prenom = $this->sanitizeFilenamePart(
                (string) $dossier['prenom']
            );

            $extension = self::ALLOWED_MIME_TYPES[$mimeType];

            $storedName = $nom
                . '_'
                . $prenom
                . '_'
                . $pieceId
                . '_'
                . $typePiece
                . '.'
                . $extension;

            $destination = $storageDirectory
                . DIRECTORY_SEPARATOR
                . $storedName;

            $relativePath = 'candidatures/'
                . $candidatureId
                . '/pieces/'
                . $storedName;

            // 11. Déplacer le fichier physique.
            if (!move_uploaded_file($temporaryPath, $destination)) {
                throw new RuntimeException(
                    'Le déplacement du fichier vers le stockage a échoué.'
                );
            }

            $fileMoved = true;

            @chmod($destination, 0640);

            // 12. Enregistrer le chemin du fichier.
            $this->repository->updateStorageInfo(
                $pieceId,
                $storedName,
                $relativePath
            );

            // 13. Tracer le dépôt ou le remplacement.
            $this->auditService->record(
                $userId,
                'PIECE_JUSTIFICATIVE',
                $anciennePieceId !== null ? 'REMPLACEMENT' : 'DEPOT',
                $anciennePieceId !== null
                    ? [
                        'id_piece' => $anciennePieceId,
                        'id_dossier' => $dossierId,
                        'type' => $typePiece,
                        'statut' => 'NON_CONFORME',
                    ]
                    : null,
                [
                    'id_piece' => $pieceId,
                    'id_piece_remplacee' => $anciennePieceId,
                    'id_dossier' => $dossierId,
                    'type' => $typePiece,
                    'statut' => 'EN_ATTENTE',
                    'nom_original' => $originalName,
                ],
                $anciennePieceId !== null
                    ? 'Pièce justificative remplacée avec succès.'
                    : 'Pièce justificative déposée avec succès.',
                (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')
            );

            // 14. Si c'est une régularisation, vérifier
            // s'il reste des pièces non conformes à remplacer.
            $regularisationTerminee = false;

            if ($etat === 'A_CORRIGER') {
                $correctionsRestantes = $this->repository
                    ->countOutstandingCorrections($dossierId);

                if ($correctionsRestantes === 0) {
                    // Le changement d'état est réservé au WorkflowService.
                    $this->workflowService->regularize(
                        $userId,
                        $candidatureId,
                        (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')
                    );

                    $regularisationTerminee = true;
                }
            }

            // 15. Valider définitivement la transaction.
            if (!$this->database->commit()) {
                throw new RuntimeException(
                    'Impossible de valider la transaction.'
                );
            }

            return [
                'id_piece' => $pieceId,
                'id_piece_remplacee' => $anciennePieceId,
                'id_candidature' => $candidatureId,
                'type_piece' => $typePiece,
                'nom_original' => $originalName,
                'nom_stockage' => $storedName,
                'chemin_stockage' => $relativePath,
                'type_mime' => $mimeType,
                'taille_octets' => $fileSize,
                'statut' => 'EN_ATTENTE',
                'regularisation_terminee' => $regularisationTerminee,
                'etat_workflow' => $regularisationTerminee
                    ? 'EN_VERIFICATION'
                    : $etat,
            ];
        } catch (Throwable $exception) {
            // Annuler toutes les écritures SQL.
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }

            // Supprimer le fichier physique si la transaction échoue.
            if (
                $fileMoved
                && is_string($destination)
                && is_file($destination)
            ) {
                @unlink($destination);
            }

            throw $exception;
        }
    }

    /**
     * Nettoie un nom pour pouvoir l'utiliser dans un nom de fichier.
     */
    private function sanitizeFilenamePart(string $value): string
    {
        $value = trim($value);

        if (function_exists('iconv')) {
            $converted = iconv(
                'UTF-8',
                'ASCII//TRANSLIT//IGNORE',
                $value
            );

            if (is_string($converted)) {
                $value = $converted;
            }
        }

        $value = strtoupper($value);

        $value = preg_replace('/[^A-Z0-9]+/', '_', $value) ?? '';

        $value = trim($value, '_');

        if ($value === '') {
            return 'CANDIDAT';
        }

        return substr($value, 0, 80);
    }

    /**
     * Vérifie la validité du fichier téléversé.
     */
    private function validateUpload(array $file): void
    {
        if (
            !isset(
                $file['error'],
                $file['tmp_name'],
                $file['name'],
                $file['size']
            )
            || !is_string($file['tmp_name'])
            || !is_string($file['name'])
        ) {
            throw new RuntimeException(
                'Aucun fichier valide reçu.'
            );
        }

        if ((int) $file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException(
                $this->uploadErrorMessage((int) $file['error'])
            );
        }

        if (!is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException(
                'Fichier téléversé non reconnu.'
            );
        }

        if (
            (int) $file['size'] <= 0
            || (int) $file['size'] > self::MAX_FILE_SIZE
        ) {
            throw new RuntimeException(
                'Le fichier doit avoir une taille comprise entre 1 octet et 5 Mo.'
            );
        }

        if (!class_exists(\finfo::class)) {
            throw new RuntimeException(
                'L’extension PHP Fileinfo est nécessaire pour contrôler les fichiers.'
            );
        }
    }

    /**
     * Message adapté à chaque erreur PHP d'upload.
     */
    private function uploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE,
            UPLOAD_ERR_FORM_SIZE =>
                'Le fichier dépasse la taille maximale autorisée.',

            UPLOAD_ERR_PARTIAL =>
                'Le fichier a été envoyé partiellement.',

            UPLOAD_ERR_NO_FILE =>
                'Veuillez sélectionner un fichier.',

            UPLOAD_ERR_NO_TMP_DIR =>
                'Le dossier temporaire PHP est indisponible.',

            UPLOAD_ERR_CANT_WRITE =>
                'Impossible d’écrire le fichier sur le serveur.',

            UPLOAD_ERR_EXTENSION =>
                'Une extension PHP a interrompu le téléversement.',

            default =>
                'Erreur inconnue pendant le téléversement.',
        };
    }
}

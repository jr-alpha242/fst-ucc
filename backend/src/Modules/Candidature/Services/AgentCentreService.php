<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Candidature\Services;

use DateTimeImmutable;
use DomainException;
use PDO;
use RuntimeException;
use FstUcc\Backend\Modules\Candidature\Repositories\AgentCentreRepository;
use FstUcc\Backend\Modules\Workflow\Services\WorkflowService;

final class AgentCentreService
{
    public function __construct(
        private readonly PDO $database,
        private readonly AgentCentreRepository $repository,
        private readonly WorkflowService $workflowService
    ) {
    }

    public function register(
        int $agentId,
        int $centerId,
        array $data,
        string $ipAddress
    ): array {
        if ($agentId <= 0 || $centerId <= 0) {
            throw new DomainException(
                'Les informations de l’agent ou du centre sont invalides.'
            );
        }

        $candidateData = $this->validateCandidateData($data);

        $filiereId = filter_var(
            $data['id_filiere'] ?? null,
            FILTER_VALIDATE_INT
        );

        $sessionId = filter_var(
            $data['id_session'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$filiereId || !$sessionId || $filiereId <= 0 || $sessionId <= 0) {
            throw new DomainException(
                'Veuillez sélectionner une filière et une session valides.'
            );
        }

        $academicYear = $this->repository->getSessionAcademicYear($sessionId);

        if (
            $academicYear === null
            || !preg_match('/^\d{4}-\d{4}$/', $academicYear)
        ) {
            throw new DomainException(
                'La session sélectionnée est introuvable ou invalide.'
            );
        }

        if (!$this->repository->filiereExists($filiereId)) {
            throw new DomainException(
                'La filière sélectionnée est introuvable.'
            );
        }

        $this->database->beginTransaction();

        try {
            // Réutiliser le profil existant si son adresse e-mail existe déjà.
            $candidate = $this->repository->findCandidateByEmail(
                $candidateData['email']
            );

            if ($candidate !== null) {
                $candidateId = (int) $candidate['id_candidat'];
            } else {
                // Aucun compte utilisateur n'est créé automatiquement.
                $candidateData['identifiant'] =
                    'CAND-' . strtoupper(bin2hex(random_bytes(6)));

                $candidateId = $this->repository->createCandidate(
                    $candidateData
                );
            }

            if (
                $this->repository->candidatureExists(
                    $candidateId,
                    $sessionId
                )
            ) {
                throw new DomainException(
                    'Ce candidat possède déjà une candidature pour cette session.'
                );
            }

            $reference = strtoupper(bin2hex(random_bytes(5)));

            $candidatureNumber = 'CAND-' . $academicYear . '-' . $reference;
            $dossierNumber = 'DOS-' . $academicYear . '-' . $reference;

            $candidatureId = $this->repository->createCandidature(
                $candidatureNumber,
                $candidateId,
                $filiereId,
                $sessionId
            );

            $dossierId = $this->repository->createDossier(
                $dossierNumber,
                $candidatureId
            );

            $this->repository->createPhysicalDeposit(
                $candidatureId,
                $centerId
            );

            // Le changement d'état et son audit passent par WorkflowService.
            $this->workflowService->submit(
                $agentId,
                $candidatureId,
                $ipAddress
            );

            $this->database->commit();

            return [
                'id_candidat' => $candidateId,
                'id_candidature' => $candidatureId,
                'id_dossier' => $dossierId,
                'numero_candidature' => $candidatureNumber,
                'numero_dossier' => $dossierNumber,
                'mode_depot' => 'PHYSIQUE',
                'etat_workflow' => 'SOUMIS'
            ];
        } catch (\Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }

            throw $exception;
        }
    }

    private function validateCandidateData(array $data): array
    {
        $requiredFields = [
            'nom',
            'prenom',
            'email',
            'date_naissance',
            'lieu_naissance',
            'serie_bac',
            'statut_scolaire'
        ];

        foreach ($requiredFields as $field) {
            if (
                !isset($data[$field])
                || !is_string($data[$field])
                || trim($data[$field]) === ''
            ) {
                throw new DomainException(
                    'Le champ ' . $field . ' est obligatoire.'
                );
            }
        }

        $email = trim($data['email']);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException(
                'L’adresse e-mail du candidat est invalide.'
            );
        }

        $date = DateTimeImmutable::createFromFormat(
            '!Y-m-d',
            $data['date_naissance']
        );

        if (
            $date === false
            || $date->format('Y-m-d') !== $data['date_naissance']
        ) {
            throw new DomainException(
                'La date de naissance doit respecter le format AAAA-MM-JJ.'
            );
        }

        $status = $data['statut_scolaire'];

        if (!in_array(
            $status,
            ['TITULAIRE_BAC', 'ELEVE_TERMINALE'],
            true
        )) {
            throw new DomainException(
                'Le statut scolaire sélectionné est invalide.'
            );
        }

        $fields = [
            'nom' => 100,
            'prenom' => 100,
            'lieu_naissance' => 150,
            'serie_bac' => 10
        ];

        foreach ($fields as $field => $maxLength) {
            if (mb_strlen(trim($data[$field])) > $maxLength) {
                throw new DomainException(
                    'Le champ ' . $field . ' dépasse la longueur autorisée.'
                );
            }
        }

        $telephone = isset($data['telephone'])
            ? trim((string) $data['telephone'])
            : null;

        if ($telephone === '') {
            $telephone = null;
        }

        if ($telephone !== null && mb_strlen($telephone) > 30) {
            throw new DomainException(
                'Le numéro de téléphone est trop long.'
            );
        }

        return [
            'identifiant' => '',
            'nom' => trim($data['nom']),
            'prenom' => trim($data['prenom']),
            'email' => $email,
            'telephone' => $telephone,
            'date_naissance' => $data['date_naissance'],
            'lieu_naissance' => trim($data['lieu_naissance']),
            'serie_bac' => trim($data['serie_bac']),
            'statut_scolaire' => $status
        ];
    }
}

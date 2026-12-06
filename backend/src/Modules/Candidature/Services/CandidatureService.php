<?php
declare(strict_types=1);

namespace FstUcc\Backend\Modules\Candidature\Services;

use FstUcc\Backend\Modules\Candidature\Repositories\CandidatureRepository;
use FstUcc\Backend\Modules\Workflow\Services\WorkflowService;
use PDO;
use DomainException;
use RuntimeException;
use Throwable;

final class CandidatureService
{
    public function __construct(
        private CandidatureRepository $repository,
        private PDO $connection,
        private WorkflowService $workflowService
    ) {
    }

    public function getReferenceData(): array
    {
        return $this->repository->getReferenceData();
    }

    /**
     * UC2.1 - Créer une candidature.
     */
    public function create(
        int $userId,
        int $filiereId,
        int $sessionId
    ): array {
        if (
            $userId <= 0 ||
            $filiereId <= 0 ||
            $sessionId <= 0
        ) {
            throw new RuntimeException(
                'Les informations de candidature sont invalides.'
            );
        }

        $candidateId = $this->repository->findCandidateIdByUser($userId);

        if ($candidateId === null) {
            throw new DomainException(
                'Aucun profil candidat n’est associé à ce compte.'
            );
        }

        if (!$this->repository->filiereExists($filiereId)) {
            throw new RuntimeException(
                'La filière sélectionnée est introuvable.'
            );
        }

        $academicYear = $this->repository->getSessionAcademicYear($sessionId);

        if ($academicYear === null) {
            throw new RuntimeException(
                'La session d’admission sélectionnée est introuvable.'
            );
        }

      if (!preg_match('/^\d{4}-\d{4}$/', $academicYear)) {
    throw new RuntimeException(
        'L’année académique de la session est invalide.'
    );
      }

      $window = $this->repository->getSessionDepotWindow($sessionId);
      if (
    $window === null
    || $window['date_debut_depot'] > date('Y-m-d')
    || $window['date_limite_depot'] < date('Y-m-d')
      ) {
    throw new RuntimeException(
        'Cette session d’admission n’est pas ouverte aux dépôts.'
    );
      }

      $window = $this->repository->getSessionDepotWindow($sessionId);
      if (
    $window === null
    || $window['date_debut_depot'] > date('Y-m-d')
    || $window['date_limite_depot'] < date('Y-m-d')
      ) {
    throw new RuntimeException(
        'Cette session d’admission n’est pas ouverte aux dépôts.'
    );
}

        if (
            $this->repository->existsByCandidateAndSession(
                $candidateId,
                $sessionId
            )
        ) {
            throw new DomainException(
                'Vous possédez déjà une candidature pour cette session.'
            );
        }

        $reference = strtoupper(bin2hex(random_bytes(4)));

        $candidatureNumber = 'CAND-' . $academicYear . '-' . $reference;
        $dossierNumber = 'DOS-' . $academicYear . '-' . $reference;

        return $this->repository->createWithDossier(
            [
                'numero_candidature' => $candidatureNumber,
                'id_candidat' => $candidateId,
                'id_filiere' => $filiereId,
                'id_session' => $sessionId
            ],
            [
                'numero_dossier' => $dossierNumber
            ]
        );
    }

    /**
     * UC2.2 - Soumettre une candidature.
     *
     * La soumission comprend :
     * - Le contrôle de propriété de la candidature.
     * - Le contrôle de son état.
     * - Le contrôle du centre de collecte.
     * - Le contrôle des pièces obligatoires.
     * - L'enregistrement du dépôt en ligne.
     * - Le changement d'état par le module Workflow.
     * - L'enregistrement de l'audit par le module Workflow.
     *
     * Toutes les opérations sont réalisées dans une transaction.
     */
    public function submit(
        int $userId,
        int $candidatureId,
        int $centerId,
        string $ipAddress
    ): array {
        if (
            $userId <= 0 ||
            $candidatureId <= 0 ||
            $centerId <= 0
        ) {
            throw new RuntimeException(
                'Les informations de soumission sont invalides.'
            );
        }

        try {
            $this->connection->beginTransaction();

            /*
             * 1. Vérifier que la candidature appartient au candidat.
             * La ligne est verrouillée pendant la transaction.
             */
            $candidature = $this->repository
                ->findOwnedCandidatureForUpdate(
                    $userId,
                    $candidatureId
                );

            if ($candidature === null) {
                throw new DomainException(
                    'Cette candidature est introuvable ou ne vous appartient pas.'
                );
            }

            /*
             * 2. Vérifier l'état actuel de la candidature.
             */
            if ($candidature['etat_workflow'] !== 'BROUILLON') {
                throw new DomainException(
                    'Cette candidature ne peut plus être soumise. '
                    . 'Son état actuel est : '
                    . $candidature['etat_workflow']
                    . '.'
                );
            }

            $window = $this->repository->getSessionDepotWindow(
                (int) $candidature['id_session']
            );
            if (
                $window === null
                || $window['date_debut_depot'] > date('Y-m-d')
                || $window['date_limite_depot'] < date('Y-m-d')
            ) {
                throw new RuntimeException(
                    'La période de dépôt de cette session est actuellement fermée.'
                );
            }

            /*
             * 3. Vérifier le centre de collecte sélectionné.
             */
            if (!$this->repository->centerExists($centerId)) {
                throw new RuntimeException(
                    'Le centre de collecte sélectionné est introuvable.'
                );
            }

            /*
             * 4. Vérifier qu'aucun dépôt n'a déjà été effectué.
             */
            if ($this->repository->hasDeposit($candidatureId)) {
                throw new DomainException(
                    'Un dépôt existe déjà pour cette candidature.'
                );
            }

            /*
             * 5. Retrouver le dossier associé à la candidature.
             */
            $dossierId = $this->repository
                ->findDossierIdByCandidature($candidatureId);

            if ($dossierId === null) {
                throw new RuntimeException(
                    'Le dossier associé à cette candidature est introuvable.'
                );
            }

            /*
             * UC2.2 — UC2.5:
             * La soumission transmet techniquement le dossier au circuit de
             * traitement. Le contrôle métier de conformité des pièces appartient
             * exclusivement à P3 et ne doit pas être exécuté à cette étape.
             */

            /*
             * 7. Enregistrer le dépôt en ligne et le centre choisi.
             */
            $this->repository->createOnlineDeposit(
                $candidatureId,
                $centerId
            );

            /*
             * 8. Faire évoluer l'état par le module Workflow.
             *
             * Le module Workflow se charge également de l'audit.
             * Il utilise la même connexion PDO et la même transaction.
             */
            $this->workflowService->submit(
                $userId,
                $candidatureId,
                $ipAddress
            );

            /*
             * 9. Valider toutes les opérations.
             */
            $this->connection->commit();

            return [
                'id_candidature' => $candidatureId,
                'numero_candidature' => $candidature['numero_candidature'],
                'id_centre' => $centerId,
                'etat_workflow' => 'SOUMIS',
                'mode_depot' => 'EN_LIGNE'
            ];

        } catch (Throwable $exception) {
            /*
             * En cas d'erreur, annuler toutes les opérations.
             */
            if ($this->connection->inTransaction()) {
                $this->connection->rollBack();
            }

            throw $exception;
        }
    }
}

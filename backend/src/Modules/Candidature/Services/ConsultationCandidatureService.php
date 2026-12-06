<?php
declare(strict_types=1);

namespace FstUcc\Backend\Modules\Candidature\Services;

use FstUcc\Backend\Modules\Candidature\Repositories\ConsultationCandidatureRepository;
use DomainException;

final class ConsultationCandidatureService
{
    public function __construct(
        private ConsultationCandidatureRepository $repository
    ) {
    }

    public function getMyCandidatures(int $userId): array
    {
        $candidateId = $this->repository->findCandidateIdByUser($userId);

        if ($candidateId === null) {
            throw new DomainException(
                'Aucun profil candidat n’est associé à votre compte.'
            );
        }

        return $this->repository->findAllByCandidate($candidateId);
    }

    public function getMyDashboard(int $userId): array
    {
        return $this->repository->getCandidateDashboard($userId);
    }

    public function getMyCandidatureDetail(
        int $userId,
        int $candidatureId
    ): ?array {
        if ($candidatureId <= 0) {
            throw new DomainException(
                'Identifiant de candidature invalide.'
            );
        }

        $candidateId = $this->repository->findCandidateIdByUser($userId);

        if ($candidateId === null) {
            throw new DomainException(
                'Aucun profil candidat n’est associé à votre compte.'
            );
        }

        $candidature = $this->repository->findOneByCandidate(
            $candidatureId,
            $candidateId
        );

        if ($candidature === null) {
            return null;
        }

        $pieces = [];

        if (!empty($candidature['id_dossier'])) {
            $pieces = $this->repository->findPiecesByDossier(
                (int) $candidature['id_dossier']
            );
        }

        $candidature['pieces'] = $pieces;
        $candidature['nombre_pieces'] = count($pieces);

        return $candidature;
    }

    public function getMyPieceForDownload(
        int $userId,
        int $pieceId
    ): ?array {
        if ($pieceId <= 0) {
            throw new DomainException(
                'Identifiant de pièce justificative invalide.'
            );
        }

        return $this->repository->findPieceByCandidateUser(
            $pieceId,
            $userId
        );
    }
}

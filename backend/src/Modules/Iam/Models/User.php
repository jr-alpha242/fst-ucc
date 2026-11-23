<?php

namespace FstUcc\Backend\Modules\Iam\Models;

class User
{
    public const STATUT_EN_ATTENTE_ACTIVATION = 'EN_ATTENTE_ACTIVATION';
    public const STATUT_ACTIF = 'ACTIF';
    public const STATUT_SUSPENDU = 'SUSPENDU';
    public const STATUT_DESACTIVE = 'DESACTIVE';

    public function __construct(
        private ?int $id = null,
        private string $identifiantConnexion = '',
        private string $motDePasseHash = '',
        private string $role = '',
        private string $statutCompte = self::STATUT_ACTIF,
        private ?int $idCentre = null,
        private ?string $email = null,
        private int $authVersion = 0
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdentifiantConnexion(): string
    {
        return $this->identifiantConnexion;
    }

    public function getMotDePasseHash(): string
    {
        return $this->motDePasseHash;
    }

    public function getRole(): string
    {
        return $this->role;
    }

    public function getStatutCompte(): string
    {
        return $this->statutCompte;
    }

    public function getIdCentre(): ?int
    {
        return $this->idCentre;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function getAuthVersion(): int
    {
        return $this->authVersion;
    }

    public function isActif(): bool
    {
        return $this->statutCompte === self::STATUT_ACTIF;
    }

    public function canLogin(): bool
    {
        return $this->isActif();
    }
}
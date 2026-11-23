<?php

namespace FstUcc\Backend\Modules\Iam\Services;

use FstUcc\Backend\Modules\Iam\Models\User;
use FstUcc\Backend\Modules\Iam\Repositories\UserRepository;

class AuthService
{
    private UserRepository $userRepository;

    public function __construct(UserRepository $userRepository)
    {
        $this->userRepository = $userRepository;
    }

    /**
     * Authentifier un utilisateur.
     *
     * Retourne l'utilisateur si les identifiants sont corrects
     * et si son compte est actif.
     *
     * Retourne null dans tous les autres cas.
     */
    public function authenticate(
        string $identifiant,
        string $motDePasse
    ): ?User {
        $identifiant = trim($identifiant);

        if ($identifiant === '' || $motDePasse === '') {
            return null;
        }

        $user = $this->userRepository
            ->findByIdentifiantConnexion($identifiant);

        if ($user === null) {
            return null;
        }

        if (!$user->canLogin()) {
            return null;
        }

        if (!password_verify(
            $motDePasse,
            $user->getMotDePasseHash()
        )) {
            return null;
        }

        return $user;
    }
}
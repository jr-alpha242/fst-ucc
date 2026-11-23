<?php
declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Services;

use FstUcc\Backend\Modules\Iam\Models\Role;
use FstUcc\Backend\Modules\Iam\Models\User;
use RuntimeException;

class SessionManager
{
    private const SESSION_NAME = 'FSTUCCSESSID';
    private const SESSION_TIMEOUT = 1800;
    private const TWO_FACTOR_TIMEOUT = 300;

    /**
     * Demarre la session securisee.
     */
    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (headers_sent()) {
            throw new RuntimeException(
                'Impossible de demarrer la session : les en-tetes sont deja envoyes.'
            );
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');

        session_name(self::SESSION_NAME);

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => isset($_SERVER['HTTPS'])
                && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true,
            'samesite' => 'Lax'
        ]);

        session_start();

        if (
            isset($_SESSION['last_activity'])
            && time() - (int) $_SESSION['last_activity'] > self::SESSION_TIMEOUT
        ) {
            $this->destroy();
            $this->start();

            return;
        }

        $_SESSION['last_activity'] = time();
    }

    /**
     * Retourne le jeton CSRF de la session.
     *
     * Le jeton est conserve lors des regenerations
     * de l'identifiant de session.
     */
    public function getCsrfToken(): string
    {
        $this->start();

        if (
            !isset($_SESSION['csrf_token'])
            || !is_string($_SESSION['csrf_token'])
            || $_SESSION['csrf_token'] === ''
        ) {
            $_SESSION['csrf_token'] = bin2hex(
                random_bytes(32)
            );
        }

        return $_SESSION['csrf_token'];
    }

    /**
     * Verifie le jeton CSRF transmis par le client.
     */
    public function validateCsrfToken(
        ?string $submittedToken
    ): bool {
        if (
            $submittedToken === null
            || $submittedToken === ''
        ) {
            return false;
        }

        $this->start();

        $sessionToken = $_SESSION['csrf_token'] ?? null;

        if (
            !is_string($sessionToken)
            || $sessionToken === ''
        ) {
            return false;
        }

        return hash_equals(
            $sessionToken,
            $submittedToken
        );
    }

    /**
     * Connexion directe reservee aux comptes sans obligation 2FA.
     */
    public function login(User $user): void
    {
        if (Role::requiresTwoFactor($user->getRole())) {
            throw new RuntimeException(
                'La validation de la double authentification est obligatoire.'
            );
        }

        $this->establishAuthenticatedSession($user);
    }

    /**
     * Enregistre une authentification par mot de passe en attente de 2FA.
     */
    public function beginTwoFactorChallenge(
        User $user,
        bool $setupRequired
    ): void {
        $this->start();

        if (
            !$user->canLogin()
            || $user->getId() === null
            || !Role::requiresTwoFactor($user->getRole())
        ) {
            throw new RuntimeException(
                'Ce compte ne peut pas ouvrir un defi 2FA.'
            );
        }

        session_regenerate_id(true);

        unset(
            $_SESSION['user'],
            $_SESSION['authenticated_at']
        );

        $_SESSION['pending_two_factor'] = [
            'id' => $user->getId(),
            'identifiant' => $user->getIdentifiantConnexion(),
            'role' => $user->getRole(),
            'id_centre' => $user->getIdCentre(),
            'setup_required' => $setupRequired,
            'created_at' => time()
        ];

        $_SESSION['last_activity'] = time();
    }

    /**
     * Retourne le defi 2FA s'il est encore valide.
     */
    public function getPendingTwoFactorUser(): ?array
    {
        $this->start();

        $pending = $_SESSION['pending_two_factor'] ?? null;

        if (!is_array($pending)) {
            return null;
        }

        if (
            !isset($pending['created_at'])
            || time() - (int) $pending['created_at'] > self::TWO_FACTOR_TIMEOUT
        ) {
            unset($_SESSION['pending_two_factor']);

            return null;
        }

        return $pending;
    }

    /**
     * Termine la connexion apres validation de la 2FA.
     */
    public function completeTwoFactorLogin(User $user): void
    {
        $pending = $this->getPendingTwoFactorUser();

        if (
            $pending === null
            || (int) $pending['id'] !== (int) $user->getId()
            || !Role::requiresTwoFactor($user->getRole())
            || !$user->canLogin()
        ) {
            throw new RuntimeException(
                'Le defi de double authentification est invalide.'
            );
        }

        $this->establishAuthenticatedSession($user);
    }

    /**
     * Retourne les informations de l'utilisateur connecte.
     */
    public function getUser(): ?array
    {
        $this->start();

        $user = $_SESSION['user'] ?? null;

        return is_array($user) ? $user : null;
    }

    /**
     * Verifie si un utilisateur est authentifie.
     */
    public function isAuthenticated(): bool
    {
        return $this->getUser() !== null;
    }

    /**
     * Ferme la session de l'utilisateur.
     */
    public function logout(): void
    {
        $this->start();

        $this->destroy();
    }

    /**
     * Cree une session authentifiee.
     */
    private function establishAuthenticatedSession(
        User $user
    ): void {
        $this->start();

        if (
            !$user->canLogin()
            || $user->getId() === null
        ) {
            throw new RuntimeException(
                'Ce compte ne peut pas ouvrir une session.'
            );
        }

        session_regenerate_id(true);

        unset($_SESSION['pending_two_factor']);

        $_SESSION['user'] = [
            'id' => $user->getId(),
            'identifiant' => $user->getIdentifiantConnexion(),
            'role' => $user->getRole(),
            'id_centre' => $user->getIdCentre(),
            'auth_version' => $user->getAuthVersion()
        ];

        $_SESSION['last_activity'] = time();
        $_SESSION['authenticated_at'] = time();
    }

    /**
     * Detruit completement la session.
     */
    private function destroy(): void
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();

            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite'] ?? 'Lax'
                ]
            );
        }

        session_destroy();
    }
}

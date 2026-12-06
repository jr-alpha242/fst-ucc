<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Iam\Controllers;

use FstUcc\Backend\Core\Controller;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Core\Security\RateLimitService;
use FstUcc\Backend\Modules\Iam\Services\AccountService;
use FstUcc\Backend\Modules\Iam\Validators\CandidateRegistrationValidator;
use InvalidArgumentException;
use Throwable;

class AccountController extends Controller
{
    public function __construct(
        private readonly AccountService $accountService,
        private readonly RateLimitService $rateLimit
    ) {
        parent::__construct();
    }

    public function registerCandidate(): void
    {
        $this->limitRequest('ACTIVATION_COMPTE');
        $data = $this->request->getBody();
        $passwordConfirmation = $data['password_confirmation'] ?? null;

        if (
            !isset($data['password'])
            || !is_string($data['password'])
            || !is_string($passwordConfirmation)
            || !hash_equals($data['password'], $passwordConfirmation)
        ) {
            Response::error(
                "Les mots de passe ne correspondent pas.",
                422
            );
        }

        try {
            $result = $this->accountService->registerCandidate($data);
            Response::success(
                "Votre compte candidat a été créé. Vous pouvez maintenant vous connecter.",
                $result,
                201
            );
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            $this->logFailure('candidate registration', $exception);
            Response::error(
                "Impossible de créer le compte candidat.",
                409
            );
        }
    }

    public function requestCandidateRegistrationCode(): void
    {
        $this->limitRequest('ACTIVATION_COMPTE');
        $email = $this->request->input('email');
        if (!is_string($email)) {
            Response::error('Adresse e-mail invalide.', 422);
        }

        try {
            $email = CandidateRegistrationValidator::validateEmailAddress($email);
            $challengeId = $this->accountService
                ->requestCandidateRegistrationCode($email);
            Response::success(
                'Si l’adresse est valide, un code de vérification a été envoyé.',
                ['challenge_id' => $challengeId]
            );
        } catch (InvalidArgumentException $exception) {
            $message = $exception->getMessage();
            $status = str_contains(strtolower($message), 'code vient')
                ? 429
                : 422;
            Response::error($message, $status);
        } catch (Throwable $exception) {
            $this->logFailure('candidate email-code request', $exception);
            Response::error(
                'Impossible d’envoyer le code de vérification. Réessayez plus tard.',
                503
            );
        }
    }

    public function verifyCandidateRegistrationCode(): void
    {
        $this->limitRequest('ACTIVATION_COMPTE');
        $challengeId = $this->request->input('challenge_id');
        $code = $this->request->input('code');
        if (!is_string($challengeId) || !is_string($code)) {
            Response::error('Le code de vérification est invalide.', 422);
        }

        try {
            $this->accountService->verifyCandidateRegistrationCode(
                $challengeId,
                $code
            );
            Response::success(
                'Votre adresse e-mail est vérifiée.',
                ['verified' => true]
            );
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            $this->logFailure('candidate email-code verification', $exception);
            Response::error(
                'Impossible de vérifier le code pour le moment.',
                503
            );
        }
    }

    public function birthPlaces(): void
    {
        $query = $this->request->getQueryParams();
        $search = isset($query['search']) && is_string($query['search'])
            ? trim($query['search'])
            : '';

        if (mb_strlen($search) < 2) {
            Response::success('Saisissez au moins deux caractères.', [
                'suggestions' => []
            ]);
        }

        try {
            Response::success('Suggestions de lieux récupérées.', [
                'suggestions' => $this->accountService->searchBirthPlaces($search)
            ]);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error(
                'Impossible de récupérer les suggestions de lieux.',
                500
            );
        }
    }

    public function resendActivation(): void
    {
        $this->limitRequest('ACTIVATION_COMPTE');
        $email = $this->request->input('email');

        if (!is_string($email) || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
            Response::error("Adresse e-mail invalide.", 422);
        }

        try {
            $emailSent = $this->accountService->resendActivation($email);
            Response::success(
                "Si un compte en attente correspond à cette adresse, un lien d'activation sera envoyé.",
                ['email_envoye' => $emailSent]
            );
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error("L'envoi du lien est momentanément indisponible. Réessayez plus tard.", 503);
        }
    }

    public function requestPasswordReset(): void
    {
        $this->limitRequest('REINITIALISATION_MDP');
        $email = $this->request->input('email');

        if (!is_string($email) || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
            Response::error("Adresse e-mail invalide.", 422);
        }

        try {
            $emailSent = $this->accountService->requestPasswordReset($email);
            Response::success(
                "Si un compte actif correspond à cette adresse, un lien de réinitialisation sera envoyé.",
                ['email_envoye' => $emailSent]
            );
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error("La demande est momentanément indisponible. Réessayez plus tard.", 503);
        }
    }

    public function activate(): void
    {
        $this->completePasswordOperation(true);
    }

    public function resetPassword(): void
    {
        $this->completePasswordOperation(false);
    }

    public function requestTwoFactorRecovery(): void
    {
        $this->limitRequest('RECUPERATION_2FA');
        $value = $this->request->input('identifiant_ou_email');

        if (!is_string($value) || trim($value) === '') {
            Response::error(
                'Votre identifiant ou adresse e-mail est obligatoire.',
                422
            );
        }

        try {
            $this->accountService->requestTwoFactorRecovery(trim($value));
            Response::success(
                'Si le compte est éligible, un lien de récupération a été envoyé.',
                []
            );
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error(
                'La demande de récupération est momentanément indisponible.',
                503
            );
        }
    }

    public function validateTwoFactorRecovery(): void
    {
        $token = $this->request->input('token');
        if (!is_string($token) || $token === '') {
            Response::error('Le lien de récupération est invalide.', 422);
        }

        try {
            Response::success(
                'Le lien de récupération est valide.',
                $this->accountService->validateTwoFactorRecovery($token)
            );
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de vérifier le lien de récupération.', 409);
        }
    }

    public function consumeTwoFactorRecovery(): void
    {
        $this->limitRequest('RECUPERATION_2FA');
        $token = $this->request->input('token');
        if (!is_string($token) || $token === '') {
            Response::error('Le lien de récupération est invalide.', 422);
        }

        try {
            Response::success(
                'La récupération est confirmée. Vous devez maintenant configurer un nouveau dispositif 2FA.',
                $this->accountService->consumeTwoFactorRecovery($token)
            );
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error('Impossible de confirmer la récupération.', 409);
        }
    }

    private function completePasswordOperation(bool $activation): void
    {
        $action = $activation ? 'ACTIVATION_COMPTE' : 'REINITIALISATION_MDP';
        $this->limitRequest($action);

        $token = $this->request->input('token');
        $password = $this->request->input('password');
        $confirmation = $this->request->input('password_confirmation');

        if (!is_string($token) || !is_string($password) || !is_string($confirmation)) {
            Response::error("Le jeton et les deux champs de mot de passe sont obligatoires.", 422);
        }

        if (!hash_equals($password, $confirmation)) {
            Response::error("Les mots de passe ne correspondent pas.", 422);
        }

        try {
            if ($activation) {
                $this->accountService->activateAccount($token, $password);
                Response::success("Votre compte est activé. Vous pouvez maintenant vous connecter.");
                return;
            }

            $this->accountService->resetPassword($token, $password);
            Response::success("Votre mot de passe a été réinitialisé. Vous pouvez vous connecter.");
        } catch (InvalidArgumentException $exception) {
            Response::error($exception->getMessage(), 422);
        } catch (Throwable $exception) {
            error_log((string) $exception);
            Response::error("L'opération n'a pas pu être terminée. Vérifiez le lien ou réessayez.", 409);
        }
    }

    private function limitRequest(string $action): void
    {
        $ip = $this->request->getClientIp();
        if ($ip === null) {
            Response::error("Impossible de vérifier l'origine de la demande.", 400);
        }

        if ($this->rateLimit->isBlocked($action, 'ADRESSE_IP', $ip)) {
            Response::error("Trop de demandes. Réessayez dans quelques minutes.", 429);
        }

        // Pour ces routes, chaque demande compte dans le quota, même si l'adresse
        // ne correspond à aucun compte : cela limite aussi l'énumération.
        $this->rateLimit->recordFailure($action, 'ADRESSE_IP', $ip, 10, 900, 900);
    }

    private function logFailure(string $operation, Throwable $exception): void
    {
        error_log(
            'IAM ' . $operation . ' failed (' . get_class($exception) . ').'
        );
    }
}

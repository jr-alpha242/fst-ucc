<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Deliberation\Controllers;

use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Deliberation\Services\DeliberationService;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use DomainException;
use InvalidArgumentException;
use Throwable;

final class DeliberationController
{
    public function __construct(private readonly Request $request, private readonly DeliberationService $service, private readonly SessionManager $sessionManager) {}

    public function threshold(): void
    {
        $user=$this->sessionManager->getUser();
        $body=$this->request->getBody();
        $sessionId=filter_var($body['id_session']??null,FILTER_VALIDATE_INT);
        $threshold=filter_var($body['seuil']??null,FILTER_VALIDATE_FLOAT);
        if(!$sessionId||$threshold===false) Response::error('Session ou seuil invalide.',422);
        try {
            Response::success('Seuil enregistré.', $this->service->setThreshold((int)$sessionId,(float)$threshold,(int)$user['id'],$this->request->getClientIp()??'0.0.0.0'));
        } catch (InvalidArgumentException|DomainException $e) { Response::error($e->getMessage(),422); }
        catch (Throwable $e) { error_log((string)$e); Response::error('Impossible d’enregistrer le seuil.',500); }
    }

    public function provisional(): void
    {
        $sessionId=filter_var($_GET['id_session']??null,FILTER_VALIDATE_INT);
        if(!$sessionId) Response::error('Session invalide.',422);
        try { Response::success('Liste provisoire récupérée.', $this->service->provisional((int)$sessionId)); }
        catch (Throwable $e) { error_log((string)$e); Response::error('Impossible de charger la liste.',500); }
    }

    public function close(): void
    {
        $user=$this->sessionManager->getUser();
        $body=$this->request->getBody();
        $sessionId=filter_var($body['id_session']??null,FILTER_VALIDATE_INT);
        if(!$sessionId) Response::error('Session invalide.',422);
        try { Response::success('Délibération clôturée.', $this->service->close((int)$sessionId,(int)$user['id'],$this->request->getClientIp()??'0.0.0.0')); }
        catch (InvalidArgumentException|DomainException $e) { Response::error($e->getMessage(),422); }
        catch (Throwable $e) { error_log((string)$e); Response::error('Impossible de clôturer.',500); }
    }

    public function limitCases(): void
    {
        $sessionId=filter_var($_GET['id_session']??null,FILTER_VALIDATE_INT);
        if(!$sessionId) Response::error('Session invalide.',422);
        try {
            Response::success('Cas limites récupérés.', $this->service->limitCases((int)$sessionId));
        } catch (InvalidArgumentException|DomainException $e) {
            Response::error($e->getMessage(),422);
        } catch (Throwable $e) {
            error_log((string)$e);
            Response::error('Impossible de charger les cas limites.',500);
        }
    }

    public function arbitrate(): void
    {
        $user=$this->sessionManager->getUser();
        $body=$this->request->getBody();
        $deliberationId=filter_var($body['id_deliberation']??null,FILTER_VALIDATE_INT);
        $candidateId=filter_var($body['id_candidature']??null,FILTER_VALIDATE_INT);
        $old=isset($body['ancien_sens'])&&is_string($body['ancien_sens'])?$body['ancien_sens']:'';
        $new=isset($body['nouveau_sens'])&&is_string($body['nouveau_sens'])?$body['nouveau_sens']:'';
        $motif=isset($body['motif'])&&is_string($body['motif'])?$body['motif']:'';
        if(!$deliberationId||!$candidateId) Response::error('Arbitrage invalide.',422);
        try {
            $result=$this->service->arbitrate(
                (int)$deliberationId,
                (int)$candidateId,
                $old,
                $new,
                $motif,
                (int)$user['id'],
                $this->request->getClientIp()??'0.0.0.0'
            );
            Response::success('Arbitrage enregistré.', $result);
        } catch (InvalidArgumentException|DomainException $e) {
            Response::error($e->getMessage(),422);
        } catch (Throwable $e) {
            error_log((string)$e);
            Response::error('Impossible d’enregistrer l’arbitrage.',500);
        }
    }

    public function produceDecisions(): void
    {
        $user=$this->sessionManager->getUser();
        $body=$this->request->getBody();
        $sessionId=filter_var($body['id_session']??null,FILTER_VALIDATE_INT);
        $deliberationId=filter_var($body['id_deliberation']??null,FILTER_VALIDATE_INT);
        if(!$sessionId||!$deliberationId) Response::error('Session ou délibération invalide.',422);
        try {
            $result=$this->service->produceDecisions(
                (int)$sessionId,
                (int)$deliberationId,
                (int)$user['id'],
                $this->request->getClientIp()??'0.0.0.0'
            );
            Response::success('Décisions produites.', $result);
        } catch (InvalidArgumentException|DomainException $e) {
            Response::error($e->getMessage(),422);
        } catch (Throwable $e) {
            error_log((string)$e);
            Response::error('Impossible de produire les décisions.',500);
        }
    }
}

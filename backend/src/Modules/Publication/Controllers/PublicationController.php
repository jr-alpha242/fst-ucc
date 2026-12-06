<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Publication\Controllers;

use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use FstUcc\Backend\Modules\Publication\Services\PublicationService;
use FstUcc\Backend\Modules\Publication\Repositories\PublicationRepository;
use FstUcc\Backend\Modules\Audit\Services\AuditService;

final class PublicationController
{
    private readonly PublicationService $service;

    public function __construct(
        private readonly Request $request,
        private readonly \PDO $database,
        private readonly SessionManager $sessionManager,
        ?PublicationService $service = null
    ) {
        $this->service = $service
            ?? new PublicationService(
                new PublicationRepository($database),
                new AuditService(
                    new \FstUcc\Backend\Modules\Audit\Repositories\AuditRepository($database)
                )
            );
    }

    public function produce(): void
    {
        $user=$this->sessionManager->getUser();
        $body=$this->request->getBody();
        $sessionId=filter_var($body['id_session']??null,FILTER_VALIDATE_INT);
        if(!$sessionId) Response::error('Session invalide.',422);
        try {
            $result=$this->service->produce(
                (int)$sessionId,
                (int)$user['id'],
                $this->request->getClientIp()??'0.0.0.0'
            );
            Response::success('Résultats individuels produits.', $result);
        } catch (\DomainException|\InvalidArgumentException $exception) {
            Response::error($exception->getMessage(),422);
        } catch (\Throwable $exception) {
            error_log((string)$exception);
            Response::error('Impossible de produire les résultats.',500);
        }
    }

    public function schedule(): void
    {
        $user=$this->sessionManager->getUser();
        $body=$this->request->getBody();
        $sessionId=filter_var($body['id_session']??null,FILTER_VALIDATE_INT);
        $date=isset($body['date_publication'])&&is_string($body['date_publication'])?trim($body['date_publication']):null;
        if(!$sessionId||$date===null) Response::error('Session ou date invalide.',422);
        $parsed=date_create($date);
        if($parsed===false) Response::error('Date de publication invalide.',422);
        try {
            $result=$this->service->schedule(
                (int)$sessionId,
                (int)$user['id'],
                $parsed->format('Y-m-d H:i:s'),
                $this->request->getClientIp()??'0.0.0.0'
            );
            Response::success('Publication programmée.', $result);
        } catch (\DomainException|\InvalidArgumentException $exception) {
            Response::error($exception->getMessage(),422);
        } catch (\Throwable $exception) {
            error_log((string)$exception);
            Response::error('Impossible de programmer la publication.',500);
        }
    }

    public function publish(): void
    {
        $user=$this->sessionManager->getUser();
        $body=$this->request->getBody();
        $sessionId=filter_var($body['id_session']??null,FILTER_VALIDATE_INT);
        if(!$sessionId) Response::error('Session invalide.',422);
        try {
            $result=$this->service->publish(
                (int)$sessionId,
                (int)$user['id'],
                $this->request->getClientIp()??'0.0.0.0'
            );
            Response::success('Résultats publiés.', $result);
        } catch (\DomainException|\InvalidArgumentException $exception) {
            Response::error($exception->getMessage(),409);
        } catch (\Throwable $exception) {
            error_log((string)$exception);
            Response::error('Impossible de publier les résultats.',500);
        }
    }

    public function mine(): void
    {
        $user=$this->sessionManager->getUser();
        $row=$this->service->mine((int)$user['id']);
        if($row===false) Response::success('Aucun résultat publié.',['resultat'=>null]);
        Response::success('Résultat récupéré.',['resultat'=>$row]);
    }
}

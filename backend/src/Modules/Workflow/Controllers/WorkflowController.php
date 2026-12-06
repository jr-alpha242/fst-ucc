<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Workflow\Controllers;

use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Workflow\Services\WorkflowService;

final class WorkflowController
{
    public function __construct(
        private readonly Request $request,
        private readonly \PDO $database,
        private readonly ?WorkflowService $workflowService = null
    ) {}

    public function history(): void
    {
        $id=filter_var($_GET['id_candidature']??null,FILTER_VALIDATE_INT);
        if(!$id) Response::error('Candidature invalide.',422);
        $statement=$this->database->prepare(
            'SELECT ancien_etat,nouvel_etat,motif,date_transition
             FROM historique_etats_candidature
             WHERE id_candidature=:id
             ORDER BY date_transition ASC,id_historique ASC'
        );
        $statement->execute(['id'=>$id]);
        $rows=$statement->fetchAll(\PDO::FETCH_ASSOC);
        Response::success('Historique récupéré.',['nombre'=>count($rows),'historique'=>$rows]);
    }

    public function expireRegularizations(): void
    {
        if ($this->workflowService === null) {
            Response::error('Le moteur Workflow n’est pas disponible.',500);
        }
        $this->database->beginTransaction();
        try {
            $updated=$this->workflowService->expireRegularizations(
                $this->request->getClientIp()??'0.0.0.0'
            );
            $this->database->commit();
            Response::success('Expirations de régularisation exécutées.',['nombre'=>$updated]);
        }catch(\Throwable $exception){
            if($this->database->inTransaction()) $this->database->rollBack();
            error_log((string)$exception);
            Response::error('Impossible d’exécuter les expirations.',500);
        }
    }
}

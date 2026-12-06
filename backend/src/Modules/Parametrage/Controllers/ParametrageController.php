<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Parametrage\Controllers;

use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Modules\Iam\Services\SessionManager;
use FstUcc\Backend\Modules\Iam\Models\Role;
use FstUcc\Backend\Modules\Audit\Services\AuditService;
use DomainException;
use Throwable;

final class ParametrageController
{
    public function __construct(
        private readonly Request $request,
        private readonly \PDO $database,
        private readonly SessionManager $sessionManager,
        private readonly AuditService $auditService
    ) {}

    public function index(): void
    {
        $sessions=$this->database->query('SELECT id_session,libelle,annee_academique,date_debut_depot,date_limite_depot,date_test,seuil_reussite FROM sessions_admission ORDER BY date_test DESC')->fetchAll(\PDO::FETCH_ASSOC);
        $centres=$this->database->query('SELECT id_centre,code,libelle,localisation,type_centre FROM centres_collecte ORDER BY libelle')->fetchAll(\PDO::FETCH_ASSOC);
        $series=$this->database->query('SELECT code,libelle,eligible FROM series_bac_eligibles ORDER BY code')->fetchAll(\PDO::FETCH_ASSOC);
        $delay=$this->database->prepare(
            "SELECT valeur_parametre FROM parametres_application
             WHERE cle_parametre='REGULARISATION_DELAI_JOURS'"
        );
        $delay->execute();
        $delayValue=(int)($delay->fetchColumn() ?: 15);
        Response::success('Paramètres récupérés.',[
            'sessions'=>$sessions,
            'centres'=>$centres,
            'series_bac'=>$series,
            'delai_regularisation_jours'=>$delayValue
        ]);
    }

    public function createSession(): void
    {
        $body=$this->request->getBody();
        $required=['libelle','annee_academique','date_debut_depot','date_limite_depot','date_test'];
        foreach($required as $field){
            if(!isset($body[$field])||trim((string)$body[$field])===''){
                Response::error('Tous les champs de la session sont obligatoires.',422);
            }
        }
        if($body['date_debut_depot']>$body['date_limite_depot']
            || $body['date_limite_depot']>$body['date_test']){
            Response::error('Les dates de la session sont incohérentes.',422);
        }
        $statement=$this->database->prepare(
            'INSERT INTO sessions_admission
             (libelle,date_debut_depot,date_limite_depot,date_test,annee_academique,seuil_reussite)
             VALUES (:libelle,:debut,:limite,:test,:annee,:seuil)'
        );
        $statement->execute([
            'libelle'=>trim((string)$body['libelle']),
            'debut'=>$body['date_debut_depot'],
            'limite'=>$body['date_limite_depot'],
            'test'=>$body['date_test'],
            'annee'=>$body['annee_academique'],
            'seuil'=>isset($body['seuil_reussite'])?(float)$body['seuil_reussite']:null
        ]);
        Response::success('Session créée.',[
            'id_session'=>(int)$this->database->lastInsertId()
        ],201);
    }

    public function updateSession(): void
    {
        $body=$this->request->getBody();
        $id=filter_var($body['id_session']??null,FILTER_VALIDATE_INT);
        if(!$id) Response::error('Session invalide.',422);
        $statement=$this->database->prepare(
            'UPDATE sessions_admission
             SET libelle=:libelle,date_debut_depot=:debut,date_limite_depot=:limite,
                 date_test=:test,annee_academique=:annee,seuil_reussite=:seuil
             WHERE id_session=:id'
        );
        $statement->execute([
            'libelle'=>trim((string)($body['libelle']??'')),
            'debut'=>$body['date_debut_depot']??null,
            'limite'=>$body['date_limite_depot']??null,
            'test'=>$body['date_test']??null,
            'annee'=>$body['annee_academique']??null,
            'seuil'=>$body['seuil_reussite']??null,
            'id'=>$id
        ]);
        Response::success('Session mise à jour.');
    }

    public function updateSeries(): void
    {
        $body=$this->request->getBody();
        $series=isset($body['series'])&&is_array($body['series'])
            ? $body['series']
            : [];
        $allowed=['C','D','E','F','S','H'];
        $valid=array_values(array_intersect(
            array_map(static fn($value): string => strtoupper(trim((string)$value)), $series),
            $allowed
        ));
        if(count($valid)===0){
            Response::error('Aucune série éligible valide fournie.',422);
        }
        $this->database->beginTransaction();
        try{
            $this->database->exec(
                "UPDATE series_bac_eligibles SET eligible=0"
            );
            $statement=$this->database->prepare(
                'UPDATE series_bac_eligibles SET eligible=1 WHERE code=:code'
            );
            foreach($valid as $code){
                $statement->execute(['code'=>$code]);
            }
            $this->database->commit();
            Response::success('Séries de Bac mises à jour.',[
                'series'=>$valid
            ]);
        }catch(\Throwable $exception){
            if($this->database->inTransaction()) $this->database->rollBack();
            error_log((string)$exception);
            Response::error('Impossible de mettre à jour les séries.',500);
        }
    }

    public function updateRegularizationDelay(): void
    {
        $body=$this->request->getBody();
        $days=filter_var($body['delai_jours']??null,FILTER_VALIDATE_INT);
        if(!$days||$days<1||$days>90){
            Response::error('Le délai doit être compris entre 1 et 90 jours.',422);
        }
        $statement=$this->database->prepare(
            'INSERT INTO parametres_application
             (cle_parametre,valeur_parametre,libelle)
             VALUES ("REGULARISATION_DELAI_JOURS",:value,"Délai de régularisation en jours")
             ON DUPLICATE KEY UPDATE
               valeur_parametre=VALUES(valeur_parametre)'
        );
        $statement->execute(['value'=>(string)$days]);
        Response::success('Délai de régularisation mis à jour.',[
            'delai_jours'=>(int)$days
        ]);
    }

    public function attachAgent(): void
    {
        $body=$this->request->getBody();
        $userId=filter_var($body['id_utilisateur']??null,FILTER_VALIDATE_INT);
        $centerId=filter_var($body['id_centre']??null,FILTER_VALIDATE_INT);
        if(!$userId||$centerId===false){
            Response::error('Utilisateur ou centre invalide.',422);
        }
        $centerCheck=$this->database->prepare(
            'SELECT 1 FROM centres_collecte WHERE id_centre=:center'
        );
        $centerCheck->execute(['center'=>$centerId]);
        if($centerCheck->fetchColumn()===false){
            Response::error('Centre introuvable.',404);
        }
        $userCheck=$this->database->prepare(
            "SELECT role FROM utilisateurs_systeme
             WHERE id_utilisateur=:id"
        );
        $userCheck->execute(['id'=>$userId]);
        $role=$userCheck->fetchColumn();
        if($role!==Role::AGENT_CENTRE){
            Response::error('Le rattachement est réservé aux agents de centre.',422);
        }
        $statement=$this->database->prepare(
            'UPDATE utilisateurs_systeme
             SET id_centre=:center
             WHERE id_utilisateur=:id'
        );
        $statement->execute([
            'center'=>$centerId,
            'id'=>$userId
        ]);
        Response::success('Agent rattache au centre.');
    }

    public function saveCenter(): void
    {
        $user = $this->sessionManager->getUser();
        $body = $this->request->getBody();
        $rawId = $body['id_centre'] ?? null;
        $centerId = $rawId === null || $rawId === ''
            ? null
            : filter_var($rawId, FILTER_VALIDATE_INT);
        $code = isset($body['code']) && is_string($body['code'])
            ? strtoupper(trim($body['code']))
            : '';
        $label = isset($body['libelle']) && is_string($body['libelle'])
            ? trim($body['libelle'])
            : '';
        $location = isset($body['localisation']) && is_string($body['localisation'])
            ? trim($body['localisation'])
            : '';
        $type = isset($body['type_centre']) && is_string($body['type_centre'])
            ? trim($body['type_centre'])
            : '';

        if (($rawId !== null && $rawId !== '' && (!$centerId || $centerId <= 0))
            || $code === '' || $label === '' || $type === ''
            || !preg_match('/^[A-Z0-9_-]{1,20}$/', $code)
            || mb_strlen($label) > 150 || mb_strlen($location) > 150
            || mb_strlen($type) > 50) {
            Response::error('Les informations du centre sont invalides.', 422);
        }

        try {
            $this->database->beginTransaction();
            if ($centerId === null) {
                $statement = $this->database->prepare(
                    'INSERT INTO centres_collecte (code,libelle,localisation,type_centre)
                     VALUES (:code,:label,:location,:type)'
                );
                $statement->execute([
                    'code' => $code,
                    'label' => $label,
                    'location' => $location !== '' ? $location : null,
                    'type' => $type
                ]);
                $savedId = (int) $this->database->lastInsertId();
                $action = 'CREATION_CENTRE';
            } else {
                $statement = $this->database->prepare(
                    'UPDATE centres_collecte
                     SET code=:code,libelle=:label,localisation=:location,type_centre=:type
                     WHERE id_centre=:id'
                );
                $statement->execute([
                    'code' => $code,
                    'label' => $label,
                    'location' => $location !== '' ? $location : null,
                    'type' => $type,
                    'id' => $centerId
                ]);
                if ($statement->rowCount() === 0) {
                    $exists = $this->database->prepare(
                        'SELECT 1 FROM centres_collecte WHERE id_centre=:id'
                    );
                    $exists->execute(['id' => $centerId]);
                    if ($exists->fetchColumn() === false) {
                        throw new DomainException('Centre introuvable.');
                    }
                }
                $savedId = (int) $centerId;
                $action = 'MODIFICATION_CENTRE';
            }

            $this->auditService->record(
                (int) ($user['id'] ?? 0),
                'CENTRE_COLLECTE',
                $action,
                null,
                [
                    'id_centre' => $savedId,
                    'code' => $code,
                    'libelle' => $label,
                    'type_centre' => $type
                ],
                'Centre de collecte enregistré.',
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            $this->database->commit();
            Response::success('Centre enregistré.', ['id_centre' => $savedId]);
        } catch (DomainException $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            Response::error($exception->getMessage(), 404);
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            error_log((string) $exception);
            Response::error('Impossible d’enregistrer le centre. Vérifiez que son code est unique.', 409);
        }
    }

    public function deleteCenter(): void
    {
        $user = $this->sessionManager->getUser();
        $body = $this->request->getBody();
        $centerId = filter_var($body['id_centre'] ?? null, FILTER_VALIDATE_INT);
        if (!$centerId || $centerId <= 0) {
            Response::error('Centre invalide.', 422);
        }

        try {
            $this->database->beginTransaction();
            $center = $this->database->prepare(
                'SELECT code,libelle FROM centres_collecte WHERE id_centre=:id FOR UPDATE'
            );
            $center->execute(['id' => $centerId]);
            $record = $center->fetch(\PDO::FETCH_ASSOC);
            if ($record === false) {
                throw new DomainException('Centre introuvable.');
            }
            $usage = $this->database->prepare(
                'SELECT
                    (SELECT COUNT(*) FROM utilisateurs_systeme WHERE id_centre=:center_users)
                    + (SELECT COUNT(*) FROM depots WHERE id_centre=:center_deposits)
                    + (SELECT COUNT(*) FROM agents_centre WHERE id_centre=:center_agents)'
            );
            $usage->execute([
                'center_users' => $centerId,
                'center_deposits' => $centerId,
                'center_agents' => $centerId
            ]);
            if ((int) $usage->fetchColumn() > 0) {
                throw new DomainException(
                    'Ce centre est utilisé par des comptes ou des dossiers et ne peut pas être supprimé.'
                );
            }
            $delete = $this->database->prepare(
                'DELETE FROM centres_collecte WHERE id_centre=:id'
            );
            $delete->execute(['id' => $centerId]);
            $this->auditService->record(
                (int) ($user['id'] ?? 0),
                'CENTRE_COLLECTE',
                'SUPPRESSION_CENTRE',
                ['id_centre' => (int) $centerId, 'code' => $record['code']],
                null,
                'Centre de collecte supprimé.',
                $this->request->getClientIp() ?? '0.0.0.0'
            );
            $this->database->commit();
            Response::success('Centre supprimé.');
        } catch (DomainException $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            Response::error($exception->getMessage(), 409);
        } catch (Throwable $exception) {
            if ($this->database->inTransaction()) {
                $this->database->rollBack();
            }
            error_log((string) $exception);
            Response::error('Impossible de supprimer le centre.', 500);
        }
    }
}

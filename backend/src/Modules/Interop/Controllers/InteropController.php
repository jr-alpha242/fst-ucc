<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Interop\Controllers;

use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;

final class InteropController
{
    public function __construct(private readonly Request $request, private readonly \PDO $database) {}

    public function published(): void
    {
        $sessionId=filter_var($_GET['id_session']??null,FILTER_VALIDATE_INT);
        if(!$sessionId) Response::error('Session invalide.',422);
        $publication=$this->database->prepare(
            'SELECT id_publication_session FROM publications_session
             WHERE id_session=:session AND statut="PUBLIE" LIMIT 1'
        );
        $publication->execute(['session'=>$sessionId]);
        if($publication->fetchColumn()===false) Response::error('Résultats non publiés.',404);
        $rows=$this->database->query(
            'SELECT sens,motif,date_decision FROM decisions_admission d
             INNER JOIN candidatures c ON c.id_candidature=d.id_candidature
             WHERE c.id_session='.(int)$sessionId.' ORDER BY d.date_decision'
        )->fetchAll(\PDO::FETCH_ASSOC);
        Response::success('Résultats publiés récupérés.',['nombre'=>count($rows),'resultats'=>$rows]);
    }

    public function export(): void
    {
        $sessionId=filter_var($_GET['id_session']??null,FILTER_VALIDATE_INT);
        if(!$sessionId) Response::error('Session invalide.',422);
        $rows=$this->database->query(
            'SELECT c.numero_candidature,d.sens,d.date_decision,d.motif
             FROM candidatures c
             INNER JOIN decisions_admission d ON d.id_candidature=c.id_candidature
             INNER JOIN publications_session p ON p.id_session=c.id_session AND p.statut="PUBLIE"
             WHERE c.id_session='.(int)$sessionId.' AND d.sens="ADMIS"
             ORDER BY c.numero_candidature'
        )->fetchAll(\PDO::FETCH_ASSOC);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="resultats-admis-session-'.$sessionId.'.json"');
        echo json_encode(['session'=>$sessionId,'nombre'=>count($rows),'admis'=>$rows],JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT);
    }

    public function createAccess(): void
    {
        $body=$this->request->getBody();
        $identifiant=isset($body['identifiant'])&&is_string($body['identifiant'])?trim($body['identifiant']):'';
        $secret=isset($body['secret'])&&is_string($body['secret'])?trim($body['secret']):'';
        $systeme=isset($body['systeme'])&&is_string($body['systeme'])?trim($body['systeme']):'';
        if($identifiant===''||$secret===''||$systeme==='') Response::error('Accès d’intégration invalide.',422);
        $statement=$this->database->prepare(
            'INSERT INTO acces_integration (identifiant,secret_hash,systeme,permissions,actif)
             VALUES (:identifiant,:secret,:systeme,:permissions,1)'
        );
        $statement->execute([
            'identifiant'=>$identifiant,
            'secret'=>password_hash($secret,PASSWORD_DEFAULT),
            'systeme'=>$systeme,
            'permissions'=>json_encode(['p12.results.read'])
        ]);
        $id=(int)$this->database->lastInsertId();
        $this->database->prepare(
            'UPDATE acces_integration SET token_hash=:token WHERE id_acces=:id'
        )->execute([
            'token'=>password_hash($secret,PASSWORD_DEFAULT),
            'id'=>$id
        ]);
        Response::success('Accès d’intégration créé.');
    }

    public function externalPublished(): void
    {
        $identifiant=isset($_SERVER['HTTP_X_INTEGRATION_ID'])
            ? trim((string)$_SERVER['HTTP_X_INTEGRATION_ID'])
            : '';
        $secret=isset($_SERVER['HTTP_X_INTEGRATION_SECRET'])
            ? trim((string)$_SERVER['HTTP_X_INTEGRATION_SECRET'])
            : '';
        if($identifiant===''||$secret===''){
            Response::error('Accès d’intégration requis.',401);
        }
        $statement=$this->database->prepare(
            'SELECT secret_hash,actif,revoque_at,expire_at
             FROM acces_integration
             WHERE identifiant=:identifiant'
        );
        $statement->execute(['identifiant'=>$identifiant]);
        $access=$statement->fetch(\PDO::FETCH_ASSOC);
        if($access===false
            ||(int)$access['actif']!==1
            ||$access['revoque_at']!==null
            ||($access['expire_at']!==null&&strtotime($access['expire_at'])<time())
            ||!password_verify($secret,(string)$access['secret_hash'])){
            Response::error('Accès d’intégration refusé.',403);
        }
        $idAccessStatement=$this->database->prepare(
            'SELECT id_acces FROM acces_integration WHERE identifiant=:identifiant'
        );
        $idAccessStatement->execute(['identifiant'=>$identifiant]);
        $accessId=(int)$idAccessStatement->fetchColumn();
        $usage=$this->database->prepare(
            'INSERT INTO utilisations_integration
             (id_acces,adresse_ip,endpoint,resultat)
             VALUES (:acces,:ip,:endpoint,"SUCCES")'
        );
        $usage->execute([
            'acces'=>$accessId,
            'ip'=>$_SERVER['REMOTE_ADDR']??'0.0.0.0',
            'endpoint'=>'/api/externe/p12/resultats-publies'
        ]);
        $this->published();
    }

    public function revoke(): void
    {
        $body=$this->request->getBody();
        $id=filter_var($body['id_acces']??null,FILTER_VALIDATE_INT);
        if(!$id||$id<=0){
            Response::error('Accès invalide.',422);
        }
        $statement=$this->database->prepare(
            'UPDATE acces_integration
             SET actif=0,revoque_at=CURRENT_TIMESTAMP
             WHERE id_acces=:id'
        );
        $statement->execute(['id'=>$id]);
        if($statement->rowCount()!==1){
            Response::error('Accès introuvable.',404);
        }
        Response::success('Accès révoqué.');
    }

    public function indexAccesses(): void
    {
        $rows=$this->database->query(
            'SELECT id_acces,identifiant,systeme,permissions,actif,date_creation,date_rotation,expire_at,revoque_at
             FROM acces_integration
             ORDER BY date_creation DESC'
        )->fetchAll(\PDO::FETCH_ASSOC);
        Response::success('Accès d’intégration récupérés.',['nombre'=>count($rows),'acces'=>$rows]);
    }
}

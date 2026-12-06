<?php

declare(strict_types=1);

namespace FstUcc\Backend\Modules\Notification\Controllers;

use FstUcc\Backend\Core\Request;
use FstUcc\Backend\Core\Response;
use FstUcc\Backend\Core\Mail\EmailService;

final class NotificationController
{
    public function __construct(private readonly Request $request, private readonly \PDO $database, private readonly EmailService $emailService) {}

    public function queue(): void
    {
        $body=$this->request->getBody();
        $email=isset($body['destinataire'])&&is_string($body['destinataire'])?trim($body['destinataire']):'';
        $subject=isset($body['objet'])&&is_string($body['objet'])?trim($body['objet']):'';
        $bodyText=isset($body['corps'])&&is_string($body['corps'])?trim($body['corps']):'';
        $type=isset($body['type_notification'])&&is_string($body['type_notification'])?trim($body['type_notification']):'EVENEMENT';
        $templateCode=isset($body['modele'])&&is_string($body['modele'])?trim($body['modele']):'';
        $variables=isset($body['variables'])&&is_array($body['variables'])?$body['variables']:[];
        if($templateCode!==''){
            $template=$this->database->prepare(
                'SELECT objet,contenu FROM modeles_notification
                 WHERE code=:code AND actif=1 LIMIT 1'
            );
            $template->execute(['code'=>$templateCode]);
            $record=$template->fetch(\PDO::FETCH_ASSOC);
            if($record===false) Response::error('Modèle de notification introuvable ou inactif.',404);

            $source=(string)$record['objet']."\n".(string)$record['contenu'];
            preg_match_all('/\{\{([a-zA-Z0-9_]+)\}\}/',$source,$matches);
            foreach(array_unique($matches[1]) as $key){
                if(!array_key_exists($key,$variables)||!is_scalar($variables[$key])){
                    Response::error('La variable de modèle '.$key.' est obligatoire.',422);
                }
            }
            $replace=[];
            foreach($variables as $key=>$value){
                if(is_string($key)&&is_scalar($value)){
                    $replace['{{'.$key.'}}']=(string)$value;
                }
            }
            $subject=trim(strtr((string)$record['objet'],$replace));
            $bodyText=trim(strtr((string)$record['contenu'],$replace));
        }
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)||$subject===''||$bodyText==='') Response::error('Notification invalide.',422);
        $statement=$this->database->prepare(
            'INSERT INTO notifications_email
             (destinataire,type_notification,modele,objet,corps,statut,tentatives)
             VALUES (:email,:type,:template,:subject,:body,"EN_ATTENTE",0)'
        );
        $statement->execute([
            'email'=>$email,
            'type'=>$type,
            'template'=>$templateCode!==''?$templateCode:null,
            'subject'=>$subject,
            'body'=>$bodyText
        ]);
        $id=(int)$this->database->lastInsertId();
        try {
            $sent=$this->emailService->send(
                $email,
                'Destinataire FST-UCC',
                $subject,
                nl2br(htmlspecialchars($bodyText,ENT_QUOTES,'UTF-8')),
                $bodyText
            );
            $update=$this->database->prepare(
                'UPDATE notifications_email SET statut=:status,tentatives=tentatives+1,date_envoi=CURRENT_TIMESTAMP,erreur=NULL WHERE id_notification=:id'
            );
            $update->execute(['status'=>$sent?'ENVOYE':'ECHEC','id'=>$id]);
            Response::success($sent?'Notification envoyée.':'Notification enregistrée mais non envoyée.',[
                'id_notification'=>$id,'statut'=>$sent?'ENVOYE':'ECHEC'
            ],$sent?200:503);
        } catch (\Throwable $exception) {
            $this->database->prepare(
                'UPDATE notifications_email SET statut="ECHEC",tentatives=tentatives+1,erreur=:error WHERE id_notification=:id'
            )->execute(['error'=>'Erreur technique d’acheminement','id'=>$id]);
            error_log((string)$exception);
            Response::error('Impossible d’envoyer la notification.',503);
        }
    }

    public function index(): void
    {
        $rows=$this->database->query(
            'SELECT id_notification,destinataire,type_notification,objet,statut,tentatives,erreur,date_creation,date_envoi
             FROM notifications_email
             ORDER BY date_creation DESC LIMIT 200'
        )->fetchAll(\PDO::FETCH_ASSOC);
        Response::success('Notifications récupérées.',['nombre'=>count($rows),'notifications'=>$rows]);
    }

    public function retry(): void
    {
        $body=$this->request->getBody();
        $id=filter_var($body['id_notification']??null,FILTER_VALIDATE_INT);
        if(!$id||$id<=0){
            Response::error('Notification invalide.',422);
        }
        $statement=$this->database->prepare(
            'SELECT destinataire,objet,corps,statut,tentatives
             FROM notifications_email
             WHERE id_notification=:id'
        );
        $statement->execute(['id'=>$id]);
        $notification=$statement->fetch(\PDO::FETCH_ASSOC);
        if($notification===false){
            Response::error('Notification introuvable.',404);
        }
        if((int)$notification['tentatives']>=5){
            Response::error('Nombre maximal de tentatives atteint.',409);
        }
        if(!filter_var($notification['destinataire'],FILTER_VALIDATE_EMAIL)){
            Response::error('Destinataire invalide.',422);
        }
        try{
            $sent=$this->emailService->send(
                $notification['destinataire'],
                'Destinataire FST-UCC',
                $notification['objet'],
                nl2br(htmlspecialchars($notification['corps'],ENT_QUOTES,'UTF-8')),
                $notification['corps']
            );
            $update=$this->database->prepare(
                'UPDATE notifications_email
                 SET statut="ENVOYE",tentatives=tentatives+1,
                     date_envoi=CURRENT_TIMESTAMP,erreur=NULL
                 WHERE id_notification=:id'
            );
            $update->execute(['id'=>$id]);
            Response::success('Notification renvoyée.');
        }catch(\Throwable $exception){
            $update=$this->database->prepare(
                'UPDATE notifications_email
                 SET statut="ECHEC",tentatives=tentatives+1,
                     erreur="Erreur technique d’acheminement"
                 WHERE id_notification=:id'
            );
            $update->execute(['id'=>$id]);
            error_log((string)$exception);
            Response::error('Nouvelle tentative échouée.',503);
        }
    }

    public function templates(): void
    {
        $rows=$this->database->query(
            'SELECT id_modele,code,libelle,objet,contenu,actif
             FROM modeles_notification
             ORDER BY libelle'
        )->fetchAll(\PDO::FETCH_ASSOC);
        Response::success('Modèles récupérés.',['nombre'=>count($rows),'modeles'=>$rows]);
    }

    public function upsertTemplate(): void
    {
        $body=$this->request->getBody();
        $code=isset($body['code'])&&is_string($body['code'])?trim($body['code']):'';
        $libelle=isset($body['libelle'])&&is_string($body['libelle'])?trim($body['libelle']):'';
        $objet=isset($body['objet'])&&is_string($body['objet'])?trim($body['objet']):'';
        $contenu=isset($body['contenu'])&&is_string($body['contenu'])?trim($body['contenu']):'';
        if($code===''||$libelle===''||$objet===''||$contenu===''){
            Response::error('Modèle incomplet.',422);
        }
        $statement=$this->database->prepare(
            'INSERT INTO modeles_notification
             (code,libelle,objet,contenu,actif)
             VALUES (:code,:libelle,:objet,:contenu,1)
             ON DUPLICATE KEY UPDATE
               libelle=VALUES(libelle),
               objet=VALUES(objet),
               contenu=VALUES(contenu),
               actif=1'
        );
        $statement->execute([
            'code'=>$code,
            'libelle'=>$libelle,
            'objet'=>$objet,
            'contenu'=>$contenu
        ]);
        Response::success('Modèle enregistré.');
    }
}

<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

try{
    $pdo=db();$user=require_user();$method=$_SERVER['REQUEST_METHOD']??'GET';
    if($method==='GET'){
        $id=max(0,(int)($_GET['id']??0));$where=$user['role']==='admin'?'1=1':'r.reporter_user_id=?';$params=$user['role']==='admin'?[]:[(int)$user['id']];
        if($id>0){$where.=' AND r.id=?';$params[]=$id;}
        $statement=$pdo->prepare("SELECT r.*,COALESCE(u.full_name,'Community member') reporter FROM reports r LEFT JOIN users u ON u.id=r.reporter_user_id WHERE {$where} ORDER BY r.created_at DESC LIMIT 100");$statement->execute($params);$rows=$statement->fetchAll();
        if($id>0){if(!$rows)json_response(['error'=>'Report was not found.'],404);json_response(['report'=>$rows[0]]);}json_response(['reports'=>$rows]);
    }
    if(!in_array($method,['POST','PUT','PATCH'],true))json_response(['error'=>'Method not allowed.'],405);require_csrf();$data=json_input();
    if($method==='POST'){
        $targetType=trim((string)($data['targetType']??$data['target_type']??''));$targetId=trim((string)($data['targetId']??$data['target_id']??''));$reason=trim((string)($data['reason']??''));$description=trim((string)($data['description']??''));$priority=(string)($data['priority']??'normal');
        if($targetType===''||$reason===''||$description==='')json_response(['error'=>'Target, reason and description are required.'],422);if(!in_array($priority,['low','normal','high','critical'],true))$priority='normal';
        $statement=$pdo->prepare('INSERT INTO reports(reporter_user_id,target_type,target_id,reason,description,priority) VALUES(?,?,?,?,?,?)');$statement->execute([$user['id'],$targetType,$targetId?:null,$reason,$description,$priority]);$id=(int)$pdo->lastInsertId();
        log_activity($pdo,(int)$user['id'],'report','Submitted a safety report.','reports',(string)$id);create_notification($pdo,(int)$user['id'],'system','Report received','Your safety report has been submitted for review.','reports',(string)$id,'support','normal');json_response(['success'=>true,'id'=>$id],201);
    }
    if($user['role']!=='admin')json_response(['error'=>'Administrator access is required.'],403);$id=(int)($data['id']??0);$status=(string)($data['status']??'');if(!in_array($status,['under_review','resolved','rejected'],true))json_response(['error'=>'Choose a valid report status.'],422);
    $statement=$pdo->prepare('UPDATE reports SET status=? WHERE id=?');$statement->execute([$status,$id]);if(!$statement->rowCount())json_response(['error'=>'Report was not found or already updated.'],404);admin_audit($pdo,(int)$user['id'],'Report '.ucfirst(str_replace('_',' ',$status)),'report',(string)$id,trim((string)($data['reason']??'')));json_response(['success'=>true,'status'=>$status]);
}catch(Throwable $error){error_log((string)$error);json_response(['error'=>'Report request could not be completed.'],500);}

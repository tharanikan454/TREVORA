<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

try {
    $pdo=db();$user=require_user();$method=$_SERVER['REQUEST_METHOD']??'GET';
    if($method==='GET'){
        $reviewedId=max(0,(int)($_GET['userId']??$_GET['reviewed_user_id']??$user['id']));
        $statement=$pdo->prepare('SELECT r.id,r.reviewed_user_id,r.reviewer_user_id,r.rating,r.comment,r.related_module,r.related_id,r.created_at,u.full_name reviewer_name FROM reviews r JOIN users u ON u.id=r.reviewer_user_id WHERE r.reviewed_user_id=? ORDER BY r.created_at DESC LIMIT 100');
        $statement->execute([$reviewedId]);$rows=$statement->fetchAll();
        $average=$rows?round(array_sum(array_map(fn($row)=>(int)$row['rating'],$rows))/count($rows),1):0;
        json_response(['reviews'=>$rows,'average'=>$average,'count'=>count($rows)]);
    }
    if(!in_array($method,['POST','DELETE'],true))json_response(['error'=>'Method not allowed.'],405);
    require_csrf();$data=json_input();
    if($method==='POST'){
        $reviewedId=(int)($data['reviewedUserId']??$data['reviewed_user_id']??0);$rating=(int)($data['rating']??0);$comment=trim((string)($data['comment']??''));
        if($reviewedId<1||$reviewedId===(int)$user['id'])json_response(['error'=>'Choose another valid TREVORA member to review.'],422);
        if($rating<1||$rating>5||$comment===''||mb_strlen($comment)>800)json_response(['error'=>'Enter a 1–5 rating and a comment containing no more than 800 characters.'],422);
        $exists=$pdo->prepare("SELECT id FROM users WHERE id=? AND status='active'");$exists->execute([$reviewedId]);if(!$exists->fetch())json_response(['error'=>'The reviewed account was not found.'],404);
        $statement=$pdo->prepare('INSERT INTO reviews(reviewed_user_id,reviewer_user_id,rating,comment,related_module,related_id) VALUES(?,?,?,?,?,?)');
        $statement->execute([$reviewedId,$user['id'],$rating,$comment,(string)($data['relatedModule']??$data['related_module']??''),(string)($data['relatedId']??$data['related_id']??'')]);
        $reviewId=(int)$pdo->lastInsertId();
        create_notification($pdo,$reviewedId,'reviews','New review received',$user['name'].' left you a '.$rating.'-star review.','reviews',(string)$reviewId,'profile:reviews','normal');
        json_response(['success'=>true,'id'=>$reviewId],201);
    }
    $id=(int)($data['id']??0);$statement=$pdo->prepare($user['role']==='admin'?'DELETE FROM reviews WHERE id=?':'DELETE FROM reviews WHERE id=? AND reviewer_user_id=?');$statement->execute($user['role']==='admin'?[$id]:[$id,$user['id']]);
    if(!$statement->rowCount())json_response(['error'=>'Review was not found or cannot be deleted.'],404);json_response(['success'=>true]);
}catch(Throwable $error){error_log((string)$error);json_response(['error'=>'Review request could not be completed.'],500);}

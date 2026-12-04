<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

try{
    $pdo=db();$user=require_user();$query=trim((string)($_GET['q']??$_GET['search']??''));if(mb_strlen($query)<2)json_response(['results'=>[],'count'=>0]);
    $allowed=match($user['role']){'student','admin'=>['marketplace','services','internships','accommodation','roommates','rides','gaming','events'],'company','public'=>['internships','accommodation'],default=>[]};
    if(!$allowed)json_response(['results'=>[],'count'=>0]);$module=trim((string)($_GET['module']??''));if($module!==''&&!in_array($module,$allowed,true))json_response(['error'=>'That module is not available for your role.'],403);$modules=$module!==''?[$module]:$allowed;$placeholders=implode(',',array_fill(0,count($modules),'?'));$needle='%'.$query.'%';
    $statement=$pdo->prepare("SELECT l.id,l.module,l.category,l.title,l.description,l.price,l.location,l.image_path image,l.created_at,u.full_name owner FROM listings l JOIN users u ON u.id=l.user_id WHERE l.status='active' AND u.status='active' AND l.module IN ({$placeholders}) AND (l.title LIKE ? OR l.description LIKE ? OR l.category LIKE ? OR l.location LIKE ?) ORDER BY l.created_at DESC LIMIT 50");$statement->execute([...$modules,$needle,$needle,$needle,$needle]);$rows=$statement->fetchAll();json_response(['results'=>$rows,'count'=>count($rows),'query'=>$query]);
}catch(Throwable $error){error_log((string)$error);json_response(['error'=>'Search could not be completed.'],500);}

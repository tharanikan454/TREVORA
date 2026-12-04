<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

try{
    $pdo=db();
    $user=require_user();
    $method=$_SERVER['REQUEST_METHOD']??'POST';
    if(!in_array($method,['POST','PUT','PATCH'],true))json_response(['error'=>'Method not allowed.'],405);
    require_csrf();
    $data=json_input();
    $action=trim((string)($data['action']??''));
    $id=(int)($data['id']??$data['listingId']??$data['listing_id']??0);
    $labels=['request_service'=>'Service request','apply'=>'Internship application','application_status'=>'Application update','roommate_request'=>'Roommate request','request_ride'=>'Ride request','manage_request'=>'Request update','cancel_ride'=>'Ride cancellation','create_team'=>'Gaming team created','join_team'=>'Team join request','create_tournament'=>'Tournament created','register_tournament'=>'Tournament registration','results'=>'Tournament results','register_event'=>'Event registration','attendance'=>'Attendance update'];
    if(!isset($labels[$action]))json_response(['error'=>'Unsupported interaction action.'],400);
    $roleActions=[
        'student'=>['request_service','apply','roommate_request','request_ride','manage_request','cancel_ride','create_team','join_team','create_tournament','register_tournament','results','register_event','attendance'],
        'company'=>['application_status'],
        'public'=>['apply'],
        'admin'=>[],
    ];
    if(!in_array($action,$roleActions[(string)$user['role']]??[],true))json_response(['error'=>'Your account role cannot perform this interaction.'],403);
    $actionModules=['request_service'=>['services'],'apply'=>['internships'],'application_status'=>['internships'],'roommate_request'=>['roommates'],'request_ride'=>['rides'],'manage_request'=>['services','roommates','rides'],'cancel_ride'=>['rides'],'create_team'=>['gaming'],'join_team'=>['gaming'],'create_tournament'=>['gaming'],'register_tournament'=>['gaming'],'results'=>['gaming'],'register_event'=>['events'],'attendance'=>['events']];
    $independentActions=['create_team','create_tournament'];
    $listing=null;
    if($id>0){
        $statement=$pdo->prepare("SELECT l.*,u.full_name owner FROM listings l JOIN users u ON u.id=l.user_id WHERE l.id=? AND l.status='active' AND u.status='active'");
        $statement->execute([$id]);
        $listing=$statement->fetch();
        if(!$listing)json_response(['error'=>'Related active content was not found.'],404);
    }
    if(!$listing&&!in_array($action,$independentActions,true))json_response(['error'=>'Choose active content for this action.'],422);
    $module=(string)($listing['module']??$data['module']??'');
    if(!in_array($module,$actionModules[$action],true))json_response(['error'=>'That action is not available for this content type.'],422);
    $ownerActions=['application_status','manage_request','cancel_ride','results','attendance'];
    if(in_array($action,$ownerActions,true)&&(int)$listing['user_id']!==(int)$user['id']&&$user['role']!=='admin')json_response(['error'=>'Only the content owner can manage this request.'],403);
    if($listing&&!in_array($action,$ownerActions,true)&&(int)$listing['user_id']===(int)$user['id'])json_response(['error'=>'You cannot send this interaction to your own content.'],422);
    $targetId=$id>0?(string)$id:null;
    $description=$labels[$action].($listing?' for '.$listing['title']:'').'.';
    log_activity($pdo,(int)$user['id'],$action,$description,$module,$targetId);
    if($listing&&(int)$listing['user_id']!==(int)$user['id'])create_notification($pdo,(int)$listing['user_id'],$module,$labels[$action],$user['name'].' sent an update for '.$listing['title'].'.',$module,(string)$id,$module.':'.$id,'normal');
    json_response(['success'=>true,'action'=>$action,'message'=>$labels[$action].' recorded successfully.'],201);
}catch(Throwable $error){error_log((string)$error);json_response(['error'=>'The requested action could not be completed.'],500);}

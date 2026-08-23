<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';

function admin_setting_defaults(): array
{
    return [
        'website_name' => 'TREVORA',
        'tagline' => 'One trusted university ecosystem',
        'contact_email' => 'support@trevora.local',
        'maintenance_mode' => '0',
        'upload_limit_mb' => '5',
        'opening_notices_enabled' => '1',
        'announcements_enabled' => '1',
    ];
}

function decode_profile(array &$row): void
{
    $profile = json_decode((string)($row['profile_json'] ?? '{}'), true);
    $row['profile'] = is_array($profile) ? $profile : [];
    unset($row['profile_json'], $row['password_hash']);
}

function admin_get(PDO $pdo, array $admin): never
{
    $view = (string)($_GET['view'] ?? 'dashboard');
    if ($view === 'dashboard') {
        $userCounts = $pdo->query("SELECT COUNT(*) total_users, SUM(role='student') students, SUM(role='company') companies, SUM(role='public') public_users, SUM(status='active') active_users FROM users WHERE role <> 'admin'")->fetch();
        $contentCounts = $pdo->query("SELECT COUNT(*) total_content, SUM(module='marketplace' AND status='active') marketplace, SUM(module='services' AND status='active') services, SUM(module='internships' AND status='active') internships, SUM(module='accommodation' AND status='active') accommodation, SUM(module='rides' AND status='active') rides, SUM(module='gaming' AND status='active') gaming, SUM(module='events' AND status='active') events FROM listings WHERE status <> 'deleted'")->fetch();
        $reportCount = (int)$pdo->query("SELECT COUNT(*) FROM reports WHERE status IN ('submitted','under_review')")->fetchColumn();
        $ticketCount = (int)$pdo->query("SELECT COUNT(*) FROM support_tickets WHERE status IN ('open','in_progress')")->fetchColumn();
        $recentUsers = $pdo->query("SELECT id, full_name, email, role, status, created_at FROM users WHERE role <> 'admin' ORDER BY created_at DESC LIMIT 6")->fetchAll();
        $recentContent = $pdo->query("SELECT l.id,l.module,l.category,l.title,l.status,l.created_at,u.full_name owner FROM listings l JOIN users u ON u.id=l.user_id WHERE l.status <> 'deleted' ORDER BY l.created_at DESC LIMIT 6")->fetchAll();
        $recentReports = $pdo->query("SELECT r.id,r.target_type,r.reason,r.priority,r.status,r.created_at,COALESCE(u.full_name,'Community member') reporter FROM reports r LEFT JOIN users u ON u.id=r.reporter_user_id ORDER BY r.created_at DESC LIMIT 5")->fetchAll();
        $recentTickets = $pdo->query("SELECT t.id,t.reference_code,t.subject,t.priority,t.status,t.created_at,u.full_name user_name FROM support_tickets t JOIN users u ON u.id=t.user_id ORDER BY t.created_at DESC LIMIT 5")->fetchAll();
        $recentAudit = $pdo->query("SELECT a.id,a.action,a.target_type,a.target_id,a.reason,a.created_at,u.full_name admin_name FROM admin_audit_logs a JOIN users u ON u.id=a.admin_user_id ORDER BY a.created_at DESC LIMIT 6")->fetchAll();
        $growth = $pdo->query("SELECT DATE(created_at) day, COUNT(*) total FROM users WHERE role <> 'admin' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(created_at) ORDER BY day")->fetchAll();
        $moduleRows = $pdo->query("SELECT module,COUNT(*) total FROM listings WHERE status <> 'deleted' GROUP BY module ORDER BY total DESC")->fetchAll();
        json_response(['stats' => array_merge($userCounts ?: [], $contentCounts ?: [], ['reports' => $reportCount, 'tickets' => $ticketCount]), 'growth' => $growth, 'modules' => $moduleRows, 'recentUsers' => $recentUsers, 'recentContent' => $recentContent, 'recentReports' => $recentReports, 'recentTickets' => $recentTickets, 'recentAudit' => $recentAudit]);
    }

    if ($view === 'users') {
        $q = trim((string)($_GET['q'] ?? ''));
        $role = (string)($_GET['role'] ?? 'all');
        $status = (string)($_GET['status'] ?? 'all');
        $sort = (string)($_GET['sort'] ?? 'newest');
        $where = ["u.role <> 'admin'"];
        $params = [];
        if ($q !== '') { $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR CAST(u.id AS CHAR) LIKE ?)'; $needle = "%{$q}%"; array_push($params, $needle, $needle, $needle); }
        if (in_array($role, ['student','company','public'], true)) { $where[] = 'u.role = ?'; $params[] = $role; }
        if (in_array($status, ['active','suspended','blocked','deactivated','pending'], true)) { $where[] = 'u.status = ?'; $params[] = $status; }
        $order = $sort === 'oldest' ? 'u.created_at ASC' : ($sort === 'name' ? 'u.full_name ASC' : 'u.created_at DESC');
        $statement = $pdo->prepare("SELECT u.id,u.full_name,u.email,u.phone,u.role,u.status,u.profile_json,u.created_at,u.updated_at,(SELECT MAX(a.created_at) FROM activity_logs a WHERE a.user_id=u.id) last_active,(SELECT COUNT(*) FROM listings l WHERE l.user_id=u.id AND l.status <> 'deleted') content_count FROM users u WHERE " . implode(' AND ', $where) . " ORDER BY {$order} LIMIT 150");
        $statement->execute($params);
        $rows = $statement->fetchAll();
        foreach ($rows as &$row) decode_profile($row);
        json_response(['users' => $rows, 'count' => count($rows)]);
    }

    if ($view === 'user') {
        $id = (int)($_GET['id'] ?? 0);
        $statement = $pdo->prepare("SELECT u.*,(SELECT MAX(a.created_at) FROM activity_logs a WHERE a.user_id=u.id) last_active FROM users u WHERE u.id=? AND u.role <> 'admin' LIMIT 1");
        $statement->execute([$id]);
        $row = $statement->fetch();
        if (!$row) json_response(['error' => 'User was not found.'], 404);
        decode_profile($row);
        $content = $pdo->prepare("SELECT id,module,category,title,status,created_at FROM listings WHERE user_id=? AND status <> 'deleted' ORDER BY created_at DESC LIMIT 25");
        $content->execute([$id]);
        $activity = $pdo->prepare("SELECT activity_type,description,related_module,related_id,created_at FROM activity_logs WHERE user_id=? ORDER BY created_at DESC LIMIT 25");
        $activity->execute([$id]);
        $reviews = $pdo->prepare("SELECT r.rating,r.comment,r.related_module,r.created_at,u.full_name reviewer FROM reviews r JOIN users u ON u.id=r.reviewer_user_id WHERE r.reviewed_user_id=? ORDER BY r.created_at DESC LIMIT 20");
        $reviews->execute([$id]);
        json_response(['user' => $row, 'content' => $content->fetchAll(), 'activity' => $activity->fetchAll(), 'reviews' => $reviews->fetchAll()]);
    }

    if ($view === 'content') {
        $q = trim((string)($_GET['q'] ?? ''));
        $module = (string)($_GET['module'] ?? 'all');
        $status = (string)($_GET['status'] ?? 'all');
        $sort = (string)($_GET['sort'] ?? 'newest');
        $where = ["l.status <> 'deleted'"];
        $params = [];
        if ($q !== '') { $where[] = '(l.title LIKE ? OR l.category LIKE ? OR u.full_name LIKE ?)'; $needle = "%{$q}%"; array_push($params, $needle, $needle, $needle); }
        $modules = ['marketplace','services','internships','accommodation','roommates','rides','gaming','events'];
        if (in_array($module, $modules, true)) { $where[] = 'l.module=?'; $params[] = $module; }
        if (in_array($status, ['active','hidden','sold','closed'], true)) { $where[] = 'l.status=?'; $params[] = $status; }
        $order = $sort === 'oldest' ? 'l.created_at ASC' : ($sort === 'title' ? 'l.title ASC' : 'l.created_at DESC');
        $statement = $pdo->prepare("SELECT l.id,l.user_id,l.module,l.category,l.title,l.description,l.price,l.location,l.image_path image,l.status,l.created_at,l.updated_at,u.full_name owner,u.email owner_email,(SELECT COUNT(*) FROM reports r WHERE r.target_type='listing' AND CAST(r.target_id AS UNSIGNED)=l.id) report_count FROM listings l JOIN users u ON u.id=l.user_id WHERE " . implode(' AND ', $where) . " ORDER BY {$order} LIMIT 200");
        $statement->execute($params);
        $rows = $statement->fetchAll();
        json_response(['content' => $rows, 'count' => count($rows)]);
    }

    if ($view === 'notices') {
        $rows = $pdo->query("SELECT n.*,u.full_name created_by_name FROM notices n LEFT JOIN users u ON u.id=n.created_by ORDER BY n.created_at DESC LIMIT 150")->fetchAll();
        json_response(['notices' => $rows]);
    }

    if ($view === 'reports') {
        $q = trim((string)($_GET['q'] ?? ''));
        $status = (string)($_GET['status'] ?? 'all');
        $where = ['1=1']; $params = [];
        if ($q !== '') { $where[] = '(r.reason LIKE ? OR r.description LIKE ? OR r.target_type LIKE ?)'; $needle = "%{$q}%"; array_push($params, $needle, $needle, $needle); }
        if (in_array($status, ['submitted','under_review','resolved','rejected'], true)) { $where[] = 'r.status=?'; $params[] = $status; }
        $statement = $pdo->prepare("SELECT r.*,COALESCE(u.full_name,'Community member') reporter,u.email reporter_email FROM reports r LEFT JOIN users u ON u.id=r.reporter_user_id WHERE " . implode(' AND ', $where) . ' ORDER BY r.created_at DESC LIMIT 150');
        $statement->execute($params);
        json_response(['reports' => $statement->fetchAll()]);
    }

    if ($view === 'support') {
        $status = (string)($_GET['status'] ?? 'all');
        $q = trim((string)($_GET['q'] ?? ''));
        $where = ['1=1']; $params = [];
        if ($q !== '') { $where[] = '(t.reference_code LIKE ? OR t.subject LIKE ? OR u.full_name LIKE ?)'; $needle = "%{$q}%"; array_push($params, $needle, $needle, $needle); }
        if (in_array($status, ['open','in_progress','resolved','closed'], true)) { $where[]='t.status=?'; $params[]=$status; }
        $statement=$pdo->prepare("SELECT t.*,u.full_name user_name,u.email,u.role FROM support_tickets t JOIN users u ON u.id=t.user_id WHERE ".implode(' AND ',$where).' ORDER BY FIELD(t.priority,\'critical\',\'high\',\'normal\',\'low\'),t.created_at DESC LIMIT 150');
        $statement->execute($params);
        json_response(['tickets'=>$statement->fetchAll()]);
    }

    if ($view === 'ticket') {
        $id=(int)($_GET['id']??0);
        $statement=$pdo->prepare('SELECT t.*,u.full_name user_name,u.email,u.role FROM support_tickets t JOIN users u ON u.id=t.user_id WHERE t.id=?');
        $statement->execute([$id]);$ticket=$statement->fetch();
        if(!$ticket)json_response(['error'=>'Support ticket was not found.'],404);
        $messages=$pdo->prepare('SELECT m.*,u.full_name author FROM support_messages m JOIN users u ON u.id=m.user_id WHERE m.ticket_id=? ORDER BY m.created_at');
        $messages->execute([$id]);
        json_response(['ticket'=>$ticket,'messages'=>$messages->fetchAll()]);
    }

    if ($view === 'audit') {
        $rows=$pdo->query("SELECT a.*,u.full_name admin_name FROM admin_audit_logs a JOIN users u ON u.id=a.admin_user_id ORDER BY a.created_at DESC LIMIT 250")->fetchAll();
        json_response(['logs'=>$rows]);
    }

    if ($view === 'analytics') {
        $growth=$pdo->query("SELECT DATE(created_at) day,COUNT(*) total FROM users WHERE role <> 'admin' AND created_at>=DATE_SUB(CURDATE(),INTERVAL 29 DAY) GROUP BY DATE(created_at) ORDER BY day")->fetchAll();
        $roles=$pdo->query("SELECT role,COUNT(*) total FROM users WHERE role <> 'admin' GROUP BY role")->fetchAll();
        $content=$pdo->query("SELECT module,COUNT(*) total FROM listings WHERE status <> 'deleted' GROUP BY module")->fetchAll();
        $safety=$pdo->query("SELECT status,COUNT(*) total FROM reports GROUP BY status")->fetchAll();
        json_response(['growth'=>$growth,'roles'=>$roles,'content'=>$content,'safety'=>$safety]);
    }

    if ($view === 'settings') {
        $settings=admin_setting_defaults();
        foreach($pdo->query('SELECT setting_key,setting_value FROM platform_settings')->fetchAll() as $row)$settings[(string)$row['setting_key']]=(string)$row['setting_value'];
        json_response(['settings'=>$settings]);
    }

    json_response(['error' => 'Unknown admin view.'], 404);
}

function admin_post(PDO $pdo, array $admin): never
{
    require_csrf();
    $data=json_input();
    $action=(string)($data['action']??'');
    $adminId=(int)$admin['id'];
    $pdo->beginTransaction();
    try {
        if($action==='user_status'){
            $id=(int)($data['id']??0);$status=(string)($data['status']??'');$reason=trim((string)($data['reason']??''));
            if(!in_array($status,['active','suspended','blocked','deactivated'],true))json_response(['error'=>'Choose a valid account status.'],422);
            if($id===$adminId)json_response(['error'=>'You cannot change your own administrator status here.'],422);
            if($status!=='active'&&$reason==='')json_response(['error'=>'Enter a moderation reason.'],422);
            $target=$pdo->prepare("SELECT id,role,full_name FROM users WHERE id=? AND role <> 'admin'");$target->execute([$id]);$account=$target->fetch();
            if(!$account)json_response(['error'=>'User was not found.'],404);
            $update=$pdo->prepare('UPDATE users SET status=? WHERE id=?');$update->execute([$status,$id]);
            admin_audit($pdo,$adminId,'User '.ucfirst($status),'user',(string)$id,$reason,['name'=>$account['full_name']]);
            create_notification($pdo,$id,'system','Account status updated','Your TREVORA account status is now '.ucfirst($status).'.'.($reason!==''?' Reason: '.$reason:''),'profile',null,'profile:security',$status==='active'?'normal':'important');
            $pdo->commit();json_response(['success'=>true,'message'=>'User status updated successfully.']);
        }
        if($action==='listing_status'){
            $id=(int)($data['id']??0);$status=(string)($data['status']??'');$reason=trim((string)($data['reason']??''));
            if(!in_array($status,['active','hidden','closed','deleted'],true))json_response(['error'=>'Choose a valid content status.'],422);
            if(in_array($status,['hidden','deleted'],true)&&$reason==='')json_response(['error'=>'Enter a moderation reason.'],422);
            $target=$pdo->prepare('SELECT id,user_id,title,module FROM listings WHERE id=?');$target->execute([$id]);$listing=$target->fetch();
            if(!$listing)json_response(['error'=>'Content was not found.'],404);
            $update=$pdo->prepare('UPDATE listings SET status=? WHERE id=?');$update->execute([$status,$id]);
            admin_audit($pdo,$adminId,'Content '.ucfirst($status),'listing',(string)$id,$reason,['title'=>$listing['title'],'module'=>$listing['module']]);
            create_notification($pdo,(int)$listing['user_id'],'system','Content status updated',(string)$listing['title'].' is now '.ucfirst($status).'.'.($reason!==''?' Reason: '.$reason:''),(string)$listing['module'],(string)$id,(string)$listing['module'].':'.$id,$status==='active'?'normal':'important');
            $pdo->commit();json_response(['success'=>true,'message'=>'Content status updated successfully.']);
        }
        if($action==='notice_save'){
            $id=(int)($data['id']??0);$title=trim((string)($data['title']??''));$message=trim((string)($data['message']??''));
            if($title===''||$message==='')json_response(['error'=>'Notice title and message are required.'],422);
            $type=(string)($data['type']??'General');$priority=(string)($data['priority']??'Normal');$active=!empty($data['active'])?1:0;$pinned=!empty($data['pinned'])?1:0;
            $publish=trim((string)($data['publishedAt']??''))?:date('Y-m-d H:i:s');$expiry=trim((string)($data['expiresAt']??''))?:null;
            if($pinned)$pdo->exec('UPDATE notices SET is_pinned=0');
            if($id>0){$statement=$pdo->prepare('UPDATE notices SET title=?,message=?,notice_type=?,priority=?,is_active=?,is_pinned=?,published_at=?,expires_at=? WHERE id=?');$statement->execute([$title,$message,$type,$priority,$active,$pinned,$publish,$expiry,$id]);$noticeId=$id;$verb='updated';}
            else{$statement=$pdo->prepare('INSERT INTO notices(title,message,notice_type,priority,is_active,is_pinned,published_at,expires_at,created_by) VALUES(?,?,?,?,?,?,?,?,?)');$statement->execute([$title,$message,$type,$priority,$active,$pinned,$publish,$expiry,$adminId]);$noticeId=(int)$pdo->lastInsertId();$verb='published';}
            admin_audit($pdo,$adminId,'Notice '.ucfirst($verb),'notice',(string)$noticeId,null,['title'=>$title]);$pdo->commit();json_response(['success'=>true,'message'=>'Opening notice '.$verb.' successfully.','id'=>$noticeId]);
        }
        if($action==='notice_state'){
            $id=(int)($data['id']??0);$mode=(string)($data['mode']??'');
            $map=['activate'=>['is_active',1],'deactivate'=>['is_active',0],'pin'=>['is_pinned',1],'unpin'=>['is_pinned',0]];
            if(!isset($map[$mode]))json_response(['error'=>'Unsupported notice action.'],422);
            [$field,$value]=$map[$mode];if($mode==='pin')$pdo->exec('UPDATE notices SET is_pinned=0');
            $statement=$pdo->prepare("UPDATE notices SET {$field}=? WHERE id=?");$statement->execute([$value,$id]);
            if(!$statement->rowCount())json_response(['error'=>'Notice was not found or already has that state.'],404);
            admin_audit($pdo,$adminId,'Notice '.ucfirst($mode),'notice',(string)$id);$pdo->commit();json_response(['success'=>true,'message'=>'Notice updated successfully.']);
        }
        if($action==='notice_delete'){
            $id=(int)($data['id']??0);$statement=$pdo->prepare('DELETE FROM notices WHERE id=?');$statement->execute([$id]);
            if(!$statement->rowCount())json_response(['error'=>'Notice was not found.'],404);
            admin_audit($pdo,$adminId,'Notice Deleted','notice',(string)$id,trim((string)($data['reason']??'')));$pdo->commit();json_response(['success'=>true,'message'=>'Notice deleted successfully.']);
        }
        if($action==='report_status'){
            $id=(int)($data['id']??0);$status=(string)($data['status']??'');$reason=trim((string)($data['reason']??''));
            if(!in_array($status,['under_review','resolved','rejected'],true))json_response(['error'=>'Choose a valid report status.'],422);
            $statement=$pdo->prepare('UPDATE reports SET status=? WHERE id=?');$statement->execute([$status,$id]);if(!$statement->rowCount())json_response(['error'=>'Report was not found or already updated.'],404);
            admin_audit($pdo,$adminId,'Report '.ucfirst(str_replace('_',' ',$status)),'report',(string)$id,$reason);$pdo->commit();json_response(['success'=>true,'message'=>'Report status updated.']);
        }
        if($action==='support_update'){
            $id=(int)($data['id']??0);$status=(string)($data['status']??'');$priority=(string)($data['priority']??'normal');$reply=trim((string)($data['reply']??''));
            if(!in_array($status,['open','in_progress','resolved','closed'],true)||!in_array($priority,['low','normal','high','critical'],true))json_response(['error'=>'Choose valid ticket settings.'],422);
            $ticket=$pdo->prepare('SELECT user_id,reference_code FROM support_tickets WHERE id=?');$ticket->execute([$id]);$row=$ticket->fetch();if(!$row)json_response(['error'=>'Ticket was not found.'],404);
            $update=$pdo->prepare('UPDATE support_tickets SET status=?,priority=? WHERE id=?');$update->execute([$status,$priority,$id]);
            if($reply!==''){$message=$pdo->prepare('INSERT INTO support_messages(ticket_id,user_id,is_admin,message) VALUES(?,?,1,?)');$message->execute([$id,$adminId,$reply]);create_notification($pdo,(int)$row['user_id'],'system','Support ticket updated','An administrator replied to '.$row['reference_code'].'.','support',(string)$id,'support','normal');}
            admin_audit($pdo,$adminId,'Support Ticket Updated','support_ticket',(string)$id,$reply!==''?'Reply sent':null,['status'=>$status,'priority'=>$priority]);$pdo->commit();json_response(['success'=>true,'message'=>'Support ticket updated successfully.']);
        }
        if($action==='setting_update'){
            $key=(string)($data['key']??'');$value=(string)($data['value']??'');$allowed=array_keys(admin_setting_defaults());if(!in_array($key,$allowed,true))json_response(['error'=>'That platform setting cannot be changed here.'],422);
            $statement=$pdo->prepare('INSERT INTO platform_settings(setting_key,setting_value,updated_by) VALUES(?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_by=VALUES(updated_by)');$statement->execute([$key,$value,$adminId]);
            admin_audit($pdo,$adminId,'System Setting Changed','setting',$key,null,['value'=>$value]);$pdo->commit();json_response(['success'=>true,'message'=>'System setting saved.']);
        }
        $pdo->rollBack();json_response(['error'=>'Unsupported admin action.'],400);
    } catch(Throwable $error) {
        if($pdo->inTransaction())$pdo->rollBack();
        throw $error;
    }
}

try {
    $pdo=db();
    $admin=require_user(['admin']);
    $method=$_SERVER['REQUEST_METHOD']??'GET';
    if($method==='GET')admin_get($pdo,$admin);
    if($method==='POST')admin_post($pdo,$admin);
    json_response(['error'=>'Method not allowed.'],405);
} catch(Throwable $error) {
    if(isset($pdo)&&$pdo instanceof PDO&&$pdo->inTransaction())$pdo->rollBack();
    error_log((string)$error);
    json_response(['error'=>'The admin request could not be completed.'],500);
}

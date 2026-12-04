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
        $contentCounts = $pdo->query("SELECT COUNT(*) total_content, COALESCE(SUM(u.role='student'),0) student_content, COALESCE(SUM(u.role='company'),0) company_content, COALESCE(SUM(u.role='public'),0) public_content, COALESCE(SUM(l.module='marketplace' AND l.status='active'),0) marketplace, COALESCE(SUM(l.module='services' AND l.status='active'),0) services, COALESCE(SUM(l.module='internships' AND l.status='active'),0) internships, COALESCE(SUM(l.module='accommodation' AND l.status='active'),0) accommodation, COALESCE(SUM(l.module='rides' AND l.status='active'),0) rides, COALESCE(SUM(l.module='gaming' AND l.status='active'),0) gaming, COALESCE(SUM(l.module='events' AND l.status='active'),0) events FROM listings l JOIN users u ON u.id=l.user_id WHERE l.status <> 'deleted'")->fetch();
        $reportCount = (int)$pdo->query("SELECT COUNT(*) FROM reports WHERE status IN ('submitted','under_review')")->fetchColumn();
        $ticketCount = (int)$pdo->query("SELECT COUNT(*) FROM support_tickets WHERE status IN ('open','in_progress')")->fetchColumn();
        $mediaCount = (int)$pdo->query("SELECT COUNT(*) FROM upload_assets WHERE status <> 'deleted'")->fetchColumn();
        $recentUsers = $pdo->query("SELECT id, full_name, email, role, status, created_at FROM users WHERE role <> 'admin' ORDER BY created_at DESC LIMIT 6")->fetchAll();
        $recentContent = $pdo->query("SELECT l.id,l.module,l.category,l.title,l.status,l.created_at,u.full_name owner,u.role owner_role FROM listings l JOIN users u ON u.id=l.user_id WHERE l.status <> 'deleted' ORDER BY l.created_at DESC LIMIT 6")->fetchAll();
        $recentReports = $pdo->query("SELECT r.id,r.target_type,r.reason,r.priority,r.status,r.created_at,COALESCE(u.full_name,'Community member') reporter FROM reports r LEFT JOIN users u ON u.id=r.reporter_user_id ORDER BY r.created_at DESC LIMIT 5")->fetchAll();
        $recentTickets = $pdo->query("SELECT t.id,t.reference_code,t.subject,t.priority,t.status,t.created_at,u.full_name user_name FROM support_tickets t JOIN users u ON u.id=t.user_id ORDER BY t.created_at DESC LIMIT 5")->fetchAll();
        $recentAudit = $pdo->query("SELECT a.id,a.action,a.target_type,a.target_id,a.reason,a.created_at,u.full_name admin_name FROM admin_audit_logs a JOIN users u ON u.id=a.admin_user_id ORDER BY a.created_at DESC LIMIT 6")->fetchAll();
        $growthRows = $pdo->query("SELECT DATE(created_at) day, COUNT(*) total FROM users WHERE role <> 'admin' AND created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) GROUP BY DATE(created_at) ORDER BY day")->fetchAll();
        $growthMap = [];
        foreach ($growthRows as $row) $growthMap[(string)$row['day']] = (int)$row['total'];
        $growth = [];
        for ($offset = 6; $offset >= 0; $offset--) {
            $day = (new DateTimeImmutable('today'))->modify("-{$offset} days")->format('Y-m-d');
            $growth[] = ['day' => $day, 'total' => $growthMap[$day] ?? 0];
        }
        $moduleRows = $pdo->query("SELECT module,COUNT(*) total FROM listings WHERE status = 'active' GROUP BY module ORDER BY total DESC, module ASC")->fetchAll();
        json_response(['stats' => array_merge($userCounts ?: [], $contentCounts ?: [], ['reports' => $reportCount, 'tickets' => $ticketCount, 'media_total' => $mediaCount]), 'growth' => $growth, 'modules' => $moduleRows, 'recentUsers' => $recentUsers, 'recentContent' => $recentContent, 'recentReports' => $recentReports, 'recentTickets' => $recentTickets, 'recentAudit' => $recentAudit]);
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
        $summary = $pdo->query("SELECT COUNT(*) total, COALESCE(SUM(role='student'),0) students, COALESCE(SUM(role='company'),0) companies, COALESCE(SUM(role='public'),0) public_users, COALESCE(SUM(status='active'),0) active, COALESCE(SUM(status='suspended'),0) suspended, COALESCE(SUM(status='blocked'),0) blocked, COALESCE(SUM(status='deactivated'),0) deactivated, COALESCE(SUM(status='pending'),0) pending FROM users WHERE role <> 'admin'")->fetch() ?: [];
        json_response(['users' => $rows, 'count' => count($rows), 'summary' => $summary]);
    }

    if ($view === 'user') {
        $id = (int)($_GET['id'] ?? 0);
        $statement = $pdo->prepare("SELECT u.*,(SELECT MAX(a.created_at) FROM activity_logs a WHERE a.user_id=u.id) last_active,(SELECT COUNT(*) FROM listings l WHERE l.user_id=u.id AND l.status <> 'deleted') content_count FROM users u WHERE u.id=? AND u.role <> 'admin' LIMIT 1");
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
        $role = (string)($_GET['role'] ?? 'all');
        $ownerId = max(0, (int)($_GET['owner'] ?? 0));
        $contentId = max(0, (int)($_GET['id'] ?? 0));
        $sort = (string)($_GET['sort'] ?? 'newest');
        $where = [];
        $params = [];
        if ($contentId <= 0) {
            if ($status === 'deleted') { $where[] = "l.status = 'deleted'"; }
            else {
                $where[] = "l.status <> 'deleted'";
                if (in_array($status, ['active','hidden','sold','closed'], true)) { $where[] = 'l.status=?'; $params[] = $status; }
            }
        }
        if ($q !== '') { $where[] = '(l.title LIKE ? OR l.category LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR CAST(l.id AS CHAR) LIKE ?)'; $needle = "%{$q}%"; array_push($params, $needle, $needle, $needle, $needle, $needle); }
        $modules = ['marketplace','services','internships','accommodation','roommates','rides','gaming','events'];
        if (in_array($module, $modules, true)) { $where[] = 'l.module=?'; $params[] = $module; }
        if (in_array($role, ['student','company','public'], true)) { $where[] = 'u.role=?'; $params[] = $role; }
        if ($ownerId > 0) { $where[] = 'l.user_id=?'; $params[] = $ownerId; }
        if ($contentId > 0) { $where[] = 'l.id=?'; $params[] = $contentId; }
        $order = $sort === 'oldest' ? 'l.created_at ASC' : ($sort === 'title' ? 'l.title ASC' : 'l.created_at DESC');
        $countStatement = $pdo->prepare('SELECT COUNT(*) FROM listings l JOIN users u ON u.id=l.user_id WHERE ' . implode(' AND ', $where));
        $countStatement->execute($params);
        $total = (int)$countStatement->fetchColumn();
        $statement = $pdo->prepare("SELECT l.id,l.user_id,l.module,l.category,l.title,l.description,l.price,l.location,l.image_path image,l.status,l.created_at,l.updated_at,u.full_name owner,u.email owner_email,u.role owner_role,u.status owner_status,(SELECT COUNT(*) FROM reports r WHERE r.target_type='listing' AND CAST(r.target_id AS UNSIGNED)=l.id) report_count FROM listings l JOIN users u ON u.id=l.user_id WHERE " . implode(' AND ', $where) . " ORDER BY {$order} LIMIT 200");
        $statement->execute($params);
        $rows = $statement->fetchAll();
        $summary = $pdo->query("SELECT COUNT(*) total, COALESCE(SUM(u.role='student'),0) students, COALESCE(SUM(u.role='company'),0) companies, COALESCE(SUM(u.role='public'),0) public_users, COALESCE(SUM(l.status='active'),0) active, COALESCE(SUM(l.status='hidden'),0) hidden, COALESCE(SUM(l.status='sold'),0) sold, COALESCE(SUM(l.status='closed'),0) closed, (SELECT COUNT(*) FROM listings WHERE status='deleted') deleted FROM listings l JOIN users u ON u.id=l.user_id WHERE l.status <> 'deleted'")->fetch() ?: [];
        $owner = null;
        if ($ownerId > 0) {
            $ownerStatement = $pdo->prepare("SELECT id,full_name,email,role,status FROM users WHERE id=? AND role <> 'admin' LIMIT 1");
            $ownerStatement->execute([$ownerId]);
            $owner = $ownerStatement->fetch() ?: null;
        }
        json_response(['content' => $rows, 'count' => $total, 'shown' => count($rows), 'summary' => $summary, 'owner' => $owner]);
    }

    if ($view === 'media') {
        $q = trim((string)($_GET['q'] ?? ''));
        $role = (string)($_GET['role'] ?? 'all');
        $status = (string)($_GET['status'] ?? 'all');
        $category = trim((string)($_GET['category'] ?? 'all'));
        $where = ["u.role <> 'admin'"];
        $params = [];
        if ($q !== '') { $where[] = '(a.path LIKE ? OR a.category LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR CAST(a.id AS CHAR) LIKE ?)'; $needle="%{$q}%";array_push($params,$needle,$needle,$needle,$needle,$needle); }
        if (in_array($role,['student','company','public'],true)) { $where[]='u.role=?';$params[]=$role; }
        if (in_array($status,['active','quarantined','deleted'],true)) { $where[]='a.status=?';$params[]=$status; }
        if ($category !== '' && $category !== 'all' && preg_match('/^[a-z0-9_-]{1,80}$/',$category)) { $where[]='a.category=?';$params[]=$category; }
        $countStatement=$pdo->prepare('SELECT COUNT(*) FROM upload_assets a JOIN users u ON u.id=a.user_id WHERE '.implode(' AND ',$where));$countStatement->execute($params);$total=(int)$countStatement->fetchColumn();
        $statement=$pdo->prepare("SELECT a.*,u.full_name owner,u.email owner_email,u.role owner_role,u.status owner_status FROM upload_assets a JOIN users u ON u.id=a.user_id WHERE " . implode(' AND ',$where) . " ORDER BY a.created_at DESC LIMIT 250");$statement->execute($params);
        $summary=$pdo->query("SELECT COUNT(*) total,COALESCE(SUM(u.role='student'),0) students,COALESCE(SUM(u.role='company'),0) companies,COALESCE(SUM(u.role='public'),0) public_users,COALESCE(SUM(a.status='active'),0) active,COALESCE(SUM(a.status='quarantined'),0) quarantined,COALESCE(SUM(a.status='deleted'),0) deleted FROM upload_assets a JOIN users u ON u.id=a.user_id WHERE u.role <> 'admin'")->fetch()?:[];
        $categories=$pdo->query("SELECT category,COUNT(*) total FROM upload_assets GROUP BY category ORDER BY category")->fetchAll();
        json_response(['media'=>$statement->fetchAll(),'count'=>$total,'summary'=>$summary,'categories'=>$categories]);
    }

    if ($view === 'notices') {
        $rows = $pdo->query("SELECT n.*,u.full_name created_by_name FROM notices n LEFT JOIN users u ON u.id=n.created_by ORDER BY n.created_at DESC LIMIT 150")->fetchAll();
        json_response(['notices' => $rows]);
    }

    if ($view === 'reports') {
        $q = trim((string)($_GET['q'] ?? ''));
        $status = (string)($_GET['status'] ?? 'all');
        $role = (string)($_GET['role'] ?? 'all');
        if (!in_array($role, ['all','student','company','public'], true)) $role = 'all';
        $where = ['1=1']; $params = [];
        if ($q !== '') { $where[] = '(r.reason LIKE ? OR r.description LIKE ? OR r.target_type LIKE ?)'; $needle = "%{$q}%"; array_push($params, $needle, $needle, $needle); }
        if (in_array($status, ['submitted','under_review','resolved','rejected'], true)) { $where[] = 'r.status=?'; $params[] = $status; }
        if ($role !== 'all') { $where[] = 'u.role=?'; $params[] = $role; }
        $statement = $pdo->prepare("SELECT r.*,COALESCE(u.full_name,'Community member') reporter,u.email reporter_email FROM reports r LEFT JOIN users u ON u.id=r.reporter_user_id WHERE " . implode(' AND ', $where) . ' ORDER BY r.created_at DESC LIMIT 150');
        $statement->execute($params);
        json_response(['reports' => $statement->fetchAll(), 'meta' => ['role' => $role]]);
    }

    if ($view === 'support') {
        $status = (string)($_GET['status'] ?? 'all');
        $q = trim((string)($_GET['q'] ?? ''));
        $role = (string)($_GET['role'] ?? 'all');
        if (!in_array($role, ['all','student','company','public'], true)) $role = 'all';
        $where = ['1=1']; $params = [];
        if ($q !== '') { $where[] = '(t.reference_code LIKE ? OR t.subject LIKE ? OR u.full_name LIKE ?)'; $needle = "%{$q}%"; array_push($params, $needle, $needle, $needle); }
        if (in_array($status, ['open','in_progress','resolved','closed'], true)) { $where[]='t.status=?'; $params[]=$status; }
        if ($role !== 'all') { $where[]='u.role=?'; $params[]=$role; }
        $statement=$pdo->prepare("SELECT t.*,u.full_name user_name,u.email,u.role FROM support_tickets t JOIN users u ON u.id=t.user_id WHERE ".implode(' AND ',$where).' ORDER BY FIELD(t.priority,\'critical\',\'high\',\'normal\',\'low\'),t.created_at DESC LIMIT 150');
        $statement->execute($params);
        json_response(['tickets'=>$statement->fetchAll(),'meta'=>['role'=>$role]]);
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
        $range = (int)($_GET['range'] ?? 30);
        if (!in_array($range, [7, 30, 90], true)) $range = 30;
        $role = (string)($_GET['role'] ?? 'all');
        if (!in_array($role, ['all', 'student', 'company', 'public'], true)) $role = 'all';

        $today = new DateTimeImmutable('today');
        $from = $today->modify('-' . ($range - 1) . ' days');
        $toExclusive = $today->modify('+1 day');
        $previousFrom = $from->modify("-{$range} days");
        $previousToExclusive = $from;
        $roleSql = $role === 'all' ? '' : ' AND u.role = ?';
        $roleParams = $role === 'all' ? [] : [$role];
        $interactionTypes = "'request_service','apply','application_status','roommate_request','request_ride','manage_request','cancel_ride','create_team','join_team','create_tournament','register_tournament','results','register_event','attendance'";

        $periodCount = static function (PDO $pdo, string $sql, DateTimeImmutable $start, DateTimeImmutable $end, array $roleParams): int {
            $statement = $pdo->prepare($sql);
            $statement->execute([$start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'), ...$roleParams]);
            return (int)$statement->fetchColumn();
        };
        $periods = [
            'newUsers' => "SELECT COUNT(*) FROM users u WHERE u.role <> 'admin' AND u.created_at >= ? AND u.created_at < ?{$roleSql}",
            'newContent' => "SELECT COUNT(*) FROM listings l JOIN users u ON u.id=l.user_id WHERE l.status <> 'deleted' AND l.created_at >= ? AND l.created_at < ?{$roleSql}",
            'messages' => "SELECT COUNT(*) FROM chat_messages m JOIN users u ON u.id=m.sender_user_id WHERE m.deleted_at IS NULL AND m.created_at >= ? AND m.created_at < ?{$roleSql}",
            'interactions' => "SELECT COUNT(*) FROM activity_logs a JOIN users u ON u.id=a.user_id WHERE a.activity_type IN ({$interactionTypes}) AND a.created_at >= ? AND a.created_at < ?{$roleSql}",
            'reports' => "SELECT COUNT(*) FROM reports r LEFT JOIN users u ON u.id=r.reporter_user_id WHERE r.created_at >= ? AND r.created_at < ?{$roleSql}",
        ];
        $kpis = [];
        foreach ($periods as $key => $sql) {
            $current = $periodCount($pdo, $sql, $from, $toExclusive, $roleParams);
            $previous = $periodCount($pdo, $sql, $previousFrom, $previousToExclusive, $roleParams);
            $delta = $previous > 0 ? round((($current - $previous) / $previous) * 100, 1) : ($current > 0 ? null : 0.0);
            $kpis[$key] = ['current' => $current, 'previous' => $previous, 'delta' => $delta];
        }

        $openReportSql = "SELECT COUNT(*) FROM reports r LEFT JOIN users u ON u.id=r.reporter_user_id WHERE r.status IN ('submitted','under_review'){$roleSql}";
        $openTicketSql = "SELECT COUNT(*) FROM support_tickets t JOIN users u ON u.id=t.user_id WHERE t.status IN ('open','in_progress'){$roleSql}";
        foreach ([['openReports', $openReportSql], ['openTickets', $openTicketSql]] as [$key, $sql]) {
            $statement = $pdo->prepare($sql);
            $statement->execute($roleParams);
            $kpis[$key] = ['current' => (int)$statement->fetchColumn()];
        }

        $timeline = [];
        for ($offset = $range - 1; $offset >= 0; $offset--) {
            $day = $today->modify("-{$offset} days")->format('Y-m-d');
            $timeline[$day] = ['day' => $day, 'users' => 0, 'content' => 0, 'messages' => 0, 'interactions' => 0, 'reports' => 0];
        }
        $timelineQueries = [
            'users' => "SELECT DATE(u.created_at) day,COUNT(*) total FROM users u WHERE u.role <> 'admin' AND u.created_at >= ? AND u.created_at < ?{$roleSql} GROUP BY DATE(u.created_at) ORDER BY day",
            'content' => "SELECT DATE(l.created_at) day,COUNT(*) total FROM listings l JOIN users u ON u.id=l.user_id WHERE l.status <> 'deleted' AND l.created_at >= ? AND l.created_at < ?{$roleSql} GROUP BY DATE(l.created_at) ORDER BY day",
            'messages' => "SELECT DATE(m.created_at) day,COUNT(*) total FROM chat_messages m JOIN users u ON u.id=m.sender_user_id WHERE m.deleted_at IS NULL AND m.created_at >= ? AND m.created_at < ?{$roleSql} GROUP BY DATE(m.created_at) ORDER BY day",
            'interactions' => "SELECT DATE(a.created_at) day,COUNT(*) total FROM activity_logs a JOIN users u ON u.id=a.user_id WHERE a.activity_type IN ({$interactionTypes}) AND a.created_at >= ? AND a.created_at < ?{$roleSql} GROUP BY DATE(a.created_at) ORDER BY day",
            'reports' => "SELECT DATE(r.created_at) day,COUNT(*) total FROM reports r LEFT JOIN users u ON u.id=r.reporter_user_id WHERE r.created_at >= ? AND r.created_at < ?{$roleSql} GROUP BY DATE(r.created_at) ORDER BY day",
        ];
        foreach ($timelineQueries as $metric => $sql) {
            $statement = $pdo->prepare($sql);
            $statement->execute([$from->format('Y-m-d H:i:s'), $toExclusive->format('Y-m-d H:i:s'), ...$roleParams]);
            foreach ($statement->fetchAll() as $row) {
                $day = (string)$row['day'];
                if (isset($timeline[$day])) $timeline[$day][$metric] = (int)$row['total'];
            }
        }

        $rolesRaw = $pdo->query("SELECT role,COUNT(*) total FROM users WHERE role <> 'admin' GROUP BY role")->fetchAll();
        $rolesMap = [];
        foreach ($rolesRaw as $row) $rolesMap[(string)$row['role']] = (int)$row['total'];
        $roles = [];
        foreach (['student','company','public'] as $knownRole) $roles[] = ['role' => $knownRole, 'total' => $rolesMap[$knownRole] ?? 0];

        $contentSql = "SELECT l.module,COUNT(*) total,SUM(l.status='active') active,SUM(l.status='hidden') hidden,SUM(l.status='sold') sold,SUM(l.status='closed') closed FROM listings l JOIN users u ON u.id=l.user_id WHERE l.status <> 'deleted'{$roleSql} GROUP BY l.module";
        $statement = $pdo->prepare($contentSql);
        $statement->execute($roleParams);
        $contentMap = [];
        foreach ($statement->fetchAll() as $row) $contentMap[(string)$row['module']] = $row;
        $content = [];
        foreach (['marketplace','services','internships','accommodation','roommates','rides','gaming','events'] as $module) {
            $row = $contentMap[$module] ?? [];
            $content[] = ['module' => $module, 'total' => (int)($row['total'] ?? 0), 'active' => (int)($row['active'] ?? 0), 'hidden' => (int)($row['hidden'] ?? 0), 'sold' => (int)($row['sold'] ?? 0), 'closed' => (int)($row['closed'] ?? 0)];
        }

        $statusQuery = static function (PDO $pdo, string $sql, array $params, array $known, string $field): array {
            $statement = $pdo->prepare($sql);
            $statement->execute($params);
            $map = [];
            foreach ($statement->fetchAll() as $row) $map[(string)$row[$field]] = (int)$row['total'];
            return array_map(static fn(string $status): array => [$field => $status, 'total' => $map[$status] ?? 0], $known);
        };
        $safety = $statusQuery($pdo, "SELECT r.status,COUNT(*) total FROM reports r LEFT JOIN users u ON u.id=r.reporter_user_id WHERE 1=1{$roleSql} GROUP BY r.status", $roleParams, ['submitted','under_review','resolved','rejected'], 'status');
        $support = $statusQuery($pdo, "SELECT t.status,COUNT(*) total FROM support_tickets t JOIN users u ON u.id=t.user_id WHERE 1=1{$roleSql} GROUP BY t.status", $roleParams, ['open','in_progress','resolved','closed'], 'status');

        json_response([
            'meta' => ['range' => $range, 'role' => $role, 'from' => $from->format('Y-m-d'), 'to' => $today->format('Y-m-d'), 'generatedAt' => date(DATE_ATOM), 'timezone' => date_default_timezone_get()],
            'kpis' => $kpis,
            'timeline' => array_values($timeline),
            'roles' => $roles,
            'content' => $content,
            'safety' => $safety,
            'support' => $support,
        ]);
    }

    if ($view === 'settings') {
        $settings=admin_setting_defaults();
        foreach($pdo->query('SELECT setting_key,setting_value FROM platform_settings')->fetchAll() as $row)$settings[(string)$row['setting_key']]=(string)$row['setting_value'];
        json_response(['settings'=>$settings]);
    }

    json_response(['error' => 'Unknown admin view.'], 404);
}

function admin_store_asset_files(array $assets, bool $active): void
{
    foreach ($assets as $asset) {
        $path = (string)($asset['path'] ?? '');
        if ($path === '') continue;
        $moved = $active ? restore_asset_file($path) : quarantine_asset_file($path);
        if (!$moved) throw new RuntimeException('A related media file could not be moved safely.');
    }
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
            $hiddenContent=0;
            if($status!=='active'){
                $assetRows=$pdo->prepare("SELECT path FROM upload_assets WHERE user_id=? AND status='active' FOR UPDATE");$assetRows->execute([$id]);$assets=$assetRows->fetchAll();admin_store_asset_files($assets,false);
                $hide=$pdo->prepare("UPDATE listings SET status='hidden' WHERE user_id=? AND status='active'");$hide->execute([$id]);$hiddenContent=$hide->rowCount();
                $pdo->prepare("UPDATE upload_assets SET status='quarantined' WHERE user_id=? AND status='active'")->execute([$id]);
            }
            admin_audit($pdo,$adminId,'User '.ucfirst($status),'user',(string)$id,$reason,['name'=>$account['full_name'],'hidden_content'=>$hiddenContent]);
            create_notification($pdo,$id,'system','Account status updated','Your TREVORA account status is now '.ucfirst($status).'.'.($reason!==''?' Reason: '.$reason:''),'profile',null,'profile:security',$status==='active'?'normal':'important');
            $pdo->commit();json_response(['success'=>true,'message'=>'User status updated successfully.'.($hiddenContent>0?' '.$hiddenContent.' active upload(s) were hidden for review.':'')]);
        }
        if($action==='user_update'){
            $id=(int)($data['id']??0);$name=trim((string)($data['name']??''));$email=strtolower(trim((string)($data['email']??'')));$phone=trim((string)($data['phone']??''));$role=(string)($data['role']??'');$organization=trim((string)($data['organization']??''));$reason=trim((string)($data['reason']??''));
            if($id<=0||$name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||!in_array($role,['student','company','public'],true))json_response(['error'=>'Enter valid user details and choose an account role.'],422);
            if(mb_strlen($name)>160||mb_strlen($email)>190||mb_strlen($phone)>40||mb_strlen($organization)>220||mb_strlen($reason)>500)json_response(['error'=>'One or more user fields are too long.'],422);
            $target=$pdo->prepare("SELECT * FROM users WHERE id=? AND role <> 'admin' LIMIT 1 FOR UPDATE");$target->execute([$id]);$account=$target->fetch();if(!$account)json_response(['error'=>'User was not found.'],404);
            if((string)$account['role']!==$role&&$reason==='')json_response(['error'=>'Enter a reason when changing an account role.'],422);
            $duplicate=$pdo->prepare('SELECT id FROM users WHERE email=? AND id<>? LIMIT 1');$duplicate->execute([$email,$id]);if($duplicate->fetchColumn())json_response(['error'=>'That email address is already used by another account.'],409);
            $profile=json_decode((string)$account['profile_json'],true);if(!is_array($profile))$profile=[];$profile['name']=$name;
            if($role==='company'){$profile['companyName']=$organization;unset($profile['university']);}elseif($role==='student'){$profile['university']=$organization;unset($profile['companyName']);}else{unset($profile['university'],$profile['companyName']);}
            $hiddenContent=0;
            if((string)$account['role']!==$role){
                $allowedByRole=['student'=>['marketplace','services','accommodation','roommates','rides','gaming','events'],'company'=>['internships','accommodation'],'public'=>['accommodation']];
                $allowed=$allowedByRole[$role];$placeholders=implode(',',array_fill(0,count($allowed),'?'));
                $assetRows=$pdo->prepare("SELECT a.path FROM upload_assets a JOIN listings l ON l.id=CAST(a.related_id AS UNSIGNED) AND a.related_type='listing' WHERE l.user_id=? AND l.status='active' AND l.module NOT IN ({$placeholders}) AND a.status='active' FOR UPDATE");$assetRows->execute([$id,...$allowed]);$assets=$assetRows->fetchAll();admin_store_asset_files($assets,false);
                $hide=$pdo->prepare("UPDATE listings SET status='hidden' WHERE user_id=? AND status='active' AND module NOT IN ({$placeholders})");$hide->execute([$id,...$allowed]);$hiddenContent=$hide->rowCount();
                $pdo->prepare("UPDATE upload_assets a JOIN listings l ON l.id=CAST(a.related_id AS UNSIGNED) AND a.related_type='listing' SET a.status='quarantined' WHERE l.user_id=? AND l.status='hidden' AND l.module NOT IN ({$placeholders}) AND a.status='active'")->execute([$id,...$allowed]);
            }
            $update=$pdo->prepare('UPDATE users SET full_name=?,email=?,phone=?,role=?,profile_json=? WHERE id=?');$update->execute([$name,$email,$phone!==''?$phone:null,$role,json_encode($profile,JSON_UNESCAPED_UNICODE),$id]);
            admin_audit($pdo,$adminId,'User Details Updated','user',(string)$id,$reason,['old_name'=>$account['full_name'],'name'=>$name,'old_email'=>$account['email'],'email'=>$email,'old_role'=>$account['role'],'role'=>$role,'hidden_incompatible_content'=>$hiddenContent]);
            create_notification($pdo,$id,'system','Account details updated','An administrator updated your TREVORA account details. Review your profile and contact support if anything is incorrect.','profile',null,'profile:details','important');
            $pdo->commit();json_response(['success'=>true,'message'=>'User details updated and audit logged.'.($hiddenContent>0?' '.$hiddenContent.' incompatible upload(s) were hidden for review.':'')]);
        }
        if($action==='listing_update'){
            $id=(int)($data['id']??0);$title=trim((string)($data['title']??''));$description=trim((string)($data['description']??''));$module=(string)($data['module']??'');$category=trim((string)($data['category']??'Other'));
            $modules=['marketplace','services','internships','accommodation','roommates','rides','gaming','events'];
            if($id<=0)json_response(['error'=>'Choose valid content to update.'],422);
            if($title===''||$description==='')json_response(['error'=>'Title and description are required.'],422);
            if(!in_array($module,$modules,true))json_response(['error'=>'Choose a valid content module.'],422);
            $price=trim((string)($data['price']??''));$location=trim((string)($data['location']??''));$image=trim((string)($data['image']??''));
            if(mb_strlen($title)>220||mb_strlen($category)>80||mb_strlen($description)>5000||mb_strlen($price)>80||mb_strlen($location)>180||mb_strlen($image)>500||mb_strlen(trim((string)($data['reason']??'')))>500)json_response(['error'=>'One or more content fields are too long.'],422);
            $target=$pdo->prepare('SELECT id,user_id,title,module,image_path FROM listings WHERE id=? FOR UPDATE');$target->execute([$id]);$listing=$target->fetch();
            if(!$listing)json_response(['error'=>'Content was not found.'],404);
            if($image!==(string)$listing['image_path'])json_response(['error'=>'Media must be changed through Admin Media Management.'],422);
            $update=$pdo->prepare('UPDATE listings SET module=?,category=?,title=?,description=?,price=?,location=?,image_path=? WHERE id=?');
            $update->execute([$module,$category,$title,$description,$price,$location,$image,$id]);
            admin_audit($pdo,$adminId,'Content Edited','listing',(string)$id,trim((string)($data['reason']??'')),['old_title'=>$listing['title'],'title'=>$title,'old_module'=>$listing['module'],'module'=>$module]);
            create_notification($pdo,(int)$listing['user_id'],'system','Content updated by administrator',$title.' was updated during an administrator review.',$module,(string)$id,$module.':'.$id,'important');
            $pdo->commit();json_response(['success'=>true,'message'=>'Content changes saved and audit logged.']);
        }
        if($action==='listing_status'){
            $id=(int)($data['id']??0);$status=(string)($data['status']??'');$reason=trim((string)($data['reason']??''));
            if(!in_array($status,['active','hidden','closed','deleted'],true))json_response(['error'=>'Choose a valid content status.'],422);
            if(in_array($status,['hidden','deleted'],true)&&$reason==='')json_response(['error'=>'Enter a moderation reason.'],422);
            if(mb_strlen($reason)>500)json_response(['error'=>'Moderation reason is too long.'],422);
            $target=$pdo->prepare('SELECT id,user_id,title,module FROM listings WHERE id=? FOR UPDATE');$target->execute([$id]);$listing=$target->fetch();
            if(!$listing)json_response(['error'=>'Content was not found.'],404);
            $assetRows=$pdo->prepare("SELECT id,path,status FROM upload_assets WHERE related_type='listing' AND related_id=? FOR UPDATE");$assetRows->execute([(string)$id]);$assets=$assetRows->fetchAll();
            if($status==='active')admin_store_asset_files($assets,true);elseif(in_array($status,['hidden','deleted'],true))admin_store_asset_files($assets,false);
            $update=$pdo->prepare('UPDATE listings SET status=? WHERE id=?');$update->execute([$status,$id]);
            if($status==='deleted')$pdo->prepare("UPDATE upload_assets SET status='deleted' WHERE related_type='listing' AND related_id=?")->execute([(string)$id]);
            elseif($status==='hidden')$pdo->prepare("UPDATE upload_assets SET status='quarantined' WHERE related_type='listing' AND related_id=? AND status='active'")->execute([(string)$id]);
            elseif($status==='active')$pdo->prepare("UPDATE upload_assets SET status='active' WHERE related_type='listing' AND related_id=? AND status IN ('quarantined','deleted')")->execute([(string)$id]);
            admin_audit($pdo,$adminId,'Content '.ucfirst($status),'listing',(string)$id,$reason,['title'=>$listing['title'],'module'=>$listing['module']]);
            create_notification($pdo,(int)$listing['user_id'],'system','Content status updated',(string)$listing['title'].' is now '.ucfirst($status).'.'.($reason!==''?' Reason: '.$reason:''),(string)$listing['module'],(string)$id,(string)$listing['module'].':'.$id,$status==='active'?'normal':'important');
            $pdo->commit();json_response(['success'=>true,'message'=>'Content status updated successfully.']);
        }
        if($action==='media_status'){
            $id=(int)($data['id']??0);$status=(string)($data['status']??'');$reason=trim((string)($data['reason']??''));
            if($id<=0||!in_array($status,['active','quarantined','deleted'],true))json_response(['error'=>'Choose a valid media action.'],422);
            if($status!=='active'&&$reason==='')json_response(['error'=>'Enter a moderation reason.'],422);
            if(mb_strlen($reason)>500)json_response(['error'=>'Moderation reason is too long.'],422);
            $target=$pdo->prepare("SELECT a.*,u.full_name owner FROM upload_assets a JOIN users u ON u.id=a.user_id WHERE a.id=? AND u.role <> 'admin' LIMIT 1 FOR UPDATE");$target->execute([$id]);$asset=$target->fetch();if(!$asset)json_response(['error'=>'Media upload was not found.'],404);
            admin_store_asset_files([$asset],$status==='active');
            $pdo->prepare('UPDATE upload_assets SET status=? WHERE id=?')->execute([$status,$id]);
            if((string)$asset['related_type']==='listing'&&!empty($asset['related_id'])){
                if($status==='quarantined')$pdo->prepare("UPDATE listings SET status='hidden' WHERE id=? AND status<>'deleted'")->execute([(int)$asset['related_id']]);
                if($status==='deleted')$pdo->prepare("UPDATE listings SET status='deleted' WHERE id=?")->execute([(int)$asset['related_id']]);
            }
            if((string)$asset['related_type']==='profile'&&$status!=='active'){
                $profileStatement=$pdo->prepare('SELECT profile_json FROM users WHERE id=?');$profileStatement->execute([(int)$asset['user_id']]);$profile=json_decode((string)$profileStatement->fetchColumn(),true);if(!is_array($profile))$profile=[];
                if((string)($profile['photo']??'')===(string)$asset['path']){$profile['photo']='';$pdo->prepare('UPDATE users SET profile_json=? WHERE id=?')->execute([json_encode($profile,JSON_UNESCAPED_UNICODE),(int)$asset['user_id']]);}
            }
            admin_audit($pdo,$adminId,'Media '.ucfirst($status),'upload_asset',(string)$id,$reason,['path'=>$asset['path'],'owner'=>$asset['owner'],'related_type'=>$asset['related_type'],'related_id'=>$asset['related_id']]);
            create_notification($pdo,(int)$asset['user_id'],'system','Media upload reviewed','An administrator changed the status of one of your uploads to '.ucfirst($status).'.'.($reason!==''?' Reason: '.$reason:''),'profile',null,'profile:activity',$status==='active'?'normal':'important');
            $pdo->commit();json_response(['success'=>true,'message'=>'Media status updated and related content protected.']);
        }
        if($action==='notice_save'){
            $id=(int)($data['id']??0);$title=trim((string)($data['title']??''));$message=trim((string)($data['message']??''));
            if($title===''||$message==='')json_response(['error'=>'Notice title and message are required.'],422);
            if(mb_strlen($title)>220||mb_strlen($message)>5000)json_response(['error'=>'The notice title or message is too long.'],422);
            $type=(string)($data['type']??'General');$priority=(string)($data['priority']??'Normal');$active=!empty($data['active'])?1:0;$pinned=!empty($data['pinned'])?1:0;
            if(!in_array($type,['General','Important','Maintenance','Security','University Update','System Update','Emergency'],true))json_response(['error'=>'Choose a valid notice type.'],422);
            if(!in_array($priority,['Low','Normal','High','Critical'],true))json_response(['error'=>'Choose a valid notice priority.'],422);
            $publishRaw=trim((string)($data['publishedAt']??''));$expiryRaw=trim((string)($data['expiresAt']??''));
            $publishTime=$publishRaw!==''?strtotime($publishRaw):time();$expiryTime=$expiryRaw!==''?strtotime($expiryRaw):false;
            if($publishTime===false||($expiryRaw!==''&&$expiryTime===false))json_response(['error'=>'Choose valid notice dates.'],422);
            if($expiryTime!==false&&$expiryTime<=$publishTime)json_response(['error'=>'Notice expiry must be later than its publish date.'],422);
            $publish=date('Y-m-d H:i:s',$publishTime);$expiry=$expiryTime!==false?date('Y-m-d H:i:s',$expiryTime):null;
            if($pinned)$pdo->exec('UPDATE notices SET is_pinned=0');
            if($id>0){$exists=$pdo->prepare('SELECT id FROM notices WHERE id=?');$exists->execute([$id]);if(!$exists->fetchColumn())json_response(['error'=>'Notice was not found.'],404);$statement=$pdo->prepare('UPDATE notices SET title=?,message=?,notice_type=?,priority=?,is_active=?,is_pinned=?,published_at=?,expires_at=? WHERE id=?');$statement->execute([$title,$message,$type,$priority,$active,$pinned,$publish,$expiry,$id]);$noticeId=$id;$verb='updated';}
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
            $id=(int)($data['id']??0);$reason=trim((string)($data['reason']??''));if($reason==='')json_response(['error'=>'Enter a reason for deleting this notice.'],422);$statement=$pdo->prepare('DELETE FROM notices WHERE id=?');$statement->execute([$id]);
            if(!$statement->rowCount())json_response(['error'=>'Notice was not found.'],404);
            admin_audit($pdo,$adminId,'Notice Deleted','notice',(string)$id,$reason);$pdo->commit();json_response(['success'=>true,'message'=>'Notice deleted successfully.']);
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
            if(in_array($key,['maintenance_mode','opening_notices_enabled','announcements_enabled'],true)&&!in_array($value,['0','1'],true))json_response(['error'=>'Choose a valid enabled or disabled value.'],422);
            if($key==='upload_limit_mb'&&!in_array($value,['2','5','10'],true))json_response(['error'=>'Choose a supported upload limit.'],422);
            if($key==='contact_email'&&!filter_var($value,FILTER_VALIDATE_EMAIL))json_response(['error'=>'Enter a valid contact email address.'],422);
            if(in_array($key,['website_name','tagline'],true)&&trim($value)==='')json_response(['error'=>'Platform identity fields cannot be empty.'],422);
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

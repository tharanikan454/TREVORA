<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$api = defined('TREVORA_BRIDGE_API') ? basename((string)TREVORA_BRIDGE_API) : '';
$allowed = ['admin.php','auth.php','chat.php','interactions.php','listings.php','notices.php','notifications.php','profile.php','reports.php','reviews.php','search.php','state.php','support.php','upload.php'];
if (!in_array($api, $allowed, true)) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Invalid TREVORA backend route.']);
    exit;
}
if (defined('TREVORA_DEFAULT_MODULE') && !isset($_GET['module'])) $_GET['module'] = TREVORA_DEFAULT_MODULE;
if (defined('TREVORA_DEFAULT_VIEW') && !isset($_GET['view'])) $_GET['view'] = TREVORA_DEFAULT_VIEW;
require $root . '/api/' . $api;

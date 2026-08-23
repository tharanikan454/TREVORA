<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/config/bootstrap.php';
$allowedRoles = isset($allowedRoles) && is_array($allowedRoles) ? $allowedRoles : [];
return require_user($allowedRoles ?: null);

<?php

$pageTitle = (defined('APP_NAME') ? APP_NAME : 'ᴿⱽᴺ Archive') . ' — Administration';
$requireAuth = true;
$require2FA = false; // Les admins sont exemptés du 2FA

require_login(null);
require_admin(null);

$user = current_user(null);

// Traiter les actions POST
$result = Admin::handlePostActions($user);
$msg = $result['msg'] ?? '';
$err = $result['err'] ?? '';

// Charger les données
$users = Admin::getAllUsers();
$logs = Admin::getAuditLogs(200);

ob_start();

include __DIR__ . '/../templates/pages/admin.php';

$pageContent = ob_get_clean();

include __DIR__ . '/../templates/layout.php';

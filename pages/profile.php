<?php

$pageTitle = 'Mon profil — ' . (defined('APP_NAME') ? APP_NAME : 'ᴿⱽᴺ Archive');
$requireAuth = true;
$require2FA = false; // Le 2FA n'est pas requis pour voir le profil

$user = current_user(null);

if (!$user || !isset($user['id'])) {
    header('Location: index.php?p=login');
    exit;
}

// Traiter les actions POST
$result = Profile::handlePostActions($user);
$msg = $result['msg'] ?? '';
$err = $result['err'] ?? '';

// Récupérer les informations de l'utilisateur
$me = Profile::getUserInfo($user['id']);

ob_start();

include __DIR__ . '/../templates/pages/profile.php';

$pageContent = ob_get_clean();

include __DIR__ . '/../templates/layout.php';

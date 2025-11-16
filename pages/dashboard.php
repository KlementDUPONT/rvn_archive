<?php

$pageTitle = (defined('APP_NAME') ? APP_NAME : 'ᴿⱽᴺ Archive') . ' — Dashboard';
$requireAuth = true;
$require2FA = true;

// Récupérer l'utilisateur actuel pour le template
$user = current_user(null);

ob_start();

include __DIR__ . '/../templates/pages/dashboard.php';

$pageContent = ob_get_clean();

include __DIR__ . '/../templates/layout.php';

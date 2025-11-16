<?php

$pageTitle = (defined('APP_NAME') ? APP_NAME : 'ᴿⱽᴺ Archive') . ' — Connexion';
$requireAuth = false;
$require2FA = false;

// Gérer toute la logique de connexion
$loginData = handle_login_page();
$err = $loginData['err'];
$show2FA = $loginData['show2FA'] ?? false;
$show2FASetup = $loginData['show2FASetup'] ?? false;

ob_start();

include __DIR__ . '/../templates/pages/login.php';

$pageContent = ob_get_clean();

include __DIR__ . '/../templates/layout.php';

<?php
/**
 * Page 2FA Required - Logique PHP
 * Page affichée quand le 2FA n'est pas activé pour un utilisateur non-admin
 */

$pageTitle = '2FA requis — ' . (defined('APP_NAME') ? APP_NAME : 'ᴿⱽᴺ Archive');
$requireAuth = true;
$require2FA = false; // On ne peut pas exiger le 2FA si on est sur cette page

require_login(null);

// Vérifier si l'utilisateur est banni
$user = current_user(null);
if ($user && isset($user['banned']) && $user['banned'] == 1) {
    header('Location: index.php?p=banned');
    exit;
}

// Vérifier si l'utilisateur est admin (les admins sont exemptés)
if ($user && isset($user['role']) && $user['role'] === 'admin') {
    // Les admins sont exemptés, rediriger vers le dashboard
    header('Location: index.php?p=dashboard');
    exit;
}

// Vérifier si le 2FA est activé
if ($user) {
    $has_2fa = !empty($user['totp_secret']);
    if ($has_2fa && !empty($user['require_2fa'])) {
        // Le 2FA est activé, rediriger vers le dashboard
        header('Location: index.php?p=dashboard');
        exit;
    }
}

ob_start();

include __DIR__ . '/../templates/pages/2fa_required.php';

$pageContent = ob_get_clean();

include __DIR__ . '/../templates/layout.php';


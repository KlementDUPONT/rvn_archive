<?php
/**
 * Point d'entrée principal - Routeur
 * Charge les pages depuis /pages/ si elles existent, sinon charge directement les fichiers PHP
 */

// Forcer l'encodage UTF-8
mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');
header('Content-Type: text/html; charset=UTF-8');

// Inclusion des fichiers de base
if (!defined('APP_LOADED')) {
    require_once __DIR__ . '/core/app.php';
    define('APP_LOADED', true);
}

// Récupérer la page demandée depuis l'URL ou le nom du script
$requestUri = $_SERVER['REQUEST_URI'] ?? '';
$scriptName = $_SERVER['SCRIPT_NAME'] ?? '';

// Si on accède directement à index.php, utiliser le paramètre 'p' ou 'login' par défaut
if (basename($scriptName) === 'index.php') {
    $page = $_GET['p'] ?? 'login';
} else {
    // Si on accède à un autre fichier PHP directement, extraire le nom de la page
    $page = basename($scriptName, '.php');
}

// Liste des pages autorisées (sécurité)
$allowedPages = [
    'login',        // Page de connexion
    'logout',       // Page de déconnexion
    'dashboard',    // Page de tableau de bord
    'admin',        // Page du panel d'administration
    'profile',      // Page de profil pour users
    'banned',       // Page de bannissement
    'raf',          // Page de gestion des invitations
    '2fa_required'  // Page d'activation 2FA requise
];

// Mapping des pages (pour les alias)
$pageMapping = [
    'admin' => 'admin'
];

// Appliquer le mapping si nécessaire
if (isset($pageMapping[$page])) {
    $page = $pageMapping[$page];
}

// Vérifier que la page est autorisée
if (!in_array($page, $allowedPages)) {
    $page = 'login';
}

// Priorité 1: Chercher dans /pages/ (système de templating)
$pageFile = __DIR__ . '/pages/' . $page . '.php';
if (file_exists($pageFile)) {
    require_once $pageFile;
    exit;
}

// Priorité 2: Charger directement le fichier PHP à la racine
$rootFile = __DIR__ . '/' . $page . '.php';
if (file_exists($rootFile)) {
    require_once $rootFile;
    exit;
}

// Page non trouvée, rediriger vers login
header('Location: index.php?p=login');
exit;

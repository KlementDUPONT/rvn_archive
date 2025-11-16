<?php
/**
 * API endpoint pour récupérer la liste des archives
 */

// Forcer l'encodage UTF-8
mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');

// Définir le header JSON dès le début
header('Content-Type: application/json; charset=UTF-8');

// Inclusion des fichiers de base
require_once __DIR__ . '/../core/app.php';

// Vérification de l'authentification (sans redirection pour les API)
Session::start();

$userId = Session::getUserId();

if (empty($userId)) {
    // Vérifier le token "remember me" si disponible
    if (isset($_COOKIE['remember_me_token'])) {
        $restored = Login::restoreSessionFromToken(null, $_COOKIE['remember_me_token']);
        if ($restored) {
            $userId = Session::getUserId();
        }
    }
    
    if (empty($userId)) {
        http_response_code(401);
        echo json_encode([
            'error' => 'Non authentifié',
            'message' => 'Vous devez être connecté pour accéder à cette ressource.'
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

// Récupérer l'utilisateur
$user = User::current(null);

if (!$user) {
    http_response_code(401);
    echo json_encode(['error' => 'Non authentifié', 'message' => 'Session invalide.']);
    exit;
}

// Vérifier si l'utilisateur est banni
if ($user['banned'] == 1) {
    http_response_code(403);
    echo json_encode(['error' => 'Compte banni', 'message' => 'Votre compte a été banni.']);
    exit;
}

// Vérifier le 2FA (sauf pour les admins)
if ($user['role'] !== 'admin') {
    $has_2fa = (!empty($user['has_2fa']) && $user['has_2fa'] === true);
    if (!$has_2fa) {
        http_response_code(403);
        echo json_encode(['error' => '2FA requis', 'message' => 'L\'authentification à deux facteurs est requise.']);
        exit;
    }
}

try {
    // Utiliser Archive::getAll() pour récupérer les archives
    $archives = Archive::getAll(null, 'created_at DESC');
    
    // Convertir en UTF-8
    foreach ($archives as &$archive) {
        foreach ($archive as &$value) {
            if (is_string($value) && !mb_check_encoding($value, 'UTF-8')) {
                $value = mb_convert_encoding($value, 'UTF-8', 'auto');
            }
        }
    }
    
    echo json_encode($archives, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_IGNORE);
} catch (Exception $e) {
    http_response_code(500);
    error_log('Error in get_archives.php: ' . $e->getMessage());
    echo json_encode(['error' => 'Erreur serveur', 'message' => 'Une erreur est survenue lors de la récupération des archives.']);
}

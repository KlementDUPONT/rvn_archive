<?php
/**
 * API endpoint pour déconnecter l'utilisateur
 */

mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../core/app.php';

// Vérification de l'authentification (sans redirection pour les API)
Session::start();

$userId = Session::getUserId();

// Si l'utilisateur n'est pas connecté, retourner une erreur
if (empty($userId)) {
    // Vérifier le token "remember me" si disponible
    if (isset($_COOKIE['remember_me_token'])) {
        $restored = Login::restoreSessionFromToken(null, $_COOKIE['remember_me_token']);
        if (!$restored) {
            http_response_code(401);
            echo json_encode([
                'error' => 'Non authentifié',
                'message' => 'Vous devez être connecté pour vous déconnecter.'
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
    } else {
        http_response_code(401);
        echo json_encode([
            'error' => 'Non authentifié',
            'message' => 'Vous devez être connecté pour vous déconnecter.'
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}

// Déconnecter l'utilisateur
Login::logout(false);

// Retourner une réponse de succès
echo json_encode([
    'success' => true,
    'message' => 'Déconnexion réussie',
    'redirect' => 'index.php?p=login'
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);


<?php
/**
 * API endpoint pour récupérer le détail d'une archive
 */

mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');
header('Content-Type: application/json; charset=UTF-8');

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
        echo json_encode(['error' => 'Non authentifié', 'message' => 'Vous devez être connecté pour accéder à cette ressource.']);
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

$id = isset($_GET['id']) ? (int)$_GET['id'] : null;

if (!$id) {
    http_response_code(400);
    echo json_encode(['error' => 'ID manquant']);
    exit;
}

// Utiliser Archive::loadWithDecryptedPayload() pour charger l'archive avec payload déchiffré
$archive = Archive::loadWithDecryptedPayload(null, $id);

if (!$archive) {
    http_response_code(404);
    echo json_encode(['error' => 'Archive non trouvée']);
    exit;
}

// Extraire les notes internes
$internalNotes = '';
$decrypted = $archive['decoded_payload'] ?? null;
if (is_array($decrypted) && isset($decrypted['notes']['internal_notes'])) {
    $internalNotes = $decrypted['notes']['internal_notes'];
    // Appliquer fixDoubleEncoding si la fonction existe
    if (function_exists('fixDoubleEncoding')) {
        $internalNotes = fixDoubleEncoding($internalNotes);
    }
}

// Appliquer fixDoubleEncoding sur tout le payload décodé si nécessaire
if (is_array($decrypted) && function_exists('fixDoubleEncoding')) {
    array_walk_recursive($decrypted, function(&$item) {
        if (is_string($item)) {
            $item = fixDoubleEncoding($item);
        }
    });
}

// Préparer la réponse
$response = [
    'id' => $archive['id'],
    'title' => $archive['title'],
    'created_at' => $archive['created_at'],
    'internal_notes' => $internalNotes,
    'decrypted' => $decrypted
];

// Convertir en UTF-8
array_walk_recursive($response, function(&$item) {
    if (is_string($item) && !mb_check_encoding($item, 'UTF-8')) {
        $item = mb_convert_encoding($item, 'UTF-8', 'auto');
    }
});

echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_IGNORE);

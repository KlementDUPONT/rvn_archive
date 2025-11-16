<?php
// API endpoint pour récupérer les informations de configuration 2FA
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../core/app.php';

Session::start();

// Vérifier si l'utilisateur est connecté OU s'il y a un pending_user_id (pour la configuration 2FA sur la page de login)
$userId = Session::getUserId();
$pendingUserId = Session::getPendingUserId();

if (empty($userId) && empty($pendingUserId)) {
    http_response_code(401);
    echo json_encode(['error' => 'Non authentifié']);
    exit;
}

// Utiliser l'ID utilisateur connecté ou en attente
$targetUserId = $userId ?: $pendingUserId;

// Récupérer les données de l'utilisateur
$user = Database::selectOne(
    'SELECT id, username, banned, totp_secret, require_2fa FROM users WHERE id = ?',
    [$targetUserId]
);

// Vérifier que l'utilisateur existe
if (!$user) {
    http_response_code(401);
    echo json_encode(['error' => 'Utilisateur non trouvé']);
    exit;
}

// Vérifier que l'utilisateur n'est pas banni
if (isset($user['banned']) && $user['banned'] == 1) {
    http_response_code(403);
    echo json_encode(['error' => 'Compte banni']);
    exit;
}

$has_secret = !empty($user['totp_secret']);

$response = [
    'has_secret' => $has_secret
];

if ($has_secret) {
    // Générer l'URL otpauth et le QR code
    $otpauth = otpauth_url($user['username'], $user['totp_secret']);
    $qr_url = qr_image_url($otpauth);
    
    $response['secret'] = $user['totp_secret'];
    $response['qr_url'] = $qr_url;
    $response['is_enabled'] = !empty($user['require_2fa']) && $user['require_2fa'] == 1;
}

echo json_encode($response);

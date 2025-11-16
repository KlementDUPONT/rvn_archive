<?php
// API endpoint pour vérifier le statut 2FA de l'utilisateur connecté
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../core/db.php';
require_once __DIR__ . '/../core/auth.php';

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['error' => 'Non authentifié']);
    exit;
}

$user = current_user($pdo);
if (!$user) {
    http_response_code(401);
    echo json_encode(['error' => 'Utilisateur non trouvé']);
    exit;
}

$has_2fa = !empty($user['has_2fa']) && $user['has_2fa'] === true;

echo json_encode([
    'has_2fa' => $has_2fa
]);


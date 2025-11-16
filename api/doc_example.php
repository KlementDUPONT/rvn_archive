<?php
/**
 * API endpoint pour les exemples de documentation
 */

mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/../core/app.php';

$type = $_GET['type'] ?? '';

switch ($type) {
    case 'totp-now':
        // Générer un secret de test
        $secret = TOTP::generateSecret(16);
        $code = TOTP::totp_now($secret);
        
        echo json_encode([
            'secret' => $secret,
            'code' => $code,
            'note' => 'Ce code est valide pendant 30 secondes'
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        break;
        
    case 'generate-secret':
        $secret = TOTP::generateSecret(20);
        
        echo json_encode([
            'secret' => $secret,
            'length' => strlen($secret),
            'format' => 'base32',
            'note' => 'Secret généré aléatoirement pour l\'authentification 2FA'
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        break;
        
    default:
        http_response_code(400);
        echo json_encode([
            'error' => 'Type d\'exemple non reconnu',
            'available_types' => ['totp-now', 'generate-secret']
        ], JSON_UNESCAPED_UNICODE);
        break;
}


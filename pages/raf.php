<?php
/**
 * Page RAF (Référentiel d'Archives et Fichiers) - Logique PHP
 * Gestion des invitations pour la création de comptes
 */

$pageTitle = 'Invitations — ' . (defined('APP_NAME') ? APP_NAME : 'ᴿⱽᴺ Archive');
$requireAuth = true;
$require2FA = false; // Les admins peuvent accéder sans 2FA pour gérer les invitations

require_login(null);
require_admin(null);

$user = current_user(null);

$msg = '';
$err = '';
$inviteLink = '';
$invitations = [];

// Générer une invitation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_invite'])) {
    // Générer un token sécurisé
    $token = bin2hex(random_bytes(32));
    
    // Expiration par défaut depuis la configuration
    $defaultDuration = defined('INVITATION_DEFAULT_DURATION') ? INVITATION_DEFAULT_DURATION : 7;
    $expiresIn = isset($_POST['expires_in']) ? (int)$_POST['expires_in'] : $defaultDuration;
    $expiresAt = date('Y-m-d H:i:s', time() + ($expiresIn * 24 * 60 * 60));
    
    // Insérer l'invitation en base
    try {
        Database::insert(
            "INSERT INTO invitations (token, created_by, expires_at) VALUES (?, ?, ?)",
            [$token, $user['id'], $expiresAt]
        );
        
        // Générer le lien d'invitation
        $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'];
        $basePath = dirname($_SERVER['SCRIPT_NAME']);
        $basePath = rtrim($basePath, '/') ?: '';
        $inviteLink = "{$protocol}://{$host}{$basePath}/register.php?token={$token}";
        
        $msg = "Lien d'invitation généré avec succès !";
        
        // Log de l'événement
        audit_log(null, $user['id'], $user['id'], 'generate_invite', "Generated invitation token: " . substr($token, 0, 16) . "...");
    } catch (Exception $e) {
        $err = "Erreur lors de la génération de l'invitation : " . htmlspecialchars($e->getMessage());
        error_log('Error generating invite: ' . $e->getMessage());
    }
}

// Récupérer les invitations récentes
try {
    $limit = defined('INVITATIONS_LIST_LIMIT') ? INVITATIONS_LIST_LIMIT : 50;
    $invitations = Database::select(
        "SELECT i.*, u1.username as created_by_name, u2.username as used_by_name 
         FROM invitations i
         LEFT JOIN users u1 ON i.created_by = u1.id
         LEFT JOIN users u2 ON i.used_by = u2.id
         ORDER BY i.created_at DESC
         LIMIT ?",
        [$limit]
    );
} catch (Exception $e) {
    error_log('Error fetching invitations: ' . $e->getMessage());
    $err = "Erreur lors de la récupération des invitations.";
}

ob_start();

include __DIR__ . '/../templates/pages/raf.php';

$pageContent = ob_get_clean();

include __DIR__ . '/../templates/layout.php';


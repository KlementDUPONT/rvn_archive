<?php
/**
 * API endpoint pour mettre à jour le titre ou les notes d'une archive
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Méthode non autorisée']);
    exit;
}

$id = isset($_POST['id']) ? (int)$_POST['id'] : null;
$title = isset($_POST['title']) ? trim($_POST['title']) : null;
$internal_notes = isset($_POST['internal_notes']) ? trim($_POST['internal_notes']) : null;

if (!$id) {
    http_response_code(400);
    echo json_encode(['error' => 'ID manquant']);
    exit;
}

// Vérifier que l'archive existe
$archive = Archive::load(null, $id);

if (!$archive) {
    http_response_code(404);
    echo json_encode(['error' => 'Archive non trouvée']);
    exit;
}

// Mettre à jour les notes internes si fournies
if ($internal_notes !== null) {
    $result = Archive::updateInternalNotes(null, $id, $internal_notes);
    if (!$result) {
        http_response_code(500);
        echo json_encode(['error' => 'Erreur lors de la mise à jour des notes']);
        exit;
    }
}

// Mettre à jour le titre si fourni
if ($title !== null) {
    $result = Archive::updateTitle(null, $id, $title);
    if (!$result) {
        http_response_code(500);
        echo json_encode(['error' => 'Erreur lors de la mise à jour du titre']);
        exit;
    }
}

echo json_encode(['success' => true, 'message' => 'Archive mise à jour']);

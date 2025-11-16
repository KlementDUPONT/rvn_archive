<?php
// API endpoint pour gérer les actions du profil (POST)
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
    'SELECT id, username, banned FROM users WHERE id = ?',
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

$msg = '';
$err = '';

// Traiter les actions POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Self change password
    if (isset($_POST['change_my_password'])) {
        $old = $_POST['old_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $new2 = $_POST['new_password2'] ?? '';
        $row = Database::selectOne('SELECT password FROM users WHERE id = ?', [$user['id']]);
        if (!$row || !password_verify($old, $row['password'])) {
            $err = "Ancien mot de passe incorrect.";
        } elseif ($new !== $new2) {
            $err = "Les nouveaux mots de passe ne correspondent pas.";
        } elseif (strlen($new) < 8) {
            $err = "Le mot de passe doit faire au moins 8 caractères.";
        } else {
            $h = password_hash($new, PASSWORD_BCRYPT);
            Database::execute('UPDATE users SET password = ? WHERE id = ?', [$h, $user['id']]);
            $msg = "Mot de passe mis à jour.";
        }
    }

    // 2FA: initiate setup
    if (isset($_POST['init_2fa'])) {
        $uid = (int)$_POST['user_id'];
        if ($uid != $user['id']) {
            $err = 'Accès refusé.';
        } else {
            $secret = TOTP::generateSecret(20);
            Database::execute('UPDATE users SET totp_secret = ? WHERE id = ?', [$secret, $uid]);
            $msg = "Secret 2FA généré.";
        }
    }

    // 2FA: verify & enable
    if (isset($_POST['enable_2fa'])) {
        $uid = (int)$_POST['user_id'];
        if ($uid != $user['id']) {
            $err = 'Accès refusé.';
        } else {
            $code = trim($_POST['totp_code'] ?? '');
            $r = Database::selectOne('SELECT totp_secret FROM users WHERE id = ?', [$uid]);
            if (!$r || empty($r['totp_secret'])) { 
                $err = 'Aucun secret 2FA trouvé. Génère d\'abord le secret.'; 
            } else {
                if (TOTP::verify($r['totp_secret'], $code, 1)) {
                    Database::execute('UPDATE users SET require_2fa = 1 WHERE id = ?', [$uid]);
                    // Nettoyer les variables de session en attente et connecter l'utilisateur
                    Session::clearPendingAuth();
                    Session::regenerateId(true);
                    Session::setUserId($uid);
                    $msg = "2FA activé.";
                } else { 
                    $err = 'Code TOTP invalide.'; 
                }
            }
        }
    }

    // 2FA: disable
    if (isset($_POST['disable_2fa'])) {
        $uid = (int)$_POST['user_id'];
        if ($uid != $user['id']) {
            $err = 'Accès refusé.';
        } else {
            Database::execute('UPDATE users SET require_2fa = 0, totp_secret = NULL WHERE id = ?', [$uid]);
            $msg = "2FA désactivé.";
        }
    }
}

echo json_encode([
    'success' => empty($err),
    'message' => $msg ?: $err
]);


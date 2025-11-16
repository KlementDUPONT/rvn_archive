<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// -----------------------
// Fonctions TOTP pour la 2FA
// -----------------------

function base32_decode($b32) {
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $b32 = strtoupper($b32);
    $l = strlen($b32);
    $buffer = 0;
    $bitsLeft = 0;
    $out = '';
    
    for ($i = 0; $i < $l; $i++) {
        $val = strpos($alphabet, $b32[$i]);
        if ($val === false) {
            continue;
        }
        $buffer <<= 5;
        $buffer |= $val & 31;
        $bitsLeft += 5;
        
        if ($bitsLeft >= 8) {
            $bitsLeft -= 8;
            $out .= chr(($buffer >> $bitsLeft) & 0xFF);
        }
    }
    
    return $out;
}

function hotp($secret, $counter, $digits = 6) {
    $key = base32_decode($secret);
    $counterBytes = pack('N*', 0) . pack('N*', $counter); // 64-bit BE
    $hash = hash_hmac('sha1', $counterBytes, $key, true);
    $offset = ord(substr($hash, -1)) & 0x0F;
    $truncatedHash = substr($hash, $offset, 4);
    $value = unpack('N', $truncatedHash)[1] & 0x7fffffff;
    return str_pad(
        $value % (10 ** $digits),
        $digits,
        '0',
        STR_PAD_LEFT
    );
}

function totp_now($secret, $timeStep = 30, $digits = 6, $t = null) {
    if ($t === null) {
        $t = time();
    }
    $counter = floor($t / $timeStep);
    return hotp($secret, $counter, $digits);
}

function verify_totp($secret, $code, $window = 1) {
    $code = trim($code);
    if (!preg_match('/^[0-9]{6}$/', $code)) {
        return false;
    }
    
    $t = time();
    for ($i = -$window; $i <= $window; $i++) {
        if (hash_equals(
            totp_now($secret, 30, 6, $t + $i * 30),
            $code
        )) {
            return true;
        }
    }
    
    return false;
}

// -----------------------
// Fonctions d'authentification
// -----------------------

function is_logged_in() {
    // Vérifier d'abord la session
    if (!empty($_SESSION['user_id'])) {
        return true;
    }
    
    // Si pas de session, vérifier le cookie "rester connecté"
    if (isset($_COOKIE['remember_me_token'])) {
        // Charger $pdo depuis db.php si nécessaire
        if (!isset($GLOBALS['pdo'])) {
            require_once __DIR__ . '/db.php';
        }
        return restore_session_from_token($GLOBALS['pdo'], $_COOKIE['remember_me_token']);
    }
    
    return false;
}

function restore_session_from_token($pdo, $token) {
    
    if (empty($token) || strlen($token) !== 64) {
        return false;
    }
    
    // Nettoyer les tokens expirés
    $pdo->exec(
        "DELETE FROM remember_me_tokens WHERE expires_at < NOW()"
    );
    
    // Chercher le token
    $st = $pdo->prepare(
        "SELECT user_id FROM remember_me_tokens 
         WHERE token = ? AND expires_at > NOW()"
    );
    $st->execute([$token]);
    $row = $st->fetch();
    
    if ($row) {
        // Restaurer la session
        session_regenerate_id(true);
        $_SESSION['user_id'] = $row['user_id'];
        return true;
    } else {
        // Token invalide, supprimer le cookie
        setcookie(
            'remember_me_token',
            '',
            time() - 3600,
            '/',
            '',
            true,
            true
        );
        return false;
    }
}

function create_remember_me_token($pdo, $userId) {
    // Générer un token sécurisé
    $token = bin2hex(random_bytes(32));
    
    // Expiration dans 30 jours
    $expiresAt = date('Y-m-d H:i:s', time() + (30 * 24 * 60 * 60));
    
    // Stocker en base
    $st = $pdo->prepare(
        "INSERT INTO remember_me_tokens (user_id, token, expires_at) 
         VALUES (?, ?, ?)"
    );
    $st->execute([$userId, $token, $expiresAt]);
    
    // Créer le cookie (30 jours, sécurisé)
    setcookie(
        'remember_me_token',
        $token,
        time() + (30 * 24 * 60 * 60),
        '/',
        '',
        true,  // HTTPS seulement en production
        true   // HttpOnly
    );
}

function delete_remember_me_token($pdo, $token = null) {
    if ($token === null) {
        $token = $_COOKIE['remember_me_token'] ?? null;
    }
    
    if ($token) {
        $st = $pdo->prepare("DELETE FROM remember_me_tokens WHERE token = ?");
        $st->execute([$token]);
    }
    
    // Supprimer le cookie
    setcookie(
        'remember_me_token',
        '',
        time() - 3600,
        '/',
        '',
        true,
        true
    );
}

function login($pdo, $u, $p, $rememberMe = false) {
    $st = $pdo->prepare('SELECT * FROM users WHERE username=?');
    $st->execute([$u]);
    $user = $st->fetch();
    
    if ($user && password_verify($p, $user['password'])) {
        // Vérifier si la 2FA est activée
        if (!empty($user['require_2fa']) 
            && $user['require_2fa'] == 1 
            && !empty($user['totp_secret'])
        ) {
            // Stocker temporairement l'ID utilisateur pour l'étape 2FA
            $_SESSION['pending_user_id'] = $user['id'];
            $_SESSION['pending_2fa'] = true;
            $_SESSION['pending_remember_me'] = $rememberMe;
            return '2FA_REQUIRED';
        }
        
        // Pas de 2FA, connexion directe
        session_regenerate_id(true);
        $_SESSION['user_id'] = $user['id'];
        unset($_SESSION['pending_user_id']);
        unset($_SESSION['pending_2fa']);
        
        // Créer le token "rester connecté" si demandé
        if ($rememberMe) {
            create_remember_me_token($pdo, $user['id']);
        }
        
        return true;
    }
    
    return false;
}

function verify_2fa($pdo, $code) {
    if (empty($_SESSION['pending_user_id']) 
        || empty($_SESSION['pending_2fa'])
    ) {
        return false;
    }
    
    $userId = $_SESSION['pending_user_id'];
    $rememberMe = $_SESSION['pending_remember_me'] ?? false;
    
    $st = $pdo->prepare('SELECT totp_secret FROM users WHERE id = ?');
    $st->execute([$userId]);
    $user = $st->fetch();
    
    if ($user && !empty($user['totp_secret'])) {
        if (verify_totp($user['totp_secret'], $code, 1)) {
            // Code 2FA valide, finaliser la connexion
            session_regenerate_id(true);
            $_SESSION['user_id'] = $userId;
            unset($_SESSION['pending_user_id']);
            unset($_SESSION['pending_2fa']);
            unset($_SESSION['pending_remember_me']);
            
            // Créer le token "rester connecté" si demandé
            if ($rememberMe) {
                create_remember_me_token($pdo, $userId);
            }
            
            return true;
        }
    }
    
    return false;
}

function current_user($pdo) {
    if (!is_logged_in()) {
        return null;
    }
    
    $st = $pdo->prepare(
        'SELECT id, username, role FROM users WHERE id=?'
    );
    $st->execute([$_SESSION['user_id']]);
    return $st->fetch();
}

function require_login($pdo) {
    if (!is_logged_in()) {
        // Calculer le chemin relatif vers index.php depuis le dossier includes
        $script_dir = dirname($_SERVER['SCRIPT_NAME']);
        
        if (strpos($script_dir, '/includes') !== false) {
            // Si on est dans includes, remonter d'un niveau
            $base = dirname($script_dir);
            $base = rtrim($base, '/') ?: '';
            header('Location: ' . $base . '/index.php');
        } else {
            header('Location: index.php');
        }
        exit;
    }
}

function require_admin($pdo) {
    $u = current_user($pdo);
    
    if (!$u || $u['role'] !== 'admin') {
        header('HTTP/1.1 403 Forbidden');
        echo 'Accès refusé.';
        exit;
    }
}

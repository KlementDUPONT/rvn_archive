<?php
/**
 * Fonctions utilitaires de l'application
 * Les fonctions spécifiques sont dans /core/class.php (classes)
 */

// Charger la configuration
if (!defined('APP_LOADED')) {
    require_once __DIR__ . '/../config.php';
}

require_once __DIR__ . '/class.php';

// -----------------------
// Initialisation de la session
// -----------------------

Session::start();

// -----------------------
// Wrappers de compatibilité pour les fonctions d'authentification
// -----------------------

/**
 * Vérifie si l'utilisateur est connecté
 * @return bool True si l'utilisateur est connecté, false sinon
 */
function is_logged_in() {
    return Login::isLoggedIn();
}

/**
 * Restaure la session depuis un token "remember me"
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @param string $token Token "remember me" à vérifier
 * @return bool True si la session a été restaurée avec succès, false sinon
 */
function restore_session_from_token($pdo, $token) {
    return Login::restoreSessionFromToken($pdo, $token);
}

/**
 * Crée un token "remember me" pour la connexion persistante
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @param int $userId ID de l'utilisateur
 * @return void
 */
function create_remember_me_token($pdo, $userId) {
    return Login::createRememberMeToken($pdo, $userId);
}

/**
 * Supprime un token "remember me"
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @param string|null $token Token à supprimer (null pour utiliser le cookie)
 * @return void
 */
function delete_remember_me_token($pdo, $token = null) {
    return Login::deleteRememberMeToken($pdo, $token);
}

/**
 * Connecte un utilisateur
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @param string $u Nom d'utilisateur
 * @param string $p Mot de passe
 * @param bool $rememberMe Si true, crée un token "remember me"
 * @return bool|string True si connexion réussie, '2FA_REQUIRED' si 2FA nécessaire, 'BANNED' si banni, false si échec
 */
function login($pdo, $u, $p, $rememberMe = false) {
    return Login::login($pdo, $u, $p, $rememberMe);
}

/**
 * Vérifie le code 2FA et finalise la connexion
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @param string $code Code TOTP à vérifier
 * @return bool|string True si vérification réussie, 'BANNED' si banni, false si échec
 */
function verify_2fa($pdo, $code) {
    return Login::verify2FA($pdo, $code);
}

/**
 * Récupère l'utilisateur actuel connecté
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @return array|null Tableau avec les informations de l'utilisateur ou null si non connecté
 */
function current_user($pdo) {
    return User::current($pdo);
}

/**
 * Vérifie la légitimité de l'utilisateur (non banni, 2FA activé si nécessaire)
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @return bool True si l'utilisateur est légitime, false sinon (redirige si nécessaire)
 */
function verify_user_legitimacy($pdo) {
    return User::verifyLegitimacy($pdo);
}

/**
 * Déconnecte l'utilisateur actuel
 * @param bool $redirect Si true, redirige vers la page de login (par défaut false)
 * @return void
 */
function logout($redirect = false) {
    return Login::logout($redirect);
}

/**
 * Requiert que l'utilisateur soit connecté, redirige vers la page de connexion sinon
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @return void Redirige vers index.php si non connecté
 */
function require_login($pdo) {
    return Login::requireLogin($pdo);
}

/**
 * Requiert que l'utilisateur soit admin, retourne 403 sinon
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @return void Retourne 403 Forbidden si l'utilisateur n'est pas admin
 */
function require_admin($pdo) {
    return User::requireAdmin($pdo);
}

/**
 * Requiert que l'utilisateur ait activé le 2FA (sauf pour les admins)
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @param bool $isApi Si true, retourne une réponse JSON au lieu de rediriger
 * @return void Redirige vers 2fa_required.php ou retourne JSON si 2FA non activé
 */
function require_2fa($pdo, $isApi = false) {
    return Login::require2FA($pdo, $isApi);
}

/**
 * Gère toute la logique de la page de connexion
 * @return array Tableau avec 'err' et 'show2FA'
 */
function handle_login_page() {
    return Login::handleLoginPage();
}

// -----------------------
// Fonctions utilitaires
// -----------------------

/**
 * Enregistre une action dans le journal d'audit
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @param int|null $actor_id ID de l'utilisateur qui effectue l'action
 * @param int|null $user_id ID de l'utilisateur concerné par l'action
 * @param string $action Description de l'action
 * @param string|null $details Détails supplémentaires de l'action
 * @return void
 */
function audit_log($pdo, $actor_id, $user_id, $action, $details = null) {
    try {
        $useDatabase = ($pdo === null);
        if ($useDatabase) {
            Database::insert(
                "INSERT INTO audit_logs (user_id, actor_id, action, details) VALUES (?, ?, ?, ?)",
                [$user_id, $actor_id, $action, $details]
            );
        } else {
            $stmt = $pdo->prepare("INSERT INTO audit_logs (user_id, actor_id, action, details) VALUES (?,?,?,?)");
            $stmt->execute([$user_id, $actor_id, $action, $details]);
        }
    } catch (Exception $e) {
        error_log('Error in audit_log: ' . $e->getMessage());
    }
}

/**
 * Génère l'URL otpauth pour le QR code
 * @param string $label Label de l'utilisateur
 * @param string $secret Secret TOTP en base32
 * @param string $issuer Nom de l'émetteur (par défaut 'ShirakaArchive')
 * @return string URL otpauth formatée
 */
function otpauth_url($label, $secret, $issuer = null) {
    if ($issuer === null) {
        $issuer = defined('TOTP_ISSUER') ? TOTP_ISSUER : 'ShirakaArchive';
    }
    $labelEnc = rawurlencode($label);
    $issuerEnc = rawurlencode($issuer);
    $digits = defined('TOTP_DIGITS') ? TOTP_DIGITS : 6;
    $period = defined('TOTP_TIMESTEP') ? TOTP_TIMESTEP : 30;
    return "otpauth://totp/{$issuerEnc}:{$labelEnc}?secret={$secret}&issuer={$issuerEnc}&algorithm=SHA1&digits={$digits}&period={$period}";
}

/**
 * Génère l'URL de l'image QR code à partir d'une URL otpauth
 * @param string $otpauth URL otpauth
 * @return string URL de l'image QR code
 */
function qr_image_url($otpauth) {
    $u = rawurlencode($otpauth);
    return "https://api.qrserver.com/v1/create-qr-code/?size=240x240&data={$u}";
}

/**
 * Génère l'overlay pour forcer l'activation du 2FA
 * @param bool $allowAccess Si true, génère un avertissement non bloquant, sinon un overlay bloquant
 * @return string HTML de l'overlay ou de l'avertissement
 */
function render_2fa_required_overlay($allowAccess = false) {
    if ($allowAccess) {
        return '<div class="alert alert-warning alert-dismissible fade show" role="alert" style="margin: 0; border-radius: 0; border-left: 0; border-right: 0; border-top: 0;"><div class="container-fluid"><div class="d-flex align-items-center"><i class="bi bi-shield-exclamation me-2" style="font-size: 1.5rem;"></i><div class="flex-grow-1"><strong>Authentification à deux facteurs requise</strong><br><small>Pour des raisons de sécurité, veuillez activer l\'authentification à deux facteurs (2FA) dans la section "Mon compte" ci-dessous.</small></div><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div></div></div>';
    } else {
        return '<div id="force-2fa-overlay" style="position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0, 0, 0, 0.95); z-index: 99999; display: flex; align-items: center; justify-content: center;"><div class="card p-4 shadow-lg" style="max-width: 500px; width: 90%;"><div class="text-center mb-4"><i class="bi bi-shield-exclamation" style="font-size: 4rem; color: #ffc107;"></i></div><h3 class="text-center mb-3">Authentification à deux facteurs requise</h3><p class="text-center text-muted mb-4">Pour des raisons de sécurité, vous devez activer l\'authentification à deux facteurs (2FA) pour accéder au site.</p><div class="d-grid gap-2"><a href="admin_panel.php" class="btn btn-primary btn-lg"><i class="bi bi-shield-check"></i> Activer le 2FA maintenant</a><a href="logout.php" class="btn btn-outline-secondary">Se déconnecter</a></div></div></div>';
    }
}

/**
 * Lit un fichier uploadé et le parse selon son format (JSON, CSV ou TXT)
 * @param string $tmp_path Chemin temporaire du fichier uploadé
 * @param string $name Nom du fichier
 * @return array Tableau de données parsées
 * @throws Exception Si le fichier est introuvable, non lisible, ou invalide
 */
function read_uploaded($tmp_path, $name) {
    if (!file_exists($tmp_path) || !is_readable($tmp_path)) {
        throw new Exception('Fichier introuvable ou non lisible');
    }
    
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $content = file_get_contents($tmp_path);
    
    if ($content === false) {
        throw new Exception('Impossible de lire le fichier');
    }
    
    if ($ext === 'json') {
        // Détecter et convertir l'encodage si nécessaire
        if (!mb_check_encoding($content, 'UTF-8')) {
            $detected = mb_detect_encoding(
                $content,
                ['UTF-8', 'ISO-8859-1', 'Windows-1252', 'ASCII'],
                true
            );
            if ($detected && $detected !== 'UTF-8') {
                $content = mb_convert_encoding($content, 'UTF-8', $detected);
            } else {
                $content = mb_convert_encoding($content, 'UTF-8', 'auto');
            }
        }
        
        // Nettoyer les caractères UTF-8 invalides
        $content = mb_convert_encoding($content, 'UTF-8', 'UTF-8');
        
        $decoded = json_decode($content, true, 512, JSON_INVALID_UTF8_IGNORE);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('JSON invalide: ' . json_last_error_msg());
        }
        
        if ($decoded === null 
            && $content !== 'null' 
            && trim($content) !== ''
        ) {
            throw new Exception('JSON invalide ou vide');
        }
        
        // Si c'est un objet JSON simple, le convertir en tableau
        if (!is_array($decoded)) {
            $decoded = [$decoded];
        }
        
        // S'assurer que toutes les chaînes sont en UTF-8
        array_walk_recursive($decoded, function (&$item) {
            if (is_string($item) && !mb_check_encoding($item, 'UTF-8')) {
                $detected = mb_detect_encoding(
                    $item,
                    ['UTF-8', 'ISO-8859-1', 'Windows-1252', 'ASCII'],
                    true
                );
                $item = $detected
                    ? mb_convert_encoding($item, 'UTF-8', $detected)
                    : mb_convert_encoding($item, 'UTF-8', 'auto');
            }
        });
        
        return $decoded;
    }
    
    if ($ext === 'csv') {
        $lines = array_map('str_getcsv', explode("\n", $content));
        if (empty($lines) || empty($lines[0])) {
            throw new Exception('CSV vide ou invalide');
        }
        
        $header = array_map('trim', $lines[0]);
        $rows = [];
        
        for ($i = 1; $i < count($lines); $i++) {
            if (!isset($lines[$i]) || count($lines[$i]) < 1) {
                continue;
            }
            
            if (count($lines[$i]) !== count($header)) {
                // Ajuster le nombre de colonnes si nécessaire
                $lines[$i] = array_slice(
                    array_pad($lines[$i], count($header), ''),
                    0,
                    count($header)
                );
            }
            
            $rows[] = array_combine($header, $lines[$i]);
        }
        
        return $rows;
    }
    
    // txt -> simple blocks key:value
    $blocks = preg_split('/\n\s*\n/', trim($content));
    $rows = [];
    
    foreach ($blocks as $b) {
        $r = [];
        foreach (preg_split('/\r?\n/', $b) as $ln) {
            if (strpos($ln, ':') !== false) {
                list($k, $v) = explode(':', $ln, 2);
                $r[trim($k)] = trim($v);
            }
        }
        if ($r) {
            $rows[] = $r;
        }
    }
    
    return $rows;
}

/**
 * Corrige le double encodage UTF-8 dans une chaîne
 * @param mixed $str Chaîne à corriger
 * @return string Chaîne corrigée en UTF-8
 */
function fixDoubleEncoding($str) {
    if (!is_string($str)) {
        return $str;
    }
    
    if (preg_match('/Ã[©èéêëàáâãäåæçìíîïñòóôõöùúûüýÿ]/u', $str) 
        || preg_match('/Ã/u', $str)
    ) {
        if (function_exists('utf8_decode') && function_exists('utf8_encode')) {
            $decoded = @utf8_decode($str);
            if ($decoded !== false && $decoded !== $str) {
                $encoded = @utf8_encode($decoded);
                if ($encoded !== false 
                    && $encoded !== $str 
                    && !preg_match('/Ã[©èéêëàáâãäåæçìíîïñòóôõöùúûüýÿ]/u', $encoded)
                ) {
                    return $encoded;
                }
            }
        }
        
        $fixed = @mb_convert_encoding($str, 'ISO-8859-1', 'UTF-8');
        if ($fixed !== false && $fixed !== $str) {
            $final = @mb_convert_encoding($fixed, 'UTF-8', 'ISO-8859-1');
            if ($final !== false 
                && $final !== $str 
                && !preg_match('/Ã[©èéêëàáâãäåæçìíîïñòóôõöùúûüýÿ]/u', $final)
            ) {
                return $final;
            }
        }
        
        $fixed = @mb_convert_encoding($str, 'Windows-1252', 'UTF-8');
        if ($fixed !== false && $fixed !== $str) {
            $final = @mb_convert_encoding($fixed, 'UTF-8', 'Windows-1252');
            if ($final !== false 
                && $final !== $str 
                && !preg_match('/Ã[©èéêëàáâãäåæçìíîïñòóôõöùúûüýÿ]/u', $final)
            ) {
                return $final;
            }
        }
    }
    
    if (!mb_check_encoding($str, 'UTF-8')) {
        $detected = mb_detect_encoding($str, ['UTF-8', 'ISO-8859-1', 'Windows-1252', 'ASCII'], true);
        if ($detected && $detected !== 'UTF-8') {
            return mb_convert_encoding($str, 'UTF-8', $detected);
        }
        return mb_convert_encoding($str, 'UTF-8', 'auto');
    }
    
    return mb_convert_encoding($str, 'UTF-8', 'UTF-8');
}

/**
 * Convertit les données en UTF-8 (récursif pour les tableaux)
 * @param mixed $data Données à convertir (peut être un tableau, une chaîne ou autre)
 * @return mixed Données converties en UTF-8
 */
function ensureUtf8($data) {
    if (is_array($data)) {
        return array_map('ensureUtf8', $data);
    } elseif (is_string($data)) {
        return fixDoubleEncoding($data);
    }
    return $data;
}

// -----------------------
// Fonctions de compatibilité (wrappers pour les classes)
// -----------------------

/**
 * Décode une chaîne base32 en binaire (wrapper pour TOTP::base32_decode)
 * @param string $b32 Chaîne encodée en base32
 * @return string Chaîne binaire décodée
 */
function base32_decode($b32) {
    return TOTP::base32_decode($b32);
}

/**
 * Génère un code HOTP (wrapper pour TOTP::hotp)
 * @param string $secret Secret en base32
 * @param int $counter Compteur pour le HOTP
 * @param int $digits Nombre de chiffres du code (par défaut 6)
 * @return string Code HOTP généré
 */
function hotp($secret, $counter, $digits = 6) {
    return TOTP::hotp($secret, $counter, $digits);
}

/**
 * Génère un code TOTP pour le temps actuel (wrapper pour TOTP::totp_now)
 * @param string $secret Secret en base32
 * @param int $timeStep Période de temps en secondes (par défaut 30)
 * @param int $digits Nombre de chiffres du code (par défaut 6)
 * @param int|null $t Timestamp Unix (null = temps actuel)
 * @return string Code TOTP généré
 */
function totp_now($secret, $timeStep = 30, $digits = 6, $t = null) {
    return TOTP::totp_now($secret, $timeStep, $digits, $t);
}

/**
 * Vérifie un code TOTP (wrapper pour TOTP::verify)
 * @param string $secret Secret en base32
 * @param string $code Code TOTP à vérifier
 * @param int $window Fenêtre de tolérance en périodes (par défaut 1)
 * @return bool True si le code est valide, false sinon
 */
function verify_totp($secret, $code, $window = 1) {
    return TOTP::verify($secret, $code, $window);
}

/**
 * Génère un secret aléatoire en base32 (wrapper pour TOTP::generateSecret)
 * @param int $length Longueur du secret (par défaut 16)
 * @return string Secret aléatoire en base32
 */
function base32_random_secret($length = 16) {
    return TOTP::generateSecret($length);
}

/**
 * Récupère la clé de chiffrement depuis le fichier secret
 * @return string Clé de chiffrement
 */
function get_enc_key() {
    $cfg = include __DIR__ . '/secret.php';
    return $cfg['enc_key'] ?? '';
}

/**
 * Chiffre un payload (wrapper pour Encryption::encrypt)
 * @param string $plaintext Texte en clair à chiffrer
 * @return string Texte chiffré encodé en base64
 */
function encrypt_payload($plaintext) {
    return Encryption::encrypt($plaintext);
}

/**
 * Déchiffre un payload (wrapper pour Encryption::decrypt)
 * @param string $b64 Texte chiffré encodé en base64
 * @return string|false Texte en clair ou false en cas d'échec
 */
function decrypt_payload($b64) {
    return Encryption::decrypt($b64);
}

/**
 * Nettoie et valide un nom d'utilisateur (wrapper pour Sanitizer::username)
 * @param mixed $username Nom d'utilisateur à valider
 * @return string|false Nom d'utilisateur validé ou false si invalide
 */
function sanitize_username($username) {
    return Sanitizer::username($username);
}

/**
 * Récupère le template par défaut pour une archive (wrapper pour Archive::getDefaultTemplate)
 * @return array Structure JSON par défaut
 */
function get_default_archive_template() {
    return Archive::getDefaultTemplate();
}

/**
 * Détecte si un payload est chiffré (wrapper pour Archive::isEncrypted)
 * @param string $payload Payload à analyser
 * @return bool True si le payload est chiffré, false sinon
 */
function archive_is_encrypted($payload) {
    return Archive::isEncrypted($payload);
}

/**
 * Déchiffre un payload si nécessaire (wrapper pour Archive::decryptIfNeeded)
 * @param string $payload Payload à déchiffrer
 * @return string|false Payload déchiffré ou false en cas d'échec
 */
function archive_decrypt_if_needed($payload) {
    return Archive::decryptIfNeeded($payload);
}

/**
 * Charge une archive par son ID (wrapper pour Archive::load)
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @param int $id ID de l'archive
 * @return array|false Tableau avec les données de l'archive ou false si non trouvée
 */
function archive_load($pdo, $id) {
    return Archive::load($pdo, $id);
}

/**
 * Charge une archive avec son payload déchiffré (wrapper pour Archive::loadWithDecryptedPayload)
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @param int $id ID de l'archive
 * @return array|false Tableau avec les données de l'archive et le payload déchiffré, ou false si non trouvée
 */
function archive_load_with_decrypted($pdo, $id) {
    return Archive::loadWithDecryptedPayload($pdo, $id);
}

/**
 * Crée une nouvelle archive (wrapper pour Archive::create)
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @param string $title Titre de l'archive
 * @param string $jsonData Données JSON (chaîne)
 * @param int $creatorId ID du créateur
 * @param bool $encrypt Si true, chiffre le payload
 * @param array $meta Métadonnées supplémentaires (optionnel)
 * @return int|false ID de l'archive créée ou false en cas d'échec
 */
function archive_create($pdo, $title, $jsonData, $creatorId, $encrypt = false, $meta = []) {
    return Archive::create($pdo, $title, $jsonData, $creatorId, $encrypt, $meta);
}

/**
 * Met à jour une archive existante (wrapper pour Archive::update)
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @param int $id ID de l'archive
 * @param string $jsonData Nouvelles données JSON (chaîne)
 * @param bool $encrypt Si true, chiffre le payload
 * @return bool True si la mise à jour a réussi, false sinon
 */
function archive_update($pdo, $id, $jsonData, $encrypt = false) {
    return Archive::update($pdo, $id, $jsonData, $encrypt);
}

/**
 * Supprime une archive (wrapper pour Archive::delete)
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @param int $id ID de l'archive à supprimer
 * @return bool True si la suppression a réussi, false sinon
 */
function archive_delete($pdo, $id) {
    return Archive::delete($pdo, $id);
}

/**
 * Récupère toutes les archives (wrapper pour Archive::getAll)
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @param string $orderBy Colonne pour le tri (par défaut 'created_at DESC')
 * @return array Tableau d'archives
 */
function archive_get_all($pdo, $orderBy = 'created_at DESC') {
    return Archive::getAll($pdo, $orderBy);
}

/**
 * Récupère les modèles personnalisés (wrapper pour Archive::getCustomTemplates)
 * @param PDO|null $pdo Instance PDO (null pour utiliser Database)
 * @return array Tableau de modèles
 */
function archive_get_custom_templates($pdo) {
    return Archive::getCustomTemplates($pdo);
}

/**
 * Nettoie et valide un mot de passe (wrapper pour Sanitizer::password)
 * @param mixed $password Mot de passe à valider
 * @return string|false Mot de passe validé ou false si invalide
 */
function sanitize_password($password) {
    return Sanitizer::password($password);
}

/**
 * Nettoie et valide un token d'invitation (wrapper pour Sanitizer::invitationToken)
 * @param mixed $token Token à valider
 * @return string|false Token validé ou false si invalide
 */
function sanitize_invitation_token($token) {
    return Sanitizer::invitationToken($token);
}

/**
 * Masque une adresse email dans une chaîne (wrapper pour Sanitizer::maskEmail)
 * @param string $s Chaîne contenant potentiellement des emails
 * @return string Chaîne avec les emails masqués
 */
function mask_email($s) {
    return Sanitizer::maskEmail($s);
}

/**
 * Masque un numéro de téléphone dans une chaîne (wrapper pour Sanitizer::maskPhone)
 * @param mixed $s Chaîne contenant potentiellement des numéros de téléphone
 * @return mixed Chaîne avec les numéros masqués ou valeur originale si ce n'est pas une chaîne
 */
function mask_phone($s) {
    return Sanitizer::maskPhone($s);
}

/**
 * Nettoie les données pour la prévisualisation (wrapper pour Sanitizer::forPreview)
 * @param mixed $data Données à nettoyer (peut être un tableau, un objet ou une chaîne)
 * @return mixed Données nettoyées avec emails, téléphones et chaînes longues masqués
 */
function sanitize_for_preview($data) {
    return Sanitizer::forPreview($data);
}


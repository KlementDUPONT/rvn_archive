<?php
/**
 * Fichier de configuration principal de l'application
 * Centralise tous les paramètres de configuration
 */

// Empêcher l'accès direct au fichier
if (!defined('APP_LOADED')) {
    define('APP_LOADED', true);
}

// ============================================
// CONFIGURATION DE L'ENVIRONNEMENT
// ============================================

/**
 * Environnement de l'application
 * Valeurs possibles: 'development', 'production', 'testing'
 */
define('APP_ENV', 'production');

/**
 * Mode debug
 * Active l'affichage des erreurs en développement
 */
define('APP_DEBUG', APP_ENV === 'development');

// Configuration de l'affichage des erreurs
if (APP_DEBUG) {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', 0);
    ini_set('log_errors', 1);
}

// ============================================
// CONFIGURATION DE LA BASE DE DONNÉES
// ============================================

/**
 * Configuration de la base de données
 * Ces valeurs peuvent être surchargées par des variables d'environnement
 */
define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
define('DB_NAME', getenv('DB_NAME') ?: 'evoluti1_shira_archive');
define('DB_USER', getenv('DB_USER') ?: 'evoluti1_shira_archive');
define('DB_PASS', getenv('DB_PASS') ?: 'qUtpregVV2F8KvSHvFPq');
define('DB_CHARSET', 'utf8mb4');

// ============================================
// CONFIGURATION DES CHEMINS
// ============================================

/**
 * Chemin racine de l'application (chemin absolu sur le serveur)
 */
define('APP_ROOT', __DIR__);

/**
 * Chemin vers le dossier core
 */
define('CORE_PATH', APP_ROOT . '/core');

/**
 * Chemin vers le dossier des pages
 */
define('PAGES_PATH', APP_ROOT . '/pages');

/**
 * Chemin vers le dossier des templates
 */
define('TEMPLATES_PATH', APP_ROOT . '/templates');

/**
 * Chemin vers le dossier des assets
 */
define('ASSETS_PATH', APP_ROOT . '/assets');

/**
 * Chemin vers le dossier API
 */
define('API_PATH', APP_ROOT . '/api');

// ============================================
// CONFIGURATION DES URLs
// ============================================

/**
 * URL de base de l'application
 * Sera détectée automatiquement si non définie
 */
if (!defined('APP_URL')) {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptPath = dirname($_SERVER['SCRIPT_NAME'] ?? '');
    $scriptPath = rtrim($scriptPath, '/') ?: '';
    define('APP_URL', "{$protocol}://{$host}{$scriptPath}");
}

/**
 * URL de base pour les assets
 */
define('ASSETS_URL', APP_URL . '/assets');

// ============================================
// CONFIGURATION DE L'APPLICATION
// ============================================

/**
 * Nom de l'application
 */
define('APP_NAME', 'ᴿⱽᴺ Archive');

/**
 * Description de l'application
 */
define('APP_DESCRIPTION', 'Administration sécurisée — accès réservé');

/**
 * Version de l'application
 */
define('APP_VERSION', '1.0.0');

// ============================================
// CONFIGURATION DE SÉCURITÉ
// ============================================

/**
 * Longueur minimale des mots de passe
 */
define('PASSWORD_MIN_LENGTH', 8);

/**
 * Préfixe requis pour les noms d'utilisateur
 */
define('USERNAME_PREFIX', 'rvn_');

/**
 * Durée de validité par défaut des tokens "remember me" (en jours)
 */
define('REMEMBER_ME_DURATION', 30);

/**
 * Durée de validité par défaut des invitations (en jours)
 */
define('INVITATION_DEFAULT_DURATION', 7);

// ============================================
// CONFIGURATION DE SESSION
// ============================================

/**
 * Nom de la session
 */
define('SESSION_NAME', 'RVN_ARCHIVE_SESSION');

/**
 * Durée de vie de la session (en secondes)
 * Par défaut: 2 heures
 */
define('SESSION_LIFETIME', 7200);

/**
 * Configuration SameSite pour les cookies de session
 * Valeurs possibles: 'Strict', 'Lax', 'None'
 */
define('SESSION_SAMESITE', 'Lax');

// ============================================
// CONFIGURATION 2FA
// ============================================

/**
 * Nom de l'émetteur pour les codes TOTP
 */
define('TOTP_ISSUER', 'ShirakaArchive');

/**
 * Période de temps pour les codes TOTP (en secondes)
 */
define('TOTP_TIMESTEP', 30);

/**
 * Nombre de chiffres pour les codes TOTP
 */
define('TOTP_DIGITS', 6);

/**
 * Fenêtre de tolérance pour la vérification TOTP (en périodes)
 */
define('TOTP_WINDOW', 1);

/**
 * Longueur du secret TOTP (en caractères base32)
 */
define('TOTP_SECRET_LENGTH', 20);

// ============================================
// CONFIGURATION DU CHIFFREMENT
// ============================================

/**
 * Chemin vers le fichier de clé de chiffrement
 */
define('ENCRYPTION_KEY_FILE', CORE_PATH . '/secret.php');

// ============================================
// CONFIGURATION DES LIMITES
// ============================================

/**
 * Nombre maximum d'invitations à afficher dans la liste
 */
define('INVITATIONS_LIST_LIMIT', 50);

/**
 * Nombre maximum d'archives à charger par défaut
 */
define('ARCHIVES_LIST_LIMIT', 100);

// ============================================
// CONFIGURATION DU TIMEZONE
// ============================================

/**
 * Timezone par défaut
 */
date_default_timezone_set('Europe/Paris');

// ============================================
// CONFIGURATION DE L'ENCODAGE
// ============================================

/**
 * Encodage par défaut de l'application
 */
mb_internal_encoding('UTF-8');
mb_http_output('UTF-8');


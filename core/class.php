<?php
/**
 * Classes PHP pour l'application
 */

/**
 * Classe pour gérer le TOTP (Time-based One-Time Password)
 */
class TOTP {
    /**
     * Décode une chaîne base32 en binaire
     * @param string $b32 Chaîne encodée en base32
     * @return string Chaîne binaire décodée
     */
    public static function base32_decode($b32) {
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

    /**
     * Génère un code HOTP (HMAC-based One-Time Password)
     * @param string $secret Secret en base32
     * @param int $counter Compteur pour le HOTP
     * @param int $digits Nombre de chiffres du code (par défaut 6)
     * @return string Code HOTP généré
     */
    public static function hotp($secret, $counter, $digits = 6) {
        $key = self::base32_decode($secret);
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

    /**
     * Génère un code TOTP pour le temps actuel
     * @param string $secret Secret en base32
     * @param int $timeStep Période de temps en secondes (par défaut 30)
     * @param int $digits Nombre de chiffres du code (par défaut 6)
     * @param int|null $t Timestamp Unix (null = temps actuel)
     * @return string Code TOTP généré
     */
    public static function totp_now($secret, $timeStep = null, $digits = null, $t = null) {
        if ($timeStep === null) {
            $timeStep = defined('TOTP_TIMESTEP') ? TOTP_TIMESTEP : 30;
        }
        if ($digits === null) {
            $digits = defined('TOTP_DIGITS') ? TOTP_DIGITS : 6;
        }
        if ($t === null) {
            $t = time();
        }
        $counter = floor($t / $timeStep);
        return self::hotp($secret, $counter, $digits);
    }

    /**
     * Vérifie un code TOTP avec une fenêtre de tolérance
     * @param string $secret Secret en base32
     * @param string $code Code TOTP à vérifier
     * @param int $window Fenêtre de tolérance en périodes (par défaut 1)
     * @return bool True si le code est valide, false sinon
     */
    public static function verify($secret, $code, $window = null) {
        if ($window === null) {
            $window = defined('TOTP_WINDOW') ? TOTP_WINDOW : 1;
        }
        $timeStep = defined('TOTP_TIMESTEP') ? TOTP_TIMESTEP : 30;
        $digits = defined('TOTP_DIGITS') ? TOTP_DIGITS : 6;
        
        $code = trim($code);
        if (!preg_match('/^[0-9]{' . $digits . '}$/', $code)) {
            return false;
        }
        
        $t = time();
        for ($i = -$window; $i <= $window; $i++) {
            if (hash_equals(
                self::totp_now($secret, $timeStep, $digits, $t + $i * $timeStep),
                $code
            )) {
                return true;
            }
        }
        
        return false;
    }

    /**
     * Génère un secret aléatoire en base32
     * @param int $length Longueur du secret (par défaut 16)
     * @return string Secret aléatoire en base32
     */
    public static function generateSecret($length = null) {
        if ($length === null) {
            $length = defined('TOTP_SECRET_LENGTH') ? TOTP_SECRET_LENGTH : 16;
        }
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $s = '';
        for ($i = 0; $i < $length; $i++) {
            $s .= $chars[random_int(0, 31)];
        }
        return $s;
    }
}

/**
 * Classe pour gérer le chiffrement/déchiffrement
 */
class Encryption {
    /**
     * Récupère la clé de chiffrement depuis le fichier secret
     * @return string Clé de chiffrement
     */
    private static function getKey() {
        $cfg = include __DIR__ . '/secret.php';
        return $cfg['enc_key'] ?? '';
    }

    /**
     * Chiffre un payload en utilisant AES-256-CBC
     * @param string $plaintext Texte en clair à chiffrer
     * @return string Texte chiffré encodé en base64
     */
    public static function encrypt($plaintext) {
        $key = self::getKey();
        $iv = openssl_random_pseudo_bytes(16);
        $ct = openssl_encrypt(
            $plaintext,
            'AES-256-CBC',
            $key,
            OPENSSL_RAW_DATA,
            $iv
        );
        return base64_encode($iv . $ct);
    }

    /**
     * Déchiffre un payload chiffré avec AES-256-CBC
     * @param string $b64 Texte chiffré encodé en base64
     * @return string|false Texte en clair ou false en cas d'échec
     */
    public static function decrypt($b64) {
        $raw = base64_decode($b64);
        $key = self::getKey();
        $iv = substr($raw, 0, 16);
        $ct = substr($raw, 16);
        return openssl_decrypt(
            $ct,
            'AES-256-CBC',
            $key,
            OPENSSL_RAW_DATA,
            $iv
        );
    }
}

/**
 * Classe pour la sanitization et le masquage de données
 */
class Sanitizer {
    /**
     * Nettoie et valide un nom d'utilisateur
     * Le nom d'utilisateur doit commencer par "rvn_" et respecter les règles de format
     * @param mixed $username Nom d'utilisateur à valider
     * @return string|false Nom d'utilisateur validé ou false si invalide
     */
    public static function username($username) {
        if (!is_string($username)) {
            return false;
        }
        
        $username = trim($username);
        
        $prefix = defined('USERNAME_PREFIX') ? USERNAME_PREFIX : 'rvn_';
        if (strpos($username, $prefix) !== 0) {
            return false;
        }
        
        if (strlen($username) < 7 || strlen($username) > 100) {
            return false;
        }
        
        $suffix = substr($username, 4);
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $suffix)) {
            return false;
        }
        
        if (preg_match('/[<>"\']/', $username)) {
            return false;
        }
        
        return $username;
    }

    /**
     * Nettoie et valide un mot de passe
     * Le mot de passe doit contenir entre 8 et 255 caractères et ne pas contenir de caractères de contrôle
     * @param mixed $password Mot de passe à valider
     * @return string|false Mot de passe validé ou false si invalide
     */
    public static function password($password) {
        if (!is_string($password)) {
            return false;
        }
        
        $minLength = defined('PASSWORD_MIN_LENGTH') ? PASSWORD_MIN_LENGTH : 8;
        if (strlen($password) < $minLength || strlen($password) > 255) {
            return false;
        }
        
        if (preg_match('/[\x00-\x1F\x7F]/', $password)) {
            return false;
        }
        
        return $password;
    }

    /**
     * Nettoie et valide un token d'invitation
     * Le token doit être une chaîne hexadécimale de 64 caractères
     * @param mixed $token Token à valider
     * @return string|false Token validé ou false si invalide
     */
    public static function invitationToken($token) {
        if (!is_string($token)) {
            return false;
        }
        
        if (strlen($token) !== 64) {
            return false;
        }
        
        if (!preg_match('/^[a-f0-9]{64}$/i', $token)) {
            return false;
        }
        
        return $token;
    }

    /**
     * Masque une adresse email dans une chaîne de caractères
     * @param string $s Chaîne contenant potentiellement des emails
     * @return string Chaîne avec les emails masqués
     */
    public static function maskEmail($s) {
        return preg_replace_callback(
            '/([a-zA-Z0-9._%+-]{1,})@([a-zA-Z0-9.-]+\.[a-zA-Z]{2,})/',
            function ($m) {
                $name = $m[1];
                $domain = $m[2];
                $keep = min(2, max(1, floor(strlen($name) / 3)));
                return substr($name, 0, $keep) . '...' . '@' . $domain;
            },
            $s
        );
    }

    /**
     * Masque un numéro de téléphone dans une chaîne de caractères
     * @param mixed $s Chaîne contenant potentiellement des numéros de téléphone
     * @return mixed Chaîne avec les numéros masqués ou valeur originale si ce n'est pas une chaîne
     */
    public static function maskPhone($s) {
        if (!is_string($s)) {
            return $s;
        }
        return preg_replace_callback(
            '/\+?\d[\d\s().-]{4,}\d/',
            function ($m) {
                if (!isset($m[0])) {
                    return '';
                }
                $digits = preg_replace('/\D/', '', $m[0]);
                if (strlen($digits) <= 4) {
                    return '••••';
                }
                return str_repeat('•', max(3, strlen($digits) - 4)) 
                    . substr($digits, -4);
            },
            $s
        );
    }

    /**
     * Nettoie les données pour la prévisualisation (masque les données sensibles)
     * @param mixed $data Données à nettoyer (peut être un tableau, un objet ou une chaîne)
     * @return mixed Données nettoyées avec emails, téléphones et chaînes longues masqués
     */
    public static function forPreview($data) {
        if (is_array($data) || (is_object($data) && $data instanceof stdClass)) {
            $out = [];
            foreach ($data as $k => $v) {
                $out[$k] = self::forPreview($v);
            }
            return is_array($data) ? $out : (object) $out;
        }
        
        if (is_string($data)) {
            $s = $data;
            $s = self::maskEmail($s);
            $s = self::maskPhone($s);
            
            if (preg_match('/[A-Za-z0-9_\-]{20,}/', $s)) {
                $s = substr($s, 0, 6) . '...' . substr($s, -4);
            }
            return $s;
        }
        
        return $data;
    }
}

/**
 * Classe pour gérer la base de données de manière sécurisée
 */
class Database {
    private static $instance = null;
    private $pdo = null;
    private $host;
    private $name;
    private $user;
    private $pass;

    /**
     * Constructeur privé pour le pattern Singleton
     * Initialise la connexion à la base de données
     * @throws Exception Si la connexion à la base de données échoue
     */
    private function __construct() {
        // Charger la configuration si pas déjà fait
        if (!defined('DB_HOST')) {
            require_once __DIR__ . '/../config.php';
        }
        $this->host = defined('DB_HOST') ? DB_HOST : 'localhost';
        $this->name = defined('DB_NAME') ? DB_NAME : 'evoluti1_shira_archive';
        $this->user = defined('DB_USER') ? DB_USER : 'evoluti1_shira_archive';
        $this->pass = defined('DB_PASS') ? DB_PASS : 'qUtpregVV2F8KvSHvFPq';
        $this->connect();
    }

    /**
     * Empêche le clonage de l'instance (pattern Singleton)
     */
    private function __clone() {}

    /**
     * Empêche la désérialisation de l'instance (pattern Singleton)
     * @throws Exception Toujours levée pour empêcher la désérialisation
     */
    public function __wakeup() {
        throw new Exception("Cannot unserialize singleton");
    }

    /**
     * Obtient l'instance unique de la classe Database (pattern Singleton)
     * @return Database Instance unique de la classe Database
     */
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Obtient l'instance PDO pour les requêtes SQL
     * @return PDO Instance PDO connectée à la base de données
     */
    public static function getPDO() {
        return self::getInstance()->pdo;
    }

    /**
     * Établit la connexion à la base de données
     * @throws Exception Si la connexion échoue
     */
    private function connect() {
        $charset = defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4';
        $dsn = "mysql:host={$this->host};dbname={$this->name};charset={$charset}";
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false, // Désactive l'émulation des requêtes préparées pour plus de sécurité
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$charset} COLLATE {$charset}_unicode_ci"
        ];

        try {
            $this->pdo = new PDO($dsn, $this->user, $this->pass, $options);
        } catch (PDOException $e) {
            // Try to create database (useful for local MAMP)
            try {
                $tempPdo = new PDO(
                    "mysql:host={$this->host};charset=utf8mb4",
                    $this->user,
                    $this->pass,
                    $options
                );
                $tempPdo->exec(
                    "CREATE DATABASE IF NOT EXISTS `{$this->name}` 
                     CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"
                );
                $this->pdo = new PDO($dsn, $this->user, $this->pass, $options);
            } catch (PDOException $e2) {
                error_log('Database connection failed: ' . $e2->getMessage());
                throw new Exception('Database connection failed');
            }
        }
    }

    /**
     * Prépare et exécute une requête SELECT sécurisée
     * @param string $sql Requête SQL avec des placeholders (? ou :name)
     * @param array $params Paramètres à lier
     * @return array Résultats de la requête
     * @throws Exception Si la requête échoue
     */
    public static function select($sql, $params = []) {
        try {
            $stmt = self::getPDO()->prepare($sql);
            self::bindParams($stmt, $params);
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log('Database select error: ' . $e->getMessage() . ' | SQL: ' . $sql);
            throw new Exception('Database query failed');
        }
    }

    /**
     * Prépare et exécute une requête SELECT et retourne une seule ligne
     * @param string $sql Requête SQL avec des placeholders
     * @param array $params Paramètres à lier
     * @return array|null Résultat de la requête ou null si aucune ligne trouvée
     * @throws Exception Si la requête échoue
     */
    public static function selectOne($sql, $params = []) {
        try {
            $stmt = self::getPDO()->prepare($sql);
            self::bindParams($stmt, $params);
            $stmt->execute();
            return $stmt->fetch() ?: null;
        } catch (PDOException $e) {
            error_log('Database selectOne error: ' . $e->getMessage() . ' | SQL: ' . $sql);
            throw new Exception('Database query failed');
        }
    }

    /**
     * Prépare et exécute une requête INSERT sécurisée
     * @param string $sql Requête SQL avec des placeholders
     * @param array $params Paramètres à lier
     * @return int ID du dernier enregistrement inséré
     * @throws Exception Si l'insertion échoue
     */
    public static function insert($sql, $params = []) {
        try {
            $stmt = self::getPDO()->prepare($sql);
            self::bindParams($stmt, $params);
            $stmt->execute();
            return (int)self::getPDO()->lastInsertId();
        } catch (PDOException $e) {
            error_log('Database insert error: ' . $e->getMessage() . ' | SQL: ' . $sql);
            throw new Exception('Database insert failed');
        }
    }

    /**
     * Prépare et exécute une requête UPDATE/DELETE sécurisée
     * @param string $sql Requête SQL avec des placeholders
     * @param array $params Paramètres à lier
     * @return int Nombre de lignes affectées
     * @throws Exception Si l'exécution échoue
     */
    public static function execute($sql, $params = []) {
        try {
            $stmt = self::getPDO()->prepare($sql);
            self::bindParams($stmt, $params);
            $stmt->execute();
            return $stmt->rowCount();
        } catch (PDOException $e) {
            error_log('Database execute error: ' . $e->getMessage() . ' | SQL: ' . $sql);
            throw new Exception('Database execution failed');
        }
    }

    /**
     * Exécute une requête SQL brute (pour les opérations DDL comme CREATE TABLE)
     * À utiliser avec précaution, uniquement pour les opérations de schéma
     * @param string $sql Requête SQL
     * @return int Nombre de lignes affectées
     * @throws Exception Si l'exécution échoue
     */
    public static function exec($sql) {
        try {
            return self::getPDO()->exec($sql);
        } catch (PDOException $e) {
            error_log('Database exec error: ' . $e->getMessage() . ' | SQL: ' . $sql);
            throw new Exception('Database execution failed');
        }
    }

    /**
     * Prépare une requête SQL pour exécution ultérieure
     * @param string $sql Requête SQL avec des placeholders
     * @return PDOStatement Statement préparé
     * @throws Exception Si la préparation échoue
     */
    public static function prepare($sql) {
        try {
            return self::getPDO()->prepare($sql);
        } catch (PDOException $e) {
            error_log('Database prepare error: ' . $e->getMessage() . ' | SQL: ' . $sql);
            throw new Exception('Database preparation failed');
        }
    }

    /**
     * Lie les paramètres à une requête préparée de manière sécurisée
     * @param PDOStatement $stmt Statement préparé
     * @param array $params Paramètres à lier (peut être un tableau indexé ou associatif)
     * @return void
     */
    private static function bindParams($stmt, $params) {
        if (empty($params)) {
            return;
        }

        // Si c'est un tableau associatif, utiliser les noms de paramètres
        if (self::isAssoc($params)) {
            foreach ($params as $key => $value) {
                $param = is_int($key) ? ($key + 1) : (':' . ltrim($key, ':'));
                $type = self::getParamType($value);
                $stmt->bindValue($param, $value, $type);
            }
        } else {
            // Tableau indexé, utiliser les positions
            foreach ($params as $index => $value) {
                $type = self::getParamType($value);
                $stmt->bindValue($index + 1, $value, $type);
            }
        }
    }

    /**
     * Détermine le type PDO approprié pour un paramètre
     * @param mixed $value Valeur à typer
     * @return int Type PDO (PARAM_INT, PARAM_BOOL, PARAM_NULL ou PARAM_STR)
     */
    private static function getParamType($value) {
        if (is_int($value)) {
            return PDO::PARAM_INT;
        } elseif (is_bool($value)) {
            return PDO::PARAM_BOOL;
        } elseif (is_null($value)) {
            return PDO::PARAM_NULL;
        } else {
            return PDO::PARAM_STR;
        }
    }

    /**
     * Vérifie si un tableau est associatif
     * @param array $array Tableau à vérifier
     * @return bool True si le tableau est associatif, false sinon
     */
    private static function isAssoc($array) {
        if (!is_array($array) || empty($array)) {
            return false;
        }
        return array_keys($array) !== range(0, count($array) - 1);
    }

    /**
     * Démarre une transaction
     * @return bool True si la transaction a démarré avec succès
     * @throws Exception Si le démarrage de la transaction échoue
     */
    public static function beginTransaction() {
        try {
            return self::getPDO()->beginTransaction();
        } catch (PDOException $e) {
            error_log('Database beginTransaction error: ' . $e->getMessage());
            throw new Exception('Failed to start transaction');
        }
    }

    /**
     * Valide une transaction
     * @return bool True si la transaction a été validée avec succès
     * @throws Exception Si la validation de la transaction échoue
     */
    public static function commit() {
        try {
            return self::getPDO()->commit();
        } catch (PDOException $e) {
            error_log('Database commit error: ' . $e->getMessage());
            throw new Exception('Failed to commit transaction');
        }
    }

    /**
     * Annule une transaction
     * @return bool True si la transaction a été annulée avec succès
     * @throws Exception Si l'annulation de la transaction échoue
     */
    public static function rollback() {
        try {
            return self::getPDO()->rollBack();
        } catch (PDOException $e) {
            error_log('Database rollback error: ' . $e->getMessage());
            throw new Exception('Failed to rollback transaction');
        }
    }

    /**
     * Vérifie si une transaction est en cours
     * @return bool True si une transaction est active, false sinon
     */
    public static function inTransaction() {
        return self::getPDO()->inTransaction();
    }

    /**
     * Obtient le dernier ID inséré
     * @return string|int Dernier ID inséré
     */
    public static function lastInsertId() {
        return self::getPDO()->lastInsertId();
    }

    /**
     * Échappe une chaîne pour une utilisation dans une requête SQL (à éviter, utiliser les requêtes préparées)
     * @deprecated Utiliser les requêtes préparées à la place
     * @param string $string Chaîne à échapper
     * @return string Chaîne échappée
     */
    public static function quote($string) {
        return self::getPDO()->quote($string, PDO::PARAM_STR);
    }
}

/**
 * Classe pour gérer les sessions
 */
class Session {
    /**
     * Démarre la session si elle n'est pas déjà démarrée
     * Configure les cookies de session pour être partagés correctement
     * @return void
     */
    public static function start() {
        if (session_status() === PHP_SESSION_NONE) {
            // Configurer les paramètres de cookie de session
            // Pour que les cookies soient partagés entre toutes les requêtes
            session_set_cookie_params([
                'lifetime' => 0, // Cookie de session (expire à la fermeture du navigateur)
                'path' => '/',
                'domain' => '', // Vide pour utiliser le domaine actuel
                'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
                'httponly' => true,
                'samesite' => 'Lax' // Permet l'envoi de cookies avec les requêtes same-site
            ]);
            session_start();
        }
    }

    /**
     * Régénère l'ID de session pour la sécurité
     * @param bool $deleteOldSession Si true, supprime l'ancienne session
     * @return bool True si la régénération a réussi
     */
    public static function regenerateId($deleteOldSession = true) {
        session_regenerate_id($deleteOldSession);
    }

    /**
     * Détruit la session actuelle
     * @return bool True si la session a été détruite avec succès
     */
    public static function destroy() {
        session_destroy();
    }

    /**
     * Obtient une variable de session
     * @param string $key Clé de la variable de session
     * @param mixed $default Valeur par défaut si la clé n'existe pas
     * @return mixed Valeur de la variable de session ou valeur par défaut
     */
    public static function get($key, $default = null) {
        self::start();
        return $_SESSION[$key] ?? $default;
    }

    /**
     * Définit une variable de session
     * @param string $key Clé de la variable de session
     * @param mixed $value Valeur à stocker
     * @return void
     */
    public static function set($key, $value) {
        self::start();
        $_SESSION[$key] = $value;
    }

    /**
     * Supprime une variable de session
     * @param string $key Clé de la variable de session à supprimer
     * @return void
     */
    public static function unset($key) {
        self::start();
        unset($_SESSION[$key]);
    }

    /**
     * Vérifie si une variable de session existe
     * @param string $key Clé de la variable de session
     * @return bool True si la variable existe, false sinon
     */
    public static function has($key) {
        self::start();
        return isset($_SESSION[$key]);
    }

    /**
     * Obtient l'ID de l'utilisateur connecté
     * @return int|null ID de l'utilisateur ou null si non connecté
     */
    public static function getUserId() {
        return self::get('user_id');
    }

    /**
     * Définit l'ID de l'utilisateur connecté
     * @param int $userId ID de l'utilisateur
     * @return void
     */
    public static function setUserId($userId) {
        self::set('user_id', $userId);
    }

    /**
     * Obtient l'ID de l'utilisateur en attente (pour 2FA)
     * @return int|null ID de l'utilisateur en attente ou null
     */
    public static function getPendingUserId() {
        return self::get('pending_user_id');
    }

    /**
     * Définit l'ID de l'utilisateur en attente (pour 2FA)
     * @param int $userId ID de l'utilisateur en attente
     * @return void
     */
    public static function setPendingUserId($userId) {
        self::set('pending_user_id', $userId);
    }

    /**
     * Vérifie si un utilisateur est en attente de 2FA
     * @return bool True si un utilisateur est en attente de 2FA, false sinon
     */
    public static function hasPending2FA() {
        return self::has('pending_2fa') && self::get('pending_2fa') === true;
    }

    /**
     * Définit l'état d'attente 2FA
     * @param bool $value True si l'utilisateur est en attente de 2FA
     * @return void
     */
    public static function setPending2FA($value) {
        self::set('pending_2fa', $value);
    }

    /**
     * Vérifie si un utilisateur est en attente de configuration 2FA
     * @return bool True si un utilisateur est en attente de configuration 2FA, false sinon
     */
    public static function hasPending2FASetup() {
        return self::has('pending_2fa_setup') && self::get('pending_2fa_setup') === true;
    }

    /**
     * Définit l'état d'attente de configuration 2FA
     * @param bool $value True si l'utilisateur est en attente de configuration 2FA
     * @return void
     */
    public static function setPending2FASetup($value) {
        self::set('pending_2fa_setup', $value);
    }

    /**
     * Obtient l'état "remember me" en attente
     * @return bool True si "remember me" est en attente, false sinon
     */
    public static function getPendingRememberMe() {
        return self::get('pending_remember_me', false);
    }

    /**
     * Définit l'état "remember me" en attente
     * @param bool $value True si "remember me" est en attente
     * @return void
     */
    public static function setPendingRememberMe($value) {
        self::set('pending_remember_me', $value);
    }

    /**
     * Vérifie si l'utilisateur est marqué comme banni
     * @return bool True si l'utilisateur est banni, false sinon
     */
    public static function isBannedUser() {
        return self::has('banned_user') && self::get('banned_user') === true;
    }

    /**
     * Définit l'utilisateur comme banni
     * @param bool $value True si l'utilisateur est banni
     * @return void
     */
    public static function setBannedUser($value) {
        self::set('banned_user', $value);
    }

    /**
     * Nettoie les variables de session liées à l'authentification en attente
     * @return void
     */
    public static function clearPendingAuth() {
        self::unset('pending_user_id');
        self::unset('pending_2fa');
        self::unset('pending_2fa_setup');
        self::unset('pending_remember_me');
    }

    /**
     * Nettoie toutes les variables de session d'authentification
     * @return void
     */
    public static function clearAuth() {
        self::unset('user_id');
        self::unset('banned_user');
        self::clearPendingAuth();
    }
}

/**
 * Classe pour gérer l'authentification et les sessions
 */
class Login {
    /**
     * Liste des pages d'exception qui ne nécessitent pas le 2FA
     * @return array Liste des noms de fichiers d'exception
     */
    private static function get2FAExceptions() {
        return ['admin_panel.php', 'profile.php', '2fa_required.php', 'banned.php', 'index.php', 'register.php', 'logout.php', 'check_2fa_status.php', 'get_2fa_setup.php', 'profile_action.php'];
    }

    /**
     * Vérifie si l'utilisateur est connecté
     * Vérifie également le statut banni et le 2FA si nécessaire
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @return bool True si l'utilisateur est connecté et autorisé, false sinon
     */
    public static function isLoggedIn($pdo = null) {
        Session::start();
        $userId = Session::getUserId();
        
        if (!empty($userId)) {
            $user = Database::selectOne(
                'SELECT id, banned, role, require_2fa, totp_secret FROM users WHERE id = ?',
                [$userId]
            );
            
            if (!$user) {
                Session::destroy();
                if (isset($_COOKIE['remember_me_token'])) {
                    self::deleteRememberMeToken(null, $_COOKIE['remember_me_token']);
                }
                return false;
            }
            
            if ($user['banned'] == 1) {
                $current_script = basename($_SERVER['PHP_SELF']);
                if ($current_script !== 'banned.php') {
                    header('Location: banned.php');
                    exit;
                }
                return false;
            }
            
            // Si une session existe déjà, cela signifie que l'utilisateur s'est déjà connecté
            // (avec vérification 2FA si nécessaire) ou que la session a été restaurée via token
            // Donc on accepte la session sans redemander le 2FA
            // La vérification du 2FA se fait uniquement lors de la connexion (login() ou verify2FA())
            // ou lors de la restauration de session (restoreSessionFromToken())
            return true;
        }
        
        if (isset($_COOKIE['remember_me_token'])) {
            return self::restoreSessionFromToken(null, $_COOKIE['remember_me_token']);
        }
        
        return false;
    }

    /**
     * Restaure la session depuis un token "remember me"
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @param string $token Token "remember me" à vérifier
     * @return bool True si la session a été restaurée avec succès, false sinon
     */
    public static function restoreSessionFromToken($pdo, $token) {
        if (empty($token) || strlen($token) !== 64) {
            return false;
        }
        
        // Nettoyer les tokens expirés
        Database::exec("DELETE FROM remember_me_tokens WHERE expires_at < NOW()");
        
        $row = Database::selectOne(
            "SELECT rmt.user_id, u.banned, u.role, u.require_2fa, u.totp_secret, u.last_login_ip FROM remember_me_tokens rmt
             INNER JOIN users u ON rmt.user_id = u.id
             WHERE rmt.token = ? AND rmt.expires_at > NOW()",
            [$token]
        );
        
        if ($row) {
            if ($row['banned'] == 1) {
                $current_script = basename($_SERVER['PHP_SELF']);
                if ($current_script !== 'banned.php') {
                    header('Location: banned.php');
                    exit;
                }
                return false;
            }
            
            $currentIp = self::getClientIp();
            $lastLoginIp = $row['last_login_ip'] ?? null;
            
            // Pour les utilisateurs non-admins : 2FA OBLIGATOIRE même avec token "remember me"
            // Le token "remember me" ne doit pas contourner la vérification 2FA
            if ($row['role'] !== 'admin') {
                // Invalider le token car l'utilisateur doit toujours valider le 2FA à chaque connexion
                self::deleteRememberMeToken(null, $token);
                setcookie('remember_me_token', '', time() - 3600, '/', '', true, true);
                
                if (empty($row['totp_secret'])) {
                    // Pas de secret 2FA : connecter l'utilisateur mais la modale 2FA s'affichera
                    Session::regenerateId(true);
                    Session::setUserId($row['user_id']);
                    // La modale 2FA s'affichera automatiquement via JavaScript
                    return false;
                } else {
                    // Secret 2FA existe : demander le code TOTP
                    Session::setPendingUserId($row['user_id']);
                    Session::setPending2FA(true);
                    Session::setPendingRememberMe(false); // Ne pas recréer le token automatiquement
                    return false; // Retourner false pour forcer la demande de 2FA
                }
            }
            
            // Pour les admins : vérifier l'IP
            // Si l'IP est identique, accepter la session (pas besoin de 2FA)
            // Si l'IP est différente et que le 2FA est configuré, invalider le token et demander le 2FA
            if ($row['role'] === 'admin') {
                $ipChanged = ($lastLoginIp !== null && $lastLoginIp !== $currentIp);
                $has2FAConfigured = !empty($row['totp_secret']);
                
                if ($ipChanged && $has2FAConfigured) {
                    // IP différente et 2FA configuré : invalider le token et demander le 2FA
                    self::deleteRememberMeToken(null, $token);
                    setcookie('remember_me_token', '', time() - 3600, '/', '', true, true);
                    Session::setPendingUserId($row['user_id']);
                    Session::setPending2FA(true);
                    Session::setPendingRememberMe(false);
                    return false; // Retourner false pour forcer la demande de 2FA
                }
                // IP identique ou 2FA non configuré : accepter la session
            }
            
            // Accepter la session (admin avec IP identique ou non-admin/admin sans 2FA)
            Session::regenerateId(true);
            Session::setUserId($row['user_id']);
            
            // Mettre à jour l'IP de dernière connexion
            Database::execute('UPDATE users SET last_login_ip = ? WHERE id = ?', [$currentIp, $row['user_id']]);
            
            return true;
        } else {
            setcookie('remember_me_token', '', time() - 3600, '/', '', true, true);
            return false;
        }
    }

    /**
     * Crée un token "remember me" pour la connexion persistante
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @param int $userId ID de l'utilisateur
     * @return void
     */
    public static function createRememberMeToken($pdo, $userId) {
        $token = bin2hex(random_bytes(32));
        $duration = defined('REMEMBER_ME_DURATION') ? REMEMBER_ME_DURATION : 30;
        $expiresAt = date('Y-m-d H:i:s', time() + ($duration * 24 * 60 * 60));
        
        Database::insert(
            "INSERT INTO remember_me_tokens (user_id, token, expires_at) VALUES (?, ?, ?)",
            [$userId, $token, $expiresAt]
        );
        setcookie(
            'remember_me_token',
            $token,
            time() + ($duration * 24 * 60 * 60),
            '/',
            '',
            true,
            true
        );
    }

    /**
     * Supprime un token "remember me"
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @param string|null $token Token à supprimer (null pour utiliser le cookie)
     * @return void
     */
    public static function deleteRememberMeToken($pdo, $token = null) {
        if ($token === null) {
            $token = $_COOKIE['remember_me_token'] ?? null;
        }
        
        if ($token) {
            Database::execute("DELETE FROM remember_me_tokens WHERE token = ?", [$token]);
        }
        
        setcookie('remember_me_token', '', time() - 3600, '/', '', true, true);
    }

    /**
     * Obtient l'IP réelle du client (en tenant compte des proxies)
     * @return string IP du client
     */
    private static function getClientIp() {
        $ipKeys = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
        
        foreach ($ipKeys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = $_SERVER[$key];
                
                // Si X-Forwarded-For contient plusieurs IPs, prendre la première
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                
                // Valider l'IP
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }
        
        // Fallback sur REMOTE_ADDR même si c'est une IP privée
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    /**
     * Connecte un utilisateur
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @param string $username Nom d'utilisateur
     * @param string $password Mot de passe
     * @param bool $rememberMe Si true, crée un token "remember me"
     * @return bool|string True si connexion réussie, '2FA_REQUIRED' si 2FA nécessaire, 'BANNED' si banni, false si échec
     */
    public static function login($pdo, $username, $password, $rememberMe = false) {
        $user = Database::selectOne('SELECT * FROM users WHERE username = ?', [$username]);
        
        if ($user && password_verify($password, $user['password'])) {
            if (!empty($user['banned']) && $user['banned'] == 1) {
                Session::regenerateId(true);
                Session::setUserId($user['id']);
                Session::setBannedUser(true);
                return 'BANNED';
            }
            
            $currentIp = self::getClientIp();
            $lastLoginIp = $user['last_login_ip'] ?? null;
            
            // Pour les utilisateurs non-admins : 2FA OBLIGATOIRE à chaque connexion
            if ($user['role'] !== 'admin') {
                if (empty($user['totp_secret'])) {
                    // Pas de secret 2FA : NE PAS connecter l'utilisateur, il doit d'abord activer le 2FA
                    // On stocke temporairement l'ID utilisateur pour permettre l'activation du 2FA
                    Session::setPendingUserId($user['id']);
                    Session::setPending2FASetup(true); // Indique qu'il faut configurer le 2FA
                    Session::setPendingRememberMe($rememberMe);
                    return '2FA_SETUP_REQUIRED';
                } else {
                    // Secret 2FA existe : demander le code TOTP à chaque connexion
                    Session::setPendingUserId($user['id']);
                    Session::setPending2FA(true);
                    Session::setPendingRememberMe($rememberMe);
                    return '2FA_REQUIRED';
                }
            }
            
            // Pour les admins : 2FA seulement si IP différente ET que le 2FA est configuré
            // Si l'IP est identique, pas besoin de 2FA
            if ($user['role'] === 'admin') {
                $ipChanged = ($lastLoginIp !== null && $lastLoginIp !== $currentIp);
                $has2FAConfigured = !empty($user['totp_secret']);
                
                if ($ipChanged && $has2FAConfigured) {
                    // IP différente et 2FA configuré : demander le code
                    Session::setPendingUserId($user['id']);
                    Session::setPending2FA(true);
                    Session::setPendingRememberMe($rememberMe);
                    return '2FA_REQUIRED';
                }
                // IP identique ou 2FA non configuré : connexion directe sans 2FA
            }
            
            Session::regenerateId(true);
            Session::setUserId($user['id']);
            Session::clearPendingAuth();
            
            // Mettre à jour l'IP de dernière connexion
            Database::execute('UPDATE users SET last_login_ip = ? WHERE id = ?', [$currentIp, $user['id']]);
            
            if ($rememberMe) {
                self::createRememberMeToken(null, $user['id']);
            }
            
            return true;
        }
        
        return false;
    }

    /**
     * Vérifie le code 2FA et finalise la connexion
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @param string $code Code TOTP à vérifier
     * @return bool|string True si vérification réussie, 'BANNED' si banni, false si échec
     */
    public static function verify2FA($pdo, $code) {
        Session::start();
        if (!Session::hasPending2FA() || empty(Session::getPendingUserId())) {
            return false;
        }
        
        $userId = Session::getPendingUserId();
        $rememberMe = Session::getPendingRememberMe();
        
        $user = Database::selectOne('SELECT totp_secret, banned, role, require_2fa FROM users WHERE id = ?', [$userId]);
        
        if (!$user || (!empty($user['banned']) && $user['banned'] == 1)) {
            Session::regenerateId(true);
            Session::setUserId($userId);
            Session::setBannedUser(true);
            Session::clearPendingAuth();
            return 'BANNED';
        }
        
        if ($user && !empty($user['totp_secret'])) {
            if (TOTP::verify($user['totp_secret'], $code, 1)) {
                Session::regenerateId(true);
                Session::setUserId($userId);
                Session::clearPendingAuth();
                
                // Mettre à jour l'IP de dernière connexion
                $currentIp = self::getClientIp();
                Database::execute('UPDATE users SET last_login_ip = ? WHERE id = ?', [$currentIp, $userId]);
                
                // Pour les utilisateurs non-admins : activer automatiquement le 2FA si ce n'est pas déjà fait
                if ($user['role'] !== 'admin' && (empty($user['require_2fa']) || $user['require_2fa'] != 1)) {
                    Database::execute('UPDATE users SET require_2fa = 1 WHERE id = ?', [$userId]);
                }
                
                if ($rememberMe) {
                    self::createRememberMeToken(null, $userId);
                }
                
                return true;
            }
        }
        
        return false;
    }

    /**
     * Requiert que l'utilisateur soit connecté, redirige vers la page de connexion sinon
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @return void Redirige vers index.php si non connecté
     */
    public static function requireLogin($pdo = null) {
        if (!self::isLoggedIn($pdo)) {
            $script_dir = dirname($_SERVER['SCRIPT_NAME']);
            
            if (strpos($script_dir, '/includes') !== false 
                || strpos($script_dir, '/api') !== false
            ) {
                $base = dirname($script_dir);
                $base = rtrim($base, '/') ?: '';
                header('Location: ' . $base . '/index.php');
            } else {
                header('Location: index.php');
            }
            exit;
        }
        
        User::verifyLegitimacy($pdo);
    }

    /**
     * Requiert que l'utilisateur ait activé le 2FA (sauf pour les admins)
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @param bool $isApi Si true, retourne une réponse JSON au lieu de rediriger
     * @return void Redirige vers 2fa_required.php ou retourne JSON si 2FA non activé
     */
    public static function require2FA($pdo = null, $isApi = false) {
        $user = User::current($pdo);
        if (!$user) {
            return;
        }
        
        if ($user['role'] === 'admin') {
            return;
        }
        
        $has_2fa = !empty($user['has_2fa']) && $user['has_2fa'] === true;
        
        if (!$has_2fa) {
            $current_script = basename($_SERVER['PHP_SELF']);
            $exceptions = ['admin_panel.php', 'profile.php', '2fa_required.php', 'banned.php', 'index.php', 'register.php', 'logout.php', 'get_profile_content.php', 'profile_action.php', 'check_2fa_status.php', 'get_2fa_setup.php'];
            if (!in_array($current_script, $exceptions)) {
                if ($isApi) {
                    http_response_code(403);
                    header('Content-Type: application/json; charset=UTF-8');
                    echo json_encode(['error' => '2FA requis', 'message' => 'L\'authentification à deux facteurs est requise. Veuillez l\'activer dans le panneau d\'administration.']);
                    exit;
                }
                // Ne plus rediriger, la modale sera affichée par JavaScript
            }
        }
    }

    /**
     * Gère toute la logique de la page de connexion
     * Traite les formulaires, gère les redirections et retourne les variables pour le template
     * @return array Tableau avec les clés : 'err' (message d'erreur), 'show2FA' (bool), 'redirect' (URL de redirection ou null)
     */
    public static function handleLoginPage() {
        // Redirection si déjà connecté
        if (self::isLoggedIn(null)) {
            header('Location: index.php?p=dashboard');
            exit;
        }

        // Gérer l'annulation (bouton "Annuler" pour revenir au formulaire de connexion)
        if (isset($_GET['cancel']) && $_GET['cancel'] == '1') {
            Session::clearPendingAuth();
            // Rediriger vers la page de login sans le paramètre cancel
            header('Location: index.php?p=login');
            exit;
        }

        $err = '';
        $show2FA = Session::hasPending2FA();
        $show2FASetup = Session::hasPending2FASetup();

        // Traitement du formulaire
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (isset($_POST['totp_code'])) {
                // Vérification du code 2FA
                $code = $_POST['totp_code'] ?? '';
                $verifyResult = self::verify2FA(null, $code);
                if ($verifyResult === true) {
                    header('Location: index.php?p=dashboard');
                    exit;
                } elseif ($verifyResult === 'BANNED') {
                    header('Location: banned.php');
                    exit;
                } else {
                    $err = 'Code 2FA incorrect.';
                    $show2FA = true;
                }
            } else {
                // Tentative de connexion avec username/password
                $u = $_POST['username'] ?? '';
                $p = $_POST['password'] ?? '';
                $rememberMe = isset($_POST['remember_me']);
                $loginResult = self::login(null, $u, $p, $rememberMe);
                if ($loginResult === true) {
                    header('Location: index.php?p=dashboard');
                    exit;
                } elseif ($loginResult === '2FA_REQUIRED') {
                    $show2FA = true;
                } elseif ($loginResult === '2FA_SETUP_REQUIRED') {
                    $show2FASetup = true;
                } elseif ($loginResult === 'BANNED') {
                    header('Location: banned.php');
                    exit;
                } else {
                    $err = 'Identifiants incorrects.';
                }
            }
        }

        return [
            'err' => $err,
            'show2FA' => $show2FA,
            'show2FASetup' => $show2FASetup
        ];
    }

    /**
     * Déconnecte l'utilisateur actuel
     * Supprime le token "remember me", détruit la session et nettoie les cookies
     * @param bool $redirect Si true, redirige vers la page de login (par défaut false)
     * @return void
     */
    public static function logout($redirect = false) {
        Session::start();
        
        // Supprimer le token "remember me" si présent
        if (isset($_COOKIE['remember_me_token'])) {
            self::deleteRememberMeToken(null, $_COOKIE['remember_me_token']);
        }
        
        // Nettoyer les variables de session
        Session::clearAuth();
        
        // Détruire la session
        Session::destroy();
        
        // Rediriger si demandé
        if ($redirect) {
            header('Location: index.php?p=login');
            exit;
        }
    }
}

/**
 * Classe pour gérer les utilisateurs
 */
class User {
    /**
     * Récupère l'utilisateur actuel connecté
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @return array|null Tableau avec les informations de l'utilisateur ou null si non connecté
     */
    public static function current($pdo = null) {
        if (!Login::isLoggedIn($pdo)) {
            return null;
        }
        
        $userId = Session::getUserId();
        $user = Database::selectOne(
            'SELECT id, username, role, require_2fa, totp_secret, banned FROM users WHERE id = ?',
            [$userId]
        );
        
        if (!$user) {
            Session::destroy();
            if (isset($_COOKIE['remember_me_token'])) {
                Login::deleteRememberMeToken(null, $_COOKIE['remember_me_token']);
            }
            return null;
        }
        
        if ($user['banned'] == 1) {
            $current_script = basename($_SERVER['PHP_SELF']);
            if ($current_script !== 'banned.php') {
                header('Location: banned.php');
                exit;
            }
        }
        
        // Pour les utilisateurs non-admins, le 2FA est considéré comme activé seulement si le secret existe
        // Pour les admins, on vérifie require_2fa ET totp_secret
        if ($user['role'] === 'admin') {
            $user['has_2fa'] = (!empty($user['require_2fa']) && $user['require_2fa'] == 1 && !empty($user['totp_secret']));
        } else {
            // Pour les utilisateurs : 2FA activé si le secret existe (obligatoire)
            $user['has_2fa'] = !empty($user['totp_secret']);
        }
        
        return $user;
    }

    /**
     * Vérifie la légitimité de l'utilisateur (non banni, 2FA activé si nécessaire)
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @return bool True si l'utilisateur est légitime, false sinon (redirige si nécessaire)
     */
    public static function verifyLegitimacy($pdo = null) {
        if (!Login::isLoggedIn($pdo)) {
            return false;
        }
        
        $userId = Session::getUserId();
        $user = Database::selectOne(
            'SELECT id, username, role, banned, require_2fa, totp_secret FROM users WHERE id = ?',
            [$userId]
        );
        
        if (!$user || $user['banned'] == 1) {
            $current_script = basename($_SERVER['PHP_SELF']);
            if ($current_script !== 'banned.php') {
                header('Location: banned.php');
                exit;
            }
            return false;
        }
        
        // Pour les utilisateurs non-admins : 2FA OBLIGATOIRE
        if ($user['role'] !== 'admin') {
            // Vérifier si le 2FA est configuré (totp_secret existe)
            $has_2fa_configured = !empty($user['totp_secret']);
            if (!$has_2fa_configured) {
                // Pas de secret 2FA : la modale sera affichée par JavaScript
                // Ne plus rediriger, l'utilisateur reste sur la page actuelle
            }
        }
        
        return true;
    }

    /**
     * Requiert que l'utilisateur soit admin, retourne 403 sinon
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @return void Retourne 403 Forbidden si l'utilisateur n'est pas admin
     */
    public static function requireAdmin($pdo = null) {
        $u = self::current($pdo);
        
        if (!$u || $u['role'] !== 'admin') {
            header('HTTP/1.1 403 Forbidden');
            echo 'Accès refusé.';
            exit;
        }
    }
}

/**
 * Classe pour gérer les archives
 */
class Archive {
    /**
     * Template par défaut pour une nouvelle archive
     * @return array Structure JSON par défaut
     */
    public static function getDefaultTemplate() {
        return [
            "identity" => [
                "username" => "",
                "display_name" => "",
                "full_name" => "",
                "birth_date" => "",
                "gender" => "",
                "nationality" => ""
            ],
            "contact" => [
                "email" => "",
                "phone" => "",
                "secondary_email" => "",
                "discord" => "",
                "telegram" => "",
                "signal" => "",
                "other_platforms" => []
            ],
            "addresses" => [
                "ip_addresses" => [],
                "last_known_ip" => "",
                "geolocation" => [
                    "country" => "",
                    "city" => "",
                    "postal_code" => "",
                    "latitude" => null,
                    "longitude" => null
                ]
            ],
            "accounts" => [
                "main_account" => "",
                "linked_accounts" => [],
                "social_profiles" => [
                    "twitter" => "",
                    "instagram" => "",
                    "tiktok" => "",
                    "forum_profiles" => []
                ]
            ],
            "devices" => [
                "device_type" => "",
                "user_agent" => "",
                "operating_system" => "",
                "browser" => "",
                "languages" => [],
                "timezone" => ""
            ],
            "activity" => [
                "login_history" => [],
                "actions" => [],
                "created_at" => "",
                "last_activity" => ""
            ],
            "metadata" => [
                "consent" => false,
                "collection_source" => "",
                "collection_date" => "",
                "tags" => []
            ],
            "notes" => [
                "internal_notes" => "",
                "risk_level" => "",
                "summary" => ""
            ]
        ];
    }

    /**
     * Détecte si un payload est chiffré
     * @param string $payload Payload à analyser
     * @return bool True si le payload est chiffré, false sinon
     */
    public static function isEncrypted($payload) {
        try {
            $decoded = json_decode($payload, true);
            return ($decoded === null && $payload !== 'null');
        } catch (Exception $e) {
            return true;
        }
    }

    /**
     * Déchiffre un payload si nécessaire
     * @param string $payload Payload à déchiffrer
     * @return string|false Payload déchiffré ou false en cas d'échec
     */
    public static function decryptIfNeeded($payload) {
        if (self::isEncrypted($payload)) {
            try {
                return Encryption::decrypt($payload);
            } catch (Exception $e) {
                return false;
            }
        }
        return $payload;
    }

    /**
     * Charge une archive par son ID
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @param int $id ID de l'archive
     * @return array|false Tableau avec les données de l'archive ou false si non trouvée
     */
    public static function load($pdo, $id) {
        $archive = Database::selectOne('SELECT * FROM archives WHERE id = ?', [$id]);
        return $archive ?: false;
    }

    /**
     * Charge une archive avec son payload déchiffré
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @param int $id ID de l'archive
     * @return array|false Tableau avec les données de l'archive et le payload déchiffré, ou false si non trouvée
     */
    public static function loadWithDecryptedPayload($pdo, $id) {
        $archive = self::load($pdo, $id);
        
        if (!$archive) {
            return false;
        }
        
        $rawPayload = $archive['payload'];
        $decryptedPayload = self::decryptIfNeeded($rawPayload);
        
        if ($decryptedPayload === false) {
            return false;
        }
        
        $decodedPayload = json_decode($decryptedPayload, true);
        if ($decodedPayload === null) {
            $decodedPayload = [];
        }
        
        $archive['is_encrypted'] = self::isEncrypted($rawPayload);
        $archive['decrypted_payload'] = $decryptedPayload;
        $archive['decoded_payload'] = $decodedPayload;
        
        return $archive;
    }

    /**
     * Crée une nouvelle archive
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @param string $title Titre de l'archive
     * @param string $jsonData Données JSON (chaîne)
     * @param int $creatorId ID du créateur
     * @param bool $encrypt Si true, chiffre le payload
     * @param array $meta Métadonnées supplémentaires (optionnel)
     * @return int|false ID de l'archive créée ou false en cas d'échec
     */
    public static function create($pdo, $title, $jsonData, $creatorId, $encrypt = false, $meta = []) {
        // Valider le JSON
        $decoded = json_decode($jsonData, true);
        if ($decoded === null && $jsonData !== 'null') {
            return false;
        }
        
        // Préparer le payload
        $payload = trim($jsonData);
        if ($encrypt) {
            $payload = Encryption::encrypt($payload);
        }
        
        // Préparer les métadonnées
        $defaultMeta = [
            'created_by' => $creatorId,
            'manual_creation' => true,
            'created_at' => date('c')
        ];
        $finalMeta = array_merge($defaultMeta, $meta);
        $metaJson = json_encode($finalMeta, JSON_UNESCAPED_UNICODE);
        
        $id = Database::insert(
            'INSERT INTO archives (title, payload, payload_meta, creator_id, consent_given, consent_source) VALUES (?, ?, ?, ?, ?, ?)',
            [$title, $payload, $metaJson, $creatorId, 0, 'manual']
        );
        return $id;
    }

    /**
     * Met à jour une archive existante
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @param int $id ID de l'archive
     * @param string $jsonData Nouvelles données JSON (chaîne)
     * @param bool $encrypt Si true, chiffre le payload
     * @return bool True si la mise à jour a réussi, false sinon
     */
    public static function update($pdo, $id, $jsonData, $encrypt = false) {
        // Valider le JSON
        $decoded = json_decode($jsonData, true);
        if ($decoded === null && $jsonData !== 'null') {
            return false;
        }
        
        // Préparer le payload
        $payload = trim($jsonData);
        if ($encrypt) {
            $payload = Encryption::encrypt($payload);
        }
        
        Database::execute(
            'UPDATE archives SET payload = ?, updated_at = NOW() WHERE id = ?',
            [$payload, $id]
        );
        return true;
    }

    /**
     * Met à jour le titre d'une archive
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @param int $id ID de l'archive
     * @param string $title Nouveau titre
     * @return bool True si la mise à jour a réussi, false sinon
     */
    public static function updateTitle($pdo, $id, $title) {
        Database::execute(
            'UPDATE archives SET title = ?, updated_at = NOW() WHERE id = ?',
            [$title, $id]
        );
        return true;
    }

    /**
     * Met à jour les notes internes d'une archive
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @param int $id ID de l'archive
     * @param string $internalNotes Nouvelles notes internes
     * @return bool True si la mise à jour a réussi, false sinon
     */
    public static function updateInternalNotes($pdo, $id, $internalNotes) {
        // Charger l'archive avec payload déchiffré
        $archive = self::loadWithDecryptedPayload($pdo, $id);
        if (!$archive) {
            return false;
        }
        
        // Modifier les notes internes
        $decoded = $archive['decoded_payload'] ?? [];
        if (!is_array($decoded)) {
            $decoded = [];
        }
        
        if (!isset($decoded['notes'])) {
            $decoded['notes'] = [];
        }
        $decoded['notes']['internal_notes'] = $internalNotes;
        
        // Ré-encoder en JSON
        $jsonData = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_IGNORE);
        
        // Déterminer si l'archive était chiffrée
        $wasEncrypted = $archive['is_encrypted'] ?? false;
        
        // Mettre à jour avec le même état de chiffrement
        return self::update($pdo, $id, $jsonData, $wasEncrypted);
    }

    /**
     * Supprime une archive
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @param int $id ID de l'archive à supprimer
     * @return bool True si la suppression a réussi, false sinon
     */
    public static function delete($pdo, $id) {
        Database::execute('DELETE FROM archives WHERE id = ?', [$id]);
        return true;
    }

    /**
     * Récupère toutes les archives
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @param string $orderBy Colonne pour le tri (par défaut 'created_at DESC')
     * @return array Tableau d'archives
     */
    public static function getAll($pdo, $orderBy = 'created_at DESC') {
        // Sécuriser orderBy pour éviter les injections SQL
        $allowedColumns = ['id', 'title', 'created_at', 'updated_at'];
        $orderParts = explode(' ', $orderBy);
        $column = $orderParts[0] ?? 'created_at';
        $direction = strtoupper($orderParts[1] ?? 'DESC');
        
        if (!in_array($column, $allowedColumns) || !in_array($direction, ['ASC', 'DESC'])) {
            $column = 'created_at';
            $direction = 'DESC';
        }
        
        $orderBy = $column . ' ' . $direction;
        
        return Database::select('SELECT id, title, created_at FROM archives ORDER BY ' . $orderBy);
    }

    /**
     * Récupère les modèles personnalisés
     * @param PDO|null $pdo Instance PDO (déprécié, utilise toujours Database)
     * @return array Tableau de modèles
     */
    public static function getCustomTemplates($pdo) {
        try {
            return Database::select('SELECT id, name, json_data, user_id, created_at FROM custom_templates ORDER BY created_at DESC');
        } catch (Exception $e) {
            return [];
        }
    }
}

/**
 * Classe pour gérer les opérations d'administration
 */
class Admin {
    /**
     * Traite toutes les actions POST de la page d'administration
     * @param array $user Utilisateur actuel (doit être admin)
     * @return array Tableau avec 'msg' et 'err' pour les messages
     */
    public static function handlePostActions($user) {
        $msg = '';
        $err = '';
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return ['msg' => $msg, 'err' => $err];
        }
        
        // Create user
        if (isset($_POST['create_user'])) {
            $result = self::createUser($user, $_POST);
            $msg = $result['msg'] ?? '';
            $err = $result['err'] ?? '';
        }
        
        // Update user (username, role)
        if (isset($_POST['update_user'])) {
            $result = self::updateUser($user, (int)$_POST['update_user'], $_POST);
            $msg = $result['msg'] ?? '';
            $err = $result['err'] ?? '';
        }
        
        // Change password for user
        if (isset($_POST['change_password_user'])) {
            $result = self::changeUserPassword($user, (int)$_POST['change_password_user'], $_POST);
            $msg = $result['msg'] ?? '';
            $err = $result['err'] ?? '';
        }
        
        // Delete user
        if (isset($_POST['delete_user'])) {
            $result = self::deleteUser($user, (int)$_POST['delete_user']);
            $msg = $result['msg'] ?? '';
            $err = $result['err'] ?? '';
        }
        
        // Ban user
        if (isset($_POST['ban_user'])) {
            $result = self::banUser($user, (int)$_POST['ban_user']);
            $msg = $result['msg'] ?? '';
            $err = $result['err'] ?? '';
        }
        
        // Unban user
        if (isset($_POST['unban_user'])) {
            $result = self::unbanUser($user, (int)$_POST['unban_user']);
            $msg = $result['msg'] ?? '';
            $err = $result['err'] ?? '';
        }
        
        // 2FA: initiate setup (generate secret)
        if (isset($_POST['init_2fa'])) {
            $result = self::init2FA($user, (int)$_POST['user_id']);
            $msg = $result['msg'] ?? '';
            $err = $result['err'] ?? '';
        }
        
        // 2FA: verify & enable
        if (isset($_POST['enable_2fa'])) {
            $result = self::enable2FA($user, (int)$_POST['user_id'], $_POST['totp_code'] ?? '');
            $msg = $result['msg'] ?? '';
            $err = $result['err'] ?? '';
        }
        
        // 2FA: disable
        if (isset($_POST['disable_2fa'])) {
            $result = self::disable2FA($user, (int)$_POST['user_id']);
            $msg = $result['msg'] ?? '';
            $err = $result['err'] ?? '';
        }
        
        // Clear logs
        if (isset($_POST['clear_logs'])) {
            $result = self::clearLogs($user);
            $msg = $result['msg'] ?? '';
            $err = $result['err'] ?? '';
        }
        
        return ['msg' => $msg, 'err' => $err];
    }
    
    /**
     * Crée un nouvel utilisateur
     * @param array $admin Utilisateur admin qui effectue l'action
     * @param array $post Données POST
     * @return array Tableau avec 'msg' et 'err'
     */
    private static function createUser($admin, $post) {
        // Récupérer les valeurs du formulaire
        $username = trim($post['username'] ?? '');
        $password = $post['password'] ?? '';
        $role = $post['role'] ?? 'user';
        
        // Debug: vérifier que tous les champs sont présents
        if (!isset($post['username']) || !isset($post['password']) || !isset($post['role'])) {
            error_log('Admin::createUser - Champs manquants dans POST: ' . print_r(array_keys($post), true));
        }
        
        // Validation du nom d'utilisateur
        if (empty($username)) {
            return ['err' => "Le nom d'utilisateur ne peut pas être vide."];
        }
        
        // Validation du mot de passe
        if (empty($password)) {
            return ['err' => "Le mot de passe ne peut pas être vide."];
        }
        
        // Validation du rôle
        if (!in_array($role, ['user', 'admin'])) {
            $role = 'user'; // Valeur par défaut si invalide
        }
        
        // Vérifier que le préfixe est présent AVANT de sanitizer
        $prefix = defined('USERNAME_PREFIX') ? USERNAME_PREFIX : 'rvn_';
        if (strpos($username, $prefix) !== 0) {
            $username = $prefix . $username;
        }
        
        // Sanitize username (après avoir ajouté le préfixe)
        $username = Sanitizer::username($username);
        
        // Si la sanitization a échoué, retourner une erreur
        if ($username === false) {
            return ['err' => "Le nom d'utilisateur contient des caractères invalides."];
        }
        
        // Vérifier la longueur minimale du mot de passe
        $minLength = defined('PASSWORD_MIN_LENGTH') ? PASSWORD_MIN_LENGTH : 8;
        if (strlen($password) < $minLength) {
            return ['err' => "Le mot de passe doit faire au moins {$minLength} caractères."];
        }
        
        // Vérifier si l'utilisateur existe déjà
        $existing = Database::selectOne('SELECT id FROM users WHERE username = ?', [$username]);
        if ($existing) {
            return ['err' => "Ce nom d'utilisateur existe déjà."];
        }
        
        try {
            // Hasher le mot de passe
            $hash = password_hash($password, PASSWORD_BCRYPT);
            
            // Insérer l'utilisateur avec username, password et role
            $userId = Database::insert('INSERT INTO users (username, password, role) VALUES (?, ?, ?)', [$username, $hash, $role]);
            
            // Logger l'action
            audit_log(null, $admin['id'], $userId, 'create_user', "Created user {$username} (role {$role})");
            
            return ['msg' => "Utilisateur créé (ID {$userId})."];
        } catch (Exception $e) {
            error_log('Admin::createUser - Erreur: ' . $e->getMessage());
            return ['err' => "Erreur lors de la création: " . htmlspecialchars($e->getMessage())];
        }
    }
    
    /**
     * Met à jour un utilisateur (username, role)
     * @param array $admin Utilisateur admin qui effectue l'action
     * @param int $userId ID de l'utilisateur à mettre à jour
     * @param array $post Données POST
     * @return array Tableau avec 'msg' et 'err'
     */
    private static function updateUser($admin, $userId, $post) {
        $newUsername = trim($post['username_' . $userId] ?? '');
        $newRole = $post['role_' . $userId] ?? 'user';
        
        if (empty($newUsername)) {
            return ['err' => "Le nom d'utilisateur ne peut pas être vide."];
        }
        
        try {
            Database::execute('UPDATE users SET username = ?, role = ? WHERE id = ?', [$newUsername, $newRole, $userId]);
            audit_log(null, $admin['id'], $userId, 'update_user', "Updated username and role");
            return ['msg' => "Utilisateur mis à jour."];
        } catch (Exception $e) {
            return ['err' => "Erreur lors de la mise à jour: " . htmlspecialchars($e->getMessage())];
        }
    }
    
    /**
     * Change le mot de passe d'un utilisateur
     * @param array $admin Utilisateur admin qui effectue l'action
     * @param int $userId ID de l'utilisateur
     * @param array $post Données POST
     * @return array Tableau avec 'msg' et 'err'
     */
    private static function changeUserPassword($admin, $userId, $post) {
        $newPassword = $post['new_password_' . $userId] ?? '';
        
        if (empty($newPassword)) {
            return ['err' => "Le mot de passe ne peut pas être vide."];
        }
        
        $minLength = defined('PASSWORD_MIN_LENGTH') ? PASSWORD_MIN_LENGTH : 8;
        if (strlen($newPassword) < $minLength) {
            return ['err' => "Le mot de passe doit faire au moins {$minLength} caractères."];
        }
        
        $hash = password_hash($newPassword, PASSWORD_BCRYPT);
        Database::execute('UPDATE users SET password = ? WHERE id = ?', [$hash, $userId]);
        audit_log(null, $admin['id'], $userId, 'change_password', "Admin changed user password");
        return ['msg' => "Mot de passe mis à jour."];
    }
    
    /**
     * Supprime un utilisateur
     * @param array $admin Utilisateur admin qui effectue l'action
     * @param int $userId ID de l'utilisateur à supprimer
     * @return array Tableau avec 'msg' et 'err'
     */
    private static function deleteUser($admin, $userId) {
        if ($userId == $admin['id']) {
            return ['err' => "Vous ne pouvez pas supprimer votre propre compte."];
        }
        
        // Supprimer les tokens "remember me"
        Database::execute('DELETE FROM remember_me_tokens WHERE user_id = ?', [$userId]);
        // Supprimer l'utilisateur
        Database::execute('DELETE FROM users WHERE id = ?', [$userId]);
        audit_log(null, $admin['id'], $userId, 'delete_user', "Deleted user");
        return ['msg' => "Utilisateur supprimé."];
    }
    
    /**
     * Bannit un utilisateur
     * @param array $admin Utilisateur admin qui effectue l'action
     * @param int $userId ID de l'utilisateur à bannir
     * @return array Tableau avec 'msg' et 'err'
     */
    private static function banUser($admin, $userId) {
        if ($userId == $admin['id']) {
            return ['err' => "Vous ne pouvez pas vous bannir vous-même."];
        }
        
        // Supprimer les tokens "remember me" pour déconnecter l'utilisateur
        Database::execute('DELETE FROM remember_me_tokens WHERE user_id = ?', [$userId]);
        Database::execute('UPDATE users SET banned = 1 WHERE id = ?', [$userId]);
        audit_log(null, $admin['id'], $userId, 'ban_user', "Banned user");
        return ['msg' => "Utilisateur banni."];
    }
    
    /**
     * Débannit un utilisateur
     * @param array $admin Utilisateur admin qui effectue l'action
     * @param int $userId ID de l'utilisateur à débannir
     * @return array Tableau avec 'msg' et 'err'
     */
    private static function unbanUser($admin, $userId) {
        Database::execute('UPDATE users SET banned = 0 WHERE id = ?', [$userId]);
        audit_log(null, $admin['id'], $userId, 'unban_user', "Unbanned user");
        return ['msg' => "Utilisateur débanni."];
    }
    
    /**
     * Initialise le 2FA pour un utilisateur (génère un secret)
     * @param array $admin Utilisateur admin qui effectue l'action
     * @param int $userId ID de l'utilisateur
     * @return array Tableau avec 'msg' et 'err'
     */
    private static function init2FA($admin, $userId) {
        $secretLength = defined('TOTP_SECRET_LENGTH') ? TOTP_SECRET_LENGTH : 20;
        $secret = base32_random_secret($secretLength);
        Database::execute('UPDATE users SET totp_secret = ? WHERE id = ?', [$secret, $userId]);
        audit_log(null, $admin['id'], $userId, 'init_2fa', "Initialized 2FA secret");
        return ['msg' => "Secret 2FA généré pour l'utilisateur."];
    }
    
    /**
     * Active le 2FA pour un utilisateur
     * @param array $admin Utilisateur admin qui effectue l'action
     * @param int $userId ID de l'utilisateur
     * @param string $code Code TOTP à vérifier
     * @return array Tableau avec 'msg' et 'err'
     */
    private static function enable2FA($admin, $userId, $code) {
        $code = trim($code);
        $r = Database::selectOne('SELECT totp_secret FROM users WHERE id = ?', [$userId]);
        
        if (!$r || empty($r['totp_secret'])) {
            return ['err' => 'Aucun secret 2FA trouvé. Génère d\'abord le secret.'];
        }
        
        if (verify_totp($r['totp_secret'], $code, 1)) {
            Database::execute('UPDATE users SET require_2fa = 1 WHERE id = ?', [$userId]);
            audit_log(null, $admin['id'], $userId, 'enable_2fa', "Enabled 2FA");
            return ['msg' => "2FA activé pour l'utilisateur."];
        } else {
            return ['err' => 'Code TOTP invalide.'];
        }
    }
    
    /**
     * Désactive le 2FA pour un utilisateur
     * @param array $admin Utilisateur admin qui effectue l'action
     * @param int $userId ID de l'utilisateur
     * @return array Tableau avec 'msg' et 'err'
     */
    private static function disable2FA($admin, $userId) {
        Database::execute('UPDATE users SET require_2fa = 0, totp_secret = NULL WHERE id = ?', [$userId]);
        audit_log(null, $admin['id'], $userId, 'disable_2fa', "Disabled 2FA");
        return ['msg' => "2FA désactivé pour l'utilisateur."];
    }
    
    /**
     * Vide le journal d'audit
     * @param array $admin Utilisateur admin qui effectue l'action
     * @return array Tableau avec 'msg' et 'err'
     */
    private static function clearLogs($admin) {
        Database::exec('DELETE FROM audit_logs');
        audit_log(null, $admin['id'], null, 'clear_logs', "Cleared audit logs");
        return ['msg' => "Journal vidé."];
    }
    
    /**
     * Récupère la liste de tous les utilisateurs
     * @return array Tableau d'utilisateurs
     */
    public static function getAllUsers() {
        try {
            return Database::select('SELECT id, username, role, created_at, totp_secret, require_2fa, banned FROM users ORDER BY id');
        } catch (Exception $e) {
            error_log('Error fetching users: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Récupère les logs d'audit avec les usernames
     * @param int $limit Nombre maximum de logs à récupérer (par défaut 200)
     * @return array Tableau de logs avec usernames
     */
    public static function getAuditLogs($limit = 200) {
        try {
            return Database::select(
                'SELECT 
                    al.*,
                    u.username as user_username,
                    a.username as actor_username
                FROM audit_logs al
                LEFT JOIN users u ON al.user_id = u.id
                LEFT JOIN users a ON al.actor_id = a.id
                ORDER BY al.created_at DESC 
                LIMIT ?',
                [$limit]
            );
        } catch (Exception $e) {
            error_log('Error fetching logs: ' . $e->getMessage());
            return [];
        }
    }
}

/**
 * Classe pour gérer les opérations de profil utilisateur
 */
class Profile {
    /**
     * Traite toutes les actions POST de la page de profil
     * @param array $user Utilisateur actuel
     * @return array Tableau avec 'msg' et 'err' pour les messages
     */
    public static function handlePostActions($user) {
        $msg = '';
        $err = '';
        
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return ['msg' => $msg, 'err' => $err];
        }
        
        if (!$user || !isset($user['id'])) {
            return ['err' => 'Utilisateur non authentifié.'];
        }
        
        // Self change password
        if (isset($_POST['change_my_password'])) {
            $result = self::changePassword($user, $_POST);
            $msg = $result['msg'] ?? '';
            $err = $result['err'] ?? '';
        }
        
        // 2FA: initiate setup (generate secret) for current user
        if (isset($_POST['init_2fa'])) {
            $result = self::init2FA($user, (int)$_POST['user_id']);
            $msg = $result['msg'] ?? '';
            $err = $result['err'] ?? '';
        }
        
        // 2FA: verify & enable for current user
        if (isset($_POST['enable_2fa'])) {
            $result = self::enable2FA($user, (int)$_POST['user_id'], $_POST['totp_code'] ?? '');
            $msg = $result['msg'] ?? '';
            $err = $result['err'] ?? '';
        }
        
        // 2FA: disable for current user
        if (isset($_POST['disable_2fa'])) {
            $result = self::disable2FA($user, (int)$_POST['user_id']);
            $msg = $result['msg'] ?? '';
            $err = $result['err'] ?? '';
        }
        
        return ['msg' => $msg, 'err' => $err];
    }
    
    /**
     * Change le mot de passe de l'utilisateur actuel
     * @param array $user Utilisateur actuel
     * @param array $post Données POST
     * @return array Tableau avec 'msg' et 'err'
     */
    private static function changePassword($user, $post) {
        $old = $post['old_password'] ?? '';
        $new = $post['new_password'] ?? '';
        $new2 = $post['new_password2'] ?? '';
        
        $row = Database::selectOne('SELECT password FROM users WHERE id = ?', [$user['id']]);
        if (!$row || !password_verify($old, $row['password'])) {
            return ['err' => "Ancien mot de passe incorrect."];
        }
        
        if ($new !== $new2) {
            return ['err' => "Les nouveaux mots de passe ne correspondent pas."];
        }
        
        $minLength = defined('PASSWORD_MIN_LENGTH') ? PASSWORD_MIN_LENGTH : 8;
        if (strlen($new) < $minLength) {
            return ['err' => "Le mot de passe doit faire au moins {$minLength} caractères."];
        }
        
        $h = password_hash($new, PASSWORD_BCRYPT);
        Database::execute('UPDATE users SET password = ? WHERE id = ?', [$h, $user['id']]);
        audit_log(null, $user['id'], $user['id'], 'change_password_self', "User changed own password");
        return ['msg' => "Mot de passe mis à jour."];
    }
    
    /**
     * Initialise le 2FA pour l'utilisateur actuel (génère un secret)
     * @param array $user Utilisateur actuel
     * @param int $userId ID de l'utilisateur (doit correspondre à l'utilisateur actuel)
     * @return array Tableau avec 'msg' et 'err'
     */
    private static function init2FA($user, $userId) {
        if ($userId != $user['id']) {
            return ['err' => 'Accès refusé. Vous ne pouvez générer le secret 2FA que pour votre propre compte.'];
        }
        
        $secretLength = defined('TOTP_SECRET_LENGTH') ? TOTP_SECRET_LENGTH : 20;
        $secret = base32_random_secret($secretLength);
        Database::execute('UPDATE users SET totp_secret = ? WHERE id = ?', [$secret, $userId]);
        audit_log(null, $user['id'], $userId, 'init_2fa', "Initialized 2FA secret");
        return ['msg' => "Secret 2FA généré pour l'utilisateur."];
    }
    
    /**
     * Active le 2FA pour l'utilisateur actuel
     * @param array $user Utilisateur actuel
     * @param int $userId ID de l'utilisateur (doit correspondre à l'utilisateur actuel)
     * @param string $code Code TOTP à vérifier
     * @return array Tableau avec 'msg' et 'err'
     */
    private static function enable2FA($user, $userId, $code) {
        if ($userId != $user['id']) {
            return ['err' => 'Accès refusé. Vous ne pouvez activer le 2FA que pour votre propre compte.'];
        }
        
        $code = trim($code);
        $r = Database::selectOne('SELECT totp_secret FROM users WHERE id = ?', [$userId]);
        
        if (!$r || empty($r['totp_secret'])) {
            return ['err' => 'Aucun secret 2FA trouvé. Génère d\'abord le secret.'];
        }
        
        if (verify_totp($r['totp_secret'], $code, 1)) {
            Database::execute('UPDATE users SET require_2fa = 1 WHERE id = ?', [$userId]);
            audit_log(null, $user['id'], $userId, 'enable_2fa', "Enabled 2FA");
            return ['msg' => "2FA activé pour l'utilisateur."];
        } else {
            return ['err' => 'Code TOTP invalide.'];
        }
    }
    
    /**
     * Désactive le 2FA pour l'utilisateur actuel
     * @param array $user Utilisateur actuel
     * @param int $userId ID de l'utilisateur (doit correspondre à l'utilisateur actuel)
     * @return array Tableau avec 'msg' et 'err'
     */
    private static function disable2FA($user, $userId) {
        if ($userId != $user['id']) {
            return ['err' => 'Accès refusé. Vous ne pouvez désactiver que votre propre 2FA.'];
        }
        
        Database::execute('UPDATE users SET require_2fa = 0, totp_secret = NULL WHERE id = ?', [$userId]);
        audit_log(null, $user['id'], $userId, 'disable_2fa', "Disabled 2FA");
        return ['msg' => "2FA désactivé pour l'utilisateur."];
    }
    
    /**
     * Récupère les informations complètes de l'utilisateur actuel
     * @param int $userId ID de l'utilisateur
     * @return array|false Tableau avec les informations de l'utilisateur ou false si non trouvé
     */
    public static function getUserInfo($userId) {
        try {
            return Database::selectOne('SELECT id, username, totp_secret, require_2fa, role, created_at FROM users WHERE id = ?', [$userId]);
        } catch (Exception $e) {
            error_log('Error fetching user info: ' . $e->getMessage());
            return false;
        }
    }
}


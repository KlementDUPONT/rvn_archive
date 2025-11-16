<?php
/**
 * Fichier de connexion à la base de données
 * Utilise la classe Database pour une gestion sécurisée
 */

require_once __DIR__ . '/class.php';

// Initialiser la connexion via la classe Database
try {
    $pdo = Database::getPDO();
} catch (Exception $e) {
    error_log('Database initialization failed: ' . $e->getMessage());
    die('Database connection failed');
}

// Stocker dans $GLOBALS pour compatibilité avec le code existant
$GLOBALS['pdo'] = $pdo;

// Initialisation du schéma de base de données
try {
    // Create users table
    Database::exec(
        "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(100) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            role ENUM('admin','user') NOT NULL DEFAULT 'user',
            require_2fa TINYINT(1) DEFAULT 0,
            totp_secret VARCHAR(255) DEFAULT NULL,
            banned TINYINT(1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Add banned column if it doesn't exist (for existing databases)
    try {
        Database::exec("ALTER TABLE users ADD COLUMN banned TINYINT(1) DEFAULT 0");
    } catch (Exception $e) {
        // Column already exists, ignore
    }

    // Add last_login_ip column if it doesn't exist (for existing databases)
    try {
        $columnExists = Database::selectOne(
            "SELECT COUNT(*) as count FROM INFORMATION_SCHEMA.COLUMNS 
             WHERE TABLE_SCHEMA = DATABASE() 
             AND TABLE_NAME = 'users' 
             AND COLUMN_NAME = 'last_login_ip'"
        );
        if (!$columnExists || $columnExists['count'] == 0) {
            Database::exec("ALTER TABLE users ADD COLUMN last_login_ip VARCHAR(45) DEFAULT NULL");
        }
    } catch (Exception $e) {
        // Log error but don't fail
        error_log('Error adding last_login_ip column: ' . $e->getMessage());
    }

    // Create archives table
    Database::exec(
        "CREATE TABLE IF NOT EXISTS archives (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) DEFAULT '',
            payload LONGTEXT,
            payload_meta JSON DEFAULT (JSON_OBJECT()),
            creator_id INT,
            consent_given TINYINT(1) DEFAULT 0,
            consent_source VARCHAR(255) DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL,
            FOREIGN KEY (creator_id) REFERENCES users(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Ensure default admin
    $count = Database::selectOne('SELECT COUNT(*) as count FROM users');
    if ($count && $count['count'] == 0) {
        $hash = password_hash('admin', PASSWORD_BCRYPT);
        Database::insert(
            'INSERT INTO users (username, password, role) VALUES (?, ?, ?)',
            ['admin', $hash, 'admin']
        );
    }

    // Create custom templates table
    Database::exec(
        "CREATE TABLE IF NOT EXISTS custom_templates (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL,
            json_data LONGTEXT NOT NULL,
            user_id INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Create remember_me tokens table
    Database::exec(
        "CREATE TABLE IF NOT EXISTS remember_me_tokens (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            token VARCHAR(64) UNIQUE NOT NULL,
            expires_at TIMESTAMP NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            INDEX idx_token (token),
            INDEX idx_expires (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Create invitations table
    Database::exec(
        "CREATE TABLE IF NOT EXISTS invitations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            token VARCHAR(64) UNIQUE NOT NULL,
            created_by INT NOT NULL,
            used_by INT NULL,
            expires_at TIMESTAMP NOT NULL,
            used_at TIMESTAMP NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (used_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_token (token),
            INDEX idx_expires (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Create audit_logs table
    Database::exec(
        "CREATE TABLE IF NOT EXISTS audit_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            actor_id INT NULL,
            action VARCHAR(255) NOT NULL,
            details TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_user_id (user_id),
            INDEX idx_actor_id (actor_id),
            INDEX idx_action (action),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // Create history table
    Database::exec(
        "CREATE TABLE IF NOT EXISTS history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            e_uid INT NULL COMMENT 'Event user ID - utilisateur qui effectue l\'action',
            a_uid INT NULL COMMENT 'Affected user ID - utilisateur concerné par l\'action',
            type VARCHAR(255) NOT NULL,
            timestamp INT NOT NULL,
            ip VARCHAR(45) NULL,
            event TEXT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (e_uid) REFERENCES users(id) ON DELETE SET NULL,
            FOREIGN KEY (a_uid) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_e_uid (e_uid),
            INDEX idx_a_uid (a_uid),
            INDEX idx_type (type),
            INDEX idx_timestamp (timestamp),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
} catch (Exception $e) {
    error_log('Database schema initialization error: ' . $e->getMessage());
    // Ne pas bloquer l'application si le schéma existe déjà
}


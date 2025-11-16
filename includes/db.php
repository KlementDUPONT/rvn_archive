<?php
// Database connection and automatic initialization
$DB_HOST = "localhost";
$DB_NAME = "evoluti1_shira_archive";
$DB_USER = "evoluti1_shira_archive";
$DB_PASS = "qUtpregVV2F8KvSHvFPq";

$dsn = "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];

try {
    $pdo = new PDO($dsn, $DB_USER, $DB_PASS, $options);
} catch (PDOException $e) {
    // Try to create database (useful for local MAMP)
    try {
        $pdo = new PDO(
            "mysql:host={$DB_HOST};charset=utf8mb4",
            $DB_USER,
            $DB_PASS,
            $options
        );
        $pdo->exec(
            "CREATE DATABASE IF NOT EXISTS `{$DB_NAME}` 
             CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"
        );
        $pdo = new PDO($dsn, $DB_USER, $DB_PASS, $options);
    } catch (PDOException $e2) {
        die('DB connect failed: ' . $e2->getMessage());
    }
}

// Create users table
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(100) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        role ENUM('admin','user') NOT NULL DEFAULT 'user',
        require_2fa TINYINT(1) DEFAULT 0,
        totp_secret VARCHAR(255) DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// Create archives table
$pdo->exec(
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
$st = $pdo->prepare('SELECT COUNT(*) FROM users');
$st->execute();
if ($st->fetchColumn() == 0) {
    $hash = password_hash('admin', PASSWORD_BCRYPT);
    $pdo->prepare(
        'INSERT INTO users (username, password, role) VALUES (?, ?, ?)'
    )->execute(['admin', $hash, 'admin']);
}

// Create custom templates table
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS custom_templates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        json_data LONGTEXT NOT NULL,
        user_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
);

// Create remember_me tokens table
$pdo->exec(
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

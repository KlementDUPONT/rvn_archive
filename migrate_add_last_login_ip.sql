-- Script de migration pour ajouter la colonne last_login_ip à la table users
-- Exécutez ce script dans votre base de données si la colonne n'existe pas

ALTER TABLE users ADD COLUMN last_login_ip VARCHAR(45) DEFAULT NULL;


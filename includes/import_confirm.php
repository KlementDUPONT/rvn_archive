<?php
// Toutes les fonctions sont dans /core/app.php
require_once __DIR__ . '/../core/app.php';

require_login(null);
require_2fa(null); // Bloquer l'accès si le 2FA n'est pas activé

if (!isset($_SESSION['import_preview'])) {
    header('Location: ../index.php?p=dashboard');
    exit;
}

$payload = json_decode($_SESSION['import_preview'], true, 512, JSON_INVALID_UTF8_IGNORE);
$title = $payload['title'] ?? 'Import';
$rows = $payload['rows'] ?? [];
$do_encrypt = $payload['encrypt'] ?? false;

array_walk_recursive($rows, function (&$item) {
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

// Vérifier et convertir le titre en UTF-8
if (is_string($title) && !mb_check_encoding($title, 'UTF-8')) {
    $detected = mb_detect_encoding(
        $title,
        ['UTF-8', 'ISO-8859-1', 'Windows-1252', 'ASCII'],
        true
    );
    $title = $detected
        ? mb_convert_encoding($title, 'UTF-8', $detected)
        : mb_convert_encoding($title, 'UTF-8', 'auto');
}

// Préparer les métadonnées
$meta = json_encode(
    [
        'count' => count($rows),
        'imported_by' => Session::getUserId(),
        'sanitized_preview' => $payload['sanitize'] ? 'yes' : 'no'
    ],
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_IGNORE
);

// Encoder les données brutes
$raw = json_encode(
    $rows,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_IGNORE
);

// Insérer dans la table archives
$user = current_user(null);
if (!$user) {
    header('Location: ../index.php?p=login');
    exit;
}

// Archive::create() gère déjà le chiffrement si $do_encrypt est true
Archive::create(
    null,
    $title,
    $raw,
    $user['id'],
    $do_encrypt,
    json_decode($meta, true)
);

// Nettoyer la session et rediriger
unset($_SESSION['import_preview']);
header('Location: ../index.php?p=dashboard');
exit;
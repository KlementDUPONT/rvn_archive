<?php
// Les fonctions fixDoubleEncoding, ensureUtf8, decrypt_payload sont dans /core/app.php
require_once __DIR__ . '/../core/app.php';

require_login(null);
require_2fa(null); // Bloquer l'accès si le 2FA n'est pas activé

$format = $_GET['format'] ?? 'json';
$id = isset($_GET['id']) ? (int) $_GET['id'] : null;

if ($id) {
    // Export d'une archive spécifique
    $archive = Archive::loadWithDecryptedPayload(null, $id);
    
    if (!$archive) {
        http_response_code(404);
        exit('Not found');
    }
    
    $data = json_decode($archive['payload'], true, 512, JSON_INVALID_UTF8_IGNORE);
    $meta = json_decode($archive['payload_meta'] ?? '{}', true, 512, JSON_INVALID_UTF8_IGNORE);
    
    // Convertir en UTF-8
    $data = ensureUtf8($data);
    $meta = ensureUtf8($meta);
    $export = ['meta' => $meta, 'data' => $data];
} else {
    // Export de toutes les archives
    $rows = Archive::getAll(null, 'created_at DESC');
    
    $export = [];
    foreach ($rows as $r) {
        // Charger avec le payload déchiffré
        $archive = Archive::loadWithDecryptedPayload(null, $r['id']);
        if (!$archive) {
            continue;
        }
        
        // loadWithDecryptedPayload retourne déjà le payload décodé dans 'decoded_payload'
        // Utiliser decoded_payload qui contient les données JSON décodées
        $data = $archive['decoded_payload'] ?? [];
        
        // Si decoded_payload n'existe pas, essayer de décoder decrypted_payload
        if (empty($data) && isset($archive['decrypted_payload'])) {
            $data = json_decode($archive['decrypted_payload'], true, 512, JSON_INVALID_UTF8_IGNORE);
            if ($data === null) {
                $data = [];
            }
        }
        
        // Convertir en UTF-8
        $data = ensureUtf8($data);
        $title = ensureUtf8($r['title']);
        
        $export[] = [
            'id' => $r['id'],
            'title' => $title,
            'created_at' => $r['created_at'],
            'data' => $data
        ];
    }
}

if ($format === 'json') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="export_' . date('Y-m-d_His') . '.json"');
    echo json_encode(
        $export,
        JSON_PRETTY_PRINT 
        | JSON_UNESCAPED_UNICODE 
        | JSON_UNESCAPED_SLASHES 
        | JSON_INVALID_UTF8_IGNORE
    );
    exit;
} elseif ($format === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="export_' . date('Y-m-d_His') . '.csv"');
    
    // Ajouter BOM UTF-8 pour Excel
    echo "\xEF\xBB\xBF";
    
    $out = fopen('php://output', 'w');
    
    // Vérifier si c'est un export de toutes les archives (tableau) ou d'une seule archive (objet)
    if (is_array($export) && isset($export[0]) && is_array($export[0])) {
        // Export de toutes les archives
        fputcsv($out, ['id', 'title', 'created_at', 'data_json']);
        foreach ($export as $r) {
            $jsonData = json_encode(
                $r['data'] ?? [],
                JSON_UNESCAPED_UNICODE 
                | JSON_UNESCAPED_SLASHES 
                | JSON_INVALID_UTF8_IGNORE
            );
            fputcsv($out, [
                $r['id'] ?? '',
                $r['title'] ?? '',
                $r['created_at'] ?? '',
                $jsonData
            ]);
        }
    } elseif (is_array($export) && isset($export['data'])) {
        // Export d'une archive spécifique
        fputcsv($out, ['meta', 'data']);
        $metaJson = json_encode(
            $export['meta'] ?? [],
            JSON_UNESCAPED_UNICODE 
            | JSON_UNESCAPED_SLASHES 
            | JSON_INVALID_UTF8_IGNORE
        );
        $dataJson = json_encode(
            $export['data'] ?? [],
            JSON_UNESCAPED_UNICODE 
            | JSON_UNESCAPED_SLASHES 
            | JSON_INVALID_UTF8_IGNORE
        );
        fputcsv($out, [$metaJson, $dataJson]);
    } else {
        // Cas par défaut (aucune donnée)
        fputcsv($out, ['id', 'title', 'created_at', 'data_json']);
    }
    
    fclose($out);
    exit;
}

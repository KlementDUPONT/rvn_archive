<?php
    require_once __DIR__.'/core/app.php';
    require_once __DIR__.'/core/class.php';

    require_login($pdo);
    require_2fa($pdo, true); // Bloquer l'accès si le 2FA n'est pas activé (API)

    $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

    if (!$id) { 
        echo json_encode(['error'=>'id missing']); exit;
    }
    $row = Database::selectOne('SELECT id,name,json_data,user_id,created_at FROM custom_templates WHERE id = ?', [$id]);
    if (!$row) {
        echo json_encode(['error'=>'template not found']); exit;
    }
    header('Content-Type: application/json; charset=utf-8');

    echo json_encode($row);

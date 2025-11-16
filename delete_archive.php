<?php
require_once __DIR__ . '/core/app.php';

require_login(null);
require_2fa(null);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
    $id = (int)$_POST['id'];
    Archive::delete(null, $id);
    header('Location: index.php?p=dashboard');
    exit;
}

echo json_encode(['error' => 'id missing']);
exit;

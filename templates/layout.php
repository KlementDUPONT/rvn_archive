<?php

// Inclusion des fichiers de base (si pas déjà inclus)
if (!defined('APP_LOADED')) {
    // Forcer l'encodage UTF-8
    mb_internal_encoding('UTF-8');
    mb_http_output('UTF-8');
    header('Content-Type: text/html; charset=UTF-8');
    
    require_once __DIR__ . '/../core/app.php';
    
    define('APP_LOADED', true);
}

// Variables par défaut
$pageTitle = $pageTitle ?? 'ᴿⱽᴺ Archive';
$requireAuth = $requireAuth ?? false;
$require2FA = $require2FA ?? false;
$bodyClass = $bodyClass ?? '';
$has_2fa = false;
$user = null;

// Vérification de l'authentification si nécessaire
if ($requireAuth) {
    require_login(null);
    $user = current_user(null);
    
    // Vérifier si le 2FA est activé (les admins sont exemptés)
    $has_2fa = ($user['role'] === 'admin') || (!empty($user['has_2fa']) && $user['has_2fa'] === true);
    
    // Vérification du 2FA si nécessaire
    if ($require2FA) {
        require_2fa(null);
    }
}
?>
<!doctype html>
<html lang="fr" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
    <link href="assets/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/css/app.css">
    <link href="assets/css/prism-tomorrow.min.css" rel="stylesheet">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📦</text></svg>">
    <link rel="shortcut icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📦</text></svg>">
</head>
<body<?= $user ? ' data-user-role="' . htmlspecialchars($user['role'], ENT_QUOTES, 'UTF-8') . '"' : '' ?><?= $bodyClass ? ' class="' . htmlspecialchars($bodyClass, ENT_QUOTES, 'UTF-8') . '"' : '' ?>>
    <div class="d-flex flex-column min-vh-100">
        <?php if ($requireAuth && $user): ?>
            <?php include __DIR__ . '/header.php'; ?>
        <?php endif; ?>
        
        <main class="flex-grow-1 d-flex">
            <?php if (isset($pageContent)): ?>
                <?= $pageContent ?>
            <?php endif; ?>
        </main>
        
        <?php include __DIR__ . '/footer.php'; ?>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/components/prism-core.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/prism/1.29.0/plugins/autoloader/prism-autoloader.min.js"></script>
    <script src="assets/js/app.js"></script>
</body>
</html>

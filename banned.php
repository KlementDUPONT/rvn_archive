<?php
// banned.php
// Page affichée quand un compte est banni
require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/auth.php';

// Si l'utilisateur n'est pas connecté, rediriger vers la page de connexion
if (!is_logged_in()) {
    header('Location: index.php');
    exit;
}

// Vérifier si l'utilisateur est vraiment banni
$user = current_user($pdo);
if ($user && (empty($user['banned']) || $user['banned'] == 0)) {
    // L'utilisateur n'est pas banni, vérifier le 2FA (sauf pour les admins)
    // Les admins sont exemptés de la vérification 2FA
    if ($user['role'] !== 'admin') {
        $has_2fa = (!empty($user['require_2fa']) && $user['require_2fa'] == 1 && !empty($user['totp_secret']));
        if (!$has_2fa) {
            // L'utilisateur n'a pas le 2FA activé, rediriger vers 2fa_required.php
            header('Location: 2fa_required.php');
            exit;
        }
    }
    // L'utilisateur est débanni et a le 2FA (ou est admin), rediriger vers le dashboard
    header('Location: index.php?p=dashboard');
    exit;
}

// Détruire la session et les tokens
session_destroy();
if (isset($_COOKIE['remember_me_token'])) {
    if (!isset($GLOBALS['pdo'])) {
        require_once __DIR__ . '/core/db.php';
    }
    require_once __DIR__ . '/core/auth.php';
    delete_remember_me_token($GLOBALS['pdo'], $_COOKIE['remember_me_token']);
}

?>
<!doctype html>
<html lang="fr" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Compte banni — ᴿⱽᴺ Archive</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="assets/css/app.css">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📦</text></svg>">
    <style>
        body {
            overflow: hidden;
        }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center vh-100 bg-dark">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-6 col-md-8">
                <div class="card p-4 shadow-lg text-center">
                    <div class="mb-4">
                        <i class="bi bi-ban" style="font-size: 5rem; color: #dc3545;"></i>
                    </div>
                    <h2 class="mb-3">Compte banni</h2>
                    <p class="text-muted mb-4">
                        Votre compte a été banni par un administrateur.</br>Vous n'avez plus accès à cette application.
                    </p>
                    <p class="text-muted small mb-4">
                        Si vous pensez qu'il s'agit d'une erreur, veuillez contacter un <a href="mailto:rvn_admin@klemserv.site">administrateur</a>.
                    </p>
                    <div class="d-grid gap-2">
                        <a href="index.php" class="btn btn-outline-secondary">
                            <i class="bi bi-box-arrow-right"></i> Retour à la page de connexion
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>


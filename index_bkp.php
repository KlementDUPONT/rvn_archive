<?php
require_once __DIR__.'/core/db.php';
require_once __DIR__.'/core/app.php';
if (is_logged_in()) header('Location: dashboard.php');

// Annuler la vérification 2FA
if (isset($_GET['cancel']) && Session::hasPending2FA()) {
    Session::clearPendingAuth();
    header('Location: index.php');
    exit;
}

$err='';
$show2FA = Session::hasPending2FA();

if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (isset($_POST['totp_code'])) {
        // Vérification du code 2FA
        $code = $_POST['totp_code'] ?? '';
        $verifyResult = verify_2fa($pdo, $code);
        if ($verifyResult === true) {
            header('Location: dashboard.php');
            exit;
        } elseif ($verifyResult === 'BANNED') {
            // Rediriger vers la page de bannissement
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
        $loginResult = login($pdo, $u, $p, $rememberMe);
        if ($loginResult === true) {
            header('Location: dashboard.php');
            exit;
        } elseif ($loginResult === '2FA_REQUIRED') {
            $show2FA = true;
        } elseif ($loginResult === 'BANNED') {
            // Rediriger vers la page de bannissement
            header('Location: banned.php');
            exit;
        } else {
            $err='Identifiants incorrects.';
        }
    }
}
?><!doctype html>
<html lang="fr" data-bs-theme="dark">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ᴿⱽᴺ Archive — Connexion</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="assets/css/app.css">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📦</text></svg>">
</head>
<body class="d-flex align-items-center justify-content-center vh-100 bg-dark">
<div class="container">
  <div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
      <div class="card p-4 shadow-lg">
        <h3 class="mb-2">ᴿⱽᴺ Archive</h3>
        <p class="text-muted small">Administration sécurisée — accès réservé</p>
        <?php if(isset($_GET['banned'])): ?>
          <div class="alert alert-danger">
            <strong>Accès refusé</strong><br>
            <small>Votre compte a été banni ou supprimé. Contactez un administrateur pour plus d'informations.</small>
          </div>
        <?php endif; ?>
        <?php if($err): ?><div class="alert alert-danger"><?=htmlspecialchars($err)?></div><?php endif; ?>
        
        <?php if($show2FA): ?>
          <form method="post" class="mt-3">
            <div class="alert alert-info">
              <strong>Vérification 2FA requise</strong><br>
              <small>Entrez le code à 6 chiffres de votre application d'authentification</small>
            </div>
            <div class="mb-3">
              <input name="totp_code" class="form-control text-center" placeholder="000000" maxlength="6" pattern="[0-9]{6}" required autofocus style="font-size: 1.5rem; letter-spacing: 0.5rem;">
            </div>
            <div class="d-flex justify-content-between align-items-center">
              <button class="btn btn-primary">Vérifier</button>
              <a class="btn btn-outline-secondary btn-sm" href="?cancel=1">Annuler</a>
            </div>
          </form>
        <?php else: ?>
          <form method="post" class="mt-3">
            <div class="mb-2"><input name="username" class="form-control" placeholder="Nom d'utilisateur" required autofocus></div>
            <div class="mb-2"><input name="password" type="password" class="form-control" placeholder="Mot de passe" required></div>
            <div class="mb-3 form-check">
              <input type="checkbox" class="form-check-input" name="remember_me" id="remember_me">
              <label class="form-check-label" for="remember_me">Rester connecté</label>
            </div>
            <div class="d-flex justify-content-between align-items-center">
              <button class="btn btn-primary">Se connecter</button>
              <a class="small text-muted" href="#">Contact admin</a>
            </div>
          </form>
        <?php endif; ?>
      </div>
      <p class="text-center text-muted mt-2 small">Veuillez modifier votre mot de passe lors de votre première connexion et activer l'authentification à deux facteurs (2FA) sur votre compte.</p>
    </div>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>


<?php
// profile.php
// Page de gestion du profil utilisateur
require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/auth.php';
require_once __DIR__ . '/includes/helpers.php';

// Vérifier la connexion
if (!is_logged_in()) {
    header('Location: index.php');
    exit;
}

$user = current_user($pdo);

// Vérifier que l'utilisateur existe
if (!$user) {
    header('Location: index.php');
    exit;
}

// Vérifier que l'utilisateur n'est pas banni
if (isset($user['banned']) && $user['banned'] == 1) {
    header('Location: banned.php');
    exit;
}

// Vérifier si le 2FA est activé (les admins sont exemptés)
$has_2fa = ($user['role'] === 'admin') || (!empty($user['has_2fa']) && $user['has_2fa'] === true);

$msg = '';
$err = '';

// -----------------------
// Actions handling (POST requests)
// -----------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Vérifier que l'utilisateur existe toujours
    if (!$user || !isset($user['id'])) {
        header('Location: index.php');
        exit;
    }
    
    // Vérifier que l'utilisateur n'est pas banni
    $st = $pdo->prepare('SELECT banned FROM users WHERE id = ?');
    $st->execute([$user['id']]);
    $checkUser = $st->fetch();
    if (!$checkUser || $checkUser['banned'] == 1) {
        header('Location: banned.php');
        exit;
    }
    
    // Self change password (from profile page)
    if (isset($_POST['change_my_password'])) {
        $old = $_POST['old_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $new2 = $_POST['new_password2'] ?? '';
        $st = $pdo->prepare('SELECT password FROM users WHERE id = ?'); $st->execute([$user['id']]); $row = $st->fetch();
        if (!password_verify($old, $row['password'])) {
            $err = "Ancien mot de passe incorrect.";
        } elseif ($new !== $new2) {
            $err = "Les nouveaux mots de passe ne correspondent pas.";
        } elseif (strlen($new) < 8) {
            $err = "Le mot de passe doit faire au moins 8 caractères.";
        } else {
            $h = password_hash($new, PASSWORD_BCRYPT);
            $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$h, $user['id']]);
            audit_log($pdo, $user['id'], $user['id'], 'change_password_self', "User changed own password");
            $msg = "Mot de passe mis à jour.";
        }
    }

    // 2FA: initiate setup (generate secret) for current user
    if (isset($_POST['init_2fa'])) {
        $uid = (int)$_POST['user_id'];
        // Vérifier que l'utilisateur modifie son propre compte
        if ($uid != $user['id']) {
            $err = 'Accès refusé. Vous ne pouvez générer le secret 2FA que pour votre propre compte.';
        } else {
            $secret = base32_random_secret(20);
            $pdo->prepare('UPDATE users SET totp_secret = ? WHERE id = ?')->execute([$secret, $uid]);
            audit_log($pdo, $user['id'], $uid, 'init_2fa', "Initialized 2FA secret");
            $msg = "Secret 2FA généré pour l'utilisateur.";
        }
    }

    // 2FA: verify & enable for current user
    if (isset($_POST['enable_2fa'])) {
        $uid = (int)$_POST['user_id'];
        // Vérifier que l'utilisateur active le 2FA pour son propre compte
        if ($uid != $user['id']) {
            $err = 'Accès refusé. Vous ne pouvez activer le 2FA que pour votre propre compte.';
        } else {
            $code = trim($_POST['totp_code'] ?? '');
            $st = $pdo->prepare('SELECT totp_secret FROM users WHERE id = ?'); $st->execute([$uid]); $r = $st->fetch();
            if (!$r || empty($r['totp_secret'])) { $err = 'Aucun secret 2FA trouvé. Génère d\'abord le secret.'; }
            else {
                if (verify_totp($r['totp_secret'], $code, 1)) {
                    $pdo->prepare('UPDATE users SET require_2fa = 1 WHERE id = ?')->execute([$uid]);
                    audit_log($pdo, $user['id'], $uid, 'enable_2fa', "Enabled 2FA");
                    $msg = "2FA activé pour l'utilisateur.";
                } else { $err = 'Code TOTP invalide.'; }
            }
        }
    }

    // 2FA: disable for current user
    if (isset($_POST['disable_2fa'])) {
        $uid = (int)$_POST['user_id'];
        // Vérifier que l'utilisateur désactive le 2FA pour son propre compte
        if ($uid != $user['id']) {
            $err = 'Accès refusé. Vous ne pouvez désactiver que votre propre 2FA.';
        } else {
            $pdo->prepare('UPDATE users SET require_2fa = 0, totp_secret = NULL WHERE id = ?')->execute([$uid]);
            audit_log($pdo, $user['id'], $uid, 'disable_2fa', "Disabled 2FA");
            $msg = "2FA désactivé pour l'utilisateur.";
        }
    }
}

// Récupérer les informations de l'utilisateur pour le 2FA
$me = $pdo->prepare('SELECT id, username, totp_secret, require_2fa, role, created_at FROM users WHERE id = ?');
$me->execute([$user['id']]); 
$me = $me->fetch();

?>
<!doctype html>
<html lang="fr" data-bs-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Mon profil — ᴿⱽᴺ Archive</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
  <link rel="stylesheet" href="assets/css/app.css">
  <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📦</text></svg>">
  <style>
    .pw-strength { height:8px; border-radius:6px; background: rgba(255,255,255,0.06); overflow:hidden; }
    .pw-bar { height:100%; transition: width .18s ease; }
    .pw-0{ width:0%; background:#ff4d4f; }
    .pw-1{ width:33%; background:#ff7a45; }
    .pw-2{ width:66%; background:#ffd666; }
    .pw-3{ width:100%; background:#73d13d; }
    .tiny { font-size:0.85rem; color: #9aa0a6; }
    .qr { width:120px; height:120px; display:inline-block; border-radius:8px; overflow:hidden; }
    .qr img { max-width: 100%; height: auto; }
    @media (max-width: 576px) {
      .card { padding: 1rem !important; }
      .qr { width: 100px; height: 100px; }
    }
  </style>
</head>
<body>
<?php if (!$has_2fa): ?>
<?php echo render_2fa_required_overlay(true); ?>
<?php endif; ?>
<?php include __DIR__.'/templates/topbar.php'; ?>

<div class="container py-4">
  <div class="row justify-content-center">
    <div class="col-12 col-lg-8 col-xl-6">
      <?php if($msg): ?><div class="alert alert-success"><?=htmlspecialchars($msg)?></div><?php endif; ?>
      <?php if($err): ?><div class="alert alert-danger"><?=htmlspecialchars($err)?></div><?php endif; ?>
      
      <div class="card p-4 mb-3">
        <h4 class="mb-4"><i class="bi bi-person-circle"></i> Mon profil</h4>
        
        <div class="mb-4">
          <h6>Informations du compte</h6>
          <div class="mb-2">
            <span class="text-muted small">Nom d'utilisateur :</span>
            <strong><?=htmlspecialchars($me['username'])?></strong>
          </div>
          <div class="mb-2">
            <span class="text-muted small">Rôle :</span>
            <span class="badge bg-<?=$me['role'] === 'admin' ? 'primary' : 'secondary'?>"><?=htmlspecialchars($me['role'])?></span>
          </div>
          <div class="mb-2">
            <span class="text-muted small">Compte créé le :</span>
            <?=htmlspecialchars($me['created_at'])?>
          </div>
          <div class="mb-2">
            <span class="text-muted small">Statut 2FA :</span>
            <?php if($me['require_2fa']): ?>
              <span class="badge bg-success">Activé</span>
            <?php else: ?>
              <span class="badge bg-warning">Non activé</span>
            <?php endif; ?>
          </div>
        </div>

        <hr>
        <h6>Changer mon mot de passe</h6>
        <form method="post" class="mb-4">
          <input type="hidden" name="change_my_password" value="1">
          <div class="mb-2"><input name="old_password" type="password" class="form-control" placeholder="Ancien mot de passe" required></div>
          <div class="mb-2"><input id="mypw" name="new_password" type="password" class="form-control" placeholder="Nouveau mot de passe" required oninput="scorePassword(this.value,'mypw-strength')"></div>
          <div class="pw-strength mt-1"><div id="mypw-strength" class="pw-bar pw-0"></div></div>
          <div class="mb-2"><input name="new_password2" type="password" class="form-control" placeholder="Confirmer le nouveau mot de passe" required></div>
          <button class="btn btn-success">Changer mon mot de passe</button>
        </form>

        <hr>
        <h6>Configurer 2FA</h6>
        <?php if(empty($me['totp_secret'])): ?>
          <form method="post" class="d-inline">
            <input type="hidden" name="user_id" value="<?=htmlspecialchars($user['id'])?>">
            <button class="btn btn-outline-secondary btn-sm" name="init_2fa">Générer secret 2FA</button>
          </form>
          <div class="tiny mt-2">Génère un secret que tu pourras scanner depuis une app Authenticator.</div>
        <?php else: ?>
          <?php $otpauth = otpauth_url($me['username'], $me['totp_secret']); $qr = qr_image_url($otpauth); ?>
          <div class="d-flex flex-column flex-sm-row gap-3 align-items-start align-items-sm-center">
            <div class="qr flex-shrink-0"><img src="<?=htmlspecialchars($qr)?>" alt="QR" class="img-fluid"></div>
            <div class="flex-grow-1">
              <div class="tiny mb-2">Secret 2FA : <code><?=htmlspecialchars($me['totp_secret'])?></code></div>
              <?php if(!$me['require_2fa']): ?>
                <form method="post" class="mt-2">
                  <input type="hidden" name="user_id" value="<?=htmlspecialchars($user['id'])?>">
                  <div class="mb-2"><input name="totp_code" class="form-control form-control-sm" placeholder="Code TOTP (6 chiffres)" required></div>
                  <button class="btn btn-success btn-sm" name="enable_2fa">Activer 2FA</button>
                </form>
              <?php else: ?>
                <form method="post" class="mt-2">
                  <input type="hidden" name="user_id" value="<?=htmlspecialchars($user['id'])?>">
                  <button class="btn btn-danger btn-sm" name="disable_2fa" onclick="return confirm('Désactiver 2FA ?')">Désactiver 2FA</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>

      </div>
      
      <div class="text-center">
        <a href="index.php?p=dashboard" class="btn btn-outline-secondary">
          <i class="bi bi-arrow-left"></i> Retour au dashboard
        </a>
        <?php if($user['role'] === 'admin'): ?>
          <a href="admin_panel.php" class="btn btn-outline-primary">
            <i class="bi bi-gear"></i> Panneau d'administration
          </a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Simple password strength estimator (no external lib)
function scorePassword(pw, id) {
    let score = 0;
    if (pw.length >= 8) score++;
    if (pw.length >= 12) score++;
    if (/[a-z]/.test(pw) && /[A-Z]/.test(pw)) score++;
    if (/[0-9]/.test(pw)) score++;
    if (/[^a-zA-Z0-9]/.test(pw)) score++;
    const bar = document.getElementById(id);
    if (bar) {
        bar.className = 'pw-bar pw-' + Math.min(score, 3);
    }
}
</script>
</body>
</html>


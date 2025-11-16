<?php
// admin_panel.php
// Admin panel complet : gestion utilisateurs, 2FA TOTP, changement mot de passe personnel, audit log.
// Require admin

// Activer l'affichage des erreurs pour le debug (à désactiver en production)
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);

// Gestionnaire d'erreurs global
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    error_log("PHP Error [$errno]: $errstr in $errfile on line $errline");
    if (ini_get('display_errors')) {
        echo "<div style='background: #f8d7da; color: #721c24; padding: 15px; margin: 10px; border: 1px solid #f5c6cb; border-radius: 4px;'>";
        echo "<strong>Erreur PHP:</strong> $errstr<br>";
        echo "<small>Fichier: $errfile (ligne $errline)</small>";
        echo "</div>";
    }
    return false; // Laisser PHP gérer l'erreur normalement
});

// Gestionnaire d'exceptions non capturées
set_exception_handler(function($exception) {
    error_log("Uncaught exception: " . $exception->getMessage());
    error_log("Stack trace: " . $exception->getTraceAsString());
    if (ini_get('display_errors')) {
        echo "<div style='background: #f8d7da; color: #721c24; padding: 15px; margin: 10px; border: 1px solid #f5c6cb; border-radius: 4px;'>";
        echo "<strong>Exception non capturée:</strong> " . htmlspecialchars($exception->getMessage()) . "<br>";
        echo "<small>Fichier: " . $exception->getFile() . " (ligne " . $exception->getLine() . ")</small>";
        echo "</div>";
    }
});

try {
    require_once __DIR__.'/core/db.php';
    require_once __DIR__.'/core/auth.php';
    require_once __DIR__ . '/includes/helpers.php';
} catch (Exception $e) {
    error_log('Error loading core files: ' . $e->getMessage());
    error_log('Stack trace: ' . $e->getTraceAsString());
    die('Erreur lors du chargement des fichiers de base: ' . htmlspecialchars($e->getMessage()));
} catch (Error $e) {
    error_log('Fatal error loading core files: ' . $e->getMessage());
    error_log('Stack trace: ' . $e->getTraceAsString());
    die('Erreur fatale lors du chargement des fichiers de base: ' . htmlspecialchars($e->getMessage()));
}

// Récupérer $pdo depuis $GLOBALS si nécessaire
if (!isset($pdo) && isset($GLOBALS['pdo'])) {
    $pdo = $GLOBALS['pdo'];
}

// Vérifier que $pdo est défini
if (!isset($pdo) || !$pdo) {
    error_log('PDO not defined in admin_panel.php');
    die('Erreur de connexion à la base de données.');
}

// Vérifier la connexion
if (!is_logged_in()) {
    header('Location: index.php');
    exit;
}

try {
    $user = current_user($pdo);
} catch (Exception $e) {
    error_log('Error in current_user: ' . $e->getMessage());
    header('Location: index.php');
    exit;
}

// Vérifier que l'utilisateur existe
if (!$user) {
    error_log('User is null in admin_panel.php');
    header('Location: index.php');
    exit;
}

// Vérifier que l'utilisateur n'est pas banni
if (isset($user['banned']) && $user['banned'] == 1) {
    header('Location: banned.php');
    exit;
}

// Vérifier si l'utilisateur est admin - bloquer l'accès si ce n'est pas le cas
if (!isset($user['role']) || $user['role'] !== 'admin') {
    header('Location: index.php?p=dashboard');
    exit;
}
$is_admin = true; // On est sûr que c'est un admin maintenant

// Vérifier si le 2FA est activé (les admins sont exemptés)
$has_2fa = ($is_admin) || (!empty($user['has_2fa']) && $user['has_2fa'] === true);

// -----------------------
// Helper : ensure DB schema extensions (safe on first run)
// -----------------------
try {
    // Vérifier si la colonne totp_secret existe
    $cols = $pdo->query("SHOW COLUMNS FROM users LIKE 'totp_secret'")->fetch();
    if (!$cols) {
        $pdo->exec("ALTER TABLE users ADD COLUMN totp_secret VARCHAR(255) NULL");
    }
} catch (Exception $e) {
    // Ignorer l'erreur si la colonne existe déjà
}

try {
    // Vérifier si la colonne require_2fa existe
    $cols = $pdo->query("SHOW COLUMNS FROM users LIKE 'require_2fa'")->fetch();
    if (!$cols) {
        $pdo->exec("ALTER TABLE users ADD COLUMN require_2fa TINYINT(1) NOT NULL DEFAULT 0");
    }
} catch (Exception $e) {
    // Ignorer l'erreur si la colonne existe déjà
}

try {
    // Vérifier si la colonne banned existe
    $cols = $pdo->query("SHOW COLUMNS FROM users LIKE 'banned'")->fetch();
    if (!$cols) {
        $pdo->exec("ALTER TABLE users ADD COLUMN banned TINYINT(1) DEFAULT 0");
    }
} catch (Exception $e) {
    // Ignorer l'erreur si la colonne existe déjà
}

// Ensure audit_logs table exists
try {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS audit_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        actor_id INT NULL,
        action VARCHAR(255) NOT NULL,
        details TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Exception $e) {
    // Ignorer l'erreur si la table existe déjà
    error_log('Error creating audit_logs table: ' . $e->getMessage());
}

// Ensure custom_templates exist (in case)
try {
    $pdo->exec("
    CREATE TABLE IF NOT EXISTS custom_templates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        json_data LONGTEXT NOT NULL,
        user_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Exception $e) {
    // Ignorer l'erreur si la table existe déjà
    error_log('Error creating custom_templates table: ' . $e->getMessage());
}

// -----------------------
// Utilities : TOTP (simple implementation), audit logging
// -----------------------
// Les fonctions audit_log, base32_random_secret, otpauth_url, qr_image_url sont maintenant dans includes/helpers.php
// Les fonctions TOTP (base32_decode, hotp, totp_now, verify_totp) sont maintenant dans core/auth.php

// -----------------------
// Actions handling (POST requests)
// -----------------------
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Vérifier que l'utilisateur existe toujours
    if (!$user || !isset($user['id'])) {
        header('Location: index.php');
        exit;
    }
    // Vérifier que l'utilisateur n'est pas banni (vérification manuelle pour éviter les redirections)
    $st = $pdo->prepare('SELECT banned FROM users WHERE id = ?');
    $st->execute([$user['id']]);
    $checkUser = $st->fetch();
    if (!$checkUser || $checkUser['banned'] == 1) {
        header('Location: banned.php');
        exit;
    }
    
    // Create user
    if (isset($_POST['create_user'])) {
        $u = trim($_POST['username'] ?? '');
        $p = $_POST['password'] ?? '';
        $r = $_POST['role'] ?? 'user';
        if ($u === '' || $p === '') { $err = 'Nom utilisateur et mot de passe requis.'; }
        else {
            $h = password_hash($p, PASSWORD_BCRYPT);
            $stmt = $pdo->prepare('INSERT INTO users (username,password,role) VALUES (?,?,?)');
            $stmt->execute([$u,$h,$r]);
            $newId = $pdo->lastInsertId();
            audit_log($pdo, $user['id'], $newId, 'create_user', "Created user {$u} (role {$r})");
            $msg = "Utilisateur créé (ID {$newId}).";
        }
    }

    // Delete user
    if (isset($_POST['delete_user'])) {
        $id = (int)$_POST['delete_user'];
        // prevent deleting self
        if ($id == $user['id']) {
            $err = "Impossible de supprimer votre propre compte depuis cet écran.";
        } else {
            // fetch username for audit
            $n = $pdo->prepare('SELECT username FROM users WHERE id = ?');
            $n->execute([$id]); $row = $n->fetch();
            
            // Invalider tous les tokens "remember me" de l'utilisateur
            $pdo->prepare('DELETE FROM remember_me_tokens WHERE user_id = ?')->execute([$id]);
            
            $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$id]);
            audit_log($pdo, $user['id'], $id, 'delete_user', "Deleted user ".($row['username'] ?? $id));
            $msg = "Utilisateur supprimé.";
        }
    }

    // Ban user
    if (isset($_POST['ban_user'])) {
        $id = (int)$_POST['ban_user'];
        // prevent banning self
        if ($id == $user['id']) {
            $err = "Impossible de bannir votre propre compte.";
        } else {
            // fetch username for audit
            $n = $pdo->prepare('SELECT username FROM users WHERE id = ?');
            $n->execute([$id]); $row = $n->fetch();
            
            // Bannir l'utilisateur
            $pdo->prepare('UPDATE users SET banned = 1 WHERE id = ?')->execute([$id]);
            
            // Invalider tous les tokens "remember me" de l'utilisateur
            $pdo->prepare('DELETE FROM remember_me_tokens WHERE user_id = ?')->execute([$id]);
            
            audit_log($pdo, $user['id'], $id, 'ban_user', "Banned user ".($row['username'] ?? $id));
            $msg = "Utilisateur banni.";
        }
    }

    // Unban user
    if (isset($_POST['unban_user'])) {
        $id = (int)$_POST['unban_user'];
        // fetch username for audit
        $n = $pdo->prepare('SELECT username FROM users WHERE id = ?');
        $n->execute([$id]); $row = $n->fetch();
        
        // Débannir l'utilisateur
        $pdo->prepare('UPDATE users SET banned = 0 WHERE id = ?')->execute([$id]);
        
        audit_log($pdo, $user['id'], $id, 'unban_user', "Unbanned user ".($row['username'] ?? $id));
        $msg = "Utilisateur débanni.";
    }

    // Update user (username / role)
    if (isset($_POST['update_user'])) {
        $id = (int)$_POST['user_id'];
        $uname = trim($_POST['username_'.$id] ?? '');
        $role = $_POST['role_'.$id] ?? 'user';
        if ($uname === '') { $err = "Nom utilisateur vide."; }
        else {
            $pdo->prepare('UPDATE users SET username = ?, role = ? WHERE id = ?')->execute([$uname, $role, $id]);
            audit_log($pdo, $user['id'], $id, 'update_user', "Updated username/role to {$uname}/{$role}");
            $msg = "Utilisateur mis à jour.";
        }
    }

    // Change password for a user
    if (isset($_POST['change_password_user'])) {
        $id = (int)$_POST['user_id'];
        $new = $_POST['new_password_'.$id] ?? '';
        if (strlen($new) < 8) { $err = "Le mot de passe doit faire au moins 8 caractères."; }
        else {
            $h = password_hash($new, PASSWORD_BCRYPT);
            $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$h, $id]);
            audit_log($pdo, $user['id'], $id, 'change_password', "Changed password for user id {$id}");
            $msg = "Mot de passe mis à jour pour l'utilisateur.";
        }
    }

    // Self change password (from admin panel "Mon compte")
    if (isset($_POST['change_my_password'])) {
        $old = $_POST['old_password'] ?? '';
        $new = $_POST['new_password'] ?? '';
        $new2 = $_POST['new_password2'] ?? '';
        // fetch current hashed password
        $st = $pdo->prepare('SELECT password FROM users WHERE id = ?'); $st->execute([$user['id']]); $row = $st->fetch();
        if (!$row || !password_verify($old, $row['password'])) {
            $err = "Ancien mot de passe incorrect.";
        } elseif ($new !== $new2) {
            $err = "Les nouveaux mots de passe ne correspondent pas.";
        } elseif (strlen($new) < 8) {
            $err = "Le nouveau mot de passe doit contenir au moins 8 caractères.";
        } else {
            $h = password_hash($new, PASSWORD_BCRYPT);
            $pdo->prepare('UPDATE users SET password = ? WHERE id = ?')->execute([$h, $user['id']]);
            audit_log($pdo, $user['id'], $user['id'], 'change_password_self', "User changed own password");
            $msg = "Mot de passe mis à jour.";
        }
    }

    // 2FA: initiate setup (generate secret) for given user id
    if (isset($_POST['init_2fa'])) {
        $uid = (int)$_POST['user_id'];
        $secret = base32_random_secret(20);
        $pdo->prepare('UPDATE users SET totp_secret = ? WHERE id = ?')->execute([$secret, $uid]);
        audit_log($pdo, $user['id'], $uid, 'init_2fa', "Initialized 2FA secret");
        $msg = "Secret 2FA généré pour l'utilisateur.";
    }

    // 2FA: verify & enable for given user id
    if (isset($_POST['enable_2fa'])) {
        $uid = (int)$_POST['user_id'];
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

    // 2FA: disable
    if (isset($_POST['disable_2fa'])) {
        $uid = (int)$_POST['user_id'];
        $pdo->prepare('UPDATE users SET require_2fa = 0, totp_secret = NULL WHERE id = ?')->execute([$uid]);
        audit_log($pdo, $user['id'], $uid, 'disable_2fa', "Disabled 2FA");
        $msg = "2FA désactivé pour l'utilisateur.";
    }

    // Clear logs
    if (isset($_POST['clear_logs'])) {
        $pdo->exec('DELETE FROM audit_logs');
        audit_log($pdo, $user['id'], null, 'clear_logs', "Cleared audit logs");
        $msg = "Journal vidé.";
    }
}

// Fetch users list and audit logs (last 200)
try {
    $users = $pdo->query('SELECT id,username,role,created_at,totp_secret,require_2fa,banned FROM users ORDER BY id')->fetchAll();
} catch (PDOException $e) {
    $users = [];
    error_log('Error fetching users: ' . $e->getMessage());
}

try {
    $logs = $pdo->query('SELECT * FROM audit_logs ORDER BY created_at DESC LIMIT 200')->fetchAll();
} catch (PDOException $e) {
    $logs = [];
    error_log('Error fetching logs: ' . $e->getMessage());
}

?>
<!doctype html>
<html lang="fr" data-bs-theme="dark">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Admin — ᴿⱽᴺ Archive</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
  <link rel="stylesheet" href="assets/css/app.css">
</head>
<body data-current-user-id="<?=intval($user['id'])?>" data-user-role="<?=htmlspecialchars($user['role'])?>">
<?php if (!$has_2fa): ?>
<?php echo render_2fa_required_overlay(true); ?>
<?php endif; ?>
<?php include __DIR__.'/templates/topbar.php'; ?>

<div class="container py-4">
  <div class="row g-3">
    <div class="col-12 col-lg-4">
      <?php if($msg): ?><div class="alert alert-success"><?=htmlspecialchars($msg)?></div><?php endif; ?>
      <?php if($err): ?><div class="alert alert-danger"><?=htmlspecialchars($err)?></div><?php endif; ?>
      
      <div class="card p-3 mb-3">
        <h5>Créer un utilisateur</h5>
        <form method="post" class="mb-2">
          <input type="hidden" name="create_user" value="1">
          <div class="mb-2"><input name="username" class="form-control" placeholder="Nom utilisateur" required></div>
          <div class="mb-2">
            <input id="newpass" name="password" type="password" class="form-control" placeholder="Mot de passe" required oninput="scorePassword(this.value,'newpass-strength')">
            <div class="pw-strength mt-1"><div id="newpass-strength" class="pw-bar pw-0"></div></div>
            <div class="tiny">Force du mot de passe</div>
          </div>
          <div class="mb-2">
            <select name="role" class="form-select">
              <option value="user">user</option>
              <option value="admin">admin</option>
            </select>
          </div>
          <button class="btn btn-primary">Créer</button>
        </form>
      </div>
      
      <div class="card p-3 mb-3">

        <hr>
        <h6>Mon compte</h6>
        <form method="post" class="mb-2">
          <input type="hidden" name="change_my_password" value="1">
          <div class="mb-2 tiny">Connecté en tant que <strong><?=htmlspecialchars($user['username'])?></strong></div>
          <div class="mb-2"><input name="old_password" type="password" class="form-control" placeholder="Ancien mot de passe" required></div>
          <div class="mb-2"><input id="mypw" name="new_password" type="password" class="form-control" placeholder="Nouveau mot de passe" required oninput="scorePassword(this.value,'mypw-strength')"></div>
          <div class="pw-strength mt-1"><div id="mypw-strength" class="pw-bar pw-0"></div></div>
          <div class="mb-2"><input name="new_password2" type="password" class="form-control" placeholder="Confirmer le nouveau mot de passe" required></div>
          <button class="btn btn-success">Changer mon mot de passe</button>
        </form>

        <hr>
        <h6>Configurer 2FA (Mon compte)</h6>
        <?php
          // show current user's 2FA status and controls
          $me = $pdo->prepare('SELECT id, username, totp_secret, require_2fa FROM users WHERE id = ?');
          $me->execute([$user['id']]); $me = $me->fetch();
        ?>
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
              <div class="tiny">Secret 2FA : <code><?=htmlspecialchars($me['totp_secret'])?></code></div>
              <?php if(!$me['require_2fa']): ?>
                <form method="post" class="mt-2">
                  <input type="hidden" name="user_id" value="<?=htmlspecialchars($user['id'])?>">
                  <div class="mb-2"><input name="totp_code" class="form-control" placeholder="Code TOTP (6 chiffres)" required></div>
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

      <div class="card p-3">
        <h5>Journal d'audit (dernières actions)</h5>
        <small class="tiny">Les actions sensibles sont tracées ici.</small>
        <pre class="small"><?php foreach($logs as $l): ?>
[<?=htmlspecialchars($l['created_at'])?>] actor=<?=htmlspecialchars($l['actor_id'])?> user=<?=htmlspecialchars($l['user_id'])?> action=<?=htmlspecialchars($l['action'])?>
<?=htmlspecialchars($l['details'])?>

<?php endforeach; ?></pre>
      </div>
    </div>

    <div class="col-12 col-lg-8">
      <div class="card p-3 mb-3">
        <h5>Utilisateurs existants</h5>
        <div class="table-responsive">
          <form method="post" id="usersForm">
          <table class="table table-dark table-striped table-sm align-middle">
            <thead><tr><th>#</th><th>Nom</th><th>Rôle</th><th>2FA</th><th>Statut</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach($users as $u): ?>
              <tr>
                <td><?=htmlspecialchars($u['id'])?></td>
                <td>
                  <input type="text" name="username_<?=intval($u['id'])?>" value="<?=htmlspecialchars($u['username'])?>" class="form-control form-control-sm" data-original-username="<?=htmlspecialchars($u['username'])?>" data-user-id="<?=intval($u['id'])?>" oninput="checkUserChanges(<?=intval($u['id'])?>)">
                </td>
                <td>
                  <select name="role_<?=intval($u['id'])?>" class="form-select form-select-sm" data-original-role="<?=htmlspecialchars($u['role'])?>" data-user-id="<?=intval($u['id'])?>" onchange="checkUserChanges(<?=intval($u['id'])?>)">
                    <option value="user" <?= $u['role']==='user' ? 'selected':'' ?>>user</option>
                    <option value="admin" <?= $u['role']==='admin' ? 'selected':'' ?>>admin</option>
                  </select>
                </td>
                <td class="tiny text-center"><?= $u['require_2fa'] ? '✅' : '—' ?></td>
                <td class="tiny text-center">
                  <?php if(!empty($u['banned']) && $u['banned'] == 1): ?>
                    <span class="badge bg-danger">Banni</span>
                  <?php else: ?>
                    <span class="badge bg-success">Actif</span>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="d-flex flex-column flex-md-row gap-2 align-items-start justify-content-between">
                    <!-- change password for this user -->
                    <div style="max-width:100%; min-width:200px; flex-grow: 1;">
                      <div class="input-group input-group-sm">
                        <input name="new_password_<?=intval($u['id'])?>" placeholder="Nouveau mot de passe" class="form-control form-control-sm" type="password" data-user-id="<?=intval($u['id'])?>" oninput="scorePassword(this.value,'strength-<?=intval($u['id'])?>'); togglePasswordStrength(<?=intval($u['id'])?>, this.value); checkUserChanges(<?=intval($u['id'])?>);">
                        <button class="btn btn-sm btn-warning" name="change_password_user" value="1" onclick="document.getElementById('usersForm').action='';">OK</button>
                      </div>
                      <div class="pw-strength mt-1" id="pw-strength-<?=intval($u['id'])?>" style="display:none;"><div id="strength-<?=intval($u['id'])?>" class="pw-bar pw-0"></div></div>
                    </div>

                    <div class="d-flex gap-2 flex-wrap ms-auto">
                      <button class="btn btn-sm btn-outline-secondary save-btn-<?=intval($u['id'])?>" type="submit" name="update_user" value="1" formaction="?update=<?=intval($u['id'])?>" title="Sauvegarder" style="display:none;"><i class="bi bi-floppy"></i></button>

                      <?php if($u['id'] != $user['id']): ?>
                        <?php if(empty($u['banned']) || $u['banned'] == 0): ?>
                          <form method="post" style="display:inline" onsubmit="return confirm('Bannir cet utilisateur ? Il sera immédiatement déconnecté.');">
                            <button class="btn btn-sm btn-warning" name="ban_user" value="<?=intval($u['id'])?>" title="Bannir"><i class="bi bi-ban"></i></button>
                          </form>
                        <?php else: ?>
                          <form method="post" style="display:inline">
                            <button class="btn btn-sm btn-success" name="unban_user" value="<?=intval($u['id'])?>" title="Débannir"><i class="bi bi-check-circle"></i></button>
                          </form>
                        <?php endif; ?>
                        <button class="btn btn-sm btn-danger" name="delete_user" value="<?=intval($u['id'])?>" onclick="return confirm('Supprimer utilisateur ?')" title="Supprimer"><i class="bi bi-trash"></i></button>
                      <?php endif; ?>
                    </div>
                  </div>

                  <!-- 2FA controls per-user -->
                  <div class="mt-2 tiny d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-2" data-user-id="<?=intval($u['id'])?>" data-2fa-secret-block>
                    <div>
                      <?php if(empty($u['totp_secret'])): ?>
                        <form method="post" style="display:inline">
                          <input type="hidden" name="user_id" value="<?=intval($u['id'])?>">
                          <button class="btn btn-sm btn-outline-secondary" name="init_2fa">Générer 2FA</button>
                        </form>
                      <?php else: ?>
                        <span class="d-block d-sm-inline">Secret : <code class="text-break"><?=htmlspecialchars($u['totp_secret'])?></code></span>
                      <?php endif; ?>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                      <?php if(!empty($u['totp_secret'])): ?>
                        <?php if($u['require_2fa']): ?>
                          <form method="post" style="display:inline">
                            <input type="hidden" name="user_id" value="<?=intval($u['id'])?>">
                            <button class="btn btn-sm btn-danger" name="disable_2fa" onclick="return confirm('Désactiver 2FA ?')">Désactiver</button>
                          </form>
                        <?php else: ?>
                          <form method="post" class="d-flex gap-2 flex-wrap" style="display:inline-flex;">
                            <input type="hidden" name="user_id" value="<?=intval($u['id'])?>">
                            <input name="totp_code" placeholder="TOTP" class="form-control form-control-sm" style="width:90px;">
                            <button class="btn btn-sm btn-success" name="enable_2fa">Activer</button>
                          </form>
                        <?php endif; ?>
                      <?php endif; ?>
                    </div>
                  </div>

                </td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
          </form>
        </div>
      </div>

      <div class="card p-3">
        <h5>Actions rapides</h5>
        <div class="d-flex flex-column flex-sm-row gap-2 flex-wrap">
          <a href="invite.php" class="btn btn-outline-primary">
            <i class="bi bi-envelope-paper"></i> Envoyer une invite
          </a>
          <a href="index.php?p=dashboard" class="btn btn-outline-secondary">
            <i class="bi bi-speedometer2"></i> Dashboard
          </a>
          <form method="post" onsubmit="return confirm('Supprimer tous les logs ?');" class="d-inline">
            <button type="submit" class="btn btn-outline-danger" name="clear_logs" value="1">
              <i class="bi bi-trash"></i> Vider journal
            </button>
          </form>
        </div>
        <div class="tiny mt-2">Attention : vider le journal supprime l'historique d'audit.</div>
      </div>
    </div> <!-- col-lg-8 -->
  </div> <!-- row -->
</div> <!-- container -->

<script>
// Masquer les secrets 2FA et boutons "Générer 2FA" qui ne sont pas liés à l'utilisateur connecté
document.addEventListener('DOMContentLoaded', function() {
    const currentUserId = parseInt(document.body.getAttribute('data-current-user-id'));
    if (!currentUserId) return;
    
    const secretBlocks = document.querySelectorAll('[data-2fa-secret-block]');
    secretBlocks.forEach(function(block) {
        const userId = parseInt(block.getAttribute('data-user-id'));
        if (userId !== currentUserId) {
            // Supprimer tous les blocs 2FA qui ne sont pas pour l'utilisateur connecté
            block.remove();
        }
    });
    
    // Masquer le bouton Profile si l'utilisateur est admin
    const userRole = document.body.getAttribute('data-user-role');
    if (userRole === 'admin') {
        const profileButton = document.getElementById('openProfileModal');
        if (profileButton) {
            profileButton.remove();
        }
    }
});

// Simple password strength estimator (no external lib)
function scorePassword(pw, id) {
    let score = 0;
    if (!pw) score = 0;
    if (pw.length >= 8) score++;
    if (pw.length >= 12) score++;
    if (/[A-Z]/.test(pw) && /[a-z]/.test(pw)) score++;
    if (/[0-9]/.test(pw)) score++;
    if (/[^A-Za-z0-9]/.test(pw)) score++;
    // normalize to 0..3
    if (score <= 1) score = 0;
    else if (score <= 3) score = 1;
    else if (score == 4) score = 2;
    else score = 3;
    const el = document.getElementById(id);
    if (!el) return;
    el.className = 'pw-bar pw-' + score;
}

// Toggle password strength bar visibility
function togglePasswordStrength(userId, passwordValue) {
    const strengthBar = document.getElementById(`pw-strength-${userId}`);
    if (strengthBar) {
        if (passwordValue && passwordValue.trim().length > 0) {
            strengthBar.style.display = '';
        } else {
            strengthBar.style.display = 'none';
        }
    }
}

// Check if user data has been modified and show/hide save button
function checkUserChanges(userId) {
    const usernameInput = document.querySelector(`input[name="username_${userId}"]`);
    const roleSelect = document.querySelector(`select[name="role_${userId}"]`);
    const passwordInput = document.querySelector(`input[name="new_password_${userId}"]`);
    const saveBtn = document.querySelector(`.save-btn-${userId}`);
    
    if (!usernameInput || !roleSelect || !saveBtn) return;
    
    const originalUsername = usernameInput.getAttribute('data-original-username');
    const originalRole = roleSelect.getAttribute('data-original-role');
    const currentUsername = usernameInput.value.trim();
    const currentRole = roleSelect.value;
    const hasPassword = passwordInput && passwordInput.value.trim().length > 0;
    
    // Show button if username, role, or password has changed
    const hasChanges = (currentUsername !== originalUsername) || 
                       (currentRole !== originalRole) || 
                       hasPassword;
    
    if (hasChanges) {
        saveBtn.style.display = '';
    } else {
        saveBtn.style.display = 'none';
    }
}

document.addEventListener('DOMContentLoaded', function(){
    // Attach event listener for users table update buttons - ensure form submits with update_user param and user_id
    document.querySelectorAll('button[name="update_user"]').forEach(btn => {
        btn.addEventListener('click', function(e){
            e.preventDefault();
            const tr = this.closest('tr');
            const uid = tr.querySelector('td:first-child').textContent.trim();
            // Prepare a form to submit update_user for that uid
            const form = document.createElement('form');
            form.method = 'post';
            form.style.display='none';
            const inUid = document.createElement('input'); inUid.name='user_id'; inUid.value = uid; form.appendChild(inUid);
            const inUpdate = document.createElement('input'); inUpdate.name='update_user'; inUpdate.value = '1'; form.appendChild(inUpdate);
            // copy username and role inputs
            const uname = tr.querySelector('input[name="username_'+uid+'"]');
            const role = tr.querySelector('select[name="role_'+uid+'"]');
            if (uname) { let i=document.createElement('input'); i.name='username_'+uid; i.value=uname.value; form.appendChild(i); }
            if (role) { let i=document.createElement('input'); i.name='role_'+uid; i.value=role.value; form.appendChild(i); }
            document.body.appendChild(form); form.submit();
        });
    });

    // change-password buttons for user rows: attach handler to submit change_password_user with the user id
    document.querySelectorAll('button[name="change_password_user"]').forEach(btn => {
        btn.addEventListener('click', function(e){
            e.preventDefault();
            const tr = this.closest('tr');
            const uid = tr.querySelector('td:first-child').textContent.trim();
            const passInput = tr.querySelector('input[name="new_password_'+uid+'"]');
            if (!passInput || passInput.value.length < 8) { alert('Mot de passe min 8 caractères'); return; }
            // submit via form
            const form = document.createElement('form'); form.method='post'; form.style.display='none';
            form.appendChild(Object.assign(document.createElement('input'), {name:'user_id', value:uid}));
            form.appendChild(Object.assign(document.createElement('input'), {name:'change_password_user', value:1}));
            form.appendChild(Object.assign(document.createElement('input'), {name:'new_password_'+uid, value:passInput.value}));
            document.body.appendChild(form); form.submit();
        });
    });

    // init scoring on existing inputs
    document.querySelectorAll('input[type="password"]').forEach(inp => {
        inp.addEventListener('input', function(){
            const id = this.getAttribute('oninput');
            // handled inline by oninput attribute where used
        });
    });
});
</script>

</body>
</html>
<?php
// register.php
// Page d'inscription via lien d'invitation
require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/auth.php';
require_once __DIR__ . '/includes/helpers.php';

// Si déjà connecté, rediriger vers le dashboard
if (is_logged_in()) {
    header('Location: index.php?p=dashboard');
    exit;
}

$err = '';
$token = $_GET['token'] ?? '';

// Vérifier et nettoyer le token d'invitation
$invitation = null;
if ($token) {
    // Nettoyer et valider le token
    $token = sanitize_invitation_token($token);
    if (!$token) {
        $err = "Lien d'invitation invalide.";
        $token = '';
    } else {
        // Vérifier le token d'invitation (usage unique : used_at IS NULL)
        $stmt = $pdo->prepare(
            "SELECT * FROM invitations 
             WHERE token = ? AND expires_at > NOW() AND used_at IS NULL"
        );
        $stmt->execute([$token]);
        $invitation = $stmt->fetch();
        
        if (!$invitation) {
            $err = "Lien d'invitation invalide, expiré ou déjà utilisé.";
            $token = ''; // Réinitialiser pour ne pas afficher le formulaire
        }
    }
}

// Traitement du formulaire d'inscription
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $token = $_POST['token'] ?? '';
    $username_raw = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $password2 = $_POST['password2'] ?? '';
    
    // Nettoyer et valider le token
    $token = sanitize_invitation_token($token);
    if (!$token) {
        $err = "Lien d'invitation invalide.";
    } else {
        // Vérifier à nouveau le token (usage unique : used_at IS NULL)
        $stmt = $pdo->prepare(
            "SELECT * FROM invitations 
             WHERE token = ? AND expires_at > NOW() AND used_at IS NULL"
        );
        $stmt->execute([$token]);
        $invitation = $stmt->fetch();
        
        if (!$invitation) {
            $err = "Lien d'invitation invalide, expiré ou déjà utilisé.";
        } else {
            // Ajouter automatiquement le préfixe "rvn_" si absent
            $username_raw = trim($username_raw);
            if (strpos($username_raw, 'rvn_') !== 0) {
                $username_raw = 'rvn_' . $username_raw;
            }
            
            // Nettoyer et valider le nom d'utilisateur
            $username = sanitize_username($username_raw);
            if (!$username) {
                $err = "Le nom d'utilisateur doit contenir uniquement des lettres, chiffres, underscores et tirets (minimum 3 caractères après 'rvn_').";
            } else {
                // Nettoyer et valider les mots de passe
                $password = sanitize_password($password);
                $password2 = sanitize_password($password2);
                
                if (!$password) {
                    $err = "Le mot de passe doit contenir entre 8 et 255 caractères.";
                } elseif ($password !== $password2) {
                    $err = "Les mots de passe ne correspondent pas.";
                } else {
                    // Vérifier si le nom d'utilisateur existe déjà
                    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
                    $stmt->execute([$username]);
                    if ($stmt->fetch()) {
                        $err = "Ce nom d'utilisateur est déjà pris.";
                    } else {
                        // Créer l'utilisateur
                        $hash = password_hash($password, PASSWORD_BCRYPT);
                        $stmt = $pdo->prepare(
                            'INSERT INTO users (username, password, role) VALUES (?, ?, ?)'
                        );
                        $stmt->execute([$username, $hash, 'user']);
                        $newUserId = $pdo->lastInsertId();
                        
                        // Marquer l'invitation comme utilisée (usage unique)
                        $stmt = $pdo->prepare(
                            'UPDATE invitations SET used_by = ?, used_at = NOW() WHERE token = ?'
                        );
                        $stmt->execute([$newUserId, $token]);
                        
                        // Connecter automatiquement l'utilisateur
                        Session::regenerateId(true);
                        Session::setUserId($newUserId);
                        
                        // Rediriger vers le dashboard
                        header('Location: index.php?p=dashboard');
                        exit;
                    }
                }
            }
        }
    }
}

?>
<!doctype html>
<html lang="fr" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Inscription — ᴿⱽᴺ Archive</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/app.css">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📦</text></svg>">
</head>
<body class="d-flex align-items-center justify-content-center vh-100 bg-dark">
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-4">
            <div class="card p-4 shadow-lg">
                <h3 class="mb-2">ᴿⱽᴺ Archive</h3>
                <p class="text-muted small">Créer un compte</p>
                
                <?php if ($err): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($err) ?></div>
                <?php endif; ?>
                
                <?php if (!$token || !$invitation): ?>
                    <div class="alert alert-warning">
                        <strong>Lien d'invitation requis</strong><br>
                        <small>Vous devez utiliser un lien d'invitation valide pour créer un compte.</small>
                    </div>
                    <a href="index.php" class="btn btn-outline-secondary">Retour à la connexion</a>
                <?php else: ?>
                    <form method="post" class="mt-3">
                        <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                        <input type="hidden" name="register" value="1">
                        
                        <div class="mb-3">
                            <label class="form-label">Nom d'utilisateur</label>
                            <div class="input-group">
                                <span class="input-group-text">rvn_</span>
                                <input name="username" class="form-control" placeholder="nom_utilisateur" required autofocus minlength="3" pattern="[a-zA-Z0-9_-]+" title="Lettres, chiffres, underscores et tirets uniquement">
                            </div>
                            <small class="text-muted">Le nom d'utilisateur doit commencer par "rvn_" et contenir uniquement des lettres, chiffres, underscores et tirets.</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Mot de passe</label>
                            <input name="password" type="password" class="form-control" placeholder="Mot de passe (min. 8 caractères)" required minlength="8">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Confirmer le mot de passe</label>
                            <input name="password2" type="password" class="form-control" placeholder="Confirmer le mot de passe" required minlength="8">
                        </div>
                        
                        <button type="submit" class="btn btn-primary w-100">Créer mon compte</button>
                    </form>
                    
                    <div class="mt-3 text-center">
                        <a href="index.php" class="small text-muted">Déjà un compte ? Se connecter</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>


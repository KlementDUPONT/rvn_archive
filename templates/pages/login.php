<div class="container d-flex align-items-center justify-content-center flex-grow-1 w-100">
    <div class="row justify-content-center w-100">
        <div class="col-md-8 col-lg-6">
            <div class="card p-4 shadow-lg">
                <h3 class="mb-2"><?= defined('APP_NAME') ? htmlspecialchars(APP_NAME) : 'ᴿⱽᴺ Archive' ?></h3>
                <p class="text-muted small"><?= defined('APP_DESCRIPTION') ? htmlspecialchars(APP_DESCRIPTION) : 'Administration sécurisée — accès réservé' ?></p>
                
                <?php if (isset($_GET['banned'])): ?>
                    <div class="alert alert-danger">
                        <strong>Accès refusé</strong><br>
                        <small>Votre compte a été banni ou supprimé. Contactez un administrateur pour plus d'informations.</small>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($err) && $err): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($err) ?></div>
                <?php endif; ?>

                <?php if (isset($show2FA) && $show2FA): ?>
                    <form method="post" class="mt-3">
                        <div class="alert alert-info">
                            <strong>Vérification 2FA requise</strong><br>
                            <small>Entrez le code à 6 chiffres de votre application d'authentification</small>
                        </div>
                        <div class="mb-3">
                            <input 
                                name="totp_code" 
                                class="form-control text-center" 
                                placeholder="000000" 
                                maxlength="6" 
                                pattern="[0-9]{6}" 
                                required 
                                autofocus 
                                style="font-size: 1.5rem; letter-spacing: 0.5rem;"
                            >
                        </div>
                        <div class="d-flex justify-content-between align-items-center">
                            <button class="btn btn-primary">Vérifier</button>
                            <a class="btn btn-outline-secondary btn-sm" href="?cancel=1">Annuler</a>
                        </div>
                    </form>
                <?php elseif (isset($show2FASetup) && $show2FASetup): ?>
                    <div class="alert alert-warning mt-3">
                        <strong><i class="bi bi-shield-exclamation"></i> Activation 2FA requise</strong><br>
                        <small>Vous devez activer l'authentification à deux facteurs avant de pouvoir accéder au site.</small>
                    </div>
                    <div id="2faSetupContent" class="mt-3">
                        <div class="text-center">
                            <div class="spinner-border text-warning" role="status">
                                <span class="visually-hidden">Chargement...</span>
                            </div>
                            <p class="mt-2">Chargement...</p>
                        </div>
                    </div>
                <?php else: ?>
                    <form method="post" class="mt-3">
                        <div class="mb-2">
                            <input 
                                name="username" 
                                class="form-control" 
                                placeholder="Nom d'utilisateur" 
                                required 
                                autofocus
                            >
                        </div>
                        <div class="mb-2">
                            <input 
                                name="password" 
                                type="password" 
                                class="form-control" 
                                placeholder="Mot de passe" 
                                required
                            >
                        </div>
                        <div class="mb-3 form-check">
                            <input 
                                type="checkbox" 
                                class="form-check-input" 
                                name="remember_me" 
                                id="remember_me"
                            >
                            <label class="form-check-label" for="remember_me">Rester connecté</label>
                        </div>
                        <div class="d-flex justify-content-between align-items-center">
                            <button class="btn btn-primary">Se connecter</button>
                            <a class="small text-muted" href="#">Contact admin</a>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
            <p class="text-center text-muted mt-2 small">
                Veuillez modifier votre mot de passe lors de votre première connexion et activer l'authentification à deux facteurs (2FA) sur votre compte.
            </p>
        </div>
    </div>
</div>

<?php if (isset($show2FASetup) && $show2FASetup): ?>
<?php
require_once __DIR__ . '/../../core/app.php';
$pendingUserId = Session::getPendingUserId();
?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    load2FASetupContent();
});

function load2FASetupContent() {
    const setupContent = document.getElementById('2faSetupContent');
    if (!setupContent) return;
    
    setupContent.innerHTML = '<div class="text-center"><div class="spinner-border text-warning" role="status"><span class="visually-hidden">Chargement...</span></div><p class="mt-2">Chargement...</p></div>';
    
    const scriptUrl = new URL('api/get_2fa_setup.php', window.location.href);
    fetch(scriptUrl.href + '?t=' + Date.now())
        .then(response => {
            if (!response.ok) {
                throw new Error('Erreur HTTP: ' + response.status);
            }
            return response.json();
        })
        .then(data => {
            if (data.error) {
                let errorHtml = '<div class="alert alert-danger">';
                if (data.error === 'Non authentifié') {
                    errorHtml += '<strong>Session expirée</strong><br>';
                    errorHtml += '<small>Veuillez vous reconnecter pour activer le 2FA.</small>';
                    errorHtml += '<div class="mt-3"><a href="index.php?p=login" class="btn btn-primary btn-sm">Se reconnecter</a></div>';
                } else {
                    errorHtml += data.error;
                }
                errorHtml += '</div>';
                setupContent.innerHTML = errorHtml;
                return;
            }
            
            let html = '';
            
            if (!data.has_secret) {
                html = '<div class="text-center mb-3">';
                html += '<i class="bi bi-shield-exclamation" style="font-size: 3rem; color: #ffc107;"></i>';
                html += '<p class="mt-3 mb-3">Vous devez d\'abord générer un secret 2FA.</p>';
                html += '</div>';
                html += '<div class="d-grid gap-2">';
                html += '<button class="btn btn-primary" onclick="generate2FASecret()">Générer le secret 2FA</button>';
                html += '</div>';
            } else {
                html = '<div class="text-center mb-3">';
                html += '<img src="' + data.qr_url + '" alt="QR Code" class="img-fluid mb-3" style="max-width: 200px;">';
                html += '<p class="small text-muted">Scannez ce QR code avec votre application d\'authentification (Google Authenticator, Authy, etc.)</p>';
                html += '<p class="small"><strong>Secret :</strong> <code>' + data.secret + '</code></p>';
                html += '</div>';
                html += '<form id="activate2FAForm" onsubmit="activate2FA(event)">';
                html += '<div class="mb-3">';
                html += '<label for="totp_code" class="form-label">Code TOTP (6 chiffres)</label>';
                html += '<input type="text" class="form-control text-center" id="totp_code" name="totp_code" placeholder="000000" maxlength="6" pattern="[0-9]{6}" required autocomplete="off" style="font-size: 1.2rem; letter-spacing: 0.3rem;">';
                html += '</div>';
                html += '<div class="alert alert-danger d-none" id="2faError"></div>';
                html += '<div class="d-grid gap-2">';
                html += '<button type="submit" class="btn btn-success">Activer le 2FA</button>';
                html += '</div>';
                html += '</form>';
            }
            
            // Ajouter le bouton Annuler après le contenu
            html += '<div class="mt-3 text-center">';
            html += '<a href="?cancel=1" class="btn btn-outline-secondary btn-sm">Annuler</a>';
            html += '</div>';
            
            setupContent.innerHTML = html;
        })
        .catch(error => {
            setupContent.innerHTML = '<div class="alert alert-danger">Erreur lors du chargement : ' + error.message + '</div>';
        });
}

function generate2FASecret() {
    const setupContent = document.getElementById('2faSetupContent');
    if (!setupContent) return;
    
    const pendingUserId = <?= intval($pendingUserId ?? 0) ?>;
    if (!pendingUserId || pendingUserId === 0) {
        setupContent.innerHTML = '<div class="alert alert-danger"><strong>Session expirée</strong><br><small>Veuillez vous reconnecter pour activer le 2FA.</small><div class="mt-3"><a href="index.php?p=login" class="btn btn-primary btn-sm">Se reconnecter</a></div></div>';
        return;
    }
    
    setupContent.innerHTML = '<div class="text-center"><div class="spinner-border text-warning" role="status"><span class="visually-hidden">Génération...</span></div><p class="mt-2">Génération du secret...</p></div>';
    
    fetch('api/profile_action.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'init_2fa=1&user_id=' + pendingUserId
    })
    .then(response => response.json())
    .then(data => {
        if (!data.success) {
            let errorHtml = '<div class="alert alert-danger">';
            if (data.message && (data.message.includes('Non authentifié') || data.message.includes('Accès refusé'))) {
                errorHtml += '<strong>Session expirée</strong><br>';
                errorHtml += '<small>Veuillez vous reconnecter pour activer le 2FA.</small>';
                errorHtml += '<div class="mt-3"><a href="index.php?p=login" class="btn btn-primary btn-sm">Se reconnecter</a></div>';
            } else {
                errorHtml += data.message || 'Erreur lors de la génération du secret';
            }
            errorHtml += '</div>';
            setupContent.innerHTML = errorHtml;
            return;
        }
        load2FASetupContent();
    })
    .catch(error => {
        setupContent.innerHTML = '<div class="alert alert-danger">Erreur : ' + error.message + '</div>';
    });
}

function activate2FA(event) {
    event.preventDefault();
    const form = event.target;
    const totpCode = document.getElementById('totp_code').value;
    const errorDiv = document.getElementById('2faError');
    const submitBtn = form.querySelector('button[type="submit"]');
    
    const pendingUserId = <?= intval($pendingUserId ?? 0) ?>;
    if (!pendingUserId || pendingUserId === 0) {
        if (errorDiv) {
            errorDiv.innerHTML = '<strong>Session expirée</strong><br><small>Veuillez vous reconnecter pour activer le 2FA.</small><div class="mt-3"><a href="index.php?p=login" class="btn btn-primary btn-sm">Se reconnecter</a></div>';
            errorDiv.classList.remove('d-none');
        }
        return;
    }
    
    if (errorDiv) errorDiv.classList.add('d-none');
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span> Vérification...';
    
    fetch('api/profile_action.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'enable_2fa=1&user_id=' + pendingUserId + '&totp_code=' + encodeURIComponent(totpCode)
    })
    .then(response => response.json())
    .then(data => {
        if (!data.success) {
            if (errorDiv) {
                errorDiv.textContent = data.message || 'Erreur lors de l\'activation du 2FA';
                errorDiv.classList.remove('d-none');
            }
            submitBtn.disabled = false;
            submitBtn.textContent = 'Activer le 2FA';
            return;
        }
        // Rediriger vers le dashboard après activation réussie
        window.location.href = 'index.php?p=dashboard';
    })
    .catch(error => {
        if (errorDiv) {
            errorDiv.textContent = 'Erreur : ' + error.message;
            errorDiv.classList.remove('d-none');
        }
        submitBtn.disabled = false;
        submitBtn.textContent = 'Activer le 2FA';
    });
}
</script>
<?php endif; ?>

<div class="container d-flex align-items-center justify-content-center flex-grow-1 w-100">
    <div class="row justify-content-center w-100">
        <div class="col-lg-6 col-md-8">
            <div class="card p-4 shadow-lg text-center">
                <div class="mb-4">
                    <i class="bi bi-shield-exclamation" style="font-size: 5rem; color: #ffc107;"></i>
                </div>
                <h2 class="mb-3">Authentification à deux facteurs requise</h2>
                <p class="text-muted mb-4">
                    Pour des raisons de sécurité, vous devez activer l'authentification à deux facteurs (2FA) pour accéder à cette application.
                </p>
                <p class="text-muted small mb-4">
                    Veuillez activer le 2FA pour continuer.
                </p>
                <div class="d-grid gap-2">
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#activate2FAModal">
                        <i class="bi bi-shield-check"></i> Activer le 2FA maintenant
                    </button>
                    <a href="index.php?p=logout" class="btn btn-outline-secondary">
                        <i class="bi bi-box-arrow-right"></i> Se déconnecter
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal pour activer le 2FA -->
<div class="modal fade" id="activate2FAModal" tabindex="-1" aria-labelledby="activate2FAModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="activate2FAModalLabel">
                    <i class="bi bi-shield-check text-warning"></i> Activer le 2FA
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="2faModalContent">
                <div class="text-center">
                    <div class="spinner-border text-warning" role="status">
                        <span class="visually-hidden">Chargement...</span>
                    </div>
                    <p class="mt-2">Chargement...</p>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Fonction pour charger le contenu 2FA
function load2FAContent() {
    const modalContent = document.getElementById('2faModalContent');
    modalContent.innerHTML = '<div class="text-center"><div class="spinner-border text-warning" role="status"><span class="visually-hidden">Chargement...</span></div><p class="mt-2">Chargement...</p></div>';
    
    // Charger le contenu 2FA
    // Construire l'URL de manière absolue
    const scriptUrl = new URL('api/get_2fa_setup.php', window.location.href);
    console.log('Fetching URL:', scriptUrl.href);
    fetch(scriptUrl.href + '?t=' + Date.now())
        .then(response => {
            if (!response.ok) {
                throw new Error('Erreur HTTP: ' + response.status + ' - URL: ' + response.url);
            }
            return response.json();
        })
        .then(data => {
            if (data.error) {
                modalContent.innerHTML = '<div class="alert alert-danger">' + data.error + '</div>';
                return;
            }
            
            let html = '';
            
            if (!data.has_secret) {
                // Pas de secret, proposer de le générer
                html = '<p class="mb-3">Vous devez d\'abord générer un secret 2FA.</p>';
                html += '<button class="btn btn-primary" onclick="generate2FASecret()">Générer le secret 2FA</button>';
            } else {
                // Afficher le QR code et le formulaire d'activation
                html = '<div class="text-center mb-3">';
                html += '<img src="' + data.qr_url + '" alt="QR Code" class="img-fluid mb-3" style="max-width: 200px;">';
                html += '<p class="small text-muted">Scannez ce QR code avec votre application d\'authentification (Google Authenticator, Authy, etc.)</p>';
                html += '<p class="small"><strong>Secret :</strong> <code>' + data.secret + '</code></p>';
                html += '</div>';
                html += '<form id="activate2FAForm" onsubmit="activate2FA(event)">';
                html += '<div class="mb-3">';
                html += '<label for="totp_code" class="form-label">Code TOTP (6 chiffres)</label>';
                html += '<input type="text" class="form-control" id="totp_code" name="totp_code" placeholder="000000" maxlength="6" pattern="[0-9]{6}" required autocomplete="off">';
                html += '</div>';
                html += '<div class="alert alert-danger d-none" id="2faError"></div>';
                html += '<div class="d-grid gap-2">';
                html += '<button type="submit" class="btn btn-success">Activer le 2FA</button>';
                html += '</div>';
                html += '</form>';
            }
            
            modalContent.innerHTML = html;
        })
        .catch(error => {
            modalContent.innerHTML = '<div class="alert alert-danger">Erreur lors du chargement : ' + error.message + '</div>';
        });
}

// Charger le contenu 2FA quand la modale s'ouvre
const activate2FAModal = document.getElementById('activate2FAModal');
if (activate2FAModal) {
    activate2FAModal.addEventListener('show.bs.modal', function() {
        load2FAContent();
    });
}

function generate2FASecret() {
    const modalContent = document.getElementById('2faModalContent');
    modalContent.innerHTML = '<div class="text-center"><div class="spinner-border text-warning" role="status"><span class="visually-hidden">Génération...</span></div><p class="mt-2">Génération du secret...</p></div>';
    
    fetch('api/profile_action.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'init_2fa=1&user_id=<?= intval($user['id'] ?? 0) ?>'
    })
    .then(response => response.json())
    .then(data => {
        if (!data.success) {
            modalContent.innerHTML = '<div class="alert alert-danger">' + (data.message || 'Erreur lors de la génération du secret') + '</div>';
            return;
        }
        
        // Recharger le contenu de la modale
        load2FAContent();
    })
    .catch(error => {
        modalContent.innerHTML = '<div class="alert alert-danger">Erreur : ' + error.message + '</div>';
    });
}

function activate2FA(event) {
    event.preventDefault();
    const form = event.target;
    const totpCode = document.getElementById('totp_code').value;
    const errorDiv = document.getElementById('2faError');
    const submitBtn = form.querySelector('button[type="submit"]');
    
    errorDiv.classList.add('d-none');
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status"></span> Vérification...';
    
    fetch('api/profile_action.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'enable_2fa=1&user_id=<?= intval($user['id'] ?? 0) ?>&totp_code=' + encodeURIComponent(totpCode)
    })
    .then(response => response.json())
    .then(data => {
        if (!data.success) {
            errorDiv.textContent = data.message || 'Erreur lors de l\'activation du 2FA';
            errorDiv.classList.remove('d-none');
            submitBtn.disabled = false;
            submitBtn.textContent = 'Activer le 2FA';
            return;
        }
        
        // Succès, rediriger vers le dashboard
        window.location.href = 'index.php?p=dashboard';
    })
    .catch(error => {
        errorDiv.textContent = 'Erreur : ' + error.message;
        errorDiv.classList.remove('d-none');
        submitBtn.disabled = false;
        submitBtn.textContent = 'Activer le 2FA';
    });
}
</script>


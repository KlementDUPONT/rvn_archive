<?php
// create_archive.php
// Page de création d'une nouvelle fiche (Formulaire + JSON + modèles personnalisés)
// Usage prévu : archivage interne de données consenties / données fictives (Option A)

require_once __DIR__ . '/core/app.php';

require_login(null);
require_2fa(null);
$user = current_user(null);

// Vérifier si le 2FA est activé (les admins sont exemptés)
$has_2fa = ($user['role'] === 'admin') || (!empty($user['has_2fa']) && $user['has_2fa'] === true);

// --- Charger les modèles personnalisés (si existants) ---
$templates = Archive::getCustomTemplates(null);

// --- Template universel par défaut (structure JSON) ---
$defaultTemplate = Archive::getDefaultTemplate();
$defaultJson = json_encode($defaultTemplate, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

// --- Traitement POST : enregistrement de la fiche ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['json_data'])) {
    $title = trim($_POST['title'] ?? 'Nouvelle fiche');
    $json_data = trim($_POST['json_data']);
    $encrypt = isset($_POST['encrypt']) && $_POST['encrypt'] === '1';

    // Utiliser Archive::create() qui gère la validation JSON et le chiffrement
    $archiveId = Archive::create(null, $title, $json_data, $user['id'], $encrypt);
    
    if ($archiveId === false) {
        $error = "JSON invalide : vérifie la syntaxe avant d'enregistrer.";
    } else {
        // Redirection vers le dashboard
        header('Location: index.php?p=dashboard');
        exit;
    }
}
?>
<!doctype html>
<html lang="fr" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <title>Nouvelle fiche — ᴿⱽᴺ Archive</title>
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
    <style>
        /* petites règles locales */
        .small-muted{ color: #9aa0a6; }
        .json-area{ font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, "Roboto Mono", monospace; font-size:0.85rem; }
        .chip { display:inline-block; padding:4px 8px; border-radius:999px; background:rgba(255,255,255,0.03); margin-right:6px; }
    </style>
</head>
<body>
<?php include __DIR__ . '/templates/topbar.php'; ?>
<?php 
if (!$has_2fa): 
  echo render_2fa_required_overlay(false);
endif; 
?>
<div class="container py-4" id="main-content" <?php if (!$has_2fa): ?>style="display: none;"<?php endif; ?>>
    <div class="row">
        <div class="col-lg-10 offset-lg-1">
            <div class="card p-3 mb-3">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h4 class="mb-0">Créer / Importer — Nouvelle fiche</h4>
                        <div class="small text-muted">Formulaire + JSON — modèle universel déjà pré-rempli</div>
                    </div>
                    <div class="text-end">
                        <a href="index.php?p=dashboard" class="btn btn-outline-secondary btn-sm">← Retour</a>
                    </div>
                </div>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger"><?=htmlspecialchars($error)?></div>
            <?php endif; ?>

            <div class="card p-3 mb-3">
                <?php
                // Select pour modèles : on insère l'option "— Aucun —" et les modèles fetchés
                ?>
                <div class="row mb-3">
                    <div class="col-md-8">
                        <label class="form-label">Modèle personnalisé :</label>
                        <select id="template_select" class="form-select" onchange="onTemplateChange()">
                            <option value="">— Aucun (template par défaut) —</option>
                            <?php foreach ($templates as $t): ?>
                                <option value="<?= htmlspecialchars($t['id']) ?>"><?= htmlspecialchars($t['name']) ?> (<?= htmlspecialchars($t['created_at']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <button class="btn btn-sm btn-outline-secondary ms-auto" onclick="resetToDefault()">Réinitialiser au template</button>
                    </div>
                </div>

                <!-- Formulaire / JSON -->
                <form method="post" id="createForm">
                    <div class="mb-3">
                        <label class="form-label">Titre de la fiche</label>
                        <input type="text" name="title" class="form-control" id="field_title" placeholder="Ex: Export utilisateur 2025-11-12" oninput="syncField('metadata.title', this.value)">
                    </div>

                    <!-- Onglets -->
                    <ul class="nav nav-tabs mb-3" id="modeTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="tab-form" data-bs-toggle="tab" data-bs-target="#pane-form" type="button" role="tab">Formulaire</button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="tab-json" data-bs-toggle="tab" data-bs-target="#pane-json" type="button" role="tab">JSON</button>
                        </li>
                    </ul>

                    <div class="tab-content">
                        <!-- FORMULAIRE -->
                        <div class="tab-pane fade show active" id="pane-form" role="tabpanel">
                            <!-- Onglets pour les sections du formulaire -->
                            <ul class="nav nav-tabs mb-3" id="formSectionTabs" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active" id="tab-identity" data-bs-toggle="tab" data-bs-target="#pane-identity" type="button" role="tab">Identité</button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="tab-contact" data-bs-toggle="tab" data-bs-target="#pane-contact" type="button" role="tab">Contacts</button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="tab-address" data-bs-toggle="tab" data-bs-target="#pane-address" type="button" role="tab">Adresse & IP</button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="tab-accounts" data-bs-toggle="tab" data-bs-target="#pane-accounts" type="button" role="tab">Comptes / Réseaux</button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="tab-devices" data-bs-toggle="tab" data-bs-target="#pane-devices" type="button" role="tab">Appareils</button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="tab-metadata" data-bs-toggle="tab" data-bs-target="#pane-metadata" type="button" role="tab">Métadonnées & Notes</button>
                                </li>
                            </ul>

                            <div class="tab-content" id="formSectionContent">
                                <!-- Identity -->
                                <div class="tab-pane fade show active" id="pane-identity" role="tabpanel">
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-4"><label class="form-label">Nom d'utilisateur</label><input class="form-control" oninput="autoFillJson('identity.username', this.value)" id="f_identity_username"></div>
                                        <div class="col-md-4"><label class="form-label">Nom d'affichage</label><input class="form-control" oninput="autoFillJson('identity.display_name', this.value)" id="f_identity_display"></div>
                                        <div class="col-md-4"><label class="form-label">Nom complet</label><input class="form-control" oninput="autoFillJson('identity.full_name', this.value)" id="f_identity_full"></div>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-4"><label class="form-label">Date de naissance</label><input class="form-control" type="date" oninput="autoFillJson('identity.birth_date', this.value)" id="f_identity_birth"></div>
                                        <div class="col-md-4"><label class="form-label">Genre</label><input class="form-control" oninput="autoFillJson('identity.gender', this.value)" id="f_identity_gender"></div>
                                        <div class="col-md-4"><label class="form-label">Nationalité</label><input class="form-control" oninput="autoFillJson('identity.nationality', this.value)" id="f_identity_nat"></div>
                                    </div>
                                </div>

                                <!-- Contacts -->
                                <div class="tab-pane fade" id="pane-contact" role="tabpanel">
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-4"><label class="form-label">Email</label><input class="form-control" oninput="autoFillJson('contact.email', this.value)" id="f_contact_email"></div>
                                        <div class="col-md-4"><label class="form-label">Email secondaire</label><input class="form-control" oninput="autoFillJson('contact.secondary_email', this.value)" id="f_contact_email2"></div>
                                        <div class="col-md-4"><label class="form-label">Téléphone</label><input class="form-control" oninput="autoFillJson('contact.phone', this.value)" id="f_contact_phone"></div>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-4"><label class="form-label">Discord</label><input class="form-control" oninput="autoFillJson('contact.discord', this.value)" id="f_contact_discord"></div>
                                        <div class="col-md-4"><label class="form-label">Telegram</label><input class="form-control" oninput="autoFillJson('contact.telegram', this.value)" id="f_contact_tele"></div>
                                        <div class="col-md-4"><label class="form-label">Signal</label><input class="form-control" oninput="autoFillJson('contact.signal', this.value)" id="f_contact_signal"></div>
                                    </div>
                                </div>

                                <!-- Addresses -->
                                <div class="tab-pane fade" id="pane-address" role="tabpanel">
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-4"><label class="form-label">IP principale</label><input class="form-control" oninput="autoFillJson('addresses.last_known_ip', this.value)" id="f_addr_ip"></div>
                                        <div class="col-md-4"><label class="form-label">Pays</label><input class="form-control" oninput="autoFillJson('addresses.geolocation.country', this.value)" id="f_addr_country"></div>
                                        <div class="col-md-4"><label class="form-label">Ville</label><input class="form-control" oninput="autoFillJson('addresses.geolocation.city', this.value)" id="f_addr_city"></div>
                                    </div>
                                </div>

                                <!-- Accounts -->
                                <div class="tab-pane fade" id="pane-accounts" role="tabpanel">
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-6"><label class="form-label">Compte principal</label><input class="form-control" oninput="autoFillJson('accounts.main_account', this.value)" id="f_acc_main"></div>
                                        <div class="col-md-6"><label class="form-label">Linked accounts (séparés par ;) </label><input class="form-control" oninput="setListFromString('accounts.linked_accounts', this.value)" id="f_acc_linked" placeholder="compte1;compte2"></div>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-4"><label class="form-label">Twitter</label><input class="form-control" oninput="autoFillJson('accounts.social_profiles.twitter', this.value)" id="f_acc_tw"></div>
                                        <div class="col-md-4"><label class="form-label">Instagram</label><input class="form-control" oninput="autoFillJson('accounts.social_profiles.instagram', this.value)" id="f_acc_ig"></div>
                                        <div class="col-md-4"><label class="form-label">TikTok</label><input class="form-control" oninput="autoFillJson('accounts.social_profiles.tiktok', this.value)" id="f_acc_tt"></div>
                                    </div>
                                </div>

                                <!-- Devices -->
                                <div class="tab-pane fade" id="pane-devices" role="tabpanel">
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-4"><label class="form-label">Type</label><input class="form-control" oninput="autoFillJson('devices.device_type', this.value)" id="f_dev_type"></div>
                                        <div class="col-md-4"><label class="form-label">OS</label><input class="form-control" oninput="autoFillJson('devices.operating_system', this.value)" id="f_dev_os"></div>
                                        <div class="col-md-4"><label class="form-label">Navigateur</label><input class="form-control" oninput="autoFillJson('devices.browser', this.value)" id="f_dev_browser"></div>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-6"><label class="form-label">User-Agent</label><input class="form-control" oninput="autoFillJson('devices.user_agent', this.value)" id="f_dev_ua"></div>
                                        <div class="col-md-6"><label class="form-label">Langues (séparées par ,)</label><input class="form-control" oninput="setListFromString('devices.languages', this.value, ',')" id="f_dev_langs"></div>
                                    </div>
                                </div>

                                <!-- Metadata & Notes -->
                                <div class="tab-pane fade" id="pane-metadata" role="tabpanel">
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-4">
                                            <label class="form-label">Consentement reçu</label>
                                            <select class="form-select" onchange="autoFillJson('metadata.consent', this.value === '1')" id="f_meta_consent">
                                                <option value="0">Non</option>
                                                <option value="1">Oui</option>
                                            </select>
                                        </div>
                                        <div class="col-md-4"><label class="form-label">Source de collecte</label><input class="form-control" oninput="autoFillJson('metadata.collection_source', this.value)" id="f_meta_source"></div>
                                        <div class="col-md-4"><label class="form-label">Date de collecte</label><input class="form-control" type="date" oninput="autoFillJson('metadata.collection_date', this.value)" id="f_meta_date"></div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">Tags (séparés par ;)</label>
                                        <input class="form-control" oninput="setListFromString('metadata.tags', this.value, ';')" id="f_meta_tags">
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label">Notes internes</label>
                                        <textarea class="form-control" rows="4" oninput="autoFillJson('notes.internal_notes', this.value)" id="f_notes_internal"></textarea>
                                    </div>
                                </div>
                            </div>

                        </div>

                        <!-- JSON -->
                        <div class="tab-pane fade" id="pane-json" role="tabpanel">
                            <div class="mb-2 small-muted">Éditeur JSON : tu peux modifier directement le JSON ou utiliser le formulaire ci-dessus. Le JSON est synchronisé depuis le formulaire en temps réel.</div>
                            <textarea id="json_data" name="json_data" class="form-control json-area" rows="20"><?=htmlspecialchars($defaultJson)?></textarea>
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-3 align-items-center">
                        <label class="form-check mb-0">
                            <input type="checkbox" name="encrypt" value="1" checked class="form-check-input" id="f_encrypt">
                            <span class="form-check-label">Chiffrer (AES-256) - recommandé</span>
                        </label>

                        <button type="submit" class="btn btn-success ms-auto">📁 Enregistrer la fiche</button>
                    </div>
                </form>

                <!-- Enregistrer comme modèle -->
                <div class="mt-3 border-top pt-3">
                    <form id="saveTemplateForm" method="post" action="save_template.php" onsubmit="beforeSaveTemplate();">
                        <div class="row g-2 align-items-center">
                            <div class="col-md-6">
                                <input type="text" id="template_name" name="name" class="form-control" placeholder="Nom du modèle personnalisé (ex: modèle RGPD)">
                            </div>
                            <div class="col-md-6 text-end">
                                <input type="hidden" id="template_save_json" name="json_data" value="">
                                <button type="submit" class="btn btn-warning">⭐ Enregistrer comme modèle</button>
                            </div>
                        </div>
                    </form>
                    <div class="small text-muted mt-2">Les modèles sont visibles pour l'utilisateur qui les a créés et par les admins (si la table est configurée).</div>
                </div>

            </div>

        </div>
    </div>
</div>

<script>
// Utilities JS for JSON sync and templates

// Parse JSON safely
function parseJsonSafe(txt) {
    try { return JSON.parse(txt); } catch(e) { return null; }
}

// Synchronisation automatique du formulaire vers la textarea JSON
function autoFillJson(path, value) {
    let ta = document.getElementById('json_data');
    let json = parseJsonSafe(ta.value);
    if (!json) json = <?= json_encode($defaultTemplate, JSON_UNESCAPED_UNICODE); ?>;
    // Navigate to path
    let parts = path.split('.');
    let cur = json;
    for (let i = 0; i < parts.length - 1; i++) {
        if (typeof cur[parts[i]] === 'undefined') cur[parts[i]] = {};
        cur = cur[parts[i]];
    }
    cur[parts[parts.length - 1]] = value;
    ta.value = JSON.stringify(json, null, 4);
}

function syncField(metaPath, value) {
    // helper for metadata fields (title etc)
    autoFillJson(metaPath, value);
}

function setListFromString(path, str, sep=';') {
    let arr = [];
    if (str && str.trim() !== '') {
        arr = str.split(sep).map(s => s.trim()).filter(Boolean);
    }
    let ta = document.getElementById('json_data');
    let json = parseJsonSafe(ta.value) || <?= json_encode($defaultTemplate, JSON_UNESCAPED_UNICODE); ?>;
    let parts = path.split('.');
    let cur = json;
    for (let i = 0; i < parts.length - 1; i++) {
        if (typeof cur[parts[i]] === 'undefined') cur[parts[i]] = {};
        cur = cur[parts[i]];
    }
    cur[parts[parts.length - 1]] = arr;
    ta.value = JSON.stringify(json, null, 4);
}

// When the JSON is manually edited
document.getElementById('json_data').addEventListener('input', function(){
    // JSON is updated, no preview needed
});

// Reset to default template
function resetToDefault() {
    let ta = document.getElementById('json_data');
    ta.value = JSON.stringify(<?= json_encode($defaultTemplate, JSON_UNESCAPED_UNICODE); ?>, null, 4);
    // clear form fields
    let inputs = document.querySelectorAll('#pane-form input, #pane-form textarea, #pane-form select');
    inputs.forEach(i => { if (i.type !== 'checkbox' && i.type !== 'radio') i.value = ''; if (i.type === 'checkbox') i.checked = false; });
}

// Load custom template by id
function onTemplateChange() {
    const sel = document.getElementById('template_select');
    const id = sel.value;
    if (!id) return resetToDefault();
    // We will retrieve the template JSON from a data attribute embedded in the page for each option
    // For simplicity: options contain ID only; do an AJAX call to fetch template JSON by id
    fetch('load_template.php?id=' + encodeURIComponent(id))
        .then(r => r.json())
        .then(data => {
            if (data && data.json_data) {
                document.getElementById('json_data').value = JSON.stringify(JSON.parse(data.json_data), null, 4);
            } else {
                alert('Impossible de charger le modèle.');
            }
        }).catch(e => {
            console.error(e);
            alert('Erreur lors du chargement du modèle.');
        });
}

// Before saving template: copy current JSON to hidden input
function beforeSaveTemplate() {
    const ta = document.getElementById('json_data');
    document.getElementById('template_save_json').value = ta.value;
    // allow submit (no return false)
}

window.addEventListener('load', function(){
    // Page loaded
});

</script>
<script>
// Forcer l'activation du 2FA
var has2FA = <?php echo $has_2fa ? 'true' : 'false'; ?>;
if (!has2FA) {
  document.addEventListener('DOMContentLoaded', function() {
    var mainContent = document.getElementById('main-content');
    if (mainContent) {
      mainContent.remove();
    }
    var navbar = document.querySelector('nav.navbar');
    if (navbar) {
      navbar.remove();
    }
    document.body.style.overflow = 'hidden';
    document.addEventListener('click', function(e) {
      var target = e.target;
      while (target && target.tagName !== 'A') {
        target = target.parentElement;
      }
      if (target && target.tagName === 'A') {
        var href = target.getAttribute('href');
        if (href && !href.includes('admin_panel.php') && !href.includes('logout.php') && !href.startsWith('#')) {
          e.preventDefault();
          e.stopPropagation();
          return false;
        }
      }
    }, true);
    var originalPushState = history.pushState;
    history.pushState = function() {
      if (has2FA) {
        originalPushState.apply(history, arguments);
      }
    };
    var originalReplaceState = history.replaceState;
    history.replaceState = function() {
      if (has2FA) {
        originalReplaceState.apply(history, arguments);
      }
    };
    var check2FAInterval = setInterval(function() {
      fetch('api/check_2fa_status.php')
        .then(function(response) { return response.json(); })
        .then(function(data) {
          if (data.has_2fa) {
            clearInterval(check2FAInterval);
            location.reload();
          }
        })
        .catch(function(error) { console.error('Erreur:', error); });
    }, 3000);
  });
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
